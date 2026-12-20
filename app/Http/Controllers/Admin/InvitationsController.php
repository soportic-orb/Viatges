<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\FamilyRepository;
use App\Repositories\InvitationRepository;
use App\Services\Auth\InvitationService;

/**
 * Invitacions per correu (alta d'usuaris).
 */
final class InvitationsController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->view('admin.invitations.index', [
            'title' => t('Invitacions'),
            'invitations' => (new InvitationRepository())->recent(),
            'families' => (new FamilyRepository())->allActive(),
            'preselect' => (string) $request->query('familia', ''),
        ]);
    }

    public function store(Request $request): Response
    {
        $v = Validator::make($request->all(), [
            'email' => 'required|email|max:190',
            'family_id' => 'int',
            'role' => 'in:family_admin,member',
            'is_superadmin' => 'bool',
        ], ['email' => t('Correu'), 'family_id' => t('Família'), 'role' => t('Rol')]);
        $errors = $v->errors();
        $data = $v->validated();
        $familyId = isset($data['family_id']) && $data['family_id'] !== null ? (int) $data['family_id'] : null;
        if (!$v->fails() && $familyId === null && !$data['is_superadmin']) {
            $errors['family_id'] = t('Tria una família o marca «Superadmin».');
        }
        if (!$v->fails() && $familyId !== null && (new FamilyRepository())->find($familyId) === null) {
            $errors['family_id'] = t('La família no existeix.');
        }
        // El superadmin no veu dades privades de famílies on no és membre: no es pot afegir ell mateix
        // a una família que ja té membres. Ho ha de fer un administrador de la família.
        if ($errors === [] && $familyId !== null && mb_strtolower(trim((string) $data['email'])) === mb_strtolower((string) (Auth::user()['email'] ?? ''))
            && (new FamilyRepository())->members($familyId) !== []) {
            $errors['email'] = t('No et pots afegir tu mateix a una família que ja té membres. Demana a un administrador de la família que et convidi.');
        }
        if ($errors !== []) {
            return $this->invalid('/admin/invitacions', $errors, $request->all());
        }
        $result = (new InvitationService())->invite((string) $data['email'], $familyId, $data['role'] ?? 'member', (bool) $data['is_superadmin'], Auth::id());
        return $this->redirect('/admin/invitacions', $result['type'] === 'added'
            ? t('Aquest correu ja tenia compte: s\'ha afegit directament i se l\'ha avisat per correu.')
            : t('Invitació enviada. L\'enllaç caduca en 72 hores.'));
    }

    public function resend(Request $request): Response
    {
        try {
            (new InvitationService())->resend($this->intParam($request->param('id')), Auth::id());
        } catch (\InvalidArgumentException $e) {
            return $this->redirect('/admin/invitacions', $e->getMessage());
        }
        return $this->redirect('/admin/invitacions', t('Invitació reenviada amb un enllaç nou.'));
    }

    public function revoke(Request $request): Response
    {
        (new InvitationService())->revoke($this->intParam($request->param('id')));
        return $this->redirect('/admin/invitacions', t('Invitació revocada.'));
    }
}
