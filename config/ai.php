<?php

declare(strict_types=1);

/**
 * Tasques de Claude. Cada tasca té la plantilla a resources/prompts/<nom>.md i l'esquema de
 * sortida a resources/schemas/<nom>.json. model: fast (Haiku) | main (Sonnet) | deep (Opus).
 */
return [
    'tasks' => [
        'photo_pick' => ['model' => 'fast', 'effort' => 'low', 'max_tokens' => 400],
        'discover_destinations' => ['model' => 'fast', 'effort' => 'low', 'max_tokens' => 4000],
        'compose_plan' => ['model' => 'main', 'effort' => 'medium', 'max_tokens' => 6000],
    ],
];
