<?php

declare(strict_types=1);

namespace App\Providers\Routes;

/**
 * Ruta per carretera entre punts [lat, lon]. Coordenades arrodonides a ~100 m perquè
 * cerques gairebé idèntiques comparteixin memòria cau.
 */
final class RouteQuery
{
    /**
     * @param list<array{0: float, 1: float}> $points [lat, lon]
     */
    public function __construct(
        public readonly array $points,
        public readonly string $vehicle = 'car',
        public readonly bool $avoidTolls = false,
        public readonly ?float $heightM = null,
    ) {
        if (count($points) < 2) {
            throw new \InvalidArgumentException('Una ruta necessita almenys dos punts.');
        }
    }

    public function profile(): string
    {
        // Amb alçada (autocaravana) es fa servir el perfil de vehicle pesant, que admet restriccions.
        return $this->vehicle === 'campervan' && $this->heightM !== null ? 'driving-hgv' : 'driving-car';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'points' => array_map(fn (array $p): array => [round($p[0], 3), round($p[1], 3)], $this->points),
            'profile' => $this->profile(),
            'avoid_tolls' => $this->avoidTolls,
            'height_m' => $this->heightM !== null ? round($this->heightM, 1) : null,
        ];
    }
}
