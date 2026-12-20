<?php

declare(strict_types=1);

namespace App\Providers\Fuel;

/**
 * Preus de carburant simulats (valors propers als reals de desembre de 2026).
 */
final class MockFuelProvider implements FuelProvider
{
    public static int $calls = 0;

    public function source(): string
    {
        return 'mock_fuel';
    }

    public function quotaProvider(): string
    {
        return 'fuel';
    }

    public function countries(): array
    {
        return ['ES', 'FR'];
    }

    public function prices(string $country): array
    {
        self::$calls++;
        return strtoupper($country) === 'FR'
            ? ['gasoline_95' => 1962, 'gasoline_98' => 1996, 'diesel' => 1939, 'lpg' => 1084]
            : ['gasoline_95' => 1549, 'gasoline_98' => 1689, 'diesel' => 1479, 'lpg' => 949];
    }
}
