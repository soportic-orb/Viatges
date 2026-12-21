<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Providers\Places\PlacesQuery;
use App\Repositories\ActivityRepository;
use App\Services\Providers\CallContext;
use App\Services\Providers\ProviderResult;
use App\Services\Travel\TravelData;

/**
 * Alimenta el catàleg global d'activitats a partir d'OpenStreetMap (via Overpass, amb memòria cau
 * compartida de 30 dies) i en selecciona les adequades per a les edats i l'esforç de la família.
 */
final class ActivityCatalog
{
    private const EFFORT = ['low' => 1, 'medium' => 2, 'high' => 3];

    public function __construct(
        private readonly TravelData $travel = new TravelData(),
        private readonly ActivityRepository $activities = new ActivityRepository(),
    ) {
    }

    /**
     * Activitats adequades per a les edats i l'esforç, sense les que la família ha amagat; primer les
     * preferides i les que encaixen amb els interessos.
     *
     * @param list<int> $childAges
     * @param list<string> $interests
     * @param array<int, array{is_hidden: bool, is_favorite: bool}> $flags Marques de la família
     * @return array{items: list<array<string, mixed>>, suitable: int, interest_matches: int, is_estimate: bool}
     */
    public function around(float $lat, float $lon, array $childAges, ?string $effortLevel, array $interests, CallContext $ctx, array $flags = []): array
    {
        $radius = (int) Config::get('engine.activities_radius_m', 15000);
        $categories = (array) Config::get('engine.activity_categories', []);
        $fetched = $this->ingest($lat, $lon, $ctx);

        $maxEffort = self::EFFORT[$effortLevel ?? 'high'] ?? 3;
        $items = [];
        $matches = 0;
        foreach ($this->activities->near($lat, $lon, $radius, 150) as $a) {
            $flag = $flags[(int) $a['id']] ?? null;
            if ($flag !== null && $flag['is_hidden']) {
                continue;
            }
            if (!self::suitable($a, $childAges, $maxEffort)) {
                continue;
            }
            $a['is_favorite'] = $flag !== null && $flag['is_favorite'];
            $a['interest_match'] = array_intersect((array) ($categories[$a['subtype']]['interests'] ?? []), $interests) !== [];
            $matches += (int) $a['interest_match'];
            $items[] = $a;
        }
        usort($items, static fn (array $x, array $y): int => [$y['is_favorite'], $y['interest_match'], $x['distance_m']]
            <=> [$x['is_favorite'], $x['interest_match'], $y['distance_m']]);
        return [
            'items' => $items,
            'suitable' => count($items),
            'interest_matches' => $matches,
            'is_estimate' => !$fetched,
        ];
    }

    /** Totes les edats dins del rang de l'activitat i esforç com a molt el màxim. */
    public static function suitable(array $activity, array $childAges, int $maxEffort = 3): bool
    {
        if ((self::EFFORT[$activity['effort']] ?? 1) > $maxEffort) {
            return false;
        }
        foreach ($childAges as $age) {
            if ($age < (int) $activity['min_age'] || $age > (int) $activity['max_age']) {
                return false;
            }
        }
        return true;
    }

    public static function effortRank(?string $level): int
    {
        return self::EFFORT[$level ?? 'high'] ?? 3;
    }

    /**
     * Desa al catàleg global els llocs d'OSM del voltant (memòria cau compartida de 30 dies).
     * Retorna fals si no s'han pogut obtenir (quota o error).
     */
    public function ingest(float $lat, float $lon, CallContext $ctx): bool
    {
        $radius = (int) Config::get('engine.activities_radius_m', 15000);
        return $this->store($this->travel->places(new PlacesQuery($lat, $lon, $radius), $ctx));
    }

    /**
     * Desa al catàleg global els llocs d'una àrea sencera (una zona d'una comunitat autònoma).
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $bbox
     * @return int|null Llocs desats, o null si no s'han pogut obtenir
     */
    public function ingestArea(array $bbox, CallContext $ctx): ?int
    {
        $query = PlacesQuery::area(
            $bbox,
            array_values((array) Config::get('engine.activity_region_categories', [])),
            (int) Config::get('engine.activity_region_limit', 400)
        );
        $result = $this->travel->places($query, $ctx);
        return $this->store($result) ? count((array) ($result->data['places'] ?? [])) : null;
    }

    private function store(ProviderResult $result): bool
    {
        $categories = (array) Config::get('engine.activity_categories', []);
        foreach ((array) ($result->data['places'] ?? []) as $place) {
            $meta = $categories[$place['category'] ?? ''] ?? null;
            if ($meta === null || empty($place['name']) || !isset($place['lat'], $place['lon'])) {
                continue;
            }
            $this->activities->upsert([
                'source' => 'osm',
                'source_ref' => (string) $place['osm_id'],
                'name' => (string) $place['name'],
                'kind' => $meta['kind'],
                'subtype' => (string) $place['category'],
                'min_age' => $meta['min_age'],
                'max_age' => $meta['max_age'],
                'effort' => $meta['effort'],
                'duration_min' => $meta['duration_min'],
                'is_free' => isset($place['fee']) && $place['fee'] === false,
                'lat' => (float) $place['lat'],
                'lon' => (float) $place['lon'],
                // També filtra la memòria cau antiga: només enllaços http(s).
                'url' => preg_match('#^https?://#i', (string) ($place['website'] ?? '')) ? (string) $place['website'] : null,
                'opening_hours' => $place['opening_hours'] ?? null,
                'attribution' => (string) ($result->data['attribution'] ?? '© OpenStreetMap contributors (ODbL)'),
                'wikidata' => $place['wikidata'] ?? null,
                'wikipedia' => $place['wikipedia'] ?? null,
                'locality' => $place['locality'] ?? null,
                'osm_description' => $place['description'] ?? null,
                'wheelchair' => $place['wheelchair'] ?? null,
            ]);
        }

        return $result->hasData();
    }
}
