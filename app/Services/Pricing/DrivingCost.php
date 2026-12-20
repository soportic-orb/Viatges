<?php

declare(strict_types=1);

namespace App\Services\Pricing;

/**
 * Cost d'un trajecte en cotxe o autocaravana = km × consum × preu del carburant + peatges estimats.
 * El preu del carburant és «consultat» si la dada és recent; els peatges són sempre estimats.
 */
final class DrivingCost
{
    public function __construct(
        private readonly FuelPriceService $fuel = new FuelPriceService(),
        private readonly TollEstimator $tolls = new TollEstimator(),
    ) {
    }

    /**
     * @param array<string, mixed> $profile Fila de transport_profiles (kind, consumption_l_100km, fuel_type, avoid_tolls)
     * @return array{fuel_cents: int, toll_cents: int, total_cents: int, litres: float, fuel_is_estimate: bool, fuel_date: ?string}
     */
    public function estimate(int $distanceM, array $profile, string $country = 'ES'): array
    {
        $litres = $distanceM / 1000 * (float) $profile['consumption_l_100km'] / 100;
        $price = $this->fuel->price($country, (string) $profile['fuel_type']);
        $fuelCents = $price !== null ? (int) round($litres * $price['price_milli'] / 10) : 0;
        $tollCents = !empty($profile['avoid_tolls']) ? 0 : $this->tolls->cents($country, (string) $profile['kind'], $distanceM);
        return [
            'fuel_cents' => $fuelCents,
            'toll_cents' => $tollCents,
            'total_cents' => $fuelCents + $tollCents,
            'litres' => round($litres, 1),
            'fuel_is_estimate' => $price === null || $price['is_estimate'],
            'fuel_date' => $price['date'] ?? null,
        ];
    }
}
