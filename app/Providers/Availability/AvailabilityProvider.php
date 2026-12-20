<?php

declare(strict_types=1);

namespace App\Providers\Availability;

use App\Providers\Provider;

/**
 * Disponibilitat i tarifes reals. Resposta normalitzada:
 *  hotels: list<{hotel_id, name, lat, lon, stars, photo, cheapest_cents, currency,
 *          rates: list<{room, board, total_cents, refundable}>}> (ordenats per preu)
 */
interface AvailabilityProvider extends Provider
{
    /** @return array<string, mixed> @throws \App\Providers\ProviderException */
    public function rates(AvailabilityQuery $query): array;
}
