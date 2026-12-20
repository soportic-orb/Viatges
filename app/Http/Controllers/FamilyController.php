<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\FamilyRepository;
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

    /** GET /familia: membres de la família activa. */
    public function show(Request $request): Response
    {
        $ctx = FamilyContext::require();
        return $this->view('family.show', [
            'title' => 'La meva família',
            'family' => (new FamilyRepository())->find($ctx->familyId),
            'members' => (new FamilyRepository())->members($ctx->familyId),
        ]);
    }
}
