<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Providers\Places\PlacesQuery;
use App\Repositories\ActivityRepository;
use App\Services\Providers\CallContext;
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
     * @param list<int> $childAges
     * @param list<string> $interests
     * @return array{items: list<array<string, mixed>>, suitable: int, interest_matches: int, is_estimate: bool}
     */
    public function around(float $lat, float $lon, array $childAges, ?string $effortLevel, array $interests, CallContext $ctx): array
    {
        $radius = (int) Config::get('engine.activities_radius_m', 15000);
        $categories = (array) Config::get('engine.activity_categories', []);
        $result = $this->travel->places(new PlacesQuery($lat, $lon, $radius), $ctx);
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
                'url' => $place['website'] ?? null,
                'opening_hours' => $place['opening_hours'] ?? null,
                'attribution' => (string) ($result->data['attribution'] ?? '© OpenStreetMap contributors (ODbL)'),
            ]);
        }

        $maxEffort = self::EFFORT[$effortLevel ?? 'high'] ?? 3;
        $items = [];
        $matches = 0;
        foreach ($this->activities->near($lat, $lon, $radius, 150) as $a) {
            $ok = self::EFFORT[$a['effort']] <= $maxEffort;
            foreach ($childAges as $age) {
                $ok = $ok && $age >= (int) $a['min_age'] && $age <= (int) $a['max_age'];
            }
            if (!$ok) {
                continue;
            }
            $a['interest_match'] = array_intersect((array) ($categories[$a['subtype']]['interests'] ?? []), $interests) !== [];
            $matches += (int) $a['interest_match'];
            $items[] = $a;
        }
        // Primer les que encaixen amb els interessos; després, les més properes.
        usort($items, static fn (array $x, array $y): int => [$y['interest_match'], $x['distance_m']] <=> [$x['interest_match'], $y['distance_m']]);
        return [
            'items' => $items,
            'suitable' => count($items),
            'interest_matches' => $matches,
            'is_estimate' => !$result->hasData(),
        ];
    }
}
