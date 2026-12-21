<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Engine\AutoProposals;

/**
 * Tasca diària: genera propostes per a les finestres del calendari que encara no en tenen.
 */
final class AutoProposalsJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        return (new AutoProposals())->runAll();
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
