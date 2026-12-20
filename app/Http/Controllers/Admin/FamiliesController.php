<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\FamilyRepository;
use App\Services\AuditLog;

/**
 * Gestió de famílies (crear, editar, desactivar) i dels seus membres amb compte.
 */
final class FamiliesController extends Controller
{
    private const RULES = ['name' => 'required|max:120', 'share_display_name' => 'max:120', 'is_active' => 'bool'];
    /** @return array<string, string> */
    private static function labels(): array
    {
        return ['name' => t('Nom'), 'share_display_name' => t('Nom visible en compartir')];
    }

    public function index(Request $request): Response
    {
        return $this->view('admin.families.index', ['title' => t('Famílies'), 'families' => (new FamilyRepository())->allWithCounts()]);
    }

    public function create(Request $request): Response
    {
        return $this->view('admin.families.form', ['title' => t('Nova família'), 'family' => null]);
    }

    public function store(Request $request): Response
    {
        $v = Validator::make($request->all(), self::RULES, self::labels());
        if ($v->fails()) {
            return $this->invalid('/admin/families/nova', $v->errors(), $request->all());
        }
        $data = $v->validated();
        $id = (new FamilyRepository())->create((string) $data['name'], $data['share_display_name']);
        AuditLog::record('family.created', 'family', $id, ['name' => $data['name']], $id);
        return $this->redirect('/admin/families/' . $id, t('Família creada. Ara pots convidar-ne l\'administrador/a.'));
    }

    public function show(Request $request): Response
    {
        $repo = new FamilyRepository();
        $family = $repo->find($this->intParam($request->param('id')));
        if ($family === null) {
            $this->notFound();
        }
        return $this->view('admin.families.show', [
            'title' => $family['name'],
            'family' => $family,
            'members' => $repo->members((int) $family['id']),
        ]);
    }

    public function edit(Request $request): Response
    {
        $family = (new FamilyRepository())->find($this->intParam($request->param('id')));
        if ($family === null) {
            $this->notFound();
        }
        return $this->view('admin.families.form', ['title' => t('Edita :name', ['name' => $family['name']]), 'family' => $family]);
    }

    public function update(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        $repo = new FamilyRepository();
        $family = $repo->find($id);
        if ($family === null) {
            $this->notFound();
        }
        $v = Validator::make($request->all(), self::RULES, self::labels());
        if ($v->fails()) {
            return $this->invalid("/admin/families/{$id}/edita", $v->errors(), $request->all());
        }
        $data = $v->validated();
        $repo->update($id, (string) $data['name'], $data['share_display_name'], (bool) $data['is_active']);
        if ((bool) $data['is_active'] !== (bool) $family['is_active']) {
            AuditLog::record($data['is_active'] ? 'family.activated' : 'family.deactivated', 'family', $id, [], $id);
        }
        AuditLog::record('family.updated', 'family', $id, ['name' => $data['name']], $id);
        return $this->redirect('/admin/families/' . $id, t('Canvis desats.'));
    }

    /** Canvia el rol d'un membre o el treu de la família. */
    public function member(Request $request): Response
    {
        $familyId = $this->intParam($request->param('id'));
        $userId = $this->intParam($request->param('user'));
        $repo = new FamilyRepository();
        $current = $repo->roleOf($userId, $familyId) ?? $this->membershipRole($familyId, $userId);
        if ($current === null) {
            $this->notFound();
        }
        $action = (string) $request->input('action');
        $back = '/admin/families/' . $familyId;
        if ($action === 'remove') {
            $repo->removeMember($familyId, $userId);
            AuditLog::record('membership.removed', 'user', $userId, [], $familyId);
            return $this->redirect($back, t('Membre tret de la família.'));
        }
        if (in_array($action, ['family_admin', 'member'], true)) {
            $repo->addMember($familyId, $userId, $action);
            AuditLog::record('membership.role_changed', 'user', $userId, ['from' => $current, 'to' => $action], $familyId);
            return $this->redirect($back, t('Rol actualitzat.'));
        }
        return $this->redirect($back);
    }

    private function membershipRole(int $familyId, int $userId): ?string
    {
        foreach ((new FamilyRepository())->members($familyId) as $m) {
            if ((int) $m['id'] === $userId) {
                return (string) $m['role'];
            }
        }
        return null;
    }
}
