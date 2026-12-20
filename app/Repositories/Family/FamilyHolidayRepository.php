<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/** Festius locals de la família activa (festa major, festius del municipi…). */
final class FamilyHolidayRepository extends FamilyScopedRepository
{
    protected string $table = 'family_holidays';
    protected array $columns = ['date', 'name'];
    protected string $orderBy = 'date, id';

    /** @return list<array<string, mixed>> */
    public function between(string $from, string $to): array
    {
        return Db::all(
            'SELECT * FROM family_holidays WHERE family_id = ? AND date BETWEEN ? AND ? ORDER BY date',
            [$this->familyId(), $from, $to]
        );
    }
}
