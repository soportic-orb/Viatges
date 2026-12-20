<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\TransportProfileRepository;
use App\Repositories\Family\TravelerRepository;
use App\Repositories\FamilyRepository;
use App\Repositories\InvitationRepository;
use App\Services\Family\Age;
use App\Repositories\UserRepository;

/**
 * Família activa: selector i fitxa de la família.
 */
final class FamilyController extends Controller
{
    /** POST /familia/activa: canvia la família activa (només si l'usuari n'és membre). */
    public function switch(Request $request): Response
    {
        $raw = (string) $request->input('family_id', '');
        $familyId = ctype_digit($raw) ? (int) $raw : 0;
        $userId = (int) Auth::id();
        if ($familyId < 1 || (new FamilyRepository())->roleOf($userId, $familyId) === null) {
            // No revelem si la família existeix.
            $this->notFound();
        }
        Session::regenerate();
        Session::put('active_family_id', $familyId);
        (new UserRepository())->setLastFamily($userId, $familyId);
        return Response::redirect('/');
    }

    /** GET /familia: resum de la família activa (tothom la veu; només el family_admin la pot editar). */
    public function show(Request $request): Response
    {
        $ctx = FamilyContext::require();
        $families = new FamilyRepository();
        $today = new \DateTimeImmutable('today');
        $travelers = array_map(static function (array $t) use ($today): array {
            $t['age'] = $t['kind'] === 'child' ? Age::at((int) $t['birth_month'], (int) $t['birth_year'], $today) : null;
            return $t;
        }, (new TravelerRepository())->all());
        return $this->view('family.show', [
            'title' => t('La meva família'),
            'isAdmin' => $ctx->isAdmin(),
            'currentUserId' => (int) Auth::id(),
            'family' => $families->find($ctx->familyId),
            'members' => $families->members($ctx->familyId),
            'invitations' => $ctx->isAdmin() ? (new InvitationRepository())->pendingForFamily($ctx->familyId) : [],
            'travelers' => $travelers,
            'vehicles' => (new TransportProfileRepository())->all(),
            'prefs' => (new PreferencesRepository())->current(),
        ]);
    }
}
