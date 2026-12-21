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

    /**
     * Finestres futures que ja havien tingut propostes i que no s'han tornat a calcular des de $since
     * (per refer-les amb el motor actual). Les més properes primer.
     *
     * @return list<array<string, mixed>>
     */
    public function windowsToRefresh(string $today, string $since, int $limit): array
    {
        return Db::all(
            "SELECT w.id, w.starts_on, w.ends_on FROM availability_windows w
             WHERE w.family_id = ? AND w.starts_on > ?
               AND EXISTS (SELECT 1 FROM proposal_runs r WHERE r.family_id = w.family_id AND r.availability_window_id = w.id)
               AND NOT EXISTS (SELECT 1 FROM proposal_runs r WHERE r.family_id = w.family_id AND r.availability_window_id = w.id
                                 AND (r.created_at >= ? OR r.status IN ('pending', 'running')))
             ORDER BY w.starts_on LIMIT " . max(1, $limit),
            [$this->familyId(), $today, $since]
        );
    }

    /** @return array<string, mixed> Estat intermedi descodificat */
    public static function state(array $run): array
    {
        return is_string($run['state'] ?? null) ? (json_decode($run['state'], true) ?: []) : (array) ($run['state'] ?? []);
    }
}
