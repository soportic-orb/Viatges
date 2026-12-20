<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Follow\PriceWatchService;

/**
 * Vigilància diària de preus de les propostes guardades.
 */
final class PriceWatchJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        return (new PriceWatchService())->runAll();
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
