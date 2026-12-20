<?php

declare(strict_types=1);

namespace App\Providers\Routes;

use App\Providers\Provider;

/**
 * Rutes i geocodificació.
 *  route(): {distance_m, duration_s, profile}
 *  geocode(): list<{label, lat, lon, country}> (country en ISO-2)
 */
interface RouteProvider extends Provider
{
    /** @return array<string, mixed> @throws \App\Providers\ProviderException */
    public function route(RouteQuery $query): array;

    /** @return list<array<string, mixed>> @throws \App\Providers\ProviderException */
    public function geocode(string $text): array;

    public function geocodeSource(): string;

    public function geocodeQuotaProvider(): string;
}
