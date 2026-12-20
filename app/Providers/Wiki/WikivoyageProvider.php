<?php

declare(strict_types=1);

namespace App\Providers\Wiki;

use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Wikivoyage (API d'Action de MediaWiki, extensió TextExtracts). No hi ha edició en català:
 * es consulta la castellana i, si no hi ha article, l'anglesa (ho decideix el servei).
 * Contingut sota CC BY-SA 4.0: cal citar-ne la font amb enllaç.
 * Documentació: https://www.mediawiki.org/wiki/API:Main_page, https://www.mediawiki.org/wiki/Extension:TextExtracts
 * i https://foundation.wikimedia.org/wiki/Policy:User-Agent_policy (consultades el 20-12-2026).
 */
final class WikivoyageProvider implements WikiProvider
{
    public const LICENSE = 'CC BY-SA 4.0';
    public const LICENSE_URL = 'https://creativecommons.org/licenses/by-sa/4.0/';

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'wikivoyage';
    }

    public function quotaProvider(): string
    {
        return 'wikivoyage';
    }

    public function summary(string $title, string $lang): array
    {
        if (!preg_match('/^[a-z]{2,3}$/', $lang)) {
            throw new \InvalidArgumentException('Idioma no vàlid');
        }
        $data = $this->http->getJson("https://{$lang}.wikivoyage.org/w/api.php", [
            'action' => 'query',
            'prop' => 'extracts|info',
            'inprop' => 'url',
            'exintro' => 1,
            'explaintext' => 1,
            'exchars' => 1200,
            'redirects' => 1,
            'titles' => $title,
            'format' => 'json',
            'formatversion' => 2,
            'maxlag' => 5,
        ], [], 10.0);
        return self::normalize($data, $lang);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, string $lang): array
    {
        if (isset($data['error'])) {
            throw new ProviderException('Wikivoyage: ' . mb_substr((string) ($data['error']['code'] ?? 'error'), 0, 60));
        }
        $page = $data['query']['pages'][0] ?? null;
        if (!is_array($page) || !empty($page['missing']) || !empty($page['invalid'])) {
            return ['missing' => true, 'lang' => $lang];
        }
        $extract = trim((string) ($page['extract'] ?? ''));
        if ($extract === '') {
            return ['missing' => true, 'lang' => $lang];
        }
        return [
            'title' => (string) ($page['title'] ?? ''),
            'extract' => $extract,
            'url' => (string) ($page['fullurl'] ?? ''),
            'lang' => $lang,
            'license' => self::LICENSE,
            'license_url' => self::LICENSE_URL,
        ];
    }
}
