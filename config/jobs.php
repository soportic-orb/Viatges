<?php

declare(strict_types=1);

/**
 * Tipus de feina => classe que la processa.
 */
return [
    'ota.update' => App\Jobs\OtaUpdateJob::class,
    'fuel.refresh' => App\Jobs\RefreshFuelPricesJob::class,
    'cache.cleanup' => App\Jobs\CleanupCacheJob::class,
];
