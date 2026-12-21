<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Core\FamilyContext;
use App\Core\Logger;
use App\Repositories\Family\AvailabilityWindowRepository;
use App\Repositories\FamilyRepository;

/**
 * Generació automàtica de propostes per a les finestres del calendari.
 *
 * - En desar dates, es llança el motor per a les finestres noves (o amb dates canviades), fins a
 *   `engine.auto.on_save` per desada perquè marcar molts caps de setmana de cop no buidi les quotes.
 * - Cada dia, la tasca `proposals.auto` completa les finestres que encara no han tingut cap
 *   execució (fins a `engine.auto.per_family_day` per família), de la més propera a la més llunyana.
 */
final class AutoProposals
{
    public static function enabled(): bool
    {
        return (bool) Config::get('engine.auto.enabled', true);
    }

    /**
     * Llança la generació per a les finestres indicades de la família activa (les més properes primer).
     *
     * @param list<int> $windowIds
     * @return int Execucions llançades
     */
    public function onSaved(array $windowIds, ?int $userId): int
    {
        if (!self::enabled() || $windowIds === []) {
            return 0;
        }
        $repo = new AvailabilityWindowRepository();
        $today = date('Y-m-d');
        $horizon = (new \DateTimeImmutable('today'))->modify('+' . self::horizonDays() . ' days')->format('Y-m-d');
        $windows = [];
        foreach (array_unique($windowIds) as $id) {
            $w = $repo->find((int) $id);
            if ($w !== null && (string) $w['ends_on'] >= $today && (string) $w['starts_on'] <= $horizon) {
                $windows[] = $w;
            }
        }
        usort($windows, static fn (array $a, array $b): int => strcmp((string) $a['starts_on'], (string) $b['starts_on']));
        $started = 0;
        $engine = new Engine();
        foreach (array_slice($windows, 0, max(0, (int) Config::get('engine.auto.on_save', 3))) as $w) {
            if ($engine->start((int) $w['id'], $userId) !== null) {
                $started++;
            }
        }
        return $started;
    }

    /**
     * Tasca diària: per a cada família activa, llança les finestres sense cap execució.
     *
     * @return array{families: int, started: int}
     */
    public function runAll(): array
    {
        $out = ['families' => 0, 'started' => 0];
        if (!self::enabled()) {
            return $out;
        }
        foreach ((new FamilyRepository())->allActive() as $family) {
            $familyId = (int) $family['id'];
            try {
                $started = FamilyContext::runAs($familyId, fn (): int => $this->startPending());
            } catch (\Throwable $e) {
                Logger::error('Propostes automàtiques: error', ['family_id' => $familyId, 'error' => $e->getMessage()]);
                continue;
            }
            $out['families']++;
            $out['started'] += $started;
        }
        return $out;
    }

    /** Finestres de la família activa sense cap execució, fins al límit diari. */
    public function startPending(): int
    {
        $today = new \DateTimeImmutable('today');
        $pending = (new AvailabilityWindowRepository())->withoutRuns(
            $today->format('Y-m-d'),
            $today->modify('+' . self::horizonDays() . ' days')->format('Y-m-d'),
            max(1, (int) Config::get('engine.auto.per_family_day', 3)),
        );
        $engine = new Engine();
        $started = 0;
        foreach ($pending as $w) {
            if ($engine->start((int) $w['id'], null) !== null) {
                $started++;
            }
        }
        return $started;
    }

    private static function horizonDays(): int
    {
        return max(1, (int) Config::get('engine.auto.horizon_days', 365));
    }
}
