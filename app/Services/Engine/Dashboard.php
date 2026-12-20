<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Repositories\Family\AvailabilityWindowRepository;
use App\Repositories\Family\ProposalItemRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ProposalRunRepository;

/**
 * Agrupa per finestra de disponibilitat les propostes i l'estat del motor de la família activa
 * (tauler i escapades).
 */
final class Dashboard
{
    public function __construct(
        private readonly AvailabilityWindowRepository $windows = new AvailabilityWindowRepository(),
        private readonly ProposalRunRepository $runs = new ProposalRunRepository(),
        private readonly ProposalRepository $proposals = new ProposalRepository(),
        private readonly ProposalItemRepository $items = new ProposalItemRepository(),
    ) {
    }

    /**
     * @param 'trip'|'getaway'|null $kind
     * @return list<array{window: array<string, mixed>, run: ?array<string, mixed>, cards: list<array<string, mixed>>, running: bool}>
     */
    public function windows(?string $kind, ?int $maxCents = null, int $limitWindows = 100): array
    {
        $today = date('Y-m-d');
        $runs = $this->runs->latestByWindow();
        $byDates = $this->proposals->activeByDates($today);
        $out = [];
        foreach ($this->windows->between($today, '9999-12-31') as $w) {
            if ($kind !== null && $w['kind'] !== $kind) {
                continue;
            }
            $run = $runs[(int) $w['id']] ?? null;
            $cards = [];
            foreach ($byDates[$w['starts_on'] . '|' . $w['ends_on']] ?? [] as $p) {
                if ($p['kind'] !== $w['kind'] || ($maxCents !== null && (int) $p['total_cents'] > $maxCents)) {
                    continue;
                }
                $cards[] = $this->card($p);
            }
            $out[] = ['window' => $w, 'run' => $run, 'cards' => $cards,
                'running' => $run !== null && in_array($run['status'], ['pending', 'running'], true)];
            if (count($out) >= $limitWindows) {
                break;
            }
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function saved(): array
    {
        return array_map(fn (array $p): array => $this->card($p), $this->proposals->saved(date('Y-m-d')));
    }

    /** @return list<array<string, mixed>> */
    public function discarded(): array
    {
        return array_map(fn (array $p): array => $this->card($p), $this->proposals->discarded());
    }

    /** @return array<string, mixed> */
    private function card(array $p): array
    {
        return ProposalPresenter::card($p, $this->items->forProposal((int) $p['id']));
    }
}
