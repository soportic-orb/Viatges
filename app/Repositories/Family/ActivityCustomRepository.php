<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/**
 * Personalització de les activitats de la família activa: preferides, amagades (del catàleg global)
 * i activitats pròpies (activity_id NULL).
 */
final class ActivityCustomRepository extends FamilyScopedRepository
{
    protected string $table = 'activities_custom';
    protected array $columns = [
        'activity_id', 'name', 'kind', 'min_age', 'max_age', 'lat', 'lon', 'zone_label', 'url', 'note',
        'is_hidden', 'is_favorite', 'created_by',
    ];

    /** @return array<int, array{is_hidden: bool, is_favorite: bool}> Marques per activity_id del catàleg */
    public function flags(): array
    {
        $out = [];
        foreach (Db::all('SELECT activity_id, is_hidden, is_favorite FROM activities_custom WHERE family_id = ? AND activity_id IS NOT NULL', [$this->familyId()]) as $r) {
            $out[(int) $r['activity_id']] = ['is_hidden' => (bool) $r['is_hidden'], 'is_favorite' => (bool) $r['is_favorite']];
        }
        return $out;
    }

    /** Desa una marca (preferida o amagada) d'una activitat del catàleg. */
    public function setFlag(int $activityId, string $flag, bool $value, ?int $userId): void
    {
        if (!in_array($flag, ['is_hidden', 'is_favorite'], true)) {
            throw new \InvalidArgumentException('Marca no vàlida');
        }
        Db::query(
            "INSERT INTO activities_custom (family_id, activity_id, {$flag}, created_by) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE {$flag} = VALUES({$flag})",
            [$this->familyId(), $activityId, (int) $value, $userId]
        );
    }

    /** @return list<array<string, mixed>> Activitats pròpies a menys de $radiusM metres */
    public function ownNear(float $lat, float $lon, int $radiusM): array
    {
        return Db::all(
            'SELECT * FROM (
                SELECT c.*, 6371000 * 2 * ASIN(SQRT(POW(SIN(RADIANS(c.lat - ?) / 2), 2)
                    + COS(RADIANS(?)) * COS(RADIANS(c.lat)) * POW(SIN(RADIANS(c.lon - ?) / 2), 2))) AS distance_m
                FROM activities_custom c WHERE c.family_id = ? AND c.activity_id IS NULL
             ) t WHERE distance_m <= ? ORDER BY name',
            [$lat, $lat, $lon, $this->familyId(), $radiusM]
        );
    }

    /**
     * Activitats pròpies dins d'una caixa de coordenades, amb la distància a un punt de referència.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $bbox [sud, oest, nord, est]
     * @return list<array<string, mixed>>
     */
    public function ownInBox(array $bbox, float $lat, float $lon): array
    {
        return Db::all(
            'SELECT c.*, 6371000 * 2 * ASIN(SQRT(POW(SIN(RADIANS(c.lat - ?) / 2), 2)
                    + COS(RADIANS(?)) * COS(RADIANS(c.lat)) * POW(SIN(RADIANS(c.lon - ?) / 2), 2))) AS distance_m
             FROM activities_custom c
             WHERE c.family_id = ? AND c.activity_id IS NULL AND c.lat BETWEEN ? AND ? AND c.lon BETWEEN ? AND ?
             ORDER BY name',
            [$lat, $lat, $lon, $this->familyId(), $bbox[0], $bbox[2], $bbox[1], $bbox[3]]
        );
    }

    /** Una activitat pròpia (no una marca sobre el catàleg). */
    public function findOwn(int $id): ?array
    {
        $row = $this->find($id);
        return $row !== null && $row['activity_id'] === null ? $row : null;
    }
}
