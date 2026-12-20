<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\FamilyContext;
use App\Services\Engine\ComposeService;

/**
 * Composa el pla dia a dia d'una proposta (payload: proposal_id, family_id).
 */
final class ComposePlanJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $familyId = (int) ($payload['family_id'] ?? 0);
        $proposalId = (int) ($payload['proposal_id'] ?? 0);
        if ($familyId < 1 || $proposalId < 1) {
            throw new \InvalidArgumentException('Feina de composició sense família o proposta.');
        }
        $ok = FamilyContext::runAs($familyId, static fn (): bool => (new ComposeService())->compose($proposalId));
        return ['proposal_id' => $proposalId, 'composed' => $ok];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
