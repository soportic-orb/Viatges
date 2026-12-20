<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Follow\WeeklyGetaways;

/**
 * Escapades del divendres: genera propostes per a les finestres d'escapada properes sense propostes.
 */
final class WeeklyGetawaysJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        return (new WeeklyGetaways())->runAll();
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
