<?php

declare(strict_types=1);

namespace App\Providers\Routes;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * openrouteservice (HeiGIT). Des del 24-11-2026 el domini és api.heigit.org; l'antic
 * api.openrouteservice.org retorna 410. La clau va a la capçalera Authorization.
 * Documentació: https://openrouteservice.org/dev/#/api-docs i
 * https://ask.openrouteservice.org/t/deprecating-api-openrouteservice-org-in-favour-of-api-heigit-org/7912
 * (consultades el 20-12-2026).
 */
final class OrsRouteProvider implements RouteProvider
{
    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'ors_directions';
    }

    public function quotaProvider(): string
    {
        return 'ors';
    }

    public function geocodeSource(): string
    {
        return 'ors_geocode';
    }

    public function geocodeQuotaProvider(): string
    {
        return 'ors_geocode';
    }

    private function key(): string
    {
        $key = (string) Config::get('providers.ors.key', '');
        if ($key === '') {
            throw new ProviderException('Falta ORS_API_KEY');
        }
        return $key;
    }

    public function route(RouteQuery $query): array
    {
        $body = [
            // ORS espera [lon, lat].
            'coordinates' => array_map(fn (array $p): array => [(float) $p[1], (float) $p[0]], $query->points),
            'instructions' => false,
            'geometry' => false,
            // Per defecte ORS només busca carretera a 350 m del punt i, si no en troba (centre de vianants,
            // illa, coordenada al mar), respon 404 (codi 2010). -1 = el radi màxim que permet el servei.
            'radiuses' => array_fill(0, count($query->points), -1),
        ];
        $options = [];
        if ($query->avoidTolls) {
            $options['avoid_features'] = ['tollways'];
        }
        if ($query->profile() === 'driving-hgv') {
            $options['vehicle_type'] = 'hgv';
            $options['profile_params'] = ['restrictions' => ['height' => $query->heightM]];
        }
        if ($options !== []) {
            $body['options'] = $options;
        }
        $url = rtrim((string) Config::get('providers.ors.directions_url'), '/') . '/' . $query->profile();
        $data = $this->http->postJson($url, $body, ['Authorization' => $this->key()], 15.0);
        return self::normalizeRoute($data, $query->profile());
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function normalizeRoute(array $data, string $profile): array
    {
        $summary = $data['routes'][0]['summary'] ?? null;
        if (!is_array($summary) || !isset($summary['distance'])) {
            throw new ProviderException('ORS: resposta sense ruta');
        }
        return [
            'distance_m' => (int) round((float) $summary['distance']),
            'duration_s' => (int) round((float) ($summary['duration'] ?? 0)),
            'profile' => $profile,
        ];
    }

    public function geocode(string $text, ?string $country = null): array
    {
        $url = rtrim((string) Config::get('providers.ors.geocode_url'), '/') . '/search';
        $params = ['text' => $text, 'size' => 3, 'layers' => 'locality,localadmin,county,venue,address'];
        if ($country !== null) {
            // Sense límit de país, «La Granada» pot acabar a Granada o a l'altra punta del món.
            $params['boundary.country'] = strtoupper($country);
        }
        $data = $this->http->getJson($url, $params, ['Authorization' => $this->key()], 10.0);
        return self::normalizeGeocode($data);
    }

    /**
     * @param array<string, mixed> $data GeoJSON de Pelias
     * @return list<array<string, mixed>>
     */
    public static function normalizeGeocode(array $data): array
    {
        $out = [];
        foreach ((array) ($data['features'] ?? []) as $f) {
            $coords = $f['geometry']['coordinates'] ?? null;
            if (!is_array($coords) || count($coords) < 2) {
                continue;
            }
            $props = (array) ($f['properties'] ?? []);
            $country = (string) ($props['country_code'] ?? '');
            $out[] = [
                'label' => (string) ($props['label'] ?? $props['name'] ?? ''),
                'lat' => round((float) $coords[1], 6),
                'lon' => round((float) $coords[0], 6),
                'country' => strtoupper($country),
                // Comunitat autònoma i província (Pelias: macroregion / region), per situar la família.
                'macroregion' => isset($props['macroregion']) ? (string) $props['macroregion'] : null,
                'region' => isset($props['region']) ? (string) $props['region'] : null,
            ];
        }
        return $out;
    }
}
