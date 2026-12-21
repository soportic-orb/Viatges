<?php

declare(strict_types=1);

namespace App\Providers\Routes;

/**
 * Rutes simulades: distància en línia recta × 1,3 i velocitat mitjana segons el vehicle.
 * Geocodificació amb una petita llista de poblacions conegudes.
 */
final class MockRouteProvider implements RouteProvider
{
    public static int $calls = 0;

    private const PLACES = [
        'barcelona' => [41.3874, 2.1686, 'ES'], 'girona' => [41.9794, 2.8214, 'ES'], 'tarragona' => [41.1189, 1.2445, 'ES'],
        'lleida' => [41.6176, 0.6200, 'ES'], 'vic' => [41.9301, 2.2549, 'ES'], 'manresa' => [41.7251, 1.8266, 'ES'],
        'sabadell' => [41.5463, 2.1086, 'ES'], 'terrassa' => [41.5632, 2.0089, 'ES'], 'mataró' => [41.5400, 2.4445, 'ES'],
        'reus' => [41.1561, 1.1069, 'ES'], 'figueres' => [42.2655, 2.9581, 'ES'], 'andorra la vella' => [42.5063, 1.5218, 'AD'],
        'perpinyà' => [42.6887, 2.8948, 'FR'], 'tolosa' => [43.6047, 1.4442, 'FR'], 'saragossa' => [41.6488, -0.8891, 'ES'],
        'madrid' => [40.4168, -3.7038, 'ES'], 'alcalá de henares' => [40.4818, -3.3643, 'ES'], 'sevilla' => [37.3891, -5.9845, 'ES'],
        'valència' => [39.4699, -0.3763, 'ES'],
    ];

    public function source(): string
    {
        return 'mock_routes';
    }

    public function quotaProvider(): string
    {
        return 'ors';
    }

    public function geocodeSource(): string
    {
        return 'mock_geocode';
    }

    public function geocodeQuotaProvider(): string
    {
        return 'ors_geocode';
    }

    public function route(RouteQuery $query): array
    {
        self::$calls++;
        $meters = 0.0;
        for ($i = 1; $i < count($query->points); $i++) {
            $meters += self::haversine($query->points[$i - 1], $query->points[$i]);
        }
        $meters *= 1.3;
        $kmh = $query->vehicle === 'campervan' ? 75 : 85;
        if ($query->avoidTolls) {
            $meters *= 1.05;
            $kmh -= 10;
        }
        return [
            'distance_m' => (int) round($meters),
            'duration_s' => (int) round($meters / 1000 / $kmh * 3600),
            'profile' => $query->profile(),
        ];
    }

    public function geocode(string $text, ?string $country = null): array
    {
        self::$calls++;
        $needle = mb_strtolower(trim($text));
        foreach (self::PLACES as $name => [$lat, $lon, $placeCountry]) {
            if ($country !== null && strtoupper($country) !== $placeCountry) {
                continue;
            }
            if ($needle !== '' && (str_contains($needle, $name) || str_contains($name, $needle))) {
                return [['label' => mb_convert_case($name, MB_CASE_TITLE), 'lat' => $lat, 'lon' => $lon, 'country' => $placeCountry]];
            }
        }
        return [];
    }

    /** @param array{0: float, 1: float} $a @param array{0: float, 1: float} $b */
    public static function haversine(array $a, array $b): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($b[0] - $a[0]);
        $dLon = deg2rad($b[1] - $a[1]);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLon / 2) ** 2;
        return 2 * $r * asin(min(1.0, sqrt($h)));
    }
}
