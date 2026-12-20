<?php

declare(strict_types=1);

namespace App\Providers\Flights;

use App\Providers\Provider;

/**
 * Cerca de vols. Resposta normalitzada:
 *  offers: list<{price_cents, currency, airline, stops, duration_min, category, legs: list<{from, to,
 *          departs_at, arrives_at, airline, flight_number, duration_min}>}> (ordenades per preu)
 *  price_level: ?string (low|typical|high), typical_range_cents: ?array{int, int}, search_url: string
 */
interface FlightProvider extends Provider
{
    /** @return array<string, mixed> @throws \App\Providers\ProviderException */
    public function search(FlightQuery $query): array;
}
