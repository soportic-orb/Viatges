<?php

declare(strict_types=1);

namespace App\Providers\Geocoding;

use App\Core\Config;
use App\Providers\Http\HttpClient;

/**
 * Geocodificació inversa amb Nominatim d'OpenStreetMap (gratuïta, sense clau).
 * Documentació: https://nominatim.org/release-docs/latest/api/Reverse/ i política d'ús
 * https://operations.osmfoundation.org/policies/nominatim/ (consultades el 21-12-2026): com a màxim una
 * consulta per segon per a tota l'aplicació, User-Agent identificatiu, resultats desats per no repetir-los i
 * atribució a OpenStreetMap (ODbL). Aquí només es consulten les activitats que una família mira i que no
 * tenen població a OSM ni a Wikidata; el resultat es desa per sempre i les crides s'espaien més d'un segon.
 */
final class NominatimReverseGeocoder implements ReverseGeocoder
{
    public const ATTRIBUTION = '© OpenStreetMap contributors (ODbL), Nominatim';
    /** Claus de l'adreça per ordre de preferència (de municipi a nucli). */
    private const KEYS = ['city', 'town', 'village', 'municipality', 'hamlet', 'suburb'];
    private static float $lastCall = 0.0;

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'nominatim';
    }

    public function quotaProvider(): string
    {
        return 'nominatim';
    }

    public function locality(float $lat, float $lon, string $lang): array
    {
        $wait = 1.1 - (microtime(true) - self::$lastCall);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }
        self::$lastCall = microtime(true);
        $data = $this->http->getJson((string) Config::get('providers.nominatim.reverse_url', 'https://nominatim.openstreetmap.org/reverse'), [
            'lat' => round($lat, 5),
            'lon' => round($lon, 5),
            'format' => 'jsonv2',
            'zoom' => 14,
            'addressdetails' => 1,
            'layer' => 'address',
            'accept-language' => preg_match('/^[a-z]{2}$/', $lang) ? $lang : 'ca',
        ], [], 10.0);
        return self::normalize($data);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{locality: ?string, attribution: string}
     */
    public static function normalize(array $data): array
    {
        $address = (array) ($data['address'] ?? []);
        foreach (self::KEYS as $key) {
            $value = trim((string) ($address[$key] ?? ''));
            if ($value !== '') {
                return ['locality' => mb_substr($value, 0, 120), 'attribution' => self::ATTRIBUTION];
            }
        }
        return ['locality' => null, 'attribution' => self::ATTRIBUTION];
    }
}
