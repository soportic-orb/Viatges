<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\FamilyContext;
use App\Services\Engine\MealPicker;

/**
 * Busca on dinar i on sopar per als dies d'un pla que no en tenen (payload: proposal_id, family_id).
 */
final class MealsJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $familyId = (int) ($payload['family_id'] ?? 0);
        $proposalId = (int) ($payload['proposal_id'] ?? 0);
        if ($familyId < 1 || $proposalId < 1) {
            throw new \InvalidArgumentException('Feina d\'àpats sense família o proposta.');
        }
        $filled = FamilyContext::runAs($familyId, static fn (): int => (new MealPicker())->fillProposal($proposalId));
        return ['proposal_id' => $proposalId, 'days' => $filled];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
