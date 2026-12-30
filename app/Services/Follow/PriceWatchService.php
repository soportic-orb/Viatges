<?php

declare(strict_types=1);

namespace App\Services\Follow;

use App\Core\Config;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Core\Logger;
use App\Core\Mailer;
use App\Providers\Flights\FlightQuery;
use App\Providers\Hotels\HotelQuery;
use App\Repositories\DestinationRepository;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\PriceHistoryRepository;
use App\Repositories\Family\PriceWatchRepository;
use App\Repositories\Family\ProposalItemRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ProposalRunRepository;
use App\Services\Engine\EngineProfile;
use App\Services\Providers\CallContext;
use App\Services\Travel\ProposalTravelers;
use App\Services\Travel\TravelData;

/**
 * Vigilància diària de preus de les propostes guardades (F7).
 *
 * Torna a consultar els vols i l'allotjament (amb la quota de reserva per a alertes), desa l'historial,
 * actualitza el total i avisa per correu cada usuari que vigila la proposta quan el total baixa com a mínim
 * el seu llindar respecte del preu de referència, o quan l'allotjament recomanat deixa d'estar disponible.
 * Només s'avisa amb preus consultats de debò: amb preus estimats (quota esgotada o proveïdor caigut) no.
 */
final class PriceWatchService
{
    public function __construct(private readonly TravelData $travel = new TravelData())
    {
    }

    /** @return array{families: int, checked: int, alerts: int} */
    public function runAll(?string $today = null): array
    {
        $today ??= (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
        $totals = ['families' => 0, 'checked' => 0, 'alerts' => 0];
        foreach (PriceWatchRepository::familiesWithActiveWatches() as $familyId) {
            try {
                $r = FamilyContext::runAs($familyId, fn (): array => $this->runFamily($today));
                $totals['families']++;
                $totals['checked'] += $r['checked'];
                $totals['alerts'] += $r['alerts'];
            } catch (\Throwable $e) {
                // Una família amb problemes no pot aturar la resta.
                Logger::error('Vigilància de preus fallida', ['family_id' => $familyId, 'error' => $e->getMessage()]);
            }
        }
        return $totals;
    }

    /** @return array{checked: int, alerts: int} Feina d'una família (cal família activa) */
    public function runFamily(string $today): array
    {
        $watches = new PriceWatchRepository();
        $watches->deactivateStale($today);
        $limit = max(1, (int) Config::get('follow.price_watch_max_per_family', 10));
        $checked = 0;
        $alerts = 0;
        foreach (array_slice($watches->proposalsToCheck($today), 0, $limit) as $proposalId) {
            $alerts += $this->check($proposalId);
            $checked++;
        }
        return ['checked' => $checked, 'alerts' => $alerts];
    }

    /** Comprova una proposta de la família activa. Retorna el nombre de correus enviats. */
    public function check(int $proposalId): int
    {
        $proposals = new ProposalRepository();
        $itemsRepo = new ProposalItemRepository();
        $p = $proposals->find($proposalId);
        if ($p === null) {
            return 0;
        }
        $ctx = new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_ALERT);
        $params = $this->params($p);
        $items = $itemsRepo->forProposal($proposalId);
        $now = gmdate('Y-m-d H:i:s');
        $fresh = true;      // tots els preus revisats s'han consultat ara (no són estimacions)
        $repriced = [];     // item_id => [price_cents, is_available]

        // Vols (els altres mitjans de transport són estimacions que no canvien d'un dia per l'altre).
        foreach ($items as $it) {
            if ($it['kind'] !== 'transport' || $p['transport_mode'] !== 'plane' || $params['origins'] === [] || $params['iata'] === null) {
                continue;
            }
            $res = $this->travel->flights(new FlightQuery($params['origins'], [$params['iata']], (string) $p['starts_on'], (string) $p['ends_on'],
                $params['adults'], $params['ages']), $ctx);
            $offer = $res->data['offers'][0] ?? null;
            if ($res->isEstimate || $offer === null) {
                $fresh = $fresh && !$res->isEstimate && $offer !== null;
                continue;
            }
            $repriced[(int) $it['id']] = [(int) $offer['price_cents'], true];
        }

        // Allotjament: es busca cada opció de la proposta entre els resultats actuals.
        $lodging = array_values(array_filter($items, static fn (array $it): bool => $it['kind'] === 'lodging'));
        if ($lodging !== []) {
            $res = $this->travel->hotels(new HotelQuery((string) $p['destination_name'], (string) $p['starts_on'], (string) $p['ends_on'],
                $params['adults'], $params['ages'], $params['rentals'], 'EUR',
                $p['lat'] !== null ? (float) $p['lat'] : null, $p['lon'] !== null ? (float) $p['lon'] : null), $ctx);
            if ($res->isEstimate || !$res->hasData()) {
                $fresh = false;
            } else {
                $found = [];
                foreach ((array) ($res->data['hotels'] ?? []) as $h) {
                    if (isset($h['name'], $h['total_cents'])) {
                        $found[mb_strtolower(trim((string) $h['name']))] = (int) $h['total_cents'];
                    }
                }
                foreach ($lodging as $it) {
                    $key = mb_strtolower(trim((string) $it['title']));
                    $repriced[(int) $it['id']] = isset($found[$key]) ? [$found[$key], true] : [null, false];
                }
            }
        }

        // Desa les línies, l'historial i el total nou.
        $history = new PriceHistoryRepository();
        $total = 0;
        foreach ($items as $it) {
            $id = (int) $it['id'];
            $price = $it['price_cents'] !== null ? (int) $it['price_cents'] : null;
            if (isset($repriced[$id])) {
                [$newPrice, $available] = $repriced[$id];
                $update = ['availability_status' => $available ? 'available' : 'unavailable', 'availability_checked_at' => $now];
                if ($newPrice !== null) {
                    $update += ['price_cents' => $newPrice, 'price_kind' => 'consulted', 'consulted_at' => $now];
                    $price = $newPrice;
                }
                $itemsRepo->update($id, $update);
                $history->insert(['proposal_id' => $proposalId, 'item_id' => $id, 'price_cents' => $newPrice,
                    'is_estimate' => false, 'is_available' => $available, 'checked_at' => $now]);
            }
            if ($it['kind'] === 'transport' || ($it['kind'] === 'lodging' && !empty($it['data']['included_in_total']))) {
                $total += (int) $price;
            }
        }
        $isEstimate = !$fresh || $this->hasEstimatedLines($items, $repriced);
        $history->insert(['proposal_id' => $proposalId, 'item_id' => null, 'price_cents' => $total,
            'is_estimate' => !$fresh, 'is_available' => true, 'checked_at' => $now]);
        $proposals->update($proposalId, [
            'total_cents' => $total,
            'total_is_estimate' => $isEstimate,
            'price_delta_cents' => $total - (int) $p['total_cents'],
        ]);

        return $this->notify($p, $total, $fresh, $this->recommendedUnavailable($p, $items, $repriced), $now);
    }

