<?php

declare(strict_types=1);

namespace App\Services\Quota;

use App\Core\Db;

/**
 * Registra cada crida (real o des de la memòria cau) a api_usage.
 */
final class UsageRecorder
{
    /**
     * @param array{model?: string|null, input_tokens?: int|null, output_tokens?: int|null,
     *   cache_read_tokens?: int|null, cache_write_tokens?: int|null, cost_micro_usd?: int} $ai
     */
    public static function record(
        string $provider,
        string $endpoint,
        ?int $familyId,
        string $purpose,
        bool $cacheHit,
        string $status,
        int $durationMs = 0,
        ?string $error = null,
        array $ai = [],
    ): void {
        Db::query(
            'INSERT INTO api_usage (provider, endpoint, family_id, purpose, cache_hit, model, input_tokens, output_tokens,
                cache_read_tokens, cache_write_tokens, cost_micro_usd, duration_ms, status, error, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [
                $provider, mb_substr($endpoint, 0, 80), $familyId, $purpose, $cacheHit ? 1 : 0,
                $ai['model'] ?? null, $ai['input_tokens'] ?? null, $ai['output_tokens'] ?? null,
                $ai['cache_read_tokens'] ?? null, $ai['cache_write_tokens'] ?? null, $ai['cost_micro_usd'] ?? 0,
                $durationMs, $status, $error !== null ? mb_substr($error, 0, 255) : null,
            ]
        );
    }
}
