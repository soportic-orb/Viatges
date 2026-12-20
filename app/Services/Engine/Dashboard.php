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
            $props = [];
            foreach ($byDates[$w['starts_on'] . '|' . $w['ends_on']] ?? [] as $p) {
                if ($p['kind'] !== $w['kind'] || ($maxCents !== null && (int) $p['total_cents'] > $maxCents)) {
                    continue;
                }
                $props[] = $p;
            }
            $out[] = ['window' => $w, 'run' => $run, 'cards' => $props,
                'running' => $run !== null && in_array($run['status'], ['pending', 'running'], true)];
            if (count($out) >= $limitWindows) {
                break;
            }
        }
        // Totes les targetes de totes les finestres amb dues consultes (línies i fotos).
        $cards = [];
        foreach (ProposalPresenter::cards(array_merge([], ...array_column($out, 'cards')), $this->items) as $card) {
            $cards[$card['id']] = $card;
        }
        foreach ($out as &$group) {
            $group['cards'] = array_map(static fn (array $p): array => $cards[(int) $p['id']], $group['cards']);
        }
        unset($group);
        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function saved(): array
    {
        return ProposalPresenter::cards($this->proposals->saved(date('Y-m-d')), $this->items);
    }

    /** @return list<array<string, mixed>> */
    public function discarded(): array
    {
        return ProposalPresenter::cards($this->proposals->discarded(), $this->items);
    }
}
