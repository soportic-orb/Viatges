<?php

declare(strict_types=1);

namespace App\Services\Engine;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Època de l'any d'un viatge: estació meteorològica i hores de llum a la destinació.
 * Les hores de sortida i posta del sol es calculen al servidor (date_sun_info), no les inventa Claude.
 */
final class Season
{
    /** Estació meteorològica (desembre–febrer hivern…), invertida a l'hemisferi sud. */
    public static function name(DateTimeImmutable $date, ?float $lat = null): string
    {
        $month = (int) $date->format('n');
        $seasons = ['winter', 'winter', 'spring', 'spring', 'spring', 'summer', 'summer', 'summer', 'autumn', 'autumn', 'autumn', 'winter'];
        $season = $seasons[$month - 1];
        if ($lat !== null && $lat < 0) {
            $season = ['winter' => 'summer', 'summer' => 'winter', 'spring' => 'autumn', 'autumn' => 'spring'][$season];
        }
        return $season;
    }

    /**
     * Sortida i posta del sol (hora de Madrid) i hores de llum el primer dia del viatge.
     *
     * @return array{sunrise: string, sunset: string, hours: float}|null
     */
    public static function daylight(DateTimeImmutable $date, ?float $lat, ?float $lon): ?array
    {
        if ($lat === null || $lon === null) {
            return null;
        }
        $tz = new DateTimeZone('Europe/Madrid');
        $noon = new DateTimeImmutable($date->format('Y-m-d') . ' 12:00:00', $tz);
        $sun = date_sun_info($noon->getTimestamp(), $lat, $lon);
        if (!is_int($sun['sunrise'] ?? null) || !is_int($sun['sunset'] ?? null)) {
            return null; // sol de mitjanit o nit polar
        }
        $fmt = static fn (int $ts): string => (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('H:i');
        return ['sunrise' => $fmt($sun['sunrise']), 'sunset' => $fmt($sun['sunset']),
            'hours' => round(($sun['sunset'] - $sun['sunrise']) / 3600, 1)];
    }
}
