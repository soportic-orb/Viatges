<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sharing;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Planner\ProposalsController;
use App\Repositories\Family\AvailabilityWindowRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ShareRepository;
use App\Repositories\FamilyRepository;
use App\Services\AuditLog;
use App\Services\Sharing\CloneService;
use App\Services\Sharing\SharedAccess;

/**
 * Compartir propostes entre famílies: crear i revocar (family_admin), safata «Compartits amb
 * nosaltres», vista de la projecció pública, comentaris per fil i clonar.
 */
final class SharingController extends Controller
{
    public function __construct(
        private readonly ShareRepository $shares = new ShareRepository(),
        private readonly SharedAccess $access = new SharedAccess(),
    ) {
    }

    /** POST /propostes/{id}/comparteix (family_admin) */
    public function share(Request $request): Response
    {
        $proposals = new ProposalRepository();
        $p = $proposals->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $id = (int) $p['id'];
        $targets = (new FamilyRepository())->shareTargets(FamilyContext::require()->familyId);
        $target = (string) $request->input('target', '');
        if ($target !== 'totes' && !isset($targets[(int) $target])) {
            return $this->invalid("/propostes/{$id}#compartir", ['target' => t('Tria a quina família la vols compartir.')], $request->all());
        }
        $targetId = $target === 'totes' ? null : (int) $target;
        $perms = ['can_clone' => $request->input('can_clone') === '1', 'can_comment' => $request->input('can_comment') === '1'];

        $existing = $this->shares->activeFor($id, $targetId);
        if ($existing !== null) {
            $this->shares->update((int) $existing['id'], $perms);
            $shareId = (int) $existing['id'];
        } else {
            $shareId = $this->shares->insert(['proposal_id' => $id, 'target_family_id' => $targetId, 'can_view' => true, 'created_by' => Auth::id()] + $perms);
            $this->access->notifyNewShare($shareId);
        }
        // Una proposta compartida queda guardada: si no, en tornar a generar propostes de la finestra s'esborraria.
        if ($p['status'] !== 'saved') {
            $proposals->update($id, ['status' => 'saved']);
        }
        AuditLog::record($existing !== null ? 'share.updated' : 'share.created', 'share', $shareId,
            ['proposal_id' => $id, 'target_family_id' => $targetId] + $perms);
        $name = $targetId === null ? t('totes les famílies') : $targets[$targetId];
        return $this->redirect("/propostes/{$id}#compartir", $existing !== null
            ? t('S\'han actualitzat els permisos de la compartició amb :name.', ['name' => $name])
            : t('S\'ha compartit la proposta amb :name.', ['name' => $name]));
    }

    /** POST /comparticions/{id}/revoca (family_admin de la família propietària) */
    public function revoke(Request $request): Response
    {
        $share = $this->shares->find($this->intParam($request->param('id')));
        if ($share === null || $share['revoked_at'] !== null) {
            $this->notFound();
        }
        $this->shares->revoke((int) $share['id'], Auth::id());
        AuditLog::record('share.revoked', 'share', (int) $share['id'], ['proposal_id' => (int) $share['proposal_id'],
            'target_family_id' => $share['target_family_id'] !== null ? (int) $share['target_family_id'] : null]);
        return $this->redirect(ProposalsController::back($request, '/compartits'), t('S\'ha deixat de compartir. L\'altra família ja no hi té accés.'));
    }

    /** GET /compartits */
    public function index(Request $request): Response
    {
        return $this->view('sharing.index', [
            'title' => t('Compartits'),
            'incoming' => $this->access->inbox(),
            'outgoing' => $this->shares->outgoing(),
            'isAdmin' => FamilyContext::require()->isAdmin(),
        ]);
    }

    /** GET /compartits/{id} */
    public function show(Request $request): Response
    {
        $share = $this->access->find($this->intParam($request->param('id'))) ?? $this->notFound();
        $projection = $this->access->projection($share);
        return $this->view('sharing.show', [
            'title' => $projection['name'],
            'share' => $share,
            'p' => $projection,
            'thread' => $this->access->thread($share),
            'windows' => $share['can_clone'] ? $this->cloneWindows($projection['nights']) : [],
        ]);
    }

