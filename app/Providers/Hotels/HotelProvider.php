<?php

declare(strict_types=1);

namespace App\Providers\Hotels;

use App\Providers\Provider;

/**
 * Cerca d'allotjaments. Resposta normalitzada:
 *  hotels: list<{name, kind (hotel|vacation_rental), lat, lon, rating, reviews, stars, price_per_night_cents,
 *          total_cents, currency, free_cancellation, thumbnail, link, property_token, offer_source}>
 *  search_url: string
 */
interface HotelProvider extends Provider
{
    /** @return array<string, mixed> @throws \App\Providers\ProviderException */
    public function search(HotelQuery $query): array;
}
