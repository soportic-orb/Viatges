<?php

declare(strict_types=1);

namespace App\Providers\Places;

/**
 * Llocs d'interès per a famílies al voltant d'un punt o dins d'una àrea (caixa de coordenades).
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

    /** Categories per al pla dia a dia (on menjar i centre històric). No surten al catàleg d'activitats. */
    public const FOOD = [
        'restaurant' => ['amenity', 'restaurant'],
        'cafe' => ['amenity', 'cafe'],
        'ice_cream' => ['amenity', 'ice_cream'],
    ];
    public const SIGHTS = [
        'monument' => ['historic', 'monument'],
        'archaeological_site' => ['historic', 'archaeological_site'],
        'ruins' => ['historic', 'ruins'],
        'city_gate' => ['historic', 'city_gate'],
        'cathedral' => ['building', 'cathedral'],
        'square' => ['place', 'square'],
    ];

    /** @return array<string, array{0: string, 1: string}> Totes les categories conegudes */
    public static function all(): array
    {
        return self::CATEGORIES + self::FOOD + self::SIGHTS;
    }

    /**
     * @param list<string> $categories Buit: les categories d'activitats
     * @param array{0: float, 1: float, 2: float, 3: float}|null $bbox [sud, oest, nord, est]: si hi és, substitueix el radi
     */
    public function __construct(
        public readonly float $lat,
        public readonly float $lon,
        public readonly int $radiusM = 10000,
        public readonly array $categories = [],
        public readonly int $limit = 60,
        public readonly ?array $bbox = null,
    ) {
    }

    /**
     * Consulta d'una àrea sencera: el centre de la caixa fa de punt de referència.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $bbox
     * @param list<string> $categories
     */
    public static function area(array $bbox, array $categories = [], int $limit = 400): self
    {
        $bbox = array_map(static fn ($v): float => round((float) $v, 2), array_values($bbox));
        return new self(($bbox[0] + $bbox[2]) / 2, ($bbox[1] + $bbox[3]) / 2, 0, $categories, $limit, $bbox);
    }

    /** @return list<string> */
    public function categories(): array
    {
        $list = $this->categories === [] ? array_keys(self::CATEGORIES) : array_values(array_intersect($this->categories, array_keys(self::all())));
        sort($list);
        return $list;
    }

    /**
     * Versió de les dades normalitzades: canviar-la invalida la memòria cau compartida (0.11.0 hi afegeix
     * Wikidata, població, descripció i accessibilitat).
     */
    public const DATA_VERSION = 2;

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        if ($this->bbox !== null) {
            return ['bbox' => $this->bbox, 'categories' => $this->categories(), 'limit' => $this->limit, 'v' => self::DATA_VERSION];
        }
        return ['lat' => round($this->lat, 2), 'lon' => round($this->lon, 2), 'radius_m' => $this->radiusM,
            'categories' => $this->categories(), 'limit' => $this->limit, 'v' => self::DATA_VERSION];
    }
}
