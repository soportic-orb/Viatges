<?php

declare(strict_types=1);

namespace App\Providers\Places;

/**
 * Llocs d'interès per a famílies al voltant d'un punt.
 */
final class PlacesQuery
{
    /** Categoria pròpia => [clau OSM, valor OSM]. */
    public const CATEGORIES = [
        'museum' => ['tourism', 'museum'],
        'zoo' => ['tourism', 'zoo'],
        'aquarium' => ['tourism', 'aquarium'],
        'theme_park' => ['tourism', 'theme_park'],
        'attraction' => ['tourism', 'attraction'],
        'viewpoint' => ['tourism', 'viewpoint'],
        'playground' => ['leisure', 'playground'],
        'park' => ['leisure', 'park'],
        'water_park' => ['leisure', 'water_park'],
        'nature_reserve' => ['leisure', 'nature_reserve'],
        'castle' => ['historic', 'castle'],
        'beach' => ['natural', 'beach'],
    ];

    /** @param list<string> $categories */
    public function __construct(
        public readonly float $lat,
        public readonly float $lon,
        public readonly int $radiusM = 10000,
        public readonly array $categories = [],
        public readonly int $limit = 60,
    ) {
    }

    /** @return list<string> */
    public function categories(): array
    {
        $list = $this->categories === [] ? array_keys(self::CATEGORIES) : array_values(array_intersect($this->categories, array_keys(self::CATEGORIES)));
        sort($list);
        return $list;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['lat' => round($this->lat, 2), 'lon' => round($this->lon, 2), 'radius_m' => $this->radiusM,
            'categories' => $this->categories(), 'limit' => $this->limit];
    }
}
