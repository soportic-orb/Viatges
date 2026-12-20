<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\FamilyContext;
use App\Services\Engine\Engine;

/**
 * Executa una fase del motor (payload: run_id, family_id, phase) amb la família de l'execució
 * com a família activa. La fase següent l'encua el mateix motor.
 */
final class EngineJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $familyId = (int) ($payload['family_id'] ?? 0);
        $runId = (int) ($payload['run_id'] ?? 0);
        if ($familyId < 1 || $runId < 1) {
            throw new \InvalidArgumentException('Feina del motor sense família o execució.');
        }
        $next = FamilyContext::runAs($familyId, static fn (): ?string => (new Engine())->runPhase($runId, (string) ($payload['phase'] ?? '')));
        return ['run_id' => $runId, 'next' => $next];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
