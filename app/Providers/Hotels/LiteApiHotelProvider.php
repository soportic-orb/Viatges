<?php

declare(strict_types=1);

namespace App\Providers\Hotels;

use App\Core\Config;
use App\Providers\Availability\LiteApiAvailabilityProvider;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Allotjaments de Nuitee (LiteAPI): hotels a prop de la destinació (GET /data/hotels) i tarifes per a la família
 * (POST /hotels/rates). Substitueix SerpApi des de 0.18.0 perquè cada opció porta `hotel_id` i es pot reservar.
 * Documentació: https://docs.nuitee.com/reference/post_hotels-rates (consultada el 29-12-2026).
 */
final class LiteApiHotelProvider implements HotelProvider
{
    private const RADIUS_M = 6000;
    private const CANDIDATES = 40;

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'liteapi_hotels';
    }

    public function quotaProvider(): string
    {
        return 'liteapi';
    }

    public function search(HotelQuery $query): array
    {
        $key = (string) Config::get('providers.liteapi.key', '');
        if ($key === '') {
            throw new ProviderException('Falta LITEAPI_KEY');
        }
        if ($query->lat === null || $query->lon === null) {
            throw new ProviderException('LiteAPI: falten les coordenades de la destinació');
        }
        $base = rtrim((string) Config::get('providers.liteapi.base_url'), '/');
        $headers = ['X-API-Key' => $key];
        $list = $this->http->getJson($base . '/data/hotels', [
            'latitude' => $query->lat,
            'longitude' => $query->lon,
            'radius' => self::RADIUS_M,
            'limit' => self::CANDIDATES,
        ], $headers, 20.0);
        $hotels = self::indexHotels($list);
        if ($hotels === []) {
            return ['hotels' => [], 'search_url' => $query->searchUrl()];
        }
        $rates = $this->http->postJson($base . '/hotels/rates', [
            'hotelIds' => array_keys($hotels),
            'occupancies' => [['adults' => $query->adults, 'children' => array_values($query->childAges)]],
            'currency' => $query->currency,
            'guestNationality' => (string) Config::get('providers.liteapi.guest_nationality', 'ES'),
            'checkin' => $query->checkIn,
            'checkout' => $query->checkOut,
            'timeout' => 12,
            'maxRatesPerHotel' => 1,
        ], $headers, 25.0);
        $normalized = LiteApiAvailabilityProvider::normalize(array_map(
            static fn (array $h): array => array_intersect_key($h, array_flip(['name', 'lat', 'lon', 'stars', 'photo'])),
            $hotels
        ), $rates, $query->currency);
        $nights = $query->nights();
        $out = [];
        foreach ($normalized['hotels'] as $h) {
            $id = (string) $h['hotel_id'];
            $out[] = [
                'hotel_id' => $id,
                'name' => (string) $h['name'],
                'kind' => 'hotel',
                'lat' => $h['lat'],
                'lon' => $h['lon'],
                'rating' => $hotels[$id]['rating'],
                'reviews' => $hotels[$id]['reviews'],
                'stars' => $h['stars'],
                'price_per_night_cents' => (int) round($h['cheapest_cents'] / $nights),
                'total_cents' => (int) $h['cheapest_cents'],
                'currency' => $query->currency,
                'free_cancellation' => (bool) ($h['rates'][0]['refundable'] ?? false),
                'thumbnail' => $h['photo'],
                'link' => null,
                'property_token' => $id,
                'offer_source' => 'Nuitee',
            ];
        }
        return ['hotels' => $out, 'search_url' => $query->searchUrl()];
    }

    /**
     * @param array<string, mixed> $list
     * @return array<string, array<string, mixed>>
     */
    public static function indexHotels(array $list): array
    {
        $hotels = LiteApiAvailabilityProvider::indexHotels($list);
        foreach ((array) ($list['data'] ?? []) as $h) {
            $id = (string) ($h['id'] ?? '');
            if (!isset($hotels[$id])) {
                continue;
            }
            // La valoració de LiteAPI és sobre 10; a la interfície es mostra sobre 5, com abans.
            $rating = is_numeric($h['rating'] ?? null) ? (float) $h['rating'] : null;
            $hotels[$id]['rating'] = $rating !== null && $rating > 0 ? round($rating > 5 ? $rating / 2 : $rating, 1) : null;
            $hotels[$id]['reviews'] = is_numeric($h['reviewCount'] ?? null) ? (int) $h['reviewCount'] : null;
        }
        return $hotels;
    }
}
