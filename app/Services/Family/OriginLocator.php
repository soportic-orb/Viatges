<?php

declare(strict_types=1);

namespace App\Services\Family;

use App\Services\Geo\SpainRegions;
use App\Services\Providers\CallContext;
use App\Services\Travel\TravelData;

/**
 * Coordenades de la població de sortida de la família. Només s'envia el text de la població al
 * geocodificador (cap altra dada) i la resposta passa per la memòria cau compartida.
 */
final class OriginLocator
{
    public function __construct(private readonly TravelData $travel = new TravelData())
    {
    }

    /** Les famílies surten d'Espanya (les rutes, els carburants i els peatges es calculen des d'aquí). */
    public const COUNTRY = 'ES';

    /**
     * @return array{lat: ?float, lon: ?float, label: ?string, region: ?string, estimate: bool} `region` és la
     *         comunitat autònoma (codi ISO sense «ES-»); `estimate` indica que el proveïdor no ha respost
     *         (quota o error) i que val la pena tornar-ho a provar més endavant.
     */
    public function locate(string $place, CallContext $ctx): array
    {
        $result = $this->travel->geocode($place, $ctx, self::COUNTRY);
        $first = $result->data['results'][0] ?? null;
        if (!is_array($first) || !isset($first['lat'], $first['lon'])) {
            return ['lat' => null, 'lon' => null, 'label' => null, 'region' => null, 'estimate' => $result->isEstimate];
        }
        $label = trim((string) ($first['label'] ?? ''));
        $lat = (float) $first['lat'];
        $lon = (float) $first['lon'];
        $region = SpainRegions::detect($lat, $lon, [$first['macroregion'] ?? null, $first['region'] ?? null]);
        return ['lat' => $lat, 'lon' => $lon, 'label' => $label !== '' ? mb_substr($label, 0, 190) : null,
            'region' => $region, 'estimate' => false];
    }

    /**
     * Comunitat autònoma de la família: la desada a les preferències o, si no n'hi ha, la deduïda de les
     * coordenades de sortida; sense població de sortida, la comunitat per defecte.
     *
     * @param array<string, mixed> $prefs
     */
    public static function regionOf(array $prefs): string
    {
        $saved = isset($prefs['origin_region']) ? (string) $prefs['origin_region'] : null;
        if (SpainRegions::isCode($saved)) {
            return (string) $saved;
        }
        $lat = isset($prefs['origin_lat']) ? (float) $prefs['origin_lat'] : null;
        $lon = isset($prefs['origin_lon']) ? (float) $prefs['origin_lon'] : null;
        // Primer les coordenades; el nom de la població només si encara no s'ha localitzat.
        return SpainRegions::detect($lat, $lon)
            ?? SpainRegions::codeFromName(isset($prefs['origin_place']) ? (string) $prefs['origin_place'] : null)
            ?? SpainRegions::defaultCode();
    }
}
