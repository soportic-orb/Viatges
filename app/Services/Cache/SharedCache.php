<?php

declare(strict_types=1);

namespace App\Services\Cache;

use App\Core\Db;

/**
 * Memòria cau compartida entre famílies (taules cache_*). La clau és el hash SHA-256
 * de la cerca normalitzada; mai inclou el family_id. Les entrades caducades es conserven
 * per al mode estimat fins a la neteja diària.
 */
final class SharedCache
{
    /** Àmbit lògic => taula. */
    public const TABLES = [
        'flights' => 'cache_flights',
        'hotels' => 'cache_hotels',
        'routes' => 'cache_routes',
        'places' => 'cache_places',
    ];

    /**
     * Normalitza la consulta (claus ordenades recursivament) i en calcula el hash.
     * @param array<mixed> $query
     */
    public static function hash(string $source, array $query): string
    {
        return hash('sha256', $source . '|' . json_encode(self::canonical($query), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param array<mixed> $value @return array<mixed> */
    public static function canonical(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $k => $v) {
            if (is_array($v)) {
                $value[$k] = self::canonical($v);
            } elseif (is_string($v)) {
                $value[$k] = trim($v);
            }
        }
        return $value;
    }

    /** @return array{response: array<mixed>, fetched_at: string, expires_at: string, fresh: bool}|null */
    public function get(string $scope, string $source, string $hash): ?array
    {
        $row = Db::first(
            'SELECT response, fetched_at, expires_at, expires_at > UTC_TIMESTAMP() AS fresh FROM `' . self::table($scope) . '`
             WHERE source = ? AND query_hash = ?',
            [$source, $hash]
        );
        if ($row === null) {
            return null;
        }
        return [
            'response' => (array) json_decode((string) $row['response'], true),
            'fetched_at' => (string) $row['fetched_at'],
            'expires_at' => (string) $row['expires_at'],
            'fresh' => (bool) $row['fresh'],
        ];
    }

    /**
     * @param array<mixed> $query
     * @param array<mixed> $response
     */
    public function put(string $scope, string $source, string $hash, array $query, array $response, int $ttl, ?int $minPriceCents = null): void
    {
        Db::query(
            'INSERT INTO `' . self::table($scope) . '` (source, query_hash, query, response, min_price_cents, fetched_at, expires_at)
             VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL ? SECOND)
             ON DUPLICATE KEY UPDATE query = VALUES(query), response = VALUES(response),
                min_price_cents = VALUES(min_price_cents), fetched_at = VALUES(fetched_at), expires_at = VALUES(expires_at)',
            [
                $source, $hash,
                json_encode(self::canonical($query), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $minPriceCents, $ttl,
            ]
        );
    }

    /** Esborra les entrades més antigues que $days dies. Retorna quantes. */
    public function purgeOlderThan(int $days): int
    {
        $total = 0;
        foreach (self::TABLES as $table) {
            $total += Db::query("DELETE FROM `{$table}` WHERE fetched_at < UTC_TIMESTAMP() - INTERVAL ? DAY", [$days])->rowCount();
        }
        return $total;
    }

    private static function table(string $scope): string
    {
        return self::TABLES[$scope] ?? throw new \InvalidArgumentException("Àmbit de memòria cau desconegut: {$scope}");
    }
}
