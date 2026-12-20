<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/** Propostes de la família activa. */
final class ProposalRepository extends FamilyScopedRepository
{
    protected string $table = 'proposals';
    protected array $columns = [
        'proposal_run_id', 'kind', 'destination_key', 'destination_name', 'country', 'lat', 'lon', 'starts_on', 'ends_on',
        'transport_mode', 'travel_minutes', 'reason', 'reason_es', 'score', 'score_breakdown', 'total_cents', 'currency', 'total_is_estimate',
        'price_delta_cents', 'photo_id', 'status', 'composed_at', 'composition', 'compose_status', 'source_proposal_id', 'origin_family_id',
    ];
    protected string $orderBy = 'score DESC, id';

    /** @return list<array<string, mixed>> */
    public function forRun(int $runId): array
    {
        return $this->findBy(['proposal_run_id' => $runId]);
    }

    /** @return list<array<string, mixed>> Propostes vigents (no descartades) per data d'inici */
    public function upcoming(int $limit = 30): array
    {
        return Db::all(
            "SELECT * FROM proposals WHERE family_id = ? AND status <> 'discarded' AND ends_on >= CURDATE()
             ORDER BY starts_on, score DESC LIMIT " . max(1, min(200, $limit)),
            [$this->familyId()]
        );
    }

    /**
     * Historial resumit per a la descoberta: claus i noms de destinacions guardades i descartades.
     *
     * @return array{saved: list<array{key: string, name: string}>, discarded: list<array{key: string, name: string}>}
     */
    public function history(int $limit = 40): array
    {
        $rows = Db::all(
            "SELECT destination_key, MAX(destination_name) AS name, status FROM proposals
             WHERE family_id = ? AND status IN ('saved', 'discarded')
             GROUP BY destination_key, status ORDER BY MAX(updated_at) DESC LIMIT " . max(1, min(200, $limit)),
            [$this->familyId()]
        );
        $out = ['saved' => [], 'discarded' => []];
        foreach ($rows as $r) {
            $out[$r['status']][] = ['key' => (string) $r['destination_key'], 'name' => (string) $r['name']];
        }
        return $out;
    }

    /** Claus de destinació ja proposades (no descartades) per a les mateixes dates: evita duplicats. */
    public function keysForDates(string $startsOn, string $endsOn): array
    {
        $rows = Db::all(
            "SELECT DISTINCT destination_key FROM proposals WHERE family_id = ? AND starts_on = ? AND ends_on = ? AND status <> 'discarded'",
            [$this->familyId(), $startsOn, $endsOn]
        );
        return array_map(static fn (array $r): string => (string) $r['destination_key'], $rows);
    }

    /** Esborra les propostes noves (no guardades) d'execucions anteriors de la mateixa finestra. */
    public function deleteUnsavedForWindow(int $windowId, int $exceptRunId): int
    {
        return Db::query(
            "DELETE p FROM proposals p JOIN proposal_runs r ON r.id = p.proposal_run_id AND r.family_id = p.family_id
             WHERE p.family_id = ? AND r.availability_window_id = ? AND r.id <> ? AND p.status = 'new'",
            [$this->familyId(), $windowId, $exceptRunId]
        )->rowCount();
    }

    /**
     * Propostes no descartades de les finestres futures, agrupades per dates («inici|fi»).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function activeByDates(string $from): array
    {
        $rows = Db::all(
            "SELECT * FROM proposals WHERE family_id = ? AND status <> 'discarded' AND ends_on >= ?
             ORDER BY starts_on, status = 'saved' DESC, score DESC, id",
            [$this->familyId(), $from]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[$r['starts_on'] . '|' . $r['ends_on']][] = $r;
        }
        return $out;
    }

    /** @return list<array<string, mixed>> Propostes guardades vigents */
    public function saved(string $from): array
    {
        return Db::all(
            "SELECT * FROM proposals WHERE family_id = ? AND status = 'saved' AND ends_on >= ? ORDER BY starts_on, score DESC",
            [$this->familyId(), $from]
        );
    }

    /** @return list<array<string, mixed>> Propostes guardades que ja han començat (per marcar-les com a fetes) */
    public function pastSaved(string $today, int $limit = 20): array
    {
        return Db::all(
            "SELECT * FROM proposals WHERE family_id = ? AND status = 'saved' AND starts_on <= ? ORDER BY starts_on DESC LIMIT " . max(1, min(200, $limit)),
            [$this->familyId(), $today]
        );
    }

    /** @return list<array<string, mixed>> Propostes descartades (per poder-les recuperar) */
    public function discarded(int $limit = 30): array
    {
        return Db::all(
            "SELECT * FROM proposals WHERE family_id = ? AND status = 'discarded' AND ends_on >= CURDATE()
             ORDER BY updated_at DESC LIMIT " . max(1, min(200, $limit)),
            [$this->familyId()]
        );
    }

    /** @return list<array{destination_key: string, destination_name: string, lat: float, lon: float}> Destinacions vigents (per a la vista d'activitats) */
    public function destinations(): array
    {
        return Db::all(
            "SELECT destination_key, MAX(destination_name) AS destination_name, AVG(lat) AS lat, AVG(lon) AS lon
             FROM proposals WHERE family_id = ? AND status <> 'discarded' AND ends_on >= CURDATE() AND lat IS NOT NULL
             GROUP BY destination_key ORDER BY MIN(starts_on)",
            [$this->familyId()]
        );
    }
}