    /** POST /comparticions/{id}/comentaris (família destinatària o propietària) */
    public function comment(Request $request): Response
    {
        $shareId = $this->intParam($request->param('id'));
        $share = $this->access->find($shareId);
        $owned = $share === null ? $this->access->findOwned($shareId) : null;
        $share ??= $owned ?? $this->notFound();
        $back = $owned !== null ? '/propostes/' . $share['proposal_id'] . '#fil-' . $share['id'] : "/compartits/{$share['id']}#comentaris";
        if ($owned === null && !$share['can_comment']) {
            $this->notFound();
        }
        $v = Validator::make($request->all(), ['body' => 'required|max:2000'], ['body' => t('Comentari')]);
        if ($v->fails()) {
            return $this->invalid($back, $v->errors(), $request->all());
        }
        $body = (string) $v->validated()['body'];
        // La propietària respon dins de la conversa d'una família concreta.
        $family = $owned !== null && $request->input('family') !== null && $request->input('family') !== '' ? $this->intParam((string) $request->input('family')) : null;
        try {
            $this->access->comment($share, $body, Auth::id(), $family);
        } catch (\DomainException) {
            $this->notFound();
        }
        $this->access->notifyComment($share, $body, Auth::id(), $family);
        return $this->redirect($back, t('S\'ha publicat el comentari.'));
    }

    /** POST /comentaris/{id}/esborra (només l'autor) */
    public function deleteComment(Request $request): Response
    {
        if (!$this->access->deleteOwnComment($this->intParam($request->param('id')), Auth::id())) {
            $this->notFound();
        }
        return $this->redirect(ProposalsController::back($request, '/compartits'), t('S\'ha esborrat el comentari.'));
    }

    /** POST /compartits/{id}/clona */
    public function clone(Request $request): Response
    {
        $share = $this->access->find($this->intParam($request->param('id')));
        if ($share === null || !$share['can_clone']) {
            $this->notFound();
        }
        $window = (new AvailabilityWindowRepository())->find((int) $request->input('window_id', 0));
        if ($window === null || (string) $window['ends_on'] < date('Y-m-d')) {
            return $this->invalid("/compartits/{$share['id']}#clonar", ['window_id' => t('Tria una de les vostres dates.')], $request->all());
        }
        $runId = (new CloneService())->start($share, $this->access->projection($share), (int) $window['id'], Auth::id());
        AuditLog::record('share.cloned', 'share', (int) $share['id'], ['window_id' => (int) $window['id'], 'run_id' => $runId]);
        return $this->redirect("/propostes/execucions/{$runId}", t('Estem recalculant la proposta amb les vostres dades.'));
    }

    /**
     * Finestres futures de la família per clonar-hi la proposta: primer les de durada semblant.
     *
     * @return list<array{id: int, label: string, similar: bool}>
     */
    private function cloneWindows(int $nights): array
    {
        $out = [];
        foreach ((new AvailabilityWindowRepository())->between(date('Y-m-d'), '9999-12-31') as $w) {
            $n = (int) (new \DateTimeImmutable((string) $w['starts_on']))->diff(new \DateTimeImmutable((string) $w['ends_on']))->days;
            $label = format_date((string) $w['starts_on'], false) . ' – ' . format_date((string) $w['ends_on'], false)
                . ' · ' . tn(':n nit', ':n nits', $n) . ' · ' . ($w['kind'] === 'trip' ? t('viatge') : t('escapada'));
            $out[] = ['id' => (int) $w['id'], 'label' => $label, 'similar' => abs($n - $nights) <= 1];
        }
        usort($out, static fn (array $a, array $b): int => (int) $b['similar'] <=> (int) $a['similar']);
        return $out;
    }
}
