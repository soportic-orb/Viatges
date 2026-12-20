<?php

declare(strict_types=1);

namespace App\Providers\Ai;

/**
 * Resposta de Claude: dades descodificades (sense validar encara) i consum.
 */
final class AiResponse
{
    /** @param array<string, mixed>|null $data */
    public function __construct(
        public readonly ?array $data,
        public readonly string $model,
        public readonly ?string $stopReason,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly int $cacheReadTokens = 0,
        public readonly int $cacheWriteTokens = 0,
        public readonly ?string $refusalCategory = null,
    ) {
    }

    public function refused(): bool
    {
        return $this->stopReason === 'refusal';
    }
}
