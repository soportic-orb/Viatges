<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Activities\ActivityGuide;

/**
 * Redacta la fitxa per a famílies d'una activitat (Claude Haiku), la primera vegada que algú l'obre.
 * El cost s'imputa a la família que l'ha oberta; la fitxa queda per a totes.
 */
final class ActivityGuideJob implements Job
{
    public const TYPE = 'activities.guide';

    public function handle(int $jobId, array $payload): ?array
    {
        $id = (int) ($payload['activity_id'] ?? 0);
        $familyId = isset($payload['family_id']) ? (int) $payload['family_id'] : null;
        return ['activity_id' => $id, 'ok' => $id > 0 && (new ActivityGuide())->generate($id, $familyId)];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
