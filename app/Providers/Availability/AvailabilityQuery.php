<?php

declare(strict_types=1);

namespace App\Providers\Availability;

/**
 * Consulta de disponibilitat real d'allotjament al voltant d'unes coordenades.
 */
final class AvailabilityQuery
{
    /** @param list<int> $childAges */
    public function __construct(
        public readonly float $lat,
        public readonly float $lon,
        public readonly string $checkIn,
        public readonly string $checkOut,
        public readonly int $adults,
        public readonly array $childAges = [],
        public readonly int $radiusM = 5000,
        public readonly string $currency = 'EUR',
        public readonly int $limit = 15,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $ages = $this->childAges;
        sort($ages);
        return [
            'lat' => round($this->lat, 3), 'lon' => round($this->lon, 3), 'radius_m' => $this->radiusM,
            'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
            'adults' => $this->adults, 'child_ages' => $ages, 'currency' => $this->currency, 'limit' => $this->limit,
        ];
    }
}
