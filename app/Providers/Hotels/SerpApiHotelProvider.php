<?php

declare(strict_types=1);

namespace App\Providers\Hotels;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Google Hotels a través de SerpApi (engine=google_hotels).
 * Documentació: https://serpapi.com/google-hotels-api (consultada el 20-12-2026).
 */
final class SerpApiHotelProvider implements HotelProvider
{
    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'serpapi_hotels';
    }

    public function quotaProvider(): string
    {
        return 'serpapi';
    }

    public function search(HotelQuery $query): array
    {
        $key = (string) Config::get('providers.serpapi.key', '');
        if ($key === '') {
            throw new ProviderException('Falta SERPAPI_KEY');
        }
        $params = [
            'engine' => 'google_hotels',
            'q' => $query->destination,
            'check_in_date' => $query->checkIn,
            'check_out_date' => $query->checkOut,
            'adults' => $query->adults,
            'children' => count($query->childAges),
            'currency' => $query->currency,
            'sort_by' => 3, // preu més baix
            'hl' => (string) Config::get('providers.serpapi.hl', 'es'),
            'gl' => (string) Config::get('providers.serpapi.gl', 'es'),
            'api_key' => $key,
        ];
        if ($query->childAges !== []) {
            // SerpApi accepta edats d'1 a 17.
            $params['children_ages'] = implode(',', array_map(fn (int $a): int => max(1, min(17, $a)), $query->childAges));
        }
        if ($query->vacationRentals) {
            $params['vacation_rentals'] = 'true';
        }
        $data = $this->http->getJson((string) Config::get('providers.serpapi.base_url'), $params, [], 30.0);
        return self::normalize($data, $query);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, HotelQuery $query): array
    {
        if (isset($data['error']) && !isset($data['properties'])) {
            if (stripos((string) $data['error'], 'hasn\'t returned any results') === false) {
                throw new ProviderException('SerpApi: ' . mb_substr((string) $data['error'], 0, 120));
            }
        }
        $nights = $query->nights();
        $hotels = [];
        foreach ((array) ($data['properties'] ?? []) as $p) {
            $perNight = $p['rate_per_night']['extracted_lowest'] ?? null;
            $total = $p['total_rate']['extracted_lowest'] ?? null;
            if (!is_numeric($perNight) && !is_numeric($total)) {
                continue; // sense preu no ens serveix per proposar
            }
            $perNightCents = is_numeric($perNight) ? (int) round((float) $perNight * 100) : (int) round((float) $total * 100 / $nights);
            $totalCents = is_numeric($total) ? (int) round((float) $total * 100) : $perNightCents * $nights;
            $prices = (array) ($p['prices'] ?? []);
            $image = $p['images'][0] ?? [];
            $hotels[] = [
                'name' => (string) ($p['name'] ?? ''),
                'kind' => ($p['type'] ?? '') === 'vacation rental' ? 'vacation_rental' : 'hotel',
                'lat' => isset($p['gps_coordinates']['latitude']) ? (float) $p['gps_coordinates']['latitude'] : null,
                'lon' => isset($p['gps_coordinates']['longitude']) ? (float) $p['gps_coordinates']['longitude'] : null,
                'rating' => isset($p['overall_rating']) ? (float) $p['overall_rating'] : null,
                'reviews' => isset($p['reviews']) ? (int) $p['reviews'] : null,
                'stars' => isset($p['extracted_hotel_class']) ? (int) $p['extracted_hotel_class'] : null,
                'price_per_night_cents' => $perNightCents,
                'total_cents' => $totalCents,
                'currency' => $query->currency,
                'free_cancellation' => (bool) ($prices[0]['free_cancellation'] ?? $p['free_cancellation'] ?? false),
                'thumbnail' => isset($image['thumbnail']) ? (string) $image['thumbnail'] : null,
                'link' => isset($p['link']) ? (string) $p['link'] : $query->searchUrl(),
                'property_token' => isset($p['property_token']) ? (string) $p['property_token'] : null,
                'offer_source' => isset($prices[0]['source']) ? (string) $prices[0]['source'] : null,
            ];
        }
        usort($hotels, fn (array $a, array $b): int => $a['total_cents'] <=> $b['total_cents']);
        return ['hotels' => array_slice($hotels, 0, 15), 'search_url' => $query->searchUrl()];
    }
}
