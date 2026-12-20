<?php

declare(strict_types=1);

namespace App\Providers\Fuel;

use App\Providers\Provider;

/**
 * Preu representatiu del carburant d'un país: array<fuel_type, price_milli> (mil·lèsimes d'€/l).
 */
interface FuelProvider extends Provider
{
    /** @return list<string> Codis ISO-2 que sap consultar */
    public function countries(): array;

    /** @return array<string, int> @throws \App\Providers\ProviderException */
    public function prices(string $country): array;
}