    /**
     * Envia els avisos que toquen a cada usuari que vigila la proposta.
     *
     * @param array<string, mixed> $p
     */
    private function notify(array $p, int $total, bool $fresh, ?string $unavailableName, string $now): int
    {
        $watches = new PriceWatchRepository();
        $sent = 0;
        $url = Config::get('app.url') . '/propostes/' . (int) $p['id'];
        foreach ($watches->activeForProposal((int) $p['id']) as $w) {
            $update = ['last_checked_at' => $now];
            $baseline = (int) $w['baseline_cents'];
            $limit = (int) floor($baseline * (100 - (int) $w['threshold_pct']) / 100);
            $lastAlert = $w['last_alert_cents'] !== null ? (int) $w['last_alert_cents'] : null;
            // Referència a 0 (han canviat els viatgers de la proposta, 0.19.0): el primer preu consultat fa de referència.
            if ($baseline === 0 && $fresh && $total > 0) {
                $update['baseline_cents'] = $total;
            }
            // Baixada: com a mínim el llindar respecte de la referència i, si ja s'ha avisat, per sota de l'últim avís.
            if ($fresh && $baseline > 0 && $total <= $limit && ($lastAlert === null || $total < $lastAlert)) {
                if ($this->send($w, 'Ha baixat el preu: :destination', 'price-drop', [
                    'destination' => $p['destination_name'], 'startsOn' => $p['starts_on'], 'endsOn' => $p['ends_on'],
                    'baseline' => $baseline, 'total' => $total, 'pct' => (int) round(($baseline - $total) * 100 / $baseline),
                    'threshold' => (int) $w['threshold_pct'], 'url' => $url,
                ])) {
                    $update += ['last_alert_cents' => $total, 'last_alert_at' => $now];
                    $sent++;
                }
            }
            if ($unavailableName !== null && $w['unavailable_alerted_at'] === null) {
                if ($this->send($w, 'Allotjament no disponible: :destination', 'lodging-unavailable', [
                    'destination' => $p['destination_name'], 'startsOn' => $p['starts_on'], 'endsOn' => $p['ends_on'],
                    'lodging' => $unavailableName, 'url' => $url,
                ])) {
                    $update['unavailable_alerted_at'] = $now;
                    $sent++;
                }
            } elseif ($unavailableName === null && $fresh && $w['unavailable_alerted_at'] !== null) {
                $update['unavailable_alerted_at'] = null; // torna a estar disponible: es podrà tornar a avisar
            }
            $watches->update((int) $w['id'], $update);
        }
        return $sent;
    }

