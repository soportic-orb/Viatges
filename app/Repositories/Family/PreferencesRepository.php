<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Config;
use App\Repositories\FamilyScopedRepository;

/** Preferències de la família activa (una sola fila; si no n'hi ha, valors per defecte). */
final class PreferencesRepository extends FamilyScopedRepository
{
    public const JSON_COLUMNS = ['origin_airports', 'trip_types', 'lodging_types', 'transport_modes', 'child_interests', 'getaway_scope'];

    protected string $table = 'preferences';
    protected array $columns = [
        'origin_airports', 'origin_station', 'origin_place', 'origin_label', 'origin_lat', 'origin_lon', 'origin_region',
        'budget_per_night_cents', 'getaway_max_cents', 'trip_max_travel_minutes', 'getaway_max_travel_minutes',
        'trip_types', 'lodging_types', 'transport_modes', 'child_effort_level', 'child_effort_max_minutes',
        'child_interests', 'getaway_scope', 'getaway_weekly_email', 'score_weights',
    ];

    /**
     * Preferències actuals amb les llistes descodificades.
     *
     * @return array<string, mixed>
     */
    public function current(): array
    {
        $rows = $this->findBy();
        $defaults = (array) Config::get('catalog.preference_defaults', []);
        if ($rows === []) {
            return $defaults + ['id' => null, 'is_default' => true];
        }
        $row = $rows[0];
        foreach (self::JSON_COLUMNS as $col) {
            $row[$col] = json_list($row[$col]);
        }
        $row['getaway_weekly_email'] = (int) $row['getaway_weekly_email'] === 1;
        $row['is_default'] = false;
        return $row;
    }

    /** @param array<string, mixed> $data */
    public function save(array $data): void
    {
        $rows = $this->findBy();
        if ($rows === []) {
            $this->insert($data);
        } else {
            $this->update((int) $rows[0]['id'], $data);
        }
    }
}
