<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;

/**
 * Puntuació 0–100 sense IA: suma ponderada de preu respecte del pressupost, encaix amb les
 * preferències, activitats adequades per edat, durada del trajecte i novetat. Es desa el
 * desglossament per poder explicar el motiu a la interfície.
 */
final class Scorer
{
    public const LABELS = [
        'price' => 'Preu respecte del pressupost',
        'fit' => 'Encaix amb les preferències',
        'activities' => 'Activitats per a la seva edat',
        'travel' => 'Durada del trajecte',
        'novelty' => 'Novetat',
    ];

    /**
     * @param array<string, int|float> $familyWeights Pesos de la família (sobreescriuen els per defecte)
     * @param array{total_cents: int, budget_cents: ?int, trip_types: list<string>, wanted_types: list<string>,
     *              activities: int, interest_matches: int, travel_minutes: int, max_minutes: int, seen: bool} $c
     * @return array{score: int, breakdown: array<string, array{value: float, weight: int, label: string}>}
     */
    public static function score(array $c, array $familyWeights = []): array
    {
        $weights = [];
        foreach ((array) Config::get('engine.score_weights', []) as $k => $w) {
            $weights[$k] = max(0, (int) ($familyWeights[$k] ?? $w));
        }

        $values = [
            'price' => self::price($c['total_cents'], $c['budget_cents']),
            'fit' => self::fit($c['trip_types'], $c['wanted_types']),
            'activities' => min(1.0, $c['activities'] / 6) * 0.8 + min(1.0, $c['interest_matches'] / 3) * 0.2,
            'travel' => $c['max_minutes'] > 0 ? max(0.0, 1 - $c['travel_minutes'] / $c['max_minutes']) * 0.8 + 0.2 : 0.5,
            'novelty' => $c['seen'] ? 0.4 : 1.0,
        ];

        $sum = array_sum($weights) ?: 1;
        $total = 0.0;
        $breakdown = [];
        foreach ($weights as $k => $w) {
            $v = round(max(0.0, min(1.0, $values[$k] ?? 0.0)), 3);
            $total += $v * $w;
            $breakdown[$k] = ['value' => $v, 'weight' => $w, 'label' => self::LABELS[$k] ?? $k];
        }
        return ['score' => (int) round($total / $sum * 100), 'breakdown' => $breakdown];
    }

    /** 1 si el total és com a molt el 70 % del pressupost; 0 si el dobla. Sense pressupost: neutre. */
    private static function price(int $total, ?int $budget): float
    {
        if ($budget === null || $budget <= 0) {
            return 0.6;
        }
        $ratio = $total / $budget;
        return $ratio <= 0.7 ? 1.0 : max(0.0, 1 - ($ratio - 0.7) / 1.3);
    }

    /** @param list<string> $types @param list<string> $wanted */
    private static function fit(array $types, array $wanted): float
    {
        if ($wanted === []) {
            return 0.7;
        }
        $hits = count(array_intersect($types, $wanted));
        return $hits === 0 ? 0.2 : min(1.0, 0.7 + 0.3 * $hits / count($wanted));
    }
}
