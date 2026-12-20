<?php

declare(strict_types=1);

namespace App\Services\Providers;

/**
 * Resultat d'una consulta a un proveïdor. Si `isEstimate` és cert, les dades són
 * les últimes conegudes (o buides) i la interfície ha de mostrar-les com a «preu estimat»
 * amb la data de `fetchedAt`.
 */
final class ProviderResult
{
    /** @param array<mixed>|null $data */
    public function __construct(
        public readonly ?array $data,
        public readonly bool $fromCache,
        public readonly bool $isEstimate,
        public readonly ?\DateTimeImmutable $fetchedAt,
        public readonly ?string $reason = null,
    ) {
    }

    public function hasData(): bool
    {
        return $this->data !== null;
    }
}
