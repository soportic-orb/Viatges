<?php

declare(strict_types=1);

namespace App\Providers\Photos;

use App\Core\Config;
use App\Providers\Http\HttpClient;

/**
 * Wikimedia Commons (API d'Action, sense clau; User-Agent identificatiu obligatori).
 * Autor i llicència surten d'extmetadata; només llicències lliures que permeten ús comercial.
 * Documentació: https://www.mediawiki.org/wiki/API:Imageinfo i https://commons.wikimedia.org/wiki/Commons:Credit_line
 * (consultades el 20-12-2026).
 */
final class CommonsPhotoProvider implements PhotoProvider
{
    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'commons';
    }

    public function quotaProvider(): string
    {
        return 'commons';
    }

    public function search(string $query, int $limit): array
    {
        $data = $this->http->getJson((string) Config::get('providers.commons.base_url'), [
            'action' => 'query',
            'generator' => 'search',
            'gsrnamespace' => 6,
            'gsrsearch' => $query . ' filetype:bitmap',
            'gsrlimit' => min(20, max(1, $limit)),
            'prop' => 'imageinfo',
            'iiprop' => 'url|size|mime|extmetadata',
            'iiurlwidth' => (int) Config::get('providers.photos.local_width', 1280),
            'iiextmetadatafilter' => 'Artist|LicenseShortName|LicenseUrl|ImageDescription|ObjectName|Categories',
            'format' => 'json',
            'formatversion' => 2,
            'maxlag' => 5,
        ], [], 12.0);
        return self::normalize($data);
    }

    /**
     * @param array<string, mixed> $data
     * @return list<PhotoCandidate>
     */
    public static function normalize(array $data): array
    {
        $out = [];
        $pages = (array) ($data['query']['pages'] ?? []);
        usort($pages, fn (array $a, array $b): int => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
        foreach ($pages as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if (!is_array($info) || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }
            $meta = (array) ($info['extmetadata'] ?? []);
            $license = self::meta($meta, 'LicenseShortName');
            if ($license === '' || preg_match('/\b(nc|nd)\b/i', $license) === 1) {
                continue; // sense llicència clara o no comercial/sense derivades
            }
            $title = self::meta($meta, 'ObjectName') ?: preg_replace('/^File:|\.\w+$/', '', (string) ($page['title'] ?? ''));
            $out[] = new PhotoCandidate(
                provider: 'commons',
                id: (string) ($page['pageid'] ?? $page['title'] ?? ''),
                imageUrl: (string) ($info['thumburl'] ?? $info['url'] ?? ''),
                width: (int) ($info['width'] ?? 0),
                height: (int) ($info['height'] ?? 0),
                title: (string) $title,
                description: self::meta($meta, 'ImageDescription'),
                tags: array_values(array_filter(array_map('trim', explode('|', self::meta($meta, 'Categories'))))),
                author: self::meta($meta, 'Artist') ?: null,
                authorUrl: null,
                license: $license,
                licenseUrl: self::meta($meta, 'LicenseUrl') ?: null,
                sourceUrl: (string) ($info['descriptionurl'] ?? ''),
            );
        }
        return $out;
    }

    /** extmetadata ve amb HTML: se'n treu el text pla. */
    private static function meta(array $meta, string $key): string
    {
        $value = (string) ($meta[$key]['value'] ?? '');
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
