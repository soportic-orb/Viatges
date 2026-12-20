<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Pricing\FuelPriceService;

/**
 * Actualitza els preus mitjans del carburant (diari).
 */
final class RefreshFuelPricesJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        return ['saved' => (new FuelPriceService())->refreshAll()];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
