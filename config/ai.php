<?php

declare(strict_types=1);

/**
 * Tasques de Claude. Cada tasca té la plantilla a resources/prompts/<nom>.md i l'esquema de
 * sortida a resources/schemas/<nom>.json. model: fast (Haiku) | main (Sonnet) | deep (Opus).
 */
return [
    'tasks' => [
        'photo_pick' => ['model' => 'fast', 'effort' => 'low', 'max_tokens' => 400],
        // Fitxa per a famílies d'una activitat (0.11.0): una sola vegada per activitat, compartida.
        'activity_guide' => ['model' => 'fast', 'effort' => 'low', 'max_tokens' => 2000],
        // Refer totes les propostes (0.15.0): si una proposta és fora de temporada. Una crida curta per proposta.
        'season_check' => ['model' => 'fast', 'effort' => 'low', 'max_tokens' => 600],
        'discover_destinations' => ['model' => 'fast', 'effort' => 'low', 'max_tokens' => 4000],
        // Sonnet raona abans de respondre i aquest raonament compta dins de max_tokens: amb 6.000 el pla
        // bilingüe es podia tallar (JSON incomplet). El pla detallat (0.8.0: franges, àpats i passeig) és
        // més llarg: 20.000 deixa marge per a viatges de dues setmanes. Només es paga el que es fa servir.
        'compose_plan' => ['model' => 'main', 'effort' => 'medium', 'max_tokens' => 20000],
    ],
];
