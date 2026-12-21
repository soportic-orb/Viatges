<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Providers\Places\PlacesQuery;
use App\Repositories\Family\ActivityCustomRepository;
use App\Services\Providers\CallContext;
use App\Services\Travel\TravelData;

/**
 * Llocs reals per al pla dia a dia d'una destinació: activitats adequades a les edats (catàleg global) i
 * punts d'interès del centre històric (OSM via Overpass, una sola consulta per destinació amb memòria cau
 * compartida de 30 dies). Cada lloc rep un identificador curt per a Claude (a = activitat, p = punt
 * d'interès) i es desa sencer al pla: Claude no pot inventar llocs. On menjar no passa per Claude: des de
 * 0.13.0 el tria el servidor a prop de les parades de cada dia (MealPicker).
 */
final class PlanPlaces
{
    public const GUIDE_RADIUS_M = 2500;
    private const MAX_ACTIVITIES = 14;
    private const MAX_SIGHTS = 12;

    public function __construct(
        private readonly TravelData $travel = new TravelData(),
        private readonly ActivityCatalog $catalog = new ActivityCatalog(),
    ) {
    }

    /**
     * @param list<int> $childAges
     * @param list<string> $interests
     * @return array{places: array<string, array<string, mixed>>, fetched: bool}
     */
    public function gather(float $lat, float $lon, array $childAges, ?string $effort, array $interests, CallContext $ctx): array
    {
        $places = [];
        $around = $this->catalog->around($lat, $lon, $childAges, $effort, $interests, $ctx, (new ActivityCustomRepository())->flags());
        foreach (array_slice($around['items'], 0, self::MAX_ACTIVITIES) as $i => $a) {
            $places['a' . ($i + 1)] = self::snapshot('activity', (string) $a['subtype'], (string) $a['name'], (float) $a['lat'], (float) $a['lon'], $lat, $lon, [
                'url' => $a['url'] ?? null,
                'osm_ref' => $a['source'] === 'osm' ? (string) $a['source_ref'] : null,
                'opening_hours' => $a['opening_hours'] ?? null,
                'duration_min' => $a['duration_min'] !== null ? (int) $a['duration_min'] : null,
                'effort' => $a['effort'] ?? null,
                'is_free' => (bool) $a['is_free'],
                'activity_kind' => $a['kind'] ?? null,
                'activity_id' => (int) $a['id'],
            ]);
        }

        $query = new PlacesQuery($lat, $lon, self::GUIDE_RADIUS_M, array_keys(PlacesQuery::SIGHTS), 60);
        $result = $this->travel->places($query, $ctx);
        $sights = [];
        $taken = array_map(static fn (array $p): string => mb_strtolower($p['name']), $places);
        foreach ((array) ($result->data['places'] ?? []) as $place) {
            $category = (string) ($place['category'] ?? '');
            if (!isset($place['lat'], $place['lon']) || in_array(mb_strtolower((string) $place['name']), $taken, true)) {
                continue;
            }
            if (!isset(PlacesQuery::SIGHTS[$category])) {
                continue;
            }
            $sights[] = self::snapshot('sight', $category, (string) $place['name'], (float) $place['lat'], (float) $place['lon'], $lat, $lon, [
                'url' => $place['website'] ?? null,
                'osm_ref' => (string) ($place['osm_id'] ?? ''),
                'opening_hours' => $place['opening_hours'] ?? null,
            ]);
        }
        // Els més cèntrics primer: el centre de la destinació sol ser el nucli antic.
        $byDistance = static fn (array $x, array $y): int => $x['distance_m'] <=> $y['distance_m'];
        usort($sights, $byDistance);
        foreach (array_slice($sights, 0, self::MAX_SIGHTS) as $i => $snap) {
            $places['p' . ($i + 1)] = $snap;
        }
        return ['places' => $places, 'fetched' => $result->hasData()];
    }

    /**
     * Entrada per a Claude: només el que cal per triar (sense enllaços ni coordenades).
     *
     * @param array<string, array<string, mixed>> $places
     * @return array{activities: list<array<string, mixed>>, sights: list<array<string, mixed>>}
     */
    public static function forPrompt(array $places): array
    {
        $out = ['activities' => [], 'sights' => []];
        foreach ($places as $id => $p) {
            $base = ['id' => $id, 'name' => $p['name'], 'type' => $p['type'], 'distance_km' => round($p['distance_m'] / 1000, 1)];
            if ($p['group'] === 'activity') {
                $out['activities'][] = $base + ['kind' => $p['activity_kind'] ?? null, 'duration_min' => $p['duration_min'] ?? null,
                    'effort' => $p['effort'] ?? null, 'free' => $p['is_free'] ?? null, 'opening_hours' => $p['opening_hours'] ?? null];
            } elseif ($p['group'] === 'sight') {
                $out['sights'][] = $base;
            }
        }
        return $out;
    }

    /** Distància a peu d'un recorregut (línia recta entre punts, arrodonida). @param list<array{lat: float, lon: float}> $points */
    public static function walkDistance(array $points): int
    {
        $total = 0.0;
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $total += self::haversine($points[$i - 1]['lat'], $points[$i - 1]['lon'], $points[$i]['lat'], $points[$i]['lon']);
        }
        return (int) round($total);
    }

    public static function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return 6371000 * 2 * asin(min(1.0, sqrt($a)));
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private static function snapshot(string $group, string $type, string $name, float $lat, float $lon, float $cLat, float $cLon, array $extra): array
    {
        $url = $extra['url'] ?? null;
        $extra['url'] = is_string($url) && preg_match('#^https?://[^\s<>"]+$#i', $url) ? mb_substr($url, 0, 500) : null;
        $ref = $extra['osm_ref'] ?? null;
        $extra['osm_ref'] = is_string($ref) && preg_match('#^(node|way|relation)/\d+$#', $ref) ? $ref : null;
        return ['group' => $group, 'type' => $type, 'name' => mb_substr($name, 0, 190), 'lat' => round($lat, 6), 'lon' => round($lon, 6),
            'distance_m' => (int) round(self::haversine($cLat, $cLon, $lat, $lon))] + $extra;
    }
}
