<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Db;
use App\Repositories\ActivityDetailRepository;
use App\Services\Activities\ActivityEnricher;
use App\Services\Providers\CallContext;
use App\Services\Queue\Queue;

/**
 * Enriqueix activitats del catàleg global (0.11.0): les de la pàgina que una família mira (Wikidata,
 * Viquipèdia, població i foto) o, després de carregar una zona, totes les que enllacen amb Wikidata.
 * No porta cap dada de família: només ids del catàleg comú.
 */
final class ActivityEnrichJob implements Job
{
    public const TYPE = 'activities.enrich';
    /** Una pàgina amb feina pendent es reprèn fins a aquestes vegades (Nominatim va a poc a poc). */
    private const MAX_ROUNDS = 6;

    /**
     * Encua l'enriquiment de les activitats d'una pàgina si n'hi ha cap de pendent i no està ja encuat.
     *
     * @param list<int> $ids
     */
    public static function schedule(array $ids): ?int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        sort($ids);
        if ($ids === []) {
            return null;
        }
        $details = new ActivityDetailRepository();
        if ($details->pendingWiki($ids, 1) === [] && $details->pendingLocality($ids, 1) === [] && $details->pendingPhoto($ids, 1) === []) {
            return null;
        }
        $key = sha1(implode(',', $ids));
        if (self::pending('key', $key)) {
            return null;
        }
        return Queue::push(self::TYPE, ['ids' => $ids, 'key' => $key, 'round' => 1], null, 2, 0, 5);
    }

    /** Després de carregar una zona: Wikidata i Viquipèdia de tot el catàleg pendent (barat: de 50 en 50). */
    public static function scheduleCatalog(): ?int
    {
        if (self::pending('catalog', 'true') || (new ActivityDetailRepository())->pendingWiki(null, 1) === []) {
            return null;
        }
        return Queue::push(self::TYPE, ['catalog' => true], null, 2);
    }

    public function handle(int $jobId, array $payload): ?array
    {
        $enricher = new ActivityEnricher();
        $ctx = CallContext::system();
        if (!empty($payload['catalog'])) {
            $done = $enricher->wiki(null, $ctx, 500);
            return ['wiki' => $done];
        }
        $ids = array_values(array_map('intval', (array) ($payload['ids'] ?? [])));
        $result = [
            'wiki' => $enricher->wiki($ids, $ctx, 60),
            'localities' => $enricher->localities($ids, $ctx, 30),
            'photos' => $enricher->photos($ids, $ctx, 12),
        ];
        $round = (int) ($payload['round'] ?? 1);
        $details = new ActivityDetailRepository();
        $left = $details->pendingLocality($ids, 1) !== [] || $details->pendingPhoto($ids, 1) !== [];
        $progress = array_sum($result) > 0;
        if ($left && $progress && $round < self::MAX_ROUNDS) {
            $result['next_job'] = Queue::push(self::TYPE, ['ids' => $ids, 'key' => $payload['key'] ?? null, 'round' => $round + 1], null, 2, 60, 5);
        }
        return $result;
    }

    public function stopsWorker(): bool
    {
        return false;
    }

    private static function pending(string $field, string $value): bool
    {
        return Db::first(
            "SELECT 1 FROM jobs WHERE type = ? AND status IN ('pending', 'running')
               AND JSON_UNQUOTE(JSON_EXTRACT(payload, ?)) = ? LIMIT 1",
            [self::TYPE, '$.' . $field, $value]
        ) !== null;
    }
}
