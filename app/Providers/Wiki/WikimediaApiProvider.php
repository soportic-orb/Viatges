<?php

declare(strict_types=1);

namespace App\Providers\Wiki;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * API de Wikimedia, gratuïta i sense clau:
 * - Wikidata, wbgetentities (fins a 50 ids per crida): https://www.wikidata.org/w/api.php?action=help&modules=wbgetentities
 * - Viquipèdia, TextExtracts amb exintro (fins a 20 articles per crida): https://www.mediawiki.org/wiki/Extension:TextExtracts
 * - Commons, imageinfo amb extmetadata per a l'atribució: https://www.mediawiki.org/wiki/API:Imageinfo
 * - User-Agent identificatiu: https://foundation.wikimedia.org/wiki/Policy:User-Agent_policy
 * Documentació consultada el 21-12-2026. Textos sota CC BY-SA 4.0; cada imatge, amb la seva llicència.
 */
final class WikimediaApiProvider implements WikimediaProvider
{
    private const WIKIDATA = 'https://www.wikidata.org/w/api.php';

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'wikimedia';
    }

    public function quotaProvider(): string
    {
        return 'wikimedia';
    }

    public function entities(array $ids, array $langs): array
    {
        $ids = array_values(array_filter($ids, static fn ($id): bool => is_string($id) && preg_match('/^Q\d{1,12}$/', $id) === 1));
        $langs = array_values(array_filter($langs, static fn ($l): bool => is_string($l) && preg_match('/^[a-z]{2,3}$/', $l) === 1));
        if ($ids === []) {
            return ['entities' => []];
        }
        $data = $this->http->getJson(self::WIKIDATA, [
            'action' => 'wbgetentities',
            'ids' => implode('|', array_slice($ids, 0, 50)),
            'props' => 'labels|descriptions|claims|sitelinks',
            'languages' => implode('|', $langs),
            'sitefilter' => implode('|', array_map(static fn (string $l): string => $l . 'wiki', $langs)),
            'format' => 'json',
            'maxlag' => 5,
        ], [], 12.0);
        return self::normalizeEntities($data, $langs);
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $langs
     * @return array{entities: array<string, array<string, mixed>>}
     */
    public static function normalizeEntities(array $data, array $langs): array
    {
        if (isset($data['error'])) {
            throw new ProviderException('Wikidata: ' . mb_substr((string) ($data['error']['code'] ?? 'error'), 0, 60));
        }
        $out = [];
        foreach ((array) ($data['entities'] ?? []) as $id => $e) {
            if (!is_array($e) || isset($e['missing']) || !preg_match('/^Q\d+$/', (string) $id)) {
                continue;
            }
            $labels = $descriptions = $sitelinks = [];
            foreach ($langs as $lang) {
                if (isset($e['labels'][$lang]['value'])) {
                    $labels[$lang] = (string) $e['labels'][$lang]['value'];
                }
                if (isset($e['descriptions'][$lang]['value'])) {
                    $descriptions[$lang] = (string) $e['descriptions'][$lang]['value'];
                }
                if (isset($e['sitelinks'][$lang . 'wiki']['title'])) {
                    $sitelinks[$lang] = (string) $e['sitelinks'][$lang . 'wiki']['title'];
                }
            }
            $image = $e['claims']['P18'][0]['mainsnak']['datavalue']['value'] ?? null;
            $municipality = $e['claims']['P131'][0]['mainsnak']['datavalue']['value']['id'] ?? null;
            $out[(string) $id] = [
                'labels' => $labels,
                'descriptions' => $descriptions,
                'image' => is_string($image) && $image !== '' ? $image : null,
                'municipality' => is_string($municipality) && preg_match('/^Q\d+$/', $municipality) ? $municipality : null,
                'sitelinks' => $sitelinks,
            ];
        }
        return ['entities' => $out];
    }

    public function extracts(array $titles, string $lang): array
    {
        if (!preg_match('/^[a-z]{2,3}$/', $lang)) {
            throw new \InvalidArgumentException('Idioma no vàlid');
        }
        $titles = array_values(array_filter(array_map('strval', $titles), static fn (string $t): bool => $t !== ''));
        if ($titles === []) {
            return ['pages' => [], 'license' => WikivoyageProvider::LICENSE, 'license_url' => WikivoyageProvider::LICENSE_URL];
        }
        $data = $this->http->getJson("https://{$lang}.wikipedia.org/w/api.php", [
            'action' => 'query',
            'prop' => 'extracts|info',
            'inprop' => 'url',
            'exintro' => 1,
            'explaintext' => 1,
            'exchars' => 1200,
            'exlimit' => 20,
            'redirects' => 1,
            'titles' => implode('|', array_slice($titles, 0, 20)),
            'format' => 'json',
            'formatversion' => 2,
            'maxlag' => 5,
        ], [], 12.0);
        return self::normalizeExtracts($data);
    }

    /**
     * Les claus són els títols demanats (també quan l'API els normalitza o en segueix una redirecció).
     *
     * @param array<string, mixed> $data
     * @return array{pages: array<string, array{title: string, extract: string, url: string}>, license: string, license_url: string}
     */
    public static function normalizeExtracts(array $data): array
    {
        if (isset($data['error'])) {
            throw new ProviderException('Wikipedia: ' . mb_substr((string) ($data['error']['code'] ?? 'error'), 0, 60));
        }
        $alias = [];
        foreach (['normalized', 'redirects'] as $kind) {
            foreach ((array) ($data['query'][$kind] ?? []) as $n) {
                $alias[(string) ($n['to'] ?? '')][] = (string) ($n['from'] ?? '');
            }
        }
        $resolve = static function (string $title) use ($alias, &$resolve): array {
            $names = [$title];
            foreach ($alias[$title] ?? [] as $from) {
                $names = array_merge($names, $resolve($from));
            }
            return $names;
        };
        $pages = [];
        foreach ((array) ($data['query']['pages'] ?? []) as $page) {
            $extract = trim((string) ($page['extract'] ?? ''));
            if (!empty($page['missing']) || $extract === '') {
                continue;
            }
            $item = ['title' => (string) $page['title'], 'extract' => $extract, 'url' => (string) ($page['fullurl'] ?? '')];
            foreach ($resolve((string) $page['title']) as $name) {
                $pages[$name] = $item;
            }
        }
        return ['pages' => $pages, 'license' => WikivoyageProvider::LICENSE, 'license_url' => WikivoyageProvider::LICENSE_URL];
    }

    public function files(array $files): array
    {
        $files = array_values(array_filter(array_map('strval', $files), static fn (string $f): bool => $f !== ''));
        if ($files === []) {
            return ['files' => []];
        }
        $data = $this->http->getJson((string) Config::get('providers.commons.base_url', 'https://commons.wikimedia.org/w/api.php'), [
            'action' => 'query',
            'titles' => implode('|', array_map(static fn (string $f): string => 'File:' . $f, array_slice($files, 0, 50))),
            'prop' => 'imageinfo',
            'iiprop' => 'url|mime|extmetadata',
            'iiurlwidth' => 960,
            'iiextmetadatafilter' => 'Artist|LicenseShortName|LicenseUrl|ObjectName',
            'format' => 'json',
            'formatversion' => 2,
            'maxlag' => 5,
        ], [], 12.0);
        return self::normalizeFiles($data);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{files: array<string, array<string, mixed>>}
     */
    public static function normalizeFiles(array $data): array
    {
        if (isset($data['error'])) {
            throw new ProviderException('Commons: ' . mb_substr((string) ($data['error']['code'] ?? 'error'), 0, 60));
        }
        $alias = [];
        foreach ((array) ($data['query']['normalized'] ?? []) as $n) {
            $alias[(string) ($n['to'] ?? '')] = (string) ($n['from'] ?? '');
        }
        $out = [];
        foreach ((array) ($data['query']['pages'] ?? []) as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if (!is_array($info) || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }
            $meta = (array) ($info['extmetadata'] ?? []);
            $license = self::meta($meta, 'LicenseShortName');
            if ($license === '' || preg_match('/\b(nc|nd)\b/i', $license) === 1) {
                continue;
            }
            $url = (string) ($info['thumburl'] ?? $info['url'] ?? '');
            if (!str_starts_with($url, 'https://upload.wikimedia.org/')) {
                continue;
            }
            $title = (string) ($page['title'] ?? '');
            $name = preg_replace('/^File:/', '', $alias[$title] ?? $title) ?? '';
            $out[$name] = [
                'url' => $url,
                'page_url' => (string) ($info['descriptionurl'] ?? ''),
                'title' => self::meta($meta, 'ObjectName') ?: (string) preg_replace('/^File:|\.\w+$/', '', $title),
                'author' => self::meta($meta, 'Artist') ?: null,
                'license' => $license,
                'license_url' => self::meta($meta, 'LicenseUrl') ?: null,
            ];
        }
        return ['files' => $out];
    }

    /** @param array<string, mixed> $meta Valor de l'extmetadata sense HTML */
    private static function meta(array $meta, string $key): string
    {
        $value = (string) ($meta[$key]['value'] ?? '');
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
