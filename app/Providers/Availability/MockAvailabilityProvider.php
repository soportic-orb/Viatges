<?php

declare(strict_types=1);

namespace App\Providers\Availability;

use App\Providers\Mock;

/**
 * Disponibilitat simulada i determinista.
 */
final class MockAvailabilityProvider implements AvailabilityProvider
{
    public static int $calls = 0;

    public function source(): string
    {
        return 'mock_rates';
    }

    public function quotaProvider(): string
    {
        return 'liteapi';
    }

    public function rates(AvailabilityQuery $query): array
    {
        self::$calls++;
        $seed = Mock::seed($query->toArray());
        $nights = max(1, (int) (new \DateTimeImmutable($query->checkIn))->diff(new \DateTimeImmutable($query->checkOut))->days);
        $hotels = [];
        for ($i = 0; $i < 3; $i++) {
            $total = (70 + ($seed + $i * 29) % 90) * $nights * 100;
            $hotels[] = [
                'hotel_id' => 'lp' . dechex($seed + $i),
                'name' => ['Hotel Plaça', 'Hotel Les Oliveres', 'Apartaments Mar Blava'][$i],
                'lat' => round($query->lat + ($i - 1) * 0.003, 6),
                'lon' => round($query->lon + ($i - 1) * 0.003, 6),
                'stars' => 3 + $i % 2,
                'photo' => null,
                'cheapest_cents' => $total,
                'currency' => $query->currency,
                'rates' => [
                    ['room' => 'Habitació familiar', 'board' => 'Només allotjament', 'total_cents' => $total, 'refundable' => $i !== 1],
                    ['room' => 'Habitació familiar', 'board' => 'Esmorzar inclòs', 'total_cents' => $total + 1800 * $nights, 'refundable' => true],
                ],
            ];
        }
        usort($hotels, fn (array $a, array $b): int => $a['cheapest_cents'] <=> $b['cheapest_cents']);
        return ['hotels' => $hotels];
    }
}
