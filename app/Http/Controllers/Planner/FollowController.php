<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planner;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\Family\PriceHistoryRepository;
use App\Repositories\Family\PriceWatchRepository;
use App\Repositories\Family\ProposalItemRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\TripDoneRepository;
use App\Repositories\Family\VoteRepository;
use App\Services\Engine\ProposalPresenter;

/**
 * Seguiment (F7): propostes guardades amb vigilància de preu, historial i vots, i viatges fets.
 * Qualsevol adult membre de la família (com el motor, decisió Q9).
 */
final class FollowController extends Controller
{
    public function __construct(
        private readonly ProposalRepository $proposals = new ProposalRepository(),
        private readonly PriceWatchRepository $watches = new PriceWatchRepository(),
        private readonly VoteRepository $votes = new VoteRepository(),
        private readonly TripDoneRepository $trips = new TripDoneRepository(),
    ) {
    }

    /** GET /guardats */
    public function index(Request $request): Response
    {
        $today = self::today();
        $userId = (int) Auth::id();
        $items = new ProposalItemRepository();
        $history = new PriceHistoryRepository();

        $upcoming = array_values(array_filter($this->proposals->saved($today), static fn (array $p): bool => $p['starts_on'] > $today));
        $votes = $this->votes->summary(array_column($upcoming, 'id'), $userId);
        // Dades de totes les propostes amb una consulta per tipus (no una per targeta).
        $ids = array_map(static fn (array $p): int => (int) $p['id'], $upcoming);
        $cards = ProposalPresenter::cards($upcoming, $items);
        $watches = $this->watches->forUserMany($ids, $userId);
        $histories = $history->totalsMany($ids, 30);
        $saved = array_map(static fn (array $card): array => [
            'card' => $card,
            'watch' => $watches[$card['id']] ?? null,
            'history' => $histories[$card['id']] ?? [],
            'votes' => $votes[$card['id']] ?? ['up' => 0, 'down' => 0, 'mine' => 0],
        ], $cards);
        usort($saved, static fn (array $a, array $b): int =>
            [$b['votes']['up'] - $b['votes']['down'], $a['card']['dates']] <=> [$a['votes']['up'] - $a['votes']['down'], $b['card']['dates']]);

        $doneIds = $this->trips->proposalIds();
        $toRate = array_values(array_filter($this->proposals->pastSaved($today), static fn (array $p): bool => !isset($doneIds[(int) $p['id']])));

        return $this->view('follow.index', [
            'title' => t('Guardats'),
            'saved' => $saved,
            'toRate' => array_map(static fn (array $p): array => ['id' => (int) $p['id'], 'name' => (string) $p['destination_name'],
                'dates' => ProposalPresenter::dates($p)], $toRate),
            'trips' => $this->trips->all(),
            'defaultThreshold' => (int) Config::get('follow.price_watch_default_threshold', 10),
        ]);
    }

    /** POST /propostes/{id}/vigila: activa la vigilància o en canvia el llindar. */
    public function watch(Request $request): Response
    {
        $p = $this->savedUpcoming($request);
        $v = Validator::make($request->all(), ['threshold_pct' => 'required|int|min_value:1|max_value:90'], ['threshold_pct' => t('Llindar')]);
        $back = ProposalsController::back($request, '/guardats');
        if ($v->fails()) {
            return $this->invalid($back, $v->errors(), $request->all());
        }
        $threshold = (int) $v->validated()['threshold_pct'];
        $current = $this->watches->forUser((int) $p['id'], (int) Auth::id());
        if ($current === null) {
            $this->watches->insert(['proposal_id' => (int) $p['id'], 'user_id' => Auth::id(), 'threshold_pct' => $threshold,
                'baseline_cents' => (int) $p['total_cents'], 'is_active' => true]);
        } else {
            $update = ['threshold_pct' => $threshold, 'is_active' => true];
            if (!$current['is_active']) {
                // Reactivar parteix del preu d'avui.
                $update += ['baseline_cents' => (int) $p['total_cents'], 'last_alert_cents' => null, 'last_alert_at' => null, 'unavailable_alerted_at' => null];
            }
            $this->watches->update((int) $current['id'], $update);
        }
        return $this->redirect($back, t('Et direm per correu si el preu baixa un :pct % o més.', ['pct' => $threshold]));
    }

