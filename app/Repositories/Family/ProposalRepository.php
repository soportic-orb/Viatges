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
        'proposal_run_id', 'kind', 'destination_key', 'destination_name', 'theme', 'theme_es', 'country', 'lat', 'lon', 'starts_on', 'ends_on',
        'transport_mode', 'travel_minutes', 'reason', 'reason_es', 'why_now', 'why_now_es', 'score', 'score_breakdown', 'total_cents', 'currency', 'total_is_estimate', 'flights', 'traveler_ids',
        'price_delta_cents', 'photo_id', 'status', 'discard_reason', 'planned_at', 'planned_by', 'composed_at', 'composition', 'compose_status', 'source_proposal_id', 'origin_family_id',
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
        // Les descartades «per més endavant» no compten: es poden tornar a proposar en un altre moment.
        $rows = Db::all(
            "SELECT destination_key, MAX(destination_name) AS name, status FROM proposals
             WHERE family_id = ? AND (status = 'saved' OR (status = 'discarded' AND COALESCE(discard_reason, '') <> 'later'))
             GROUP BY destination_key, status ORDER BY MAX(updated_at) DESC LIMIT " . max(1, min(200, $limit)),
            [$this->familyId()]
        );
        $out = ['saved' => [], 'discarded' => []];
        foreach ($rows as $r) {
            $out[$r['status']][] = ['key' => (string) $r['destination_key'], 'name' => (string) $r['name']];
        }
        return $out;
    }

    /**
     * Destinacions que la família ja farà («Genial, ho farem!») o que ja ha fet: no es tornen a proposar
     * en cap altre període, ni amb un altre tema.
     *
     * @return list<string> Claus de destinació
     */
    public function committedKeys(): array
    {
        $rows = Db::all(
            "SELECT destination_key FROM proposals WHERE family_id = ? AND planned_at IS NOT NULL AND status <> 'discarded'
             UNION SELECT destination_key FROM proposals WHERE family_id = ? AND status = 'discarded' AND discard_reason = 'been'
             UNION SELECT destination_key FROM trips_done WHERE family_id = ?",
            [$this->familyId(), $this->familyId(), $this->familyId()]
        );
        return array_values(array_unique(array_map(static fn (array $r): string => (string) $r['destination_key'], $rows)));
    }

    /**
     * Noms de les destinacions (els de les propostes o dels viatges fets).
     *
     * @param list<string> $keys
     * @return list<string>
     */
    public function namesFor(array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($keys), '?'));
        $rows = Db::all(
            "SELECT destination_key, MAX(destination_name) AS name FROM proposals WHERE family_id = ? AND destination_key IN ({$in}) GROUP BY destination_key
             UNION SELECT destination_key, MAX(destination_name) FROM trips_done WHERE family_id = ? AND destination_key IN ({$in}) GROUP BY destination_key",
            array_merge([$this->familyId()], $keys, [$this->familyId()], $keys)
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['destination_key']] ??= (string) $r['name'];
        }
        return array_values($out);
    }

    /**
     * Destinacions ja proposades (no descartades, encara vigents) en altres períodes de disponibilitat:
     * clau => temes (en català; '' per a la proposta general). Una destinació no es torna a proposar en un
     * altre període si no és amb un tema diferent.
     *
     * @return array<string, array{name: string, themes: list<string>}>
     */
    public function activeElsewhere(int $exceptWindowId, string $from): array
    {
        $rows = Db::all(
            "SELECT p.destination_key, p.destination_name, p.theme FROM proposals p
             LEFT JOIN proposal_runs r ON r.id = p.proposal_run_id AND r.family_id = p.family_id
             WHERE p.family_id = ? AND p.status <> 'discarded' AND p.ends_on >= ?
               AND (r.availability_window_id IS NULL OR r.availability_window_id <> ?)",
            [$this->familyId(), $from, $exceptWindowId]
        );
        $out = [];
        foreach ($rows as $r) {
            $key = (string) $r['destination_key'];
            $out[$key] ??= ['name' => (string) $r['destination_name'], 'themes' => []];
            $theme = trim((string) ($r['theme'] ?? ''));
            if (!in_array($theme, $out[$key]['themes'], true)) {
                $out[$key]['themes'][] = $theme;
            }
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

    /** En moure una proposta: esborra les noves (no guardades) de la mateixa destinació per a les mateixes dates. */
    public function deleteUnsavedSame(string $destinationKey, string $startsOn, string $endsOn, int $exceptId): int
    {
        return Db::query(
            "DELETE FROM proposals WHERE family_id = ? AND destination_key = ? AND starts_on = ? AND ends_on = ? AND status = 'new' AND id <> ?",
            [$this->familyId(), $destinationKey, $startsOn, $endsOn, $exceptId]
        )->rowCount();
    }

    /**
     * Destinacions descartades «per més endavant» en aquesta finestra: no es tornen a proposar per a
     * aquestes dates, però sí en altres períodes.
     *
     * @return list<string>
     */
    public function laterKeysForWindow(int $windowId): array
    {
        $rows = Db::all(
            "SELECT DISTINCT p.destination_key FROM proposals p JOIN proposal_runs r ON r.id = p.proposal_run_id AND r.family_id = p.family_id
             WHERE p.family_id = ? AND r.availability_window_id = ? AND p.status = 'discarded' AND p.discard_reason = 'later'",
            [$this->familyId(), $windowId]
        );
        return array_map(static fn (array $r): string => (string) $r['destination_key'], $rows);
    }

    /** @return list<array<string, mixed>> Propostes noves (no guardades) d'una finestra */
    public function unsavedForWindow(int $windowId): array
    {
        return Db::all(
            "SELECT p.* FROM proposals p JOIN proposal_runs r ON r.id = p.proposal_run_id AND r.family_id = p.family_id
             WHERE p.family_id = ? AND r.availability_window_id = ? AND p.status = 'new'",
            [$this->familyId(), $windowId]
        );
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

    /**
     * Propostes guardades futures calculades abans de $since, amb el període on són (per recalcular-les).
     *
     * @param list<int> $skip Ids ja intentats
     * @return list<array{id: int|string, window_id: int|string}>
     */
    public function savedToRefresh(string $today, string $since, array $skip, int $limit): array
    {
        $skip = array_values(array_map('intval', $skip)) ?: [0];
        return Db::all(
            "SELECT p.id, r.availability_window_id AS window_id FROM proposals p
             JOIN proposal_runs r ON r.id = p.proposal_run_id AND r.family_id = p.family_id
             JOIN availability_windows w ON w.id = r.availability_window_id AND w.family_id = p.family_id
             WHERE p.family_id = ? AND p.status = 'saved' AND p.starts_on > ? AND r.created_at < ?
               AND p.id NOT IN (" . implode(',', array_fill(0, count($skip), '?')) . ")
             ORDER BY p.starts_on LIMIT " . max(1, $limit),
            array_merge([$this->familyId(), $today, $since], $skip)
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
