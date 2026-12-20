<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/** Execucions del motor de la família activa. */
final class ProposalRunRepository extends FamilyScopedRepository
{
    protected string $table = 'proposal_runs';
    protected array $columns = [
        'availability_window_id', 'status', 'phase', 'progress', 'job_id', 'state', 'notice', 'error',
        'requested_by', 'started_at', 'finished_at',
    ];
    protected string $orderBy = 'id DESC';

    /** Execució encara activa (pendent o en marxa) per a una finestra. */
    public function activeForWindow(int $windowId): ?array
    {
        return Db::first(
            "SELECT * FROM proposal_runs WHERE family_id = ? AND availability_window_id = ? AND status IN ('pending', 'running')
             ORDER BY id DESC LIMIT 1",
            [$this->familyId(), $windowId]
        );
    }

    /** Última execució de cada finestra (per mostrar-ne l'estat al calendari). */
    public function latestByWindow(): array
    {
        $rows = Db::all(
            'SELECT r.* FROM proposal_runs r
             JOIN (SELECT availability_window_id, MAX(id) AS id FROM proposal_runs WHERE family_id = ? GROUP BY availability_window_id) l
               ON l.id = r.id
             WHERE r.family_id = ?',
            [$this->familyId(), $this->familyId()]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['availability_window_id']] = $row;
        }
        return $out;
    }

    /** @return array<string, mixed> Estat intermedi descodificat */
    public static function state(array $run): array
    {
        return is_string($run['state'] ?? null) ? (json_decode($run['state'], true) ?: []) : (array) ($run['state'] ?? []);
    }
}
