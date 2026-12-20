<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Config;
use App\Providers\Ai\AiResponse;

/**
 * Cost estimat d'una resposta de Claude en micro-USD, a partir de la taula de preus de
 * config/providers.php (ai.prices). Un model desconegut es compta al preu més alt de la taula.
 */
final class CostCalculator
{
    public static function microUsd(AiResponse $r): int
    {
        $prices = (array) Config::get('providers.ai.prices', []);
        $price = $prices[$r->model] ?? self::closest($prices, $r->model);
        $writeFactor = (float) Config::get('providers.ai.cache_write_factor', 1.25);
        // Preus en USD per milió de tokens → micro-USD per token = preu.
        $cost = $r->inputTokens * (float) $price['input']
            + $r->outputTokens * (float) $price['output']
            + $r->cacheReadTokens * (float) ($price['cache_read'] ?? $price['input'] * 0.1)
            + $r->cacheWriteTokens * (float) $price['input'] * $writeFactor;
        return (int) round($cost);
    }

    /**
     * Família del model (haiku/sonnet/opus) o, si no, la més cara.
     * @param array<string, array<string, float>> $prices
     * @return array<string, float>
     */
    private static function closest(array $prices, string $model): array
    {
        foreach (['haiku', 'sonnet', 'opus'] as $family) {
            if (str_contains($model, $family)) {
                foreach ($prices as $name => $price) {
                    if (str_contains($name, $family)) {
                        return $price;
                    }
                }
            }
        }
        usort($prices, fn (array $a, array $b): int => $b['output'] <=> $a['output']);
        return $prices[0] ?? ['input' => 5.0, 'output' => 25.0];
    }
}
