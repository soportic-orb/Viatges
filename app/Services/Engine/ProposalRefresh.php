<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Core\Logger;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ProposalRunRepository;
use App\Repositories\FamilyRepository;
use App\Services\AuditLog;
use App\Services\Providers\CallContext;
use App\Services\Quota\SpendingService;
use App\Services\Queue\Queue;

/**
 * Refer totes les propostes vigents (0.12.0), demanat des del panell de superadmin i fet de nit.
 *
 * - Períodes futurs que ja tenien propostes: el motor es torna a executar (les propostes noves se
 *   substitueixen; les guardades es mantenen).
 * - Propostes guardades (també les de «Genial, ho farem!»): es recalculen al mateix període com en
 *   «moure», amb la mateixa destinació i tema; conserven l'id, els vots, les comparticions i la vigilància.
 * - Fora de temporada (0.15.0): abans de refer un període o una guardada, Claude Haiku (`SeasonCheck`) mira
 *   si la proposta encara té sentit en aquella època. Les noves i les guardades que no en tenen s'esborren
 *   (decisió de l'usuari), amb els seus vots i comparticions, i queda escrit a audit_log. Les de «Genial,
 *   ho farem!» es mantenen sempre. Si Claude no respon, la proposta es manté.
 *
 * La feina `proposals.refresh` comença cada nit a la franja configurada i va llançant execucions poc a poc
 * (com a molt `parallel` alhora, `per_night` per nit). S'atura si el pressupost de Claude s'esgota i
 * continua la nit següent. L'estat és a `settings` (només ids i comptadors, cap dada personal).
 */
final class ProposalRefresh
{
    public const SETTING = 'proposals.refresh';
    public const JOB = 'proposals.refresh';
    /** Cada quant es torna a mirar si es pot llançar una altra execució. */
    public const STEP_SECONDS = 300;

    private ?SeasonCheck $seasons = null;

    /** @return array<string, mixed>|null Estat de la petició en curs o de l'última acabada */
    public function state(): ?array
    {
        $row = Db::first('SELECT value FROM settings WHERE `key` = ?', [self::SETTING]);
        $data = $row !== null ? json_decode((string) $row['value'], true) : null;
        return is_array($data) ? $data : null;
    }

    public function active(): bool
    {
        $state = $this->state();
        return $state !== null && empty($state['finished_at']) && empty($state['cancelled_at']);
    }

    /** Programa el refet per a la nit. Torna false si ja n'hi ha un en curs. */
    public function request(?int $userId): bool
    {
        if ($this->active()) {
            return false;
        }
        $now = (string) (Db::first('SELECT NOW() AS n')['n'] ?? gmdate('Y-m-d H:i:s'));
        $this->save([
            'requested_at' => $now,
            'requested_by' => $userId,
            'windows_done' => 0,
            'proposals_done' => 0,
            'removed' => 0,
            'tried' => [],
            'inflight' => [],
            'night' => null,
            'night_started' => 0,
            'stopped' => null,
            'finished_at' => null,
            'cancelled_at' => null,
        ]);
        return true;
    }

    public function cancel(): bool
    {
        $state = $this->state();
        if (!$this->active() || $state === null) {
            return false;
        }
        $state['cancelled_at'] = gmdate('Y-m-d H:i:s');
        $this->save($state);
        return true;
    }

    /**
     * Resum per al panell: pendents (per tipus), fets i el darrer motiu d'aturada.
     *
     * @return array<string, mixed>|null
     */
    public function progress(): ?array
    {
        $state = $this->state();
        if ($state === null) {
            return null;
        }
        $pending = ['windows' => 0, 'proposals' => 0];
        if ($this->active()) {
            $pending = $this->pendingCounts($state);
        }
        return [
            'active' => $this->active(),
            'requested_at' => $state['requested_at'],
            'finished_at' => $state['finished_at'] ?? null,
            'cancelled_at' => $state['cancelled_at'] ?? null,
            'windows_done' => (int) ($state['windows_done'] ?? 0),
            'proposals_done' => (int) ($state['proposals_done'] ?? 0),
            'removed' => (int) ($state['removed'] ?? 0),
            'pending_windows' => $pending['windows'],
            'pending_proposals' => $pending['proposals'],
            'inflight' => count((array) ($state['inflight'] ?? [])),
            'night_started' => (int) ($state['night_started'] ?? 0),
            'per_night' => self::perNight(),
            'stopped' => $state['stopped'] ?? null,
        ];
    }

