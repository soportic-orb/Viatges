<?php

declare(strict_types=1);

namespace App\Providers\Ai;

/**
 * Petició a Claude amb sortida estructurada. `input` és el JSON de dades de la tasca
 * (mai noms ni dades personals: només edats, nombre de viatgers i preferències).
 */
final class AiRequest
{
    /**
     * @param array<string, mixed> $schema Esquema JSON de la sortida
     * @param array<string, mixed> $input
     */
    public function __construct(
        public readonly string $task,
        public readonly string $model,
        public readonly string $system,
        public readonly array $input,
        public readonly array $schema,
        public readonly int $maxTokens,
        public readonly string $effort = 'low',
    ) {
    }
}