    /** POST /propostes/{id}/deixa-de-vigilar */
    public function unwatch(Request $request): Response
    {
        $p = $this->proposals->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $current = $this->watches->forUser((int) $p['id'], (int) Auth::id());
        if ($current !== null) {
            $this->watches->update((int) $current['id'], ['is_active' => false]);
        }
        return $this->redirect(ProposalsController::back($request, '/guardats'), t('Ja no vigiles el preu d\'aquesta proposta.'));
    }

    /** POST /propostes/{id}/vota (value = 1 | -1; tornar a votar el mateix retira el vot) */
    public function vote(Request $request): Response
    {
        $p = $this->proposals->find($this->intParam($request->param('id')));
        if ($p === null || $p['status'] === 'discarded') {
            $this->notFound();
        }
        $value = (string) $request->input('value', '') === '-1' ? -1 : ((string) $request->input('value', '') === '1' ? 1 : 0);
        if ($value === 0) {
            $this->notFound();
        }
        $result = $this->votes->toggle((int) $p['id'], (int) Auth::id(), $value);
        return $this->redirect(ProposalsController::back($request, '/guardats'),
            t($result === 0 ? 'S\'ha retirat el vot.' : ($result > 0 ? 'Us agrada: en tindrem en compte els gustos.' : 'No us agrada: ho tindrem en compte.')));
    }

    /**
     * POST /propostes/{id}/fet: «L'hem fet» d'una proposta que ja ha començat (guardada o no), amb valoració
     * d'1 a 5 estrelles i nota opcionals. L'assistent n'aprèn per a les properes propostes (FamilyFeedback).
     */
    public function markDone(Request $request): Response
    {
        $p = $this->proposals->find($this->intParam($request->param('id'))) ?? $this->notFound();
        if ($p['status'] === 'discarded' || $p['starts_on'] > self::today()) {
            $this->notFound();
        }
        $back = ProposalsController::back($request, '/guardats#fets');
        $v = Validator::make($request->all(), ['rating' => 'int|min_value:1|max_value:5', 'note' => 'max:500'],
            ['rating' => t('Valoració'), 'note' => t('Nota')]);
        if ($v->fails()) {
            return $this->invalid($back, $v->errors(), $request->all());
        }
        $data = $v->validated();
        $fields = [
            'rating' => isset($data['rating']) ? (int) $data['rating'] : null,
            'note' => trim((string) ($data['note'] ?? '')) !== '' ? trim((string) $data['note']) : null,
        ];
        $existing = $this->trips->forProposal((int) $p['id']);
        if ($existing !== null) {
            $this->trips->update((int) $existing['id'], $fields);
        } else {
            $this->trips->insert($fields + [
                'proposal_id' => (int) $p['id'], 'destination_key' => (string) $p['destination_key'], 'destination_name' => (string) $p['destination_name'],
                'starts_on' => (string) $p['starts_on'], 'ends_on' => (string) $p['ends_on'], 'created_by' => Auth::id(),
            ]);
        }
        return $this->redirect($back, t('S\'ha desat el viatge. Ho tindrem en compte a les properes propostes.'));
    }

    /** POST /viatges-fets/{id}/esborra */
    public function deleteDone(Request $request): Response
    {
        $trip = $this->trips->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $this->trips->delete((int) $trip['id']);
        return $this->redirect('/guardats#fets', t('S\'ha tret dels viatges fets.'));
    }

    /** @return array<string, mixed> Proposta guardada de la família que encara no ha començat */
    private function savedUpcoming(Request $request): array
    {
        $p = $this->proposals->find($this->intParam($request->param('id')));
        if ($p === null || $p['status'] !== 'saved' || $p['starts_on'] <= self::today()) {
            $this->notFound();
        }
        return $p;
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    }
}
