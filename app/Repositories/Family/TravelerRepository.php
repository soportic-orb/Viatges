<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Repositories\FamilyScopedRepository;

/** Viatgers de la família activa: adults (opcionalment amb compte) i infants (mes i any de naixement). */
final class TravelerRepository extends FamilyScopedRepository
{
    protected string $table = 'travelers';
    protected array $columns = ['kind', 'display_name', 'user_id', 'birth_month', 'birth_year'];
    protected string $orderBy = "FIELD(kind, 'adult', 'child'), birth_year, birth_month, id";
}
