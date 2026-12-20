<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Backup\BackupService;

/** Còpia de seguretat de la BD (cada nit pel Scheduler, o a petició del superadmin). */
final class BackupJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $kind = (string) ($payload['kind'] ?? 'daily');
        $userId = isset($payload['user_id']) ? (int) $payload['user_id'] : null;
        return (new BackupService())->create($kind, $userId);
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