    /**
     * Un pas de la feina nocturna: llança execucions fins al límit i diu si cal tornar-hi.
     *
     * @return array{continue: bool, started: int, reason: ?string}
     */
    public function tick(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $state = $this->state();
        if ($state === null || !$this->active()) {
            return ['continue' => false, 'started' => 0, 'reason' => null];
        }
        if (!self::isNight($now)) {
            return ['continue' => false, 'started' => 0, 'reason' => 'day'];
        }
        // Comptador de la nit: es reinicia en una nit nova.
        $night = $now->format('Y-m-d');
        if (($state['night'] ?? null) !== $night) {
            $state['night'] = $night;
            $state['night_started'] = 0;
            $state['stopped'] = null;
        }
        $state['inflight'] = $this->stillRunning((array) ($state['inflight'] ?? []));

        if ((new SpendingService())->denialReason('claude') !== null) {
            return $this->pause($state, 'budget');
        }
        if ((int) $state['night_started'] >= self::perNight()) {
            return $this->pause($state, 'night_limit');
        }

        $started = 0;
        $free = self::parallel() - count($state['inflight']);
        $left = self::perNight() - (int) $state['night_started'];
        $families = (new FamilyRepository())->allActive();
        foreach ($families as $family) {
            if ($free <= 0 || $left <= 0) {
                break;
            }
            $familyId = (int) $family['id'];
            try {
                $launched = FamilyContext::runAs($familyId, fn (): array => $this->launch($state, min($free, $left)));
            } catch (\Throwable $e) {
                Logger::error('Refer propostes: error', ['family_id' => $familyId, 'error' => $e->getMessage()]);
                continue;
            }
            foreach ($launched as [$kind, $runId, $proposalId]) {
                if ($kind === 'removed') {
                    // Esborrada per fora de temporada: no gasta cap execució del motor.
                    $state['removed'] = (int) ($state['removed'] ?? 0) + 1;
                    if ($proposalId !== null) {
                        $state['tried'][] = $proposalId;
                    }
                    continue;
                }
                if ($runId > 0) {
                    $state['inflight'][] = ['family_id' => $familyId, 'run_id' => $runId];
                }
                if ($kind === 'window') {
                    $state['windows_done'] = (int) $state['windows_done'] + 1;
                } else {
                    $state['tried'][] = $proposalId;
                    $state['proposals_done'] = (int) $state['proposals_done'] + 1;
                }
                $state['night_started'] = (int) $state['night_started'] + 1;
                $started++;
                $free--;
                $left--;
            }
        }

        if ($started === 0 && $state['inflight'] === [] && $this->pendingCounts($state) === ['windows' => 0, 'proposals' => 0]) {
            $state['finished_at'] = gmdate('Y-m-d H:i:s');
            $this->save($state);
            Logger::log('info', 'Refer propostes: acabat', ['windows' => $state['windows_done'], 'proposals' => $state['proposals_done']], 'engine');
            return ['continue' => false, 'started' => 0, 'reason' => 'finished'];
        }
        $this->save($state);
        return ['continue' => true, 'started' => $started, 'reason' => null];
    }

    /** Encua el pas següent si no n'hi ha cap de pendent. */
    public static function scheduleNext(int $delay): ?int
    {
        $pending = Db::first("SELECT 1 FROM jobs WHERE type = ? AND status = 'pending' LIMIT 1", [self::JOB]);
        return $pending === null ? Queue::push(self::JOB, [], null, 1, $delay, 8) : null;
    }

    /**
     * Llança, per a la família activa, primer els períodes i després les propostes guardades.
     *
     * @param array<string, mixed> $state
     * @return list<array{0: string, 1: int, 2: ?int}> [tipus, execució, proposta]
     */
    private function launch(array $state, int $max): array
    {
        $today = self::today();
        $since = (string) $state['requested_at'];
        $engine = new Engine();
        $proposals = new ProposalRepository();
        $out = [];
        $runs = 0;
        foreach ((new ProposalRunRepository())->windowsToRefresh($today, $since, $max) as $w) {
            // Les noves fora de temporada s'esborren encara que l'execució nova fallés.
            foreach ($proposals->unsavedForWindow((int) $w['id']) as $p) {
                if ($this->removeIfOutOfSeason($p)) {
                    $out[] = ['removed', 0, null];
                }
            }
            $runId = $engine->start((int) $w['id'], null);
            if ($runId !== null) {
                $out[] = ['window', $runId, null];
                $runs++;
            }
        }
        if ($runs >= $max) {
            return $out;
        }
        $tried = array_map('intval', (array) ($state['tried'] ?? []));
        // Se'n demanen de més: les que s'esborren no gasten execució.
        foreach ($proposals->savedToRefresh($today, $since, $tried, ($max - $runs) * 4) as $row) {
            if ($runs >= $max) {
                break;
            }
            $p = $proposals->find((int) $row['id']);
            if ($p !== null && $this->removeIfOutOfSeason($p)) {
                $out[] = ['removed', 0, (int) $row['id']];
                continue;
            }
            $runId = $engine->startMove((int) $row['id'], (int) $row['window_id'], null);
            $out[] = ['proposal', (int) ($runId ?? 0), (int) $row['id']];
            $runs++;
        }
        return $out;
    }