    /** @param array<string, mixed> $w */
    private function send(array $w, string $subject, string $template, array $data): bool
    {
        $locale = (string) ($w['locale'] ?? 'ca');
        if (isset($data['lodging'])) {
            // El títol desat és en català: l'allotjament estimat («Allotjament familiar (estimació)») es tradueix.
            $data['lodging'] = \App\Core\Lang::get((string) $data['lodging'], [], $locale);
        }
        $ok = Mailer::send((string) $w['email'], $subject, $template, $data + ['name' => $w['user_name']],
            $locale, ['destination' => (string) $data['destination']]);
        if ($ok) {
            Logger::info('Avís de preu enviat', ['proposal_id' => (int) $w['proposal_id'], 'kind' => $template, 'user_id' => (int) $w['user_id']]);
        }
        return $ok;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<int, array{0: ?int, 1: bool}> $repriced
     */
    private function recommendedUnavailable(array $p, array $items, array $repriced): ?string
    {
        $composition = json_decode((string) ($p['composition'] ?? 'null'), true);
        $recommendedId = (int) ($composition['lodging']['item_id'] ?? 0);
        foreach ($items as $it) {
            if ($it['kind'] !== 'lodging') {
                continue;
            }
            $isRecommended = $recommendedId !== 0 ? (int) $it['id'] === $recommendedId : !empty($it['data']['included_in_total']);
            if ($isRecommended) {
                return isset($repriced[(int) $it['id']]) && $repriced[(int) $it['id']][1] === false ? (string) $it['title'] : null;
            }
        }
        return null;
    }

    /**
     * El total continua sent estimat si hi ha línies del total amb preu estimat que no s'han tornat a consultar
     * (p. ex. el cost del cotxe).
     */
    private function hasEstimatedLines(array $items, array $repriced): bool
    {
        foreach ($items as $it) {
            $inTotal = $it['kind'] === 'transport' || ($it['kind'] === 'lodging' && !empty($it['data']['included_in_total']));
            $isFresh = isset($repriced[(int) $it['id']]) && $repriced[(int) $it['id']][0] !== null;
            if ($inTotal && !$isFresh && $it['price_kind'] === 'estimated') {
                return true;
            }
        }
        return false;
    }

    /**
     * Viatgers, aeroports i tipus d'allotjament amb què es va calcular la proposta (estat de l'execució),
     * amb les dades actuals de la família com a alternativa.
     *
     * @return array{adults: int, ages: list<int>, rentals: bool, origins: list<string>, iata: ?string}
     */
    public function params(array $p): array
    {
        $run = $p['proposal_run_id'] !== null ? (new ProposalRunRepository())->find((int) $p['proposal_run_id']) : null;
        $state = $run !== null ? ProposalRunRepository::state($run) : [];
        $ai = (array) ($state['profile']['ai'] ?? []);
        $trip = (array) ($state['profile']['trip'] ?? []);
        // «Qui hi va» (0.19.0): si la família ha triat viatgers, les cerques i les reserves són només per a ells.
        $travellers = ProposalTravelers::group($p)
            ?? (array) ($ai['travellers'] ?? EngineProfile::travellers(new \DateTimeImmutable((string) $p['starts_on'])));
        $lodgingTypes = (array) ($ai['lodging_types'] ?? ((new PreferencesRepository())->current()['lodging_types'] ?? []));
        $origins = (array) ($trip['origin_airports'] ?? ((new PreferencesRepository())->current()['origin_airports'] ?? []));
        $iata = null;
        foreach ((array) ($state['candidates'] ?? []) as $c) {
            if (($c['key'] ?? null) === $p['destination_key'] && !empty($c['airport_iata'])) {
                $iata = (string) $c['airport_iata'];
            }
        }
        $iata ??= (new DestinationRepository())->find((string) $p['destination_key'])['airport_iata'] ?? null;
        return [
            'adults' => max(1, (int) ($travellers['adults'] ?? 1)),
            'ages' => array_map('intval', (array) ($travellers['children_ages'] ?? [])),
            'rentals' => array_intersect($lodgingTypes, ['apartment', 'rural_house']) !== [],
            'origins' => array_values(array_map('strval', $origins)),
            'iata' => $iata !== null && $iata !== '' ? (string) $iata : null,
        ];
    }
}
