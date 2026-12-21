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
use App\Services\Engine\Engine;
use App\Services\Engine\ProposalPresenter;
use App\Services\Engine\Scorer;
use App\Services\Sharing\SharedAccess;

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
    public function discard(Request $request): Response
    {
        return $this->setStatus($request, 'discarded', t('S\'ha descartat: no la tornarem a proposar.'));
    }

    /** POST /propostes/{id}/restaura */
    public function restore(Request $request): Response
    {
        return $this->setStatus($request, 'new', t('S\'ha recuperat la proposta.'));
    }

    private function setStatus(Request $request, ?string $status, string $message, ?string $toggleOff = null): Response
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
        $this->proposals->update($id, ['status' => $status]);
        return $this->redirect(self::back($request, '/propostes/' . $id), $message);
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
        if ($p['status'] === 'saved' && $p['starts_on'] > (new \DateTimeImmutable('today', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d')) {
            $userId = (int) \App\Core\Auth::id();
            $follow = [
                'watch' => (new \App\Repositories\Family\PriceWatchRepository())->forUser($id, $userId),
                'votes' => (new \App\Repositories\Family\VoteRepository())->summary([$id], $userId)[$id],
                'defaultThreshold' => (int) \App\Core\Config::get('follow.price_watch_default_threshold', 10),
            ];
        }
        return $this->view('proposals.show', [
            'title' => (string) $p['destination_name'],
            'follow' => $follow,
            'p' => $p,
            'card' => ProposalPresenter::card($p, $items),
            'items' => $items,
            'shares' => $shares,
            'isAdmin' => $ctx->isAdmin(),
            'shareTargets' => $ctx->isAdmin() ? (new FamilyRepository())->shareTargets($ctx->familyId) : [],
            'origin' => $p['origin_family_id'] !== null ? (new FamilyRepository())->displayName((int) $p['origin_family_id']) : null,
            'composition' => json_decode((string) ($p['composition'] ?? 'null'), true),
            // MySQL reordena les claus dels objectes JSON: es mostren en l'ordre de Scorer::LABELS.
            'breakdown' => array_filter(array_map(
                static fn (string $k): ?array => $stored[$k] ?? null,
                array_keys(Scorer::LABELS)
            ), static fn (?array $b): bool => $b !== null),
        ]);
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
