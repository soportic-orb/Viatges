<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Engine\ActivityRegions;

/**
 * Carrega al catàleg global les activitats d'una zona (província o comarca) (una consulta d'àrea a Overpass).
 */
final class ActivityRegionJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $region = (string) ($payload['region'] ?? '');
        $count = (new ActivityRegions())->load($region);
        // Les activitats noves que enllacen amb Wikidata s'enriqueixen tot seguit (0.11.0).
        $enrich = $count !== null ? ActivityEnrichJob::scheduleCatalog() : null;
        return ['region' => $region, 'count' => $count, 'enrich_job' => $enrich];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
