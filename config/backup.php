<?php

declare(strict_types=1);

use App\Core\Config;

return [
    // Dies que es conserven les còpies diàries i manuals (sempre en queda almenys una).
    'keep_days' => (int) Config::env('BACKUP_KEEP_DAYS', 14),
    // Si l'última còpia té més hores que això, el health check ho avisa.
    'max_age_hours' => (int) Config::env('BACKUP_MAX_AGE_HOURS', 36),
];
