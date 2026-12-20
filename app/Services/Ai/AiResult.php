<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Resultat d'una tasca de Claude ja validat. Si `ok` és fals, el flux continua sense el
 * text generat (la proposta es mostra amb un avís) i `reason` diu per què.
 */
final class AiResult
{
    /** @param array<string, mixed>|null $data */
    public function __construct(
        public readonly bool $ok,
        public readonly ?array $data,
        public readonly ?string $reason = null,
        public readonly ?string $model = null,
    ) {
    }
}
