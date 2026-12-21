<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Catàleg global d'activitats (compartit, sense dades de família).
 */
final class ActivityRepository
{
    /**
     * Desa o actualitza una activitat i en retorna l'id.
     *
     * @param array<string, mixed> $a
     */
    public function upsert(array $a): int
    {
        Db::query(
            'INSERT INTO activities (source, source_ref, name, kind, subtype, min_age, max_age, effort, duration_min, price_cents,
                is_free, needs_booking, lat, lon, url, opening_hours, attribution, fetched_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), name = VALUES(name), lat = VALUES(lat), lon = VALUES(lon),
                 url = VALUES(url), opening_hours = VALUES(opening_hours), is_free = VALUES(is_free), fetched_at = VALUES(fetched_at)',
            [
                $a['source'], $a['source_ref'], mb_substr((string) $a['name'], 0, 190), $a['kind'], $a['subtype'],
                $a['min_age'], $a['max_age'], $a['effort'], $a['duration_min'] ?? null, $a['price_cents'] ?? null,
                (int) !empty($a['is_free']), (int) !empty($a['needs_booking']), $a['lat'], $a['lon'],
                isset($a['url']) ? mb_substr((string) $a['url'], 0, 500) : null,
                isset($a['opening_hours']) ? mb_substr((string) $a['opening_hours'], 0, 255) : null,
                $a['attribution'] ?? null,
            ]
        );
        return (int) Db::connection()->lastInsertId();
    }

    /**
     * Activitats a menys de $radiusM metres (caixa de coordenades indexada + Haversine).
     *
     * @return list<array<string, mixed>> amb `distance_m`
     */
    public function near(float $lat, float $lon, int $radiusM, int $limit = 100): array
    {
        $dLat = $radiusM / 111_320;
        $dLon = $radiusM / (111_320 * max(0.01, cos(deg2rad($lat))));
        return Db::all(
            'SELECT * FROM (
                SELECT a.*, 6371000 * 2 * ASIN(SQRT(POW(SIN(RADIANS(a.lat - ?) / 2), 2)
                    + COS(RADIANS(?)) * COS(RADIANS(a.lat)) * POW(SIN(RADIANS(a.lon - ?) / 2), 2))) AS distance_m
                FROM activities a
                WHERE a.lat BETWEEN ? AND ? AND a.lon BETWEEN ? AND ?
             ) t WHERE distance_m <= ? ORDER BY distance_m LIMIT ' . max(1, min(500, $limit)),
            [$lat, $lat, $lon, $lat - $dLat, $lat + $dLat, $lon - $dLon, $lon + $dLon, $radiusM]
        );
    }

    /**
     * Activitats dins d'una caixa de coordenades, ordenades per distància a un punt de referència (casa).
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $bbox [sud, oest, nord, est]
     * @return list<array<string, mixed>> amb `distance_m` des del punt de referència
     */
    public function inBox(array $bbox, float $lat, float $lon, int $limit = 1000): array
    {
        return Db::all(
            'SELECT a.*, 6371000 * 2 * ASIN(SQRT(POW(SIN(RADIANS(a.lat - ?) / 2), 2)
                    + COS(RADIANS(?)) * COS(RADIANS(a.lat)) * POW(SIN(RADIANS(a.lon - ?) / 2), 2))) AS distance_m
             FROM activities a
             WHERE a.lat BETWEEN ? AND ? AND a.lon BETWEEN ? AND ?
             ORDER BY distance_m LIMIT ' . max(1, min(3000, $limit)),
            [$lat, $lat, $lon, $bbox[0], $bbox[2], $bbox[1], $bbox[3]]
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first('SELECT * FROM activities WHERE id = ?', [$id]);
    }
}
