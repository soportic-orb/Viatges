<?php

declare(strict_types=1);

namespace App\Services\Follow;

use App\Core\Config;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Core\Logger;
use App\Repositories\Family\AvailabilityWindowRepository;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ProposalRunRepository;
use App\Repositories\FamilyRepository;
use App\Services\Engine\Engine;
use App\Services\Queue\Queue;

/**
 * Escapades del divendres (F7). Per a cada família que ho té activat a les preferències:
 * si al calendari hi ha una finestra d'escapada que comença en els propers dies i encara no té
 * propostes, se'n generen i, quan l'execució acaba, s'envien les millors per correu als membres.
 * Si no hi ha cap finestra així, no s'envia res. Com a molt, una execució per família i setmana.
 */
final class WeeklyGetaways
{
    private const SETTING = 'getaways.weekly.last';

    /** @return array{families: int, started: int} */
    public function runAll(?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today', new \DateTimeZone('Europe/Madrid'));
        $last = $this->lastRuns();
        $out = ['families' => 0, 'started' => 0];
        foreach ((new FamilyRepository())->allActive() as $family) {
            $familyId = (int) $family['id'];
            // Una vegada per setmana com a molt (encara que la tasca s'executi a mà).
            if (isset($last[$familyId]) && $last[$familyId] > $today->modify('-6 days')->format('Y-m-d')) {
                continue;
            }
            try {
                $runId = FamilyContext::runAs($familyId, fn (): ?int => $this->startFor($today));
            } catch (\Throwable $e) {
                Logger::error('Escapades del divendres: error', ['family_id' => $familyId, 'error' => $e->getMessage()]);
                continue;
            }
            $out['families']++;
            if ($runId !== null) {
                $out['started']++;
                $last[$familyId] = $today->format('Y-m-d');
            }
        }
        Db::query('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [self::SETTING, json_encode($last)]);
        return $out;
    }

    /** Llança la generació per a la família activa si toca. Retorna l'execució o null. */
    public function startFor(\DateTimeImmutable $today): ?int
    {
        if (empty((new PreferencesRepository())->current()['getaway_weekly_email'])) {
            return null;
        }
        $from = $today->modify('+1 day')->format('Y-m-d');
        $to = $today->modify('+' . (int) Config::get('follow.getaway_lookahead_days', 8) . ' days')->format('Y-m-d');
        $proposals = new ProposalRepository();
        $runs = new ProposalRunRepository();
        foreach ((new AvailabilityWindowRepository())->between($from, $to) as $w) {
            if ($w['kind'] !== 'getaway' || $w['starts_on'] < $from || $w['starts_on'] > $to) {
                continue;
            }
            // Les propostes es generen soles en desar les dates (AutoProposals): el correu fa servir les que hi hagi.
            $active = $runs->activeForWindow((int) $w['id']);
            if ($active !== null) {
                // S'estan generant: el resum s'enviarà quan acabin.
                $state = ProposalRunRepository::state($active);
                $state['notify'] = 'weekly_getaway';
                $runs->update((int) $active['id'], ['state' => json_encode($state, JSON_UNESCAPED_UNICODE)]);
                return (int) $active['id'];
            }
            $latest = $runs->latestByWindow()[(int) $w['id']] ?? null;
            if ($latest !== null && $latest['status'] === 'done' && $proposals->keysForDates((string) $w['starts_on'], (string) $w['ends_on']) !== []) {
                return $this->sendDigest((int) $latest['id']) > 0 ? (int) $latest['id'] : null;
            }
            return (new Engine())->start((int) $w['id'], null, 'weekly_getaway');
        }
        return null;
    }

    /** Envia per correu les millors propostes d'una execució acabada (família activa). */
    public function sendDigest(int $runId): int
    {
        $familyId = FamilyContext::require()->familyId;
        $proposals = (new ProposalRepository())->forRun($runId);
        usort($proposals, static fn (array $a, array $b): int => (float) $b['score'] <=> (float) $a['score']);
        $top = array_slice($proposals, 0, (int) Config::get('follow.getaway_email_top', 3));
        if ($top === []) {
            return 0;
        }
        $base = (string) Config::get('app.url');
        $list = array_map(static fn (array $p): array => [
            'name' => (string) $p['destination_name'],
            'total_cents' => (int) $p['total_cents'],
            'is_estimate' => (bool) $p['total_is_estimate'],
            'reason' => (string) ($p['reason'] ?? ''),
            'reason_es' => (string) ($p['reason_es'] ?? ''),
            'url' => $base . '/propostes/' . (int) $p['id'],
        ], $top);
        $first = $top[0];
        $sent = 0;
        foreach ((new FamilyRepository())->members($familyId) as $m) {
            if (!(int) $m['is_active']) {
                continue;
            }
            Queue::push('mail.send', [
                'to' => (string) $m['email'],
                'subject' => 'Idees per a l\'escapada del :date',
                'subject_params' => ['date' => \App\Core\Lang::with((string) $m['locale'], static fn (): string => format_date((string) $first['starts_on'], false))],
                'locale' => (string) $m['locale'],
                'template' => 'weekly-getaways',
                'data' => ['name' => (string) $m['name'], 'startsOn' => (string) $first['starts_on'], 'endsOn' => (string) $first['ends_on'],
                    'proposals' => $list, 'url' => $base . '/escapades'],
            ], $familyId, 3);
            $sent++;
        }
        return $sent;
    }

    /** @return array<int, string> family_id => data de l'última execució */
    private function lastRuns(): array
    {
        $row = Db::first('SELECT value FROM settings WHERE `key` = ?', [self::SETTING]);
        $data = $row !== null ? json_decode((string) $row['value'], true) : [];
        return is_array($data) ? array_map('strval', $data) : [];
    }
}
