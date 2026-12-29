<?php

declare(strict_types=1);

namespace App\Providers\Hotels;

use App\Providers\Mock;

/**
 * Allotjaments ficticis i deterministes.
 */
final class MockHotelProvider implements HotelProvider
{
    public static int $calls = 0;

    public function source(): string
    {
        return 'mock_hotels';
    }

    public function quotaProvider(): string
    {
        return 'serpapi';
    }

    public function search(HotelQuery $query): array
    {
        self::$calls++;
        $seed = Mock::seed($query->toArray());
        $names = ['Hotel Mirador', 'Apartaments Riera', 'Hostal del Port', 'Hotel Família Sol', 'Casa Rural El Pou', 'Aparthotel Centre'];
        $guests = $query->adults + count($query->childAges);
        $nights = $query->nights();
        $hotels = [];
        for ($i = 0; $i < 5; $i++) {
            $perNight = (55 + ($seed + $i * 37) % 110 + max(0, $guests - 2) * 15) * 100;
            $name = $names[($seed + $i) % count($names)];
            $hotels[] = [
                'name' => $name . ' ' . ucfirst($query->destination),
                'kind' => str_starts_with($name, 'Apart') ? 'vacation_rental' : 'hotel',
                'lat' => $query->lat !== null ? round($query->lat + ($i - 2) * 0.004, 6) : null,
                'lon' => $query->lon !== null ? round($query->lon + ($i - 2) * 0.004, 6) : null,
                'rating' => round(3.8 + (($seed + $i) % 12) / 10, 1),
                'reviews' => 120 + ($seed + $i * 91) % 2400,
                'stars' => 2 + ($seed + $i) % 3,
                'price_per_night_cents' => $perNight,
                'total_cents' => $perNight * $nights,
                'currency' => $query->currency,
                'free_cancellation' => ($seed + $i) % 2 === 0,
                'thumbnail' => null,
                'link' => $query->searchUrl(),
                'property_token' => 'mock-' . substr(hash('sha256', $name . $seed), 0, 12),
                'hotel_id' => 'mock-' . substr(hash('sha256', $name . $seed), 0, 12),
                'offer_source' => 'Simulat',
            ];
        }
        usort($hotels, fn (array $a, array $b): int => $a['total_cents'] <=> $b['total_cents']);
        return ['hotels' => $hotels, 'search_url' => $query->searchUrl()];
    }
}
