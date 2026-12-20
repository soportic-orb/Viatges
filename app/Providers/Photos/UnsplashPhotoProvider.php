<?php

declare(strict_types=1);

namespace App\Providers\Photos;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Unsplash. La clau només s'usa al servidor; les imatges es mostren amb hotlinking a photo.urls
 * i, quan una foto s'assigna, cal cridar links.download_location. Atribució «Foto: Autor / Unsplash»
 * amb utm_source i utm_medium=referral.
 * Documentació: https://unsplash.com/documentation i https://help.unsplash.com/en/articles/2511245
 * (consultades el 20-12-2026).
 */
final class UnsplashPhotoProvider implements PhotoProvider, TracksDownloads
{
    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'unsplash';
    }

    public function quotaProvider(): string
    {
        return 'unsplash';
    }

    private function headers(): array
    {
        $key = (string) Config::get('providers.unsplash.key', '');
        if ($key === '') {
            throw new ProviderException('Falta UNSPLASH_ACCESS_KEY');
        }
        return ['Authorization' => 'Client-ID ' . $key, 'Accept-Version' => 'v1'];
    }

    public function search(string $query, int $limit): array
    {
        $data = $this->http->getJson(rtrim((string) Config::get('providers.unsplash.base_url'), '/') . '/search/photos', [
            'query' => $query,
            'per_page' => min(30, max(1, $limit)),
            'orientation' => 'landscape',
            'content_filter' => 'high',
        ], $this->headers(), 10.0);
        return self::normalize($data);
    }

    /** Notifica a Unsplash que s'ha fet servir la foto (requisit de l'API). */
    public function trackDownload(string $downloadLocation): void
    {
        if (!str_starts_with($downloadLocation, 'https://api.unsplash.com/')) {
            return;
        }
        $this->http->ping($downloadLocation, $this->headers());
    }

    /**
     * @param array<string, mixed> $data
     * @return list<PhotoCandidate>
     */
    public static function normalize(array $data): array
    {
        $utm = 'utm_source=' . rawurlencode((string) Config::get('providers.unsplash.app_name', 'viatges_soportic')) . '&utm_medium=referral';
        $out = [];
        foreach ((array) ($data['results'] ?? []) as $p) {
            if (!isset($p['id'], $p['urls']['raw'], $p['width'], $p['height'])) {
                continue;
            }
            $profile = (string) ($p['user']['links']['html'] ?? 'https://unsplash.com');
            $page = (string) ($p['links']['html'] ?? 'https://unsplash.com');
            $tags = array_values(array_filter(array_map(
                fn ($t): string => is_array($t) ? (string) ($t['title'] ?? '') : (string) $t,
                (array) ($p['tags'] ?? [])
            )));
            $out[] = new PhotoCandidate(
                provider: 'unsplash',
                id: (string) $p['id'],
                // URL dinàmica d'Unsplash (imgix): amplada de 1600 px i format automàtic.
                imageUrl: (string) $p['urls']['raw'] . (str_contains((string) $p['urls']['raw'], '?') ? '&' : '?') . 'w=1600&q=80&fm=jpg&fit=max',
                width: (int) $p['width'],
                height: (int) $p['height'],
                title: (string) ($p['alt_description'] ?? $p['description'] ?? ''),
                description: (string) ($p['description'] ?? ''),
                tags: $tags,
                author: (string) ($p['user']['name'] ?? 'Unsplash'),
                authorUrl: $profile . (str_contains($profile, '?') ? '&' : '?') . $utm,
                license: 'Unsplash License',
                licenseUrl: 'https://unsplash.com/license',
                sourceUrl: $page . (str_contains($page, '?') ? '&' : '?') . $utm,
                downloadLocation: isset($p['links']['download_location']) ? (string) $p['links']['download_location'] : null,
            );
        }
        return $out;
    }
}
