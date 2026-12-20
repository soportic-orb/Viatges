<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\FamilyRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLog;

/**
 * Usuaris del sistema. Els usuaris nous s'hi afegeixen per invitació.
 */
final class UsersController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->view('admin.users.index', ['title' => t('Usuaris'), 'users' => (new UserRepository())->allWithFamilies()]);
    }

    public function edit(Request $request): Response
    {
        $user = (new UserRepository())->find($this->intParam($request->param('id')));
        if ($user === null) {
            $this->notFound();
        }
        return $this->view('admin.users.edit', [
            'title' => $user['name'],
            'user' => $user,
            'memberships' => (new FamilyRepository())->membershipsOf((int) $user['id']),
        ]);
    }

    public function update(Request $request): Response
    {
        $id = $this->intParam($request->param('id'));
        $users = new UserRepository();
        $user = $users->find($id);
        if ($user === null) {
            $this->notFound();
        }
        $back = "/admin/usuaris/{$id}";
        $v = Validator::make($request->all(), ['name' => 'required|max:120', 'is_active' => 'bool', 'is_superadmin' => 'bool'], ['name' => t('Nom')]);
        if ($v->fails()) {
            return $this->invalid($back, $v->errors(), $request->all());
        }
        $data = $v->validated();
        $active = (bool) $data['is_active'];
        $super = (bool) $data['is_superadmin'];

        if ($id === Auth::id() && (!$active || !$super)) {
            return $this->invalid($back, ['is_active' => t('No et pots desactivar ni treure\'t el rol de superadmin a tu mateix/a.')], $request->all());
        }
        $wasActiveSuper = (int) $user['is_superadmin'] === 1 && (int) $user['is_active'] === 1;
        if ($wasActiveSuper && (!$active || !$super) && $users->countActiveSuperadmins() <= 1) {
            return $this->invalid($back, ['is_superadmin' => t('Ha de quedar com a mínim un superadmin actiu.')], $request->all());
        }

        $users->update($id, (string) $data['name'], $active, $super);
        if ($active !== (bool) $user['is_active']) {
            AuditLog::record($active ? 'user.activated' : 'user.deactivated', 'user', $id);
            if (!$active) {
                $users->destroySessions($id);
            }
        }
        if ($super !== (bool) $user['is_superadmin']) {
            AuditLog::record($super ? 'user.superadmin_granted' : 'user.superadmin_revoked', 'user', $id);
        }
        return $this->redirect($back, t('Canvis desats.'));
    }
}
