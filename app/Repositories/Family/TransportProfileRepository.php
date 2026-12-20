<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Repositories\FamilyScopedRepository;

/** Perfils de vehicle propi (cotxe o autocaravana) per calcular trajectes i costos. */
final class TransportProfileRepository extends FamilyScopedRepository
{
    protected string $table = 'transport_profiles';
    protected array $columns = ['kind', 'name', 'consumption_l_100km', 'fuel_type', 'max_km_day', 'height_m', 'avoid_tolls'];
    protected string $orderBy = 'kind, name, id';
}
