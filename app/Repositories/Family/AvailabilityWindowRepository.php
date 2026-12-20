<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/** Finestres de disponibilitat (calendari) de la família activa. */
final class AvailabilityWindowRepository extends FamilyScopedRepository
{
    protected string $table = 'availability_windows';
    protected array $columns = ['starts_on', 'ends_on', 'kind', 'trip_type', 'transport_modes', 'note', 'created_by'];
    protected string $orderBy = 'starts_on, ends_on, id';

    /**
     * Finestres que toquen l'interval [from, to].
     *
     * @return list<array<string, mixed>>
     */
    public function between(string $from, string $to): array
    {
        return Db::all(
            'SELECT * FROM availability_windows WHERE family_id = ? AND ends_on >= ? AND starts_on <= ? ORDER BY starts_on, ends_on, id',
            [$this->familyId(), $from, $to]
        );
    }

    /** Cert si hi ha alguna finestra que se solapa amb [start, end] (opcionalment, excepte una). */
    public function overlaps(string $start, string $end, ?int $exceptId = null): bool
    {
        return Db::first(
            'SELECT id FROM availability_windows WHERE family_id = ? AND ends_on >= ? AND starts_on <= ? AND id <> ? LIMIT 1',
            [$this->familyId(), $start, $end, $exceptId ?? 0]
        ) !== null;
    }
}
