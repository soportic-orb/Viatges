<?php

declare(strict_types=1);

namespace App\Providers\Places;

use App\Providers\Mock;

/**
 * Llocs simulats al voltant del punt demanat.
 */
final class MockPlacesProvider implements PlacesProvider
{
    public static int $calls = 0;

    private const SAMPLES = [
        'museum' => 'Museu d\'Història', 'zoo' => 'Zoo municipal', 'aquarium' => 'Aquàrium', 'theme_park' => 'Parc temàtic',
        'attraction' => 'Torre de guaita', 'viewpoint' => 'Mirador del turó', 'playground' => 'Parc infantil de la plaça',
        'park' => 'Parc de la ribera', 'water_park' => 'Parc aquàtic', 'nature_reserve' => 'Paratge natural',
        'castle' => 'Castell vell', 'beach' => 'Platja gran',
        'restaurant' => 'Restaurant de la plaça', 'cafe' => 'Cafeteria del mercat', 'ice_cream' => 'Gelateria del passeig',
        'monument' => 'Monument als pescadors', 'archaeological_site' => 'Muralla antiga', 'ruins' => 'Restes del convent',
        'city_gate' => 'Portal de la vila', 'cathedral' => 'Catedral', 'square' => 'Plaça Major',
    ];

    public function source(): string
    {
        return 'mock_places';
    }

    public function quotaProvider(): string
    {
        return 'overpass';
    }

    public function around(PlacesQuery $query): array
    {
        self::$calls++;
        $seed = Mock::seed($query->toArray());
        $places = [];
        // En una àrea, els llocs es reparteixen per la caixa; al voltant d'un punt, a prop del centre.
        $spread = $query->bbox !== null ? max(0.02, min($query->bbox[2] - $query->bbox[0], $query->bbox[3] - $query->bbox[1]) / 5) : 0.01;
        foreach ($query->categories() as $i => $category) {
            if (($seed + $i) % 4 === 0) {
                continue; // no a tot arreu hi ha de tot
            }
            $places[] = [
                'osm_id' => 'node/' . (100000 + ($seed + $i) % 900000),
                'name' => self::SAMPLES[$category],
                'category' => $category,
                'lat' => round($query->lat + (($i % 5) - 2) * $spread, 6),
                'lon' => round($query->lon + (($i % 3) - 1) * $spread, 6),
                'website' => null,
                'opening_hours' => $i % 2 === 0 ? 'Mo-Su 10:00-19:00' : null,
                'wikipedia' => null,
                'fee' => in_array($category, ['museum', 'zoo', 'aquarium', 'theme_park', 'water_park'], true),
            ] + ($category === 'restaurant' ? ['cuisine' => 'mediterranean'] : [])
                // Com a OSM: alguns llocs enllacen amb Wikidata i en alguns consta la població.
                + ($i % 2 === 0 ? ['wikidata' => 'Q' . (1000 + ($seed + $i) % 9000)] : [])
                + ($i % 3 === 0 ? ['locality' => 'Vilanova del Camí'] : []);
        }
        return ['places' => array_slice($places, 0, $query->limit), 'attribution' => OverpassPlacesProvider::ATTRIBUTION];
    }
}
