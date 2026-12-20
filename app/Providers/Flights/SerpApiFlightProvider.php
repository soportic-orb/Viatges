<?php

declare(strict_types=1);

namespace App\Providers\Flights;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Google Flights a través de SerpApi (engine=google_flights).
 * Documentació: https://serpapi.com/google-flights-api (consultada el 20-12-2026).
 * Els preus són del total del grup i, en anada i tornada, del viatge complet.
 */
final class SerpApiFlightProvider implements FlightProvider
{
    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'serpapi_flights';
    }

    public function quotaProvider(): string
    {
        return 'serpapi';
    }

    public function search(FlightQuery $query): array
    {
        $key = (string) Config::get('providers.serpapi.key', '');
        if ($key === '') {
            throw new ProviderException('Falta SERPAPI_KEY');
        }
        $infants = count(array_filter($query->childAges, fn (int $a): bool => $a < 2));
        $params = [
            'engine' => 'google_flights',
            'departure_id' => implode(',', $query->origins),
            'arrival_id' => implode(',', $query->destinations),
            'outbound_date' => $query->outboundDate,
            'type' => $query->returnDate !== null ? 1 : 2,
            'adults' => $query->adults,
            'children' => count($query->childAges) - $infants,
            'infants_on_lap' => $infants,
            'currency' => $query->currency,
            'hl' => (string) Config::get('providers.serpapi.hl', 'es'),
            'gl' => (string) Config::get('providers.serpapi.gl', 'es'),
            'api_key' => $key,
        ];
        if ($query->returnDate !== null) {
            $params['return_date'] = $query->returnDate;
        }
        $data = $this->http->getJson((string) Config::get('providers.serpapi.base_url'), $params, [], 30.0);
        return self::normalize($data, $query);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data, FlightQuery $query): array
    {
        if (isset($data['error']) && !isset($data['best_flights']) && !isset($data['other_flights'])) {
            // «No hi ha resultats» no és un error del proveïdor: és una resposta vàlida i buida.
            if (stripos((string) $data['error'], 'hasn\'t returned any results') === false) {
                throw new ProviderException('SerpApi: ' . mb_substr((string) $data['error'], 0, 120));
            }
        }
        $offers = [];
        foreach (['best_flights' => 'best', 'other_flights' => 'other'] as $key => $category) {
            foreach ((array) ($data[$key] ?? []) as $option) {
                if (!isset($option['price']) || !is_numeric($option['price'])) {
                    continue;
                }
                $legs = [];
                foreach ((array) ($option['flights'] ?? []) as $segment) {
                    $legs[] = [
                        'from' => (string) ($segment['departure_airport']['id'] ?? ''),
                        'to' => (string) ($segment['arrival_airport']['id'] ?? ''),
                        'departs_at' => (string) ($segment['departure_airport']['time'] ?? ''),
                        'arrives_at' => (string) ($segment['arrival_airport']['time'] ?? ''),
                        'airline' => (string) ($segment['airline'] ?? ''),
                        'flight_number' => (string) ($segment['flight_number'] ?? ''),
                        'duration_min' => (int) ($segment['duration'] ?? 0),
                    ];
                }
                if ($legs === []) {
                    continue;
                }
                $airlines = array_values(array_unique(array_filter(array_column($legs, 'airline'))));
                $offers[] = [
                    'price_cents' => (int) round((float) $option['price'] * 100),
                    'currency' => $query->currency,
                    'airline' => implode(' / ', $airlines),
                    'stops' => count($legs) - 1,
                    'duration_min' => (int) ($option['total_duration'] ?? array_sum(array_column($legs, 'duration_min'))),
                    'category' => $category,
                    'legs' => $legs,
                ];
            }
        }
        usort($offers, fn (array $a, array $b): int => $a['price_cents'] <=> $b['price_cents']);
        $insights = (array) ($data['price_insights'] ?? []);
        $range = $insights['typical_price_range'] ?? null;
        return [
            'offers' => array_slice($offers, 0, 10),
            'price_level' => isset($insights['price_level']) ? (string) $insights['price_level'] : null,
            'typical_range_cents' => is_array($range) && count($range) === 2
                ? [(int) round((float) $range[0] * 100), (int) round((float) $range[1] * 100)] : null,
            'search_url' => $query->searchUrl(),
        ];
    }
}
