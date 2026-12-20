<?php

declare(strict_types=1);

namespace App\Providers\Availability;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * LiteAPI (Nuitée), v3.0. Primer la llista d'hotels a prop (GET /data/hotels) i després
 * les tarifes (POST /hotels/rates). No es reserva res: només es consulta.
 * Documentació: https://docs.liteapi.travel/reference (consultada el 20-12-2026).
 */
final class LiteApiAvailabilityProvider implements AvailabilityProvider
{
    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'liteapi_rates';
    }

    public function quotaProvider(): string
    {
        return 'liteapi';
    }

    public function rates(AvailabilityQuery $query): array
    {
        $key = (string) Config::get('providers.liteapi.key', '');
        if ($key === '') {
            throw new ProviderException('Falta LITEAPI_KEY');
        }
        $base = rtrim((string) Config::get('providers.liteapi.base_url'), '/');
        $headers = ['X-API-Key' => $key];
        $list = $this->http->getJson($base . '/data/hotels', [
            'latitude' => $query->lat,
            'longitude' => $query->lon,
            'radius' => max(1000, $query->radiusM),
            'limit' => $query->limit,
        ], $headers, 20.0);
        $hotels = self::indexHotels($list);
        if ($hotels === []) {
            return ['hotels' => []];
        }
        $rates = $this->http->postJson($base . '/hotels/rates', [
            'hotelIds' => array_keys($hotels),
            'occupancies' => [['adults' => $query->adults, 'children' => array_values($query->childAges)]],
            'currency' => $query->currency,
            'guestNationality' => (string) Config::get('providers.liteapi.guest_nationality', 'ES'),
            'checkin' => $query->checkIn,
            'checkout' => $query->checkOut,
            'timeout' => 12,
            'maxRatesPerHotel' => 3,
        ], $headers, 25.0);
        return self::normalize($hotels, $rates, $query->currency);
    }

    /**
     * @param array<string, mixed> $list
     * @return array<string, array<string, mixed>>
     */
    public static function indexHotels(array $list): array
    {
        if (isset($list['error'])) {
            throw new ProviderException('LiteAPI: ' . mb_substr((string) ($list['error']['message'] ?? 'error'), 0, 120));
        }
        $hotels = [];
        foreach ((array) ($list['data'] ?? []) as $h) {
            if (!isset($h['id'])) {
                continue;
            }
            $hotels[(string) $h['id']] = [
                'name' => (string) ($h['name'] ?? ''),
                'lat' => isset($h['latitude']) ? (float) $h['latitude'] : null,
                'lon' => isset($h['longitude']) ? (float) $h['longitude'] : null,
                'stars' => isset($h['stars']) ? (int) $h['stars'] : null,
                'photo' => isset($h['main_photo']) ? (string) $h['main_photo'] : null,
            ];
        }
        return $hotels;
    }

    /**
     * @param array<string, array<string, mixed>> $hotels
     * @param array<string, mixed> $rates
     * @return array<string, mixed>
     */
    public static function normalize(array $hotels, array $rates, string $currency): array
    {
        if (isset($rates['error'])) {
            // 2001 = cap disponibilitat: resposta vàlida i buida.
            if ((int) ($rates['error']['code'] ?? 0) === 2001) {
                return ['hotels' => []];
            }
            throw new ProviderException('LiteAPI: ' . mb_substr((string) ($rates['error']['message'] ?? 'error'), 0, 120));
        }
        $out = [];
        foreach ((array) ($rates['data'] ?? []) as $entry) {
            $id = (string) ($entry['hotelId'] ?? '');
            if ($id === '' || !isset($hotels[$id])) {
                continue;
            }
            $list = [];
            foreach ((array) ($entry['roomTypes'] ?? []) as $roomType) {
                foreach ((array) ($roomType['rates'] ?? []) as $rate) {
                    $amount = $rate['retailRate']['total'][0]['amount'] ?? null;
                    if (!is_numeric($amount)) {
                        continue;
                    }
                    $list[] = [
                        'room' => (string) ($rate['name'] ?? ''),
                        'board' => (string) ($rate['boardName'] ?? ''),
                        'total_cents' => (int) round((float) $amount * 100),
                        'refundable' => ($rate['cancellationPolicies']['refundableTag'] ?? '') === 'RFN',
                    ];
                }
            }
            if ($list === []) {
                continue;
            }
            usort($list, fn (array $a, array $b): int => $a['total_cents'] <=> $b['total_cents']);
            $out[] = ['hotel_id' => $id] + $hotels[$id] + [
                'cheapest_cents' => $list[0]['total_cents'],
                'currency' => $currency,
                'rates' => array_slice($list, 0, 3),
            ];
        }
        usort($out, fn (array $a, array $b): int => $a['cheapest_cents'] <=> $b['cheapest_cents']);
        return ['hotels' => $out];
    }
}
