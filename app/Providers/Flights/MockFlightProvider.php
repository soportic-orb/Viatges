<?php

declare(strict_types=1);

namespace App\Providers\Flights;

use App\Providers\Mock;

/**
 * Vols ficticis però realistes i deterministes (mateixa consulta → mateix resultat).
 */
final class MockFlightProvider implements FlightProvider
{
    public static int $calls = 0;

    public function source(): string
    {
        return 'mock_flights';
    }

    public function quotaProvider(): string
    {
        return 'serpapi';
    }

    public function search(FlightQuery $query): array
    {
        self::$calls++;
        $seed = Mock::seed($query->toArray());
        $passengers = $query->adults + count(array_filter($query->childAges, fn (int $a): bool => $a >= 2));
        $base = 60 + $seed % 140; // € per persona i trajecte
        $roundTrip = $query->returnDate !== null ? 2 : 1;
        $airlines = ['Vueling', 'Iberia', 'Ryanair', 'Air Europa', 'easyJet', 'Transavia'];
        $codes = ['Vueling' => 'VY', 'Iberia' => 'IB', 'Ryanair' => 'FR', 'Air Europa' => 'UX', 'easyJet' => 'U2', 'Transavia' => 'HV'];
        $from = $query->origins[0] ?? 'BCN';
        $to = $query->destinations[0] ?? 'LIS';
        $offers = [];
        for ($i = 0; $i < 4; $i++) {
            $airline = $airlines[($seed + $i) % count($airlines)];
            $stops = $i < 2 ? 0 : 1;
            $duration = 95 + ($seed % 90) + $stops * 110;
            $hour = 7 + (($seed + $i * 3) % 12);
            $departs = sprintf('%s %02d:%02d', $query->outboundDate, $hour, ($i * 15) % 60);
            $arrives = (new \DateTimeImmutable($departs))->modify("+{$duration} minutes")->format('Y-m-d H:i');
            $legs = $stops === 0
                ? [['from' => $from, 'to' => $to, 'departs_at' => $departs, 'arrives_at' => $arrives, 'airline' => $airline,
                    'flight_number' => strtoupper(substr($airline, 0, 2)) . ' ' . (1000 + ($seed + $i) % 8000), 'duration_min' => $duration]]
                : [
                    ['from' => $from, 'to' => 'MAD', 'departs_at' => $departs,
                        'arrives_at' => (new \DateTimeImmutable($departs))->modify('+80 minutes')->format('Y-m-d H:i'), 'airline' => $airline,
                        'flight_number' => strtoupper(substr($airline, 0, 2)) . ' ' . (2000 + $i), 'duration_min' => 80],
                    ['from' => 'MAD', 'to' => $to,
                        'departs_at' => (new \DateTimeImmutable($departs))->modify('+110 minutes')->format('Y-m-d H:i'),
                        'arrives_at' => $arrives, 'airline' => $airline,
                        'flight_number' => strtoupper(substr($airline, 0, 2)) . ' ' . (3000 + $i), 'duration_min' => $duration - 110],
                ];
            $perPerson = $base + $i * 18 - $stops * 12;
            $offers[] = [
                // 0.18.0: identificador d'oferta, com a Nuitee, perquè el vol es pugui reservar en mode simulat.
                'offer_id' => 'mock-' . substr(hash('sha256', json_encode($query->toArray()) . $i), 0, 16),
                'expires_at' => null,
                'return_legs' => [],
                'refundable' => $i % 2 === 0,
                'checked_bag' => $i === 0,
                'baggage' => array_values(array_filter([
                    ['type' => 'cabin', 'pieces' => 1, 'weight_kg' => 10.0, 'passenger_type' => null],
                    $i === 0 ? ['type' => 'checked', 'pieces' => 1, 'weight_kg' => 23.0, 'passenger_type' => null] : null,
                ])),
                'price_cents' => $perPerson * $passengers * $roundTrip * 100,
                'currency' => $query->currency,
                'airline' => $airline,
                // Sense logotip al simulador (no es carreguen imatges externes): la targeta mostra el codi.
                'carriers' => [['code' => $codes[$airline], 'name' => $airline, 'logo' => null]],
                'stops' => $stops,
                'duration_min' => $duration,
                'category' => $i < 2 ? 'best' : 'other',
                'legs' => $legs,
            ];
        }
        usort($offers, fn (array $a, array $b): int => $a['price_cents'] <=> $b['price_cents']);
        $low = $offers[0]['price_cents'];
        return [
            'offers' => $offers,
            'price_level' => ['low', 'typical', 'high'][$seed % 3],
            'typical_range_cents' => [(int) ($low * 0.9), (int) ($low * 1.4)],
            'search_url' => $query->searchUrl(),
        ];
    }
}
