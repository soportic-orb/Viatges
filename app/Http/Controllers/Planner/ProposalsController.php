<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planner;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Repositories\Family\AvailabilityWindowRepository;
use App\Repositories\Family\ProposalItemRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ProposalRunRepository;
use App\Repositories\Family\ShareRepository;
use App\Repositories\FamilyRepository;
use App\Services\Engine\ComposeService;
use App\Services\Engine\MealPicker;
use App\Services\Engine\Engine;
use App\Services\Engine\ProposalPresenter;
use App\Services\Engine\Scorer;
use App\Services\Sharing\SharedAccess;
use App\Providers\Flights\FlightQuery;
use App\Services\Follow\PriceWatchService;
use App\Services\Providers\CallContext;
use App\Services\Travel\ProposalTravelers;
use App\Services\Travel\TravelData;

/**
 * Generació de propostes i progrés (qualsevol adult membre, decisió Q9). El tauler i el detall
 * definitius arriben a F5; aquí hi ha les pantalles funcionals del motor.
 */
final class ProposalsController extends Controller
{
    public function __construct(
        private readonly ProposalRunRepository $runs = new ProposalRunRepository(),
        private readonly ProposalRepository $proposals = new ProposalRepository(),
        private readonly ProposalItemRepository $items = new ProposalItemRepository(),
        private readonly AvailabilityWindowRepository $windows = new AvailabilityWindowRepository(),
    ) {
    }

    /** GET /propostes: el llistat és el tauler (F5). */
    public function index(Request $request): Response
    {
        return Response::redirect('/');
    }

    /** POST /propostes/{id}/guarda: alterna entre guardada i nova. */
    public function save(Request $request): Response
    {
        return $this->setStatus($request, null, t('S\'ha guardat la proposta.'), t('S\'ha tret de les guardades.'));
    }

    /** POST /propostes/{id}/descarta */
    /** Motius de descartar (0.16.0). */
    public const DISCARD_REASONS = ['been', 'dislike', 'later'];

    /** POST /propostes/{id}/descarta amb el motiu (`reason`): ja hi hem estat, no ens agrada o per més endavant. */
    public function discard(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        if ($this->proposals->find($id) === null) {
            $this->notFound(); // primer l'aïllament: d'una altra família, 404 sense mirar res més
        }
        $reason = (string) $request->input('reason');
        if (!in_array($reason, self::DISCARD_REASONS, true)) {
            return $this->redirect(self::back($request, '/propostes/' . $id), t('Trieu per què la descarteu.'));
        }
        $message = match ($reason) {
            'later' => t('S\'ha descartat per a aquestes dates: us la podrem tornar a proposar més endavant.'),
            default => t('S\'ha descartat: no la tornarem a proposar.'),
        };
        return $this->setStatus($request, 'discarded', $message, null, $reason);
    }

    /** POST /propostes/{id}/restaura */
    public function restore(Request $request): Response
    {
        return $this->setStatus($request, 'new', t('S\'ha recuperat la proposta.'));
    }

    private function setStatus(Request $request, ?string $status, string $message, ?string $toggleOff = null, ?string $discardReason = null): Response
    {
        $id = $this->intParam($request->param('id'));
        $p = $this->proposals->find($id);
        if ($p === null) {
            $this->notFound();
        }
        if ($status === null) { // guardar és un commutador
            $status = $p['status'] === 'saved' ? 'new' : 'saved';
            $message = $status === 'saved' ? $message : (string) $toggleOff;
        }
        // Treure-la de les guardades o descartar-la també retira el «Genial, ho farem!».
        $this->proposals->update($id, ['status' => $status, 'discard_reason' => $status === 'discarded' ? $discardReason : null]
            + ($status === 'saved' ? [] : ['planned_at' => null, 'planned_by' => null]));
        return $this->redirect(self::back($request, '/propostes/' . $id), $message);
    }

