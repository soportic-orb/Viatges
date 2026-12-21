<?php

declare(strict_types=1);

namespace App\Providers\Geocoding;

/**
 * Població simulada segons la posició.
 */
final class MockReverseGeocoder implements ReverseGeocoder
{
    public static int $calls = 0;
    private const TOWNS = ['Sant Llorenç', 'Vilafranca', 'La Garriga', 'Cardona', 'Montblanc', 'Olot', 'Tremp'];

    public function source(): string
    {
        return 'mock_nominatim';
    }

    public function quotaProvider(): string
    {
        return 'nominatim';
    }

    public function locality(float $lat, float $lon, string $lang): array
    {
        self::$calls++;
        $i = (int) abs(round($lat * 100) + round($lon * 100)) % count(self::TOWNS);
        return ['locality' => self::TOWNS[$i], 'attribution' => NominatimReverseGeocoder::ATTRIBUTION];
    }
}
