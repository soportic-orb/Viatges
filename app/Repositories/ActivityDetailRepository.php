<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Dades enriquides del catàleg global d'activitats (comú a totes les famílies, sense dades de cap família):
 * població, textos de Wikidata i la Viquipèdia, foto amb atribució i guia per a famílies.
 */
final class ActivityDetailRepository
{
    private const COLUMNS = [
        'municipality', 'municipality_source', 'description_ca', 'description_es', 'summary_ca', 'summary_es',
        'summary_url_ca', 'summary_url_es', 'photo_url', 'photo_page_url', 'photo_title', 'photo_author', 'photo_license',
        'photo_license_url', 'photo_source', 'guide', 'guide_model', 'guide_at', 'wiki_checked_at', 'locality_checked_at',
        'photo_checked_at', 'guide_checked_at',
    ];

    /** @return array<string, mixed>|null */
    public function find(int $activityId): ?array
    {
        return Db::first('SELECT * FROM activity_details WHERE activity_id = ?', [$activityId]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function many(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $rows = Db::all('SELECT * FROM activity_details WHERE activity_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['activity_id']] = $r;
        }
        return $out;
    }

    /**
     * Desa (crea o actualitza) només els camps indicats.
     *
     * @param array<string, mixed> $fields
     */
    public function save(int $activityId, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(self::COLUMNS));
        if ($fields === []) {
            return;
        }
        $cols = array_keys($fields);
        Db::query(
            'INSERT INTO activity_details (activity_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')
             ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn (string $c): string => "{$c} = VALUES({$c})", $cols)),
            array_merge([$activityId], array_values($fields))
        );
    }

    /**
     * Activitats amb Wikidata que encara no s'han consultat (de la llista donada o, si és null, de tot el catàleg).
     *
     * @param list<int>|null $ids
     * @return list<array<string, mixed>>
     */
    public function pendingWiki(?array $ids, int $limit = 50): array
    {
        [$where, $params] = self::idFilter($ids);
        return Db::all(
            'SELECT a.id, a.wikidata, a.locality FROM activities a LEFT JOIN activity_details d ON d.activity_id = a.id
             WHERE a.wikidata IS NOT NULL AND d.wiki_checked_at IS NULL' . $where . ' ORDER BY a.id LIMIT ' . max(1, min(500, $limit)),
            $params
        );
    }

    /**
     * Activitats sense població (ni d'OSM ni de Wikidata) que encara no s'han geocodificat.
     * Les que tenen Wikidata pendent s'esperen: potser el municipi ja hi és.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function pendingLocality(array $ids, int $limit): array
    {
        [$where, $params] = self::idFilter($ids);
        return Db::all(
            'SELECT a.id, a.lat, a.lon FROM activities a LEFT JOIN activity_details d ON d.activity_id = a.id
             WHERE a.locality IS NULL AND d.municipality IS NULL AND d.locality_checked_at IS NULL
               AND (a.wikidata IS NULL OR d.wiki_checked_at IS NOT NULL)' . $where . ' ORDER BY a.id LIMIT ' . max(1, min(200, $limit)),
            $params
        );
    }

    /**
     * Activitats sense foto en què encara no s'ha buscat cap foto alternativa.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public function pendingPhoto(array $ids, int $limit): array
    {
        [$where, $params] = self::idFilter($ids);
        return Db::all(
            'SELECT a.id, a.name, COALESCE(a.locality, d.municipality) AS place_name FROM activities a
             LEFT JOIN activity_details d ON d.activity_id = a.id
             WHERE d.photo_url IS NULL AND d.photo_checked_at IS NULL
               AND (a.wikidata IS NULL OR d.wiki_checked_at IS NOT NULL)' . $where . ' ORDER BY a.id LIMIT ' . max(1, min(200, $limit)),
            $params
        );
    }

    /**
     * @param list<int>|null $ids
     * @return array{0: string, 1: list<int>}
     */
    private static function idFilter(?array $ids): array
    {
        if ($ids === null) {
            return ['', []];
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [' AND 1 = 0', []];
        }
        return [' AND a.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids];
    }
}
