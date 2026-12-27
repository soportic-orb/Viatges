<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;

/**
 * Estimacions de distància, durada i cost quan no hi ha dades consultades (o abans de gastar quota).
 * Tot el que surt d'aquí es marca com a «estimat».
 */
final class TravelEstimator
{
    public static function haversineM(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return 6_371_000 * 2 * asin(min(1, sqrt($a)));
    }

    private static function e(string $key): float
    {
        return (float) Config::get("engine.estimates.{$key}");
    }

    /** Distància per carretera aproximada (m). */
    public static function roadM(float $straightM): int
    {
        return (int) round($straightM * self::e('road_factor'));
    }

    /** Minuts porta a porta estimats per a un mode a partir de la distància en línia recta. */
    /** Només el temps de vol (sense anar a l'aeroport ni controls): ~30 min d'enlairament i aterratge. */
    public static function flightMinutes(float $straightM): int
    {
        return (int) round($straightM / 1000 / self::e('plane_kmh') * 60 + 30);
    }

    public static function minutes(string $mode, float $straightM): int
    {
        $km = $straightM / 1000;
        return (int) round(match ($mode) {
            'car', 'campervan' => $km * self::e('road_factor') / self::e('car_kmh') * 60 * ($mode === 'campervan' ? 1.15 : 1),
            'train' => $km * self::e('road_factor') / self::e('train_kmh') * 60 + 30,
            'bus' => $km * self::e('road_factor') / self::e('bus_kmh') * 60 + 20,
            'plane' => $km / self::e('plane_kmh') * 60 + self::e('plane_overhead_min'),
            default => PHP_INT_MAX,
        });
    }

    /** Passatgers equivalents que paguen bitllet (infants petits gratis, mitjans amb descompte). */
    public static function payingUnits(int $adults, array $childAges): float
    {
        $units = (float) $adults;
        foreach ($childAges as $age) {
            if ($age >= self::e('child_full_age')) {
                $units += 1;
            } elseif ($age >= self::e('child_reduced_age')) {
                $units += self::e('child_factor');
            }
        }
        return $units;
    }

    /** Cost estimat d'anada i tornada en tren, autobús o avió (cèntims). */
    public static function ticketCents(string $mode, float $straightM, int $adults, array $childAges): int
    {
        $km = $straightM / 1000;
        $perKm = match ($mode) {
            'train' => self::e('train_cents_per_km') * self::e('road_factor'),
            'bus' => self::e('bus_cents_per_km') * self::e('road_factor'),
            'plane' => self::e('plane_cents_per_km'),
            default => 0.0,
        };
        // Avió: el preu ja és d'anada i tornada per passatger; tren i autobús: ×2.
        $roundTrip = $mode === 'plane' ? 1 : 2;
        $units = $mode === 'plane' ? $adults + count(array_filter($childAges, static fn (int $a): bool => $a >= 2)) : self::payingUnits($adults, $childAges);
        return (int) round($km * $perKm * $roundTrip * $units);
    }

    public static function lodgingCents(int $nights, ?int $budgetPerNight): int
    {
        return $nights * ($budgetPerNight ?? (int) self::e('lodging_night_cents'));
    }
}
