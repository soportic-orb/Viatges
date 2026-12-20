<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;
use App\Repositories\FamilyTables;

/**
 * Totes les dades de la família activa, taula per taula (exportació RGPD).
 * Com la resta de repositoris de família, només llegeix files del family_id de la sessió.
 */
final class FamilyDataRepository extends FamilyScopedRepository
{
    protected string $table = 'preferences';

    /** @return array<string, list<array<string, mixed>>> taula => files */
    public function dump(): array
    {
        $out = [];
        foreach (FamilyTables::ALL as $table) {
            $out[$table] = Db::all("SELECT * FROM `{$table}` WHERE family_id = ? ORDER BY id", [$this->familyId()]);
        }
        return $out;
    }
}
