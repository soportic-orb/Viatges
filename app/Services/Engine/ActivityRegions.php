<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Core\Db;
use App\Services\Providers\CallContext;
use App\Services\Queue\Queue;

/**
 * Zones de Catalunya per a la pàgina d'activitats. Cada zona es carrega al catàleg global amb una
 * sola consulta d'àrea (feina en segon pla) i es renova passats uns dies; l'estat es desa a `settings`.
 */
final class ActivityRegions
{
    public const STATE_KEY = 'activities.regions';
    public const JOB = 'activities.region';
    /** Després d'un intent fallit (quota o servidor), no es torna a provar fins passada una hora. */
    private const RETRY_SECONDS = 3600;

    /** @return array<string, array{0: float, 1: float, 2: float, 3: float}> */
    public static function all(): array
    {
        return array_map(static fn (array $b): array => array_map('floatval', array_values($b)),
            (array) Config::get('engine.activity_regions', []));
    }

    /**
     * Caixa que conté totes les zones (Tot Catalunya).
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function union(): array
    {
        $boxes = array_values(self::all());
        if ($boxes === []) {
            return [40.52, 0.16, 42.86, 3.33];
        }
        return [
            min(array_column($boxes, 0)), min(array_column($boxes, 1)),
            max(array_column($boxes, 2)), max(array_column($boxes, 3)),
        ];
    }

    /** @return array<string, array{loaded_at?: string, tried_at?: string, count?: int}> */
    public function state(): array
    {
        try {
            $row = Db::first('SELECT value FROM settings WHERE `key` = ?', [self::STATE_KEY]);
        } catch (\Throwable) {
            return [];
        }
        $state = $row !== null ? json_decode((string) $row['value'], true) : null;
        return is_array($state) ? $state : [];
    }

    public function isFresh(string $region, ?array $state = null): bool
    {
        $loaded = ($state ?? $this->state())[$region]['loaded_at'] ?? null;
        $days = (int) Config::get('engine.activity_region_refresh_days', 30);
        return is_string($loaded) && strtotime($loaded . ' UTC') > time() - $days * 86400;
    }

    /**
     * Encua la càrrega de les zones que no estan al dia (sense repetir feines ni reintentar massa sovint).
     *
     * @param list<string> $regions
     * @return list<string> Zones que encara s'estan carregant
     */
    public function ensure(array $regions): array
    {
        $state = $this->state();
        $loading = [];
        foreach ($regions as $region) {
            if (!isset(self::all()[$region]) || $this->isFresh($region, $state)) {
                continue;
            }
            if ($this->queued($region)) {
                $loading[] = $region;
                continue;
            }
            $tried = $state[$region]['tried_at'] ?? null;
            if (is_string($tried) && strtotime($tried . ' UTC') > time() - self::RETRY_SECONDS) {
                continue;
            }
            Queue::push(self::JOB, ['region' => $region], null, 2);
            $loading[] = $region;
        }
        return $loading;
    }

    /** Carrega una zona al catàleg global (crida de la feina en segon pla). */
    public function load(string $region, ?ActivityCatalog $catalog = null): ?int
    {
        $bbox = self::all()[$region] ?? null;
        if ($bbox === null) {
            return null;
        }
        $count = ($catalog ?? new ActivityCatalog())->ingestArea($bbox, CallContext::system());
        $state = $this->state();
        $now = gmdate('Y-m-d H:i:s');
        $state[$region] = ['tried_at' => $now] + ($count !== null ? ['loaded_at' => $now, 'count' => $count] : array_intersect_key(
            $state[$region] ?? [], ['loaded_at' => true, 'count' => true]
        ));
        Db::query(
            'INSERT INTO settings (`key`, value, is_encrypted) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [self::STATE_KEY, json_encode($state)]
        );
        return $count;
    }

    private function queued(string $region): bool
    {
        return Db::first(
            "SELECT id FROM jobs WHERE type = ? AND status IN ('pending', 'running')
               AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.region')) = ? LIMIT 1",
            [self::JOB, $region]
        ) !== null;
    }
}
