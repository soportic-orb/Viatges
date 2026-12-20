<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Core\Db;

/**
 * Estimació de peatges: cèntims per km segons país i tipus de vehicle (taula toll_rates).
 * Sempre és un preu estimat.
 */
final class TollEstimator
{
    public function cents(string $country, string $vehicle, int $distanceM): int
    {
        $vehicle = $vehicle === 'campervan' ? 'campervan' : 'car';
        $row = Db::first('SELECT cents_per_km FROM toll_rates WHERE country = ? AND vehicle_class = ?', [strtoupper($country), $vehicle]);
        if ($row === null) {
            return 0;
        }
        return (int) round((float) $row['cents_per_km'] * $distanceM / 1000);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return Db::all('SELECT * FROM toll_rates ORDER BY country, vehicle_class');
    }

    public function set(string $country, string $vehicle, float $centsPerKm): void
    {
        Db::query(
            'INSERT INTO toll_rates (country, vehicle_class, cents_per_km) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE cents_per_km = VALUES(cents_per_km)',
            [strtoupper($country), $vehicle, round($centsPerKm, 2)]
        );
    }
}
