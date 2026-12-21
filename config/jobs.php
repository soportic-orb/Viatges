<?php

declare(strict_types=1);

/**
 * Tipus de feina => classe que la processa.
 */
return [
    'ota.update' => App\Jobs\OtaUpdateJob::class,
    'fuel.refresh' => App\Jobs\RefreshFuelPricesJob::class,
    'cache.cleanup' => App\Jobs\CleanupCacheJob::class,
    'engine.phase' => App\Jobs\EngineJob::class,
    'engine.compose' => App\Jobs\ComposePlanJob::class,
    'engine.meals' => App\Jobs\MealsJob::class,
    'prices.watch' => App\Jobs\PriceWatchJob::class,
    'getaways.weekly' => App\Jobs\WeeklyGetawaysJob::class,
    'proposals.auto' => App\Jobs\AutoProposalsJob::class,
    'proposals.refresh' => App\Jobs\ProposalRefreshJob::class,
    'activities.region' => App\Jobs\ActivityRegionJob::class,
    'activities.enrich' => App\Jobs\ActivityEnrichJob::class,
    'activities.guide' => App\Jobs\ActivityGuideJob::class,
    'photos.destination' => App\Jobs\DestinationPhotoJob::class,
    'mail.send' => App\Jobs\SendMailJob::class,
    'backup.db' => App\Jobs\BackupJob::class,
    'auth.password_reset' => App\Jobs\PasswordResetJob::class,
];
