<?php

declare(strict_types=1);

namespace App\Providers\Photos;

use App\Core\Config;
use App\Core\Db;
use App\Providers\Http\HttpClient;

/**
 * Openverse (imatges amb llicència oberta). Amb credencials de servidor (OAuth client_credentials)
 * s'obté un token; sense, funciona en mode anònim amb límits més baixos.
 * Només llicències cc0, pdm, by i by-sa; apaïsades i grans.
 * Documentació: https://api.openverse.org/v1/ (esquema OpenAPI consultat el 20-12-2026).
 */
final class OpenversePhotoProvider implements PhotoProvider
{
    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'openverse';
    }

    public function quotaProvider(): string
    {
        return 'openverse';
    }

    public function search(string $query, int $limit): array
    {
        $base = rtrim((string) Config::get('providers.openverse.base_url'), '/');
        $headers = [];
        $token = $this->token($base);
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        $data = $this->http->getJson($base . '/images/', [
            'q' => mb_substr($query, 0, 200),
            'license' => (string) Config::get('providers.openverse.licenses', 'cc0,pdm,by,by-sa'),
            'aspect_ratio' => 'wide',
            'size' => 'large',
            'mature' => 'false',
            'filter_dead' => 'true',
            'page_size' => min(20, max(1, $limit)),
        ], $headers, 12.0);
        return self::normalize($data);
    }

    /** Token OAuth desat a `settings` fins que caduca (dura hores). */
    private function token(string $base): ?string
    {
        $id = (string) Config::get('providers.openverse.client_id', '');
        $secret = (string) Config::get('providers.openverse.client_secret', '');
        if ($id === '' || $secret === '') {
            return null;
        }
        $row = Db::first("SELECT value FROM settings WHERE `key` = 'openverse_token'");
        $saved = $row !== null ? json_decode((string) $row['value'], true) : null;
        if (is_array($saved) && ($saved['expires'] ?? 0) > time() + 60 && ($saved['client'] ?? '') === hash('sha256', $id)) {
            return (string) $saved['token'];
        }
        $data = $this->http->postForm($base . '/auth_tokens/token/', [
            'client_id' => $id, 'client_secret' => $secret, 'grant_type' => 'client_credentials',
        ], [], 10.0);
        if (!isset($data['access_token'])) {
            return null;
        }
        $value = json_encode(['token' => (string) $data['access_token'], 'expires' => time() + (int) ($data['expires_in'] ?? 3600),
            'client' => hash('sha256', $id)]);
        Db::query('INSERT INTO settings (`key`, value) VALUES (\'openverse_token\', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$value]);
        return (string) $data['access_token'];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<PhotoCandidate>
     */
    public static function normalize(array $data): array
    {
        $out = [];
        foreach ((array) ($data['results'] ?? []) as $p) {
            if (!isset($p['id'], $p['url']) || empty($p['width']) || empty($p['height'])) {
                continue;
            }
            $license = strtolower((string) ($p['license'] ?? ''));
            $out[] = new PhotoCandidate(
                provider: 'openverse',
                id: (string) $p['id'],
                imageUrl: (string) $p['url'],
                width: (int) $p['width'],
                height: (int) $p['height'],
                title: (string) ($p['title'] ?? ''),
                description: '',
                tags: array_values(array_filter(array_map(fn ($t): string => (string) ($t['name'] ?? ''), (array) ($p['tags'] ?? [])))),
                author: isset($p['creator']) && $p['creator'] !== '' ? (string) $p['creator'] : null,
                authorUrl: isset($p['creator_url']) ? (string) $p['creator_url'] : null,
                license: self::licenseLabel($license, (string) ($p['license_version'] ?? '')),
                licenseUrl: isset($p['license_url']) ? (string) $p['license_url'] : null,
                sourceUrl: isset($p['foreign_landing_url']) ? (string) $p['foreign_landing_url'] : null,
            );
        }
        return $out;
    }

    private static function licenseLabel(string $license, string $version): string
    {
        return match ($license) {
            'cc0' => 'CC0',
            'pdm' => 'Domini públic',
            default => trim('CC ' . strtoupper($license) . ' ' . $version),
        };
    }
}
