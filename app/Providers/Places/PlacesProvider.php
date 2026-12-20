<?php

declare(strict_types=1);

namespace App\Providers\Places;

use App\Providers\Provider;

/**
 * Llocs. Resposta normalitzada:
 *  places: list<{osm_id, name, category, lat, lon, website, opening_hours, wikipedia, fee}>
 *  attribution: string (© OpenStreetMap contributors, ODbL)
 */
interface PlacesProvider extends Provider
{
    /** @return array<string, mixed> @throws \App\Providers\ProviderException */
    public function around(PlacesQuery $query): array;
}
