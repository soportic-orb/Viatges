<?php

declare(strict_types=1);

namespace App\Providers\Geocoding;

use App\Providers\Provider;

/**
 * Població (municipi o nucli) d'unes coordenades. Resposta: {locality: ?string, attribution: string}.
 */
interface ReverseGeocoder extends Provider
{
    /** @return array{locality: ?string, attribution: string} @throws \App\Providers\ProviderException */
    public function locality(float $lat, float $lon, string $lang): array;
}
