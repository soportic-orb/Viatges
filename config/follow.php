<?php

declare(strict_types=1);

use App\Core\Config;

/**
 * Seguiment (F7): vigilància de preus i escapades del divendres.
 * Totes les claus tenen valor per defecte (requisit OTA).
 */
return [
    // Propostes vigilades que es tornen a consultar cada dia per família (les més properes primer).
    'price_watch_max_per_family' => max(1, (int) Config::env('PRICE_WATCH_MAX_PER_FAMILY', 10)),
    // Llindar per defecte (%) d'una vigilància nova.
    'price_watch_default_threshold' => min(90, max(1, (int) Config::env('PRICE_WATCH_DEFAULT_THRESHOLD', 10))),
    // Escapades del divendres: dies vista per buscar una finestra d'escapada.
    'getaway_lookahead_days' => max(1, (int) Config::env('GETAWAY_LOOKAHEAD_DAYS', 8)),
    // Propostes que s'envien per correu.
    'getaway_email_top' => max(1, (int) Config::env('GETAWAY_EMAIL_TOP', 3)),
];