    /**
     * POST /propostes/{id}/ho-farem: «Genial, ho farem!» (commutador). La guarda i fa que la destinació no
     * es torni a proposar en cap altre període.
     */
    public function plan(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        $p = $this->proposals->find($id);
        if ($p === null || $p['status'] === 'discarded' || (string) $p['ends_on'] < self::today()) {
            $this->notFound();
        }
        if (!empty($p['planned_at'])) {
            $this->proposals->update($id, ['planned_at' => null, 'planned_by' => null]);
            return $this->redirect(self::back($request, '/propostes/' . $id), t('D\'acord, ja no la teniu marcada per fer.'));
        }
        $this->proposals->update($id, ['status' => 'saved', 'planned_at' => gmdate('Y-m-d H:i:s'), 'planned_by' => Auth::id()]);
        return $this->redirect(self::back($request, '/propostes/' . $id),
            t('Genial! La teniu guardada i ja no us la tornarem a proposar en altres dates.'));
    }

    /**
     * POST /propostes/{id}/vols: busca vols a Google Flights (SerpApi) per a la proposta i en desa la llista
     * (0.17.0). Gasta quota només quan la família ho demana; les propostes en avió ja la tenen des de la generació.
     */
    public function searchFlights(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        $p = $this->proposals->find($id);
        if ($p === null) {
            $this->notFound();
        }
        $back = '/propostes/' . $id . '#vols';
        if ((string) $p['ends_on'] < date('Y-m-d')) {
            return $this->redirect($back, t('Aquest viatge ja ha passat.'));
        }
        $params = (new PriceWatchService())->params($p);
        if ($params['iata'] === null || $params['origins'] === [] || in_array($params['iata'], $params['origins'], true)) {
            return $this->redirect($back, t('No hi ha cap aeroport per buscar vols: afegiu els aeroports de sortida a les preferències.'));
        }
        $query = new FlightQuery($params['origins'], [$params['iata']], (string) $p['starts_on'], (string) $p['ends_on'], $params['adults'], $params['ages']);
        $result = (new TravelData())->flights($query, new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_PROPOSAL));
        $list = Engine::flightList($result, $query);
        $now = gmdate('Y-m-d H:i:s');
        if ($list['offers'] === []) {
            // Sense vols: el motiu es desa perquè la secció «Vols» el mostri (l'avís de dalt de la pàgina queda
            // fora de la vista en tornar a #vols). Una llista trobada abans es manté.
            $error = $result->reason === null ? 'empty' : (str_starts_with((string) $result->reason, 'quota') ? 'quota' : 'provider_error');
            $previous = json_decode((string) ($p['flights'] ?? 'null'), true);
            $keep = is_array($previous) && ($previous['offers'] ?? []) !== [] ? $previous : $list;
            $this->proposals->update($id, ['flights' => ['last_error' => $error, 'last_attempt_at' => $now] + $keep]);
            return $this->redirect($back, self::flightErrorMessage($error));
        }
        $this->proposals->update($id, ['flights' => $list + ['last_attempt_at' => $now]]);
        return $this->redirect($back, tn('S\'ha trobat :n vol.', 'S\'han trobat :n vols.', count($list['offers'])));
    }

    /**
     * POST /propostes/{id}/moure (window_id): mou la proposta a un altre període de disponibilitat i en
     * recalcula els preus per a les noves dates.
     */
    public function move(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        $p = $this->proposals->find($id);
        if ($p === null || $p['status'] === 'discarded' || (string) $p['starts_on'] <= self::today()) {
            $this->notFound();
        }
        $window = $this->windows->find($this->intParam((string) $request->input('window_id', '0')));
        if ($window === null || !isset(self::moveTargets($p)[(int) $window['id']])) {
            return $this->redirect('/propostes/' . $id, t('Trieu un altre període de disponibilitat que encara no hagi passat.'));
        }
        $runId = (new Engine())->startMove($id, (int) $window['id'], Auth::id());
        if ($runId === null) {
            $this->notFound();
        }
        return $this->redirect('/propostes/execucions/' . $runId);
    }

    /**
     * POST /propostes/{id}/viatgers (`travelers[]`): qui hi va (0.19.0). Les cerques de vols i hotels, la
     * vigilància de preus i les reserves passen a ser només per a aquests viatgers. La llista de vols es buida
     * (era per a un altre grup) i la vigilància pren de referència el primer preu nou.
     */
    public function travelers(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        $p = $this->proposals->find($id);
        if ($p === null) {
            $this->notFound();
        }
        $back = '/propostes/' . $id . '#qui-hi-va';
        if ($p['status'] === 'discarded' || (string) $p['ends_on'] < self::today()) {
            return $this->redirect($back, t('Aquest viatge ja no es pot canviar.'));
        }
        $all = (new \App\Repositories\Family\TravelerRepository())->all();
        $chosen = array_map('intval', (array) $request->input('travelers', []));
        $ids = array_values(array_filter(array_map(static fn (array $t): int => (int) $t['id'], $all),
            static fn (int $tid): bool => in_array($tid, $chosen, true)));
        $adults = array_filter($all, static fn (array $t): bool => $t['kind'] !== 'child' && in_array((int) $t['id'], $ids, true));
        if ($adults === []) {
            return $this->redirect($back, t('Hi ha d\'anar com a mínim un adult.'));
        }
        $new = count($ids) === count($all) ? null : $ids;
        if ($new === ProposalTravelers::selectedIds($p, $all)) {
            return $this->redirect($back, t('No hi ha cap canvi.'));
        }
        $this->proposals->update($id, ['traveler_ids' => $new, 'flights' => null]);
        (new \App\Repositories\Family\PriceWatchRepository())->rebase($id, 0);
        return $this->redirect($back, $new === null
            ? t('Ara hi va tota la família. Torneu a buscar vols per veure el preu per a tothom.')
            : tn('Ara hi va :n viatger. Torneu a buscar vols per veure el preu per al grup.', 'Ara hi van :n viatgers. Torneu a buscar vols per veure el preu per al grup.', count($new)));
    }

    /**
     * Períodes on es pot moure la proposta: els futurs de la família, llevat del seu.
     *
     * @param array<string, mixed> $p
     * @return array<int, array<string, mixed>> id => finestra
     */
    public static function moveTargets(array $p): array
    {
        $current = null;
        if ($p['proposal_run_id'] !== null) {
            $run = (new ProposalRunRepository())->find((int) $p['proposal_run_id']);
            $current = $run !== null ? (int) $run['availability_window_id'] : null;
        }
        $today = self::today();
        $out = [];
        foreach ((new AvailabilityWindowRepository())->between((new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d'), '9999-12-31') as $w) {
            if ((int) $w['id'] !== $current && (string) $w['starts_on'] > $today
                && !((string) $w['starts_on'] === (string) $p['starts_on'] && (string) $w['ends_on'] === (string) $p['ends_on'])) {
                $out[(int) $w['id']] = $w;
            }
        }
        return $out;
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    }

    /** Camí de tornada enviat pel formulari: només camins locals (res d'URL externs). */
    public static function back(Request $request, string $default): string
    {
        $back = (string) $request->input('back', '');
        return preg_match('#^/(?![/\\\\])[A-Za-z0-9/_\-?=&%.]*$#', $back) ? $back : $default;
    }

    /** POST /calendari/{id}/propostes */
    public function generate(Request $request): Response
    {
        $windowId = $this->intParam($request->param('id'));
        $window = $this->windows->find($windowId);
        if ($window === null) {
            $this->notFound();
        }
        if ((string) $window['ends_on'] < date('Y-m-d')) {
            return $this->redirect('/calendari', t('Aquesta finestra ja ha passat.'));
        }
        $runId = (new Engine())->start($windowId, Auth::id());
        return $this->redirect('/propostes/execucions/' . $runId);
    }

    /** GET /propostes/execucions/{id} */
    public function run(Request $request): Response
    {
        $run = $this->runs->find($this->intParam($request->param('id')));
        if ($run === null) {
            $this->notFound();
        }
        $cards = [];
        if ($run['status'] === 'done') {
            $cards = ProposalPresenter::cards($this->proposals->forRun((int) $run['id']), $this->items);
        }
        return $this->view('proposals.run', [
            'title' => t('Propostes en preparació'),
            'run' => $run,
            'status' => self::runStatus($run),
            'window' => $this->windows->find((int) $run['availability_window_id']),
            'cards' => $cards,
        ]);
    }

    /** GET /propostes/execucions/{id}/estat (JSON per a la barra de progrés) */
    public function runState(Request $request): Response
    {
        $run = $this->runs->find($this->intParam($request->param('id')));
        if ($run === null) {
            $this->notFound();
        }
        return Response::json(self::runStatus($run))->withHeader('Cache-Control', 'no-store');
    }

    /** @return array{status: string, progress: int, label: string, finished: bool} */
    private static function runStatus(array $run): array
    {
        // L'error es desa en català (text font) i es tradueix aquí, com les etiquetes de les fases.
        $label = match ($run['status']) {
            'pending' => t('En cua: començarà en menys d\'un minut'),
            'running' => t(Engine::PHASES[$run['phase']][1] ?? 'Treballant'),
            'done' => t('Propostes preparades'),
            default => ($run['error'] ?? '') !== '' ? ProposalPresenter::runText((string) $run['error']) : t('No s\'ha pogut completar'),
        };
        return [
            'status' => (string) $run['status'],
            'progress' => (int) $run['progress'],
            'label' => $label,
            'finished' => in_array($run['status'], ['done', 'failed'], true),
        ];
    }

    /** GET /propostes/{id}: detall; la primera vegada encua la composició del pla. */
    /**
     * Detall d'un vol de la llista de la proposta (0.19.1): trams d'anada i tornada, escales amb el temps
     * d'espera, equipatge i condicions. Fa servir l'oferta desada: no crida cap proveïdor.
     */
    public function flight(Request $request): Response
    {
        $p = $this->proposals->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $n = $this->intParam($request->param('n'));
        $flights = json_decode((string) ($p['flights'] ?? 'null'), true);
        $offer = is_array($flights) ? ($flights['offers'][$n - 1] ?? null) : null;
        if (!is_array($offer)) {
            return $this->redirect('/propostes/' . (int) $p['id'] . '#vols', t('Aquest vol ja no és a la llista. Torneu a buscar vols per veure els d\'ara.'));
        }
        $canBook = $p['status'] !== 'discarded' && (string) $p['starts_on'] >= self::today();
        return $this->view('proposals.flight', [
            'title' => t('Detall del vol'),
            'p' => $p,
            'n' => $n,
            'offer' => $offer,
            'flights' => $flights,
            'bookable' => self::flightBookable($offer, $canBook),
            'canSearchFlights' => self::canSearchFlights($p),
        ]);
    }

    /** L'oferta es pot reservar: té identificador de Nuitee, no ha caducat i la proposta encara es pot reservar. */
    public static function flightBookable(array $offer, bool $canBook): bool
    {
        return $canBook && !empty($offer['offer_id'])
            && (empty($offer['expires_at']) || strtotime((string) $offer['expires_at']) > time());
    }

    public function show(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        $p = $this->proposals->find($id);
        if ($p === null) {
            $this->notFound();
        }
        // Sense pla, o amb un pla anterior al format detallat (0.8.0): es prepara en obrir el detall.
        $current = json_decode((string) ($p['composition'] ?? 'null'), true);
        if ($p['compose_status'] === 'none' || ($p['compose_status'] === 'done' && !ComposeService::isDetailed(is_array($current) ? $current : null))) {
            (new ComposeService())->request($id);
            $p = $this->proposals->find($id) ?? $p;
        }
        $items = $this->items->forProposal($id);
        // Dies sense on menjar (plans anteriors a 0.13.0 o sense dades aleshores): es busquen en segon pla.
        if (MealPicker::requestIfMissing($p, array_values(array_filter($items, static fn (array $i): bool => $i['kind'] === 'day')))) {
            $p = $this->proposals->find($id) ?? $p;
        }
        $stored = json_decode((string) ($p['score_breakdown'] ?? 'null'), true) ?: [];
        $ctx = FamilyContext::require();
        $access = new SharedAccess();
        $shares = [];
        foreach ((new ShareRepository())->activeForProposal($id) as $row) {
            $owned = $access->findOwned((int) $row['id']);
            if ($owned !== null) {
                $shares[] = $owned + ['threads' => $access->ownerThreads($owned)];
            }
        }
        $follow = null;
        $userId = (int) \App\Core\Auth::id();
        if ($p['status'] === 'saved' && $p['starts_on'] > self::today()) {
            $follow = [
                'watch' => (new \App\Repositories\Family\PriceWatchRepository())->forUser($id, $userId),
                'defaultThreshold' => (int) \App\Core\Config::get('follow.price_watch_default_threshold', 10),
            ];
        }
        // «M'agrada» per a qualsevol proposta vigent; la valoració (estrelles i nota), quan ja ha començat.
        $votes = $p['status'] !== 'discarded' ? (new \App\Repositories\Family\VoteRepository())->summary([$id], $userId)[$id] : null;
        $canRate = $p['status'] !== 'discarded' && (string) $p['starts_on'] <= self::today();
        $done = $canRate ? (new \App\Repositories\Family\TripDoneRepository())->forProposal($id) : null;
        return $this->view('proposals.show', [
            'title' => ProposalPresenter::title($p),
            'moveTargets' => $p['status'] !== 'discarded' && (string) $p['starts_on'] > self::today() ? array_values(self::moveTargets($p)) : [],
            'follow' => $follow,
            'votes' => $votes,
            'canRate' => $canRate,
            'done' => $done,
            'p' => $p,
            'card' => ProposalPresenter::card($p, $items),
            'items' => $items,
            'shares' => $shares,
            'isAdmin' => $ctx->isAdmin(),
            'shareTargets' => $ctx->isAdmin() ? (new FamilyRepository())->shareTargets($ctx->familyId) : [],
            'origin' => $p['origin_family_id'] !== null ? (new FamilyRepository())->displayName((int) $p['origin_family_id']) : null,
            'composition' => json_decode((string) ($p['composition'] ?? 'null'), true),
            'flights' => json_decode((string) ($p['flights'] ?? 'null'), true),
            'canSearchFlights' => self::canSearchFlights($p),
            // Reserves amb Nuitee (0.18.0): qualsevol membre, només viatges que encara no han començat.
            'canBook' => $p['status'] !== 'discarded' && (string) $p['starts_on'] >= self::today(),
            'bookings' => (new \App\Repositories\Family\BookingRepository())->forProposal((int) $p['id']),
            // «Qui hi va» (0.19.0): fins que s'acaba el viatge, si hi ha més d'un viatger.
            'travelers' => $travelers = (new \App\Repositories\Family\TravelerRepository())->all(),
            'travelerIds' => ProposalTravelers::selectedIds($p, $travelers),
            'canChooseTravelers' => $p['status'] !== 'discarded' && (string) $p['ends_on'] >= self::today() && count($travelers) > 1,
            // MySQL reordena les claus dels objectes JSON: es mostren en l'ordre de Scorer::LABELS.
            'breakdown' => array_filter(array_map(
                static fn (string $k): ?array => $stored[$k] ?? null,
                array_keys(Scorer::LABELS)
            ), static fn (?array $b): bool => $b !== null),
        ]);
    }

    /** Text de l'avís quan «Busca vols» no troba res (també el fa servir la vista de la proposta). */
    public static function flightErrorMessage(string $error): string
    {
        return match ($error) {
            'quota' => t('S\'ha arribat al límit de consultes de vols d\'aquest mes. Ho podeu mirar directament a Google Flights.'),
            'provider_error' => t('El servei de vols no ha respost. Torneu-ho a provar més tard o mireu-ho directament a Google Flights.'),
            default => t('No s\'han trobat vols per a aquestes dates.'),
        };
    }

    /** Si té sentit oferir «Busca vols»: proposta vigent amb aeroport a la destinació i aeroports de sortida. */
    private static function canSearchFlights(array $p): bool
    {
        if ($p['status'] === 'discarded' || (string) $p['ends_on'] < self::today()) {
            return false;
        }
        $params = (new PriceWatchService())->params($p);
        return $params['iata'] !== null && $params['origins'] !== [] && !in_array($params['iata'], $params['origins'], true);
    }

    /** GET /propostes/{id}/estat (JSON: estat de la composició) */
    public function composeState(Request $request): Response
    {
        $p = $this->proposals->find($this->intParam($request->param('id')));
        if ($p === null) {
            $this->notFound();
        }
        $status = (string) $p['compose_status'];
        return Response::json([
            'status' => $status,
            'progress' => $status === 'done' ? 100 : 50,
            'label' => $status === 'done' ? t('Pla preparat') : ($status === 'failed' ? t('No s\'ha pogut preparar el pla') : t('Preparant el pla dia a dia')),
            'finished' => in_array($status, ['done', 'failed'], true),
        ])->withHeader('Cache-Control', 'no-store');
    }

    /** POST /propostes/{id}/composa: torna a intentar la composició si va fallar. */
    public function compose(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        if ((new ComposeService())->request($id) === null) {
            $this->notFound();
        }
        return $this->redirect('/propostes/' . $id);
    }
}
