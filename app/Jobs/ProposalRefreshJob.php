<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Engine\ProposalRefresh;

/**
 * Refer les propostes de nit (0.12.0): cada pas llança unes quantes execucions del motor i, si encara
 * queda feina dins la franja nocturna, es torna a encuar al cap de 5 minuts.
 */
final class ProposalRefreshJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $result = (new ProposalRefresh())->tick();
        if ($result['continue']) {
            ProposalRefresh::scheduleNext(ProposalRefresh::STEP_SECONDS);
        }
        return $result;
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
