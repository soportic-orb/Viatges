<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/** Viatgers de la família activa: adults (opcionalment amb compte) i infants (mes i any de naixement). */
final class TravelerRepository extends FamilyScopedRepository
{
    protected string $table = 'travelers';
    protected array $columns = ['kind', 'display_name', 'user_id', 'birth_month', 'birth_year', 'travel_doc'];
    protected string $orderBy = "FIELD(kind, 'adult', 'child'), birth_year, birth_month, id";

    /** @return list<string> Noms dels viatgers (per treure'ls de les notes que van a l'assistent) */
    public function names(): array
    {
        return array_map(static fn (array $r): string => (string) $r['display_name'],
            Db::all('SELECT display_name FROM travelers WHERE family_id = ?', [$this->familyId()]));
    }
}
