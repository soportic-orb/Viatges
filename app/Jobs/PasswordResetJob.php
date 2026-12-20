<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Auth\PasswordResetService;

/**
 * Envia el correu de recuperació de contrasenya. Payload: user_id (el token es genera aquí).
 */
final class PasswordResetJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        (new PasswordResetService())->send((int) ($payload['user_id'] ?? 0));
        return ['sent' => true];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
