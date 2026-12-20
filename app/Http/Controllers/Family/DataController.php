<?php

declare(strict_types=1);

namespace App\Http\Controllers\Family;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Http\Controllers\Controller;
use App\Repositories\FamilyRepository;
use App\Services\AuditLog;
use App\Services\Gdpr\FamilyDeletion;
use App\Services\Gdpr\FamilyExport;

/**
 * Dades de la família (RGPD, F8): exportació en ZIP i esborrat definitiu. Només family_admin,
 * i totes dues accions demanen la contrasenya de qui les fa.
 */
final class DataController extends Controller
{
    private const BACK = '/familia/dades';

    public function show(Request $request): Response
    {
        $ctx = FamilyContext::require();
        $members = (new FamilyRepository())->members($ctx->familyId);
        $leaving = array_values(array_filter($members, static function (array $m) use ($ctx): bool {
            $memberships = (new FamilyRepository())->familiesOf((int) $m['id']);
            return count(array_filter($memberships, static fn (array $f): bool => (int) $f['id'] !== $ctx->familyId)) === 0;
        }));
        return $this->view('family.data', [
            'title' => t('Dades de la família'),
            'familyName' => $ctx->familyName,
            'membersDeleted' => array_column($leaving, 'name'),
            'keepDays' => (int) \App\Core\Config::get('backup.keep_days', 14),
        ]);
    }

    public function export(Request $request): Response
    {
        if (!$this->passwordOk($request)) {
            return $this->invalid(self::BACK, ['export_password' => t('La contrasenya no és correcta.')]);
        }
        $file = (new FamilyExport())->build();
        AuditLog::record('family.exported', 'family', FamilyContext::require()->familyId);
        return (new Response($file['content'], 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $file['filename'] . '"',
            'Cache-Control' => 'no-store',
        ]));
    }

    public function destroy(Request $request): Response
    {
        $ctx = FamilyContext::require();
        $errors = [];
        if (!$this->passwordOk($request, 'delete_password')) {
            $errors['delete_password'] = t('La contrasenya no és correcta.');
        }
        if (trim((string) $request->input('confirm_name', '')) !== $ctx->familyName) {
            $errors['confirm_name'] = t('Escriu el nom de la família exactament com surt a dalt.');
        }
        if ($errors !== []) {
            return $this->invalid(self::BACK, $errors);
        }
        $userId = (int) Auth::id();
        (new FamilyDeletion())->delete($ctx->familyId);
        FamilyContext::set(null);

        // Si el compte de qui esborra també ha desaparegut, es tanca la sessió.
        if ((new \App\Repositories\UserRepository())->find($userId) === null) {
            Auth::logout();
            return Response::redirect('/entrar?compte=esborrat');
        }
        Session::forget('active_family_id');
        Session::regenerate();
        return $this->redirect('/', t('La família :name s\'ha esborrat amb totes les seves dades.', ['name' => $ctx->familyName]));
    }

    private function passwordOk(Request $request, string $field = 'export_password'): bool
    {
        $user = Auth::user();
        return $user !== null && password_verify((string) $request->input($field, ''), (string) $user['password_hash']);
    }
}