    /**
     * Esborra la proposta si és fora de temporada. Mai les de «Genial, ho farem!» ni les descartades.
     *
     * @param array<string, mixed> $p Fila de proposals (família activa)
     */
    private function removeIfOutOfSeason(array $p): bool
    {
        if (!empty($p['planned_at']) || !in_array($p['status'], ['new', 'saved'], true)) {
            return false;
        }
        $familyId = FamilyContext::require()->familyId;
        $this->seasons ??= new SeasonCheck();
        if ($this->seasons->inSeason($p, new CallContext($familyId, CallContext::PURPOSE_PROPOSAL)) !== false) {
            return false;
        }
        if (!(new ProposalRepository())->delete((int) $p['id'])) {
            return false;
        }
        AuditLog::record('proposal.out_of_season_deleted', 'proposal', (int) $p['id'], [
            'destination_key' => (string) $p['destination_key'], 'status' => (string) $p['status'],
            'starts_on' => (string) $p['starts_on'],
        ], $familyId);
        return true;
    }

    /**
     * @param array<string, mixed> $state
     * @return array{windows: int, proposals: int}
     */
    private function pendingCounts(array $state): array
    {
        $out = ['windows' => 0, 'proposals' => 0];
        $today = self::today();
        $since = (string) $state['requested_at'];
        $tried = array_map('intval', (array) ($state['tried'] ?? []));
        foreach ((new FamilyRepository())->allActive() as $family) {
            [$w, $p] = FamilyContext::runAs((int) $family['id'], static fn (): array => [
                count((new ProposalRunRepository())->windowsToRefresh($today, $since, 1000)),
                count((new ProposalRepository())->savedToRefresh($today, $since, $tried, 1000)),
            ]);
            $out['windows'] += $w;
            $out['proposals'] += $p;
        }
        return $out;
    }

    /**
     * @param list<array{family_id: int, run_id: int}> $inflight
     * @return list<array{family_id: int, run_id: int}>
     */
    private function stillRunning(array $inflight): array
    {
        $out = [];
        foreach ($inflight as $item) {
            $run = FamilyContext::runAs((int) $item['family_id'], static fn (): ?array => (new ProposalRunRepository())->find((int) $item['run_id']));
            if ($run !== null && in_array($run['status'], ['pending', 'running'], true)) {
                $out[] = ['family_id' => (int) $item['family_id'], 'run_id' => (int) $item['run_id']];
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $state
     * @return array{continue: bool, started: int, reason: string}
     */
    private function pause(array $state, string $reason): array
    {
        $state['stopped'] = $reason;
        $this->save($state);
        return ['continue' => false, 'started' => 0, 'reason' => $reason];
    }

    /** @param array<string, mixed> $state */
    private function save(array $state): void
    {
        Db::query('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [self::SETTING, json_encode($state, JSON_UNESCAPED_UNICODE)]);
    }

    public static function isNight(\DateTimeImmutable $now): bool
    {
        $hour = (int) $now->setTimezone(new \DateTimeZone('Europe/Madrid'))->format('G');
        return $hour >= self::startHour() && $hour < self::endHour();
    }

    public static function startHour(): int
    {
        return max(0, min(23, (int) Config::get('engine.refresh.start_hour', 1)));
    }

    public static function endHour(): int
    {
        return max(self::startHour() + 1, min(24, (int) Config::get('engine.refresh.end_hour', 6)));
    }

    public static function perNight(): int
    {
        return max(1, (int) Config::get('engine.refresh.per_night', 20));
    }

    private static function parallel(): int
    {
        return max(1, (int) Config::get('engine.refresh.parallel', 2));
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    }
}
