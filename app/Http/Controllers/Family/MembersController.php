<?php

declare(strict_types=1);

namespace App\Http\Controllers\Family;

use App\Core\Auth;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\Family\TravelerRepository;
use App\Repositories\FamilyRepository;
use App\Repositories\InvitationRepository;
use App\Services\AuditLog;
use App\Services\Auth\InvitationService;

/**
 * Membres amb compte de la família activa (només family_admin): convidar adults, canviar el rol,
 * donar de baixa i revocar invitacions pendents.
 */
final class MembersController extends Controller
{
    public function __construct(private readonly FamilyRepository $families = new FamilyRepository())
    {
    }

    /** POST /familia/membres: convida un adult. Sempre la mateixa resposta (no revela si el correu ja té compte). */
    public function invite(Request $request): Response
    {
        $ctx = FamilyContext::require();
        $v = Validator::make($request->all(), ['email' => 'required|email|max:190', 'role' => 'required|in:member,family_admin'], ['email' => t('Correu'), 'role' => t('Rol')]);
        if ($v->fails()) {
            return $this->invalid('/familia#membres', $v->errors(), $request->all());
        }
        $c = $v->validated();
        (new InvitationService())->invite((string) $c['email'], $ctx->familyId, (string) $c['role'], false, Auth::id(), directAdd: false);
        return $this->redirect('/familia#membres', t('Hem enviat la invitació a :email. L\'enllaç caduca en :hours hores.', ['email' => $c['email'], 'hours' => InvitationRepository::TTL_HOURS]));
    }

    /** POST /familia/membres/{user}/rol */
    public function role(Request $request): Response
    {
        $ctx = FamilyContext::require();
        $userId = $this->memberOr404($request);
        $role = $request->input('role') === 'family_admin' ? 'family_admin' : 'member';
        if ($role === 'member' && $this->wouldLeaveNoAdmin($ctx->familyId, $userId)) {
            return $this->redirect('/familia#membres', t('La família ha de tenir com a mínim un administrador.'));
        }
        $this->families->addMember($ctx->familyId, $userId, $role);
        AuditLog::record('membership.role_changed', 'user', $userId, ['role' => $role]);
        return $this->redirect('/familia#membres', t('S\'ha canviat el rol.'));
    }

    /** POST /familia/membres/{user}/baixa */
    public function remove(Request $request): Response
    {
        $ctx = FamilyContext::require();
        $userId = $this->memberOr404($request);
        if ($this->wouldLeaveNoAdmin($ctx->familyId, $userId)) {
            return $this->redirect('/familia#membres', t('La família ha de tenir com a mínim un administrador.'));
        }
        Db::transaction(function () use ($ctx, $userId): void {
            // El viatger vinculat es manté, però sense compte.
            $travelers = new TravelerRepository();
            foreach ($travelers->findBy(['user_id' => $userId]) as $t) {
                $travelers->update((int) $t['id'], ['user_id' => null]);
            }
            $this->families->removeMember($ctx->familyId, $userId);
        });
        AuditLog::record('membership.removed', 'user', $userId);
        if ($userId === Auth::id()) {
            return $this->redirect('/', t('Has deixat la família.'));
        }
        return $this->redirect('/familia#membres', t('S\'ha donat de baixa el membre.'));
    }

    /** POST /familia/invitacions/{id}/revoca */
    public function revokeInvitation(Request $request): Response
    {
        $ctx = FamilyContext::require();
        $id = $this->intParam($request->param('id'));
        $inv = (new InvitationRepository())->find($id);
        if ($inv === null || (int) ($inv['family_id'] ?? 0) !== $ctx->familyId) {
            $this->notFound();
        }
        (new InvitationService())->revoke($id);
        return $this->redirect('/familia#membres', t('S\'ha revocat la invitació.'));
    }

    private function memberOr404(Request $request): int
    {
        $userId = $this->intParam($request->param('user'));
        if ($this->families->roleOf($userId, FamilyContext::require()->familyId) === null) {
            $this->notFound();
        }
        return $userId;
    }

    private function wouldLeaveNoAdmin(int $familyId, int $userId): bool
    {
        return $this->families->roleOf($userId, $familyId) === 'family_admin' && $this->families->countAdmins($familyId) <= 1;
    }
}
