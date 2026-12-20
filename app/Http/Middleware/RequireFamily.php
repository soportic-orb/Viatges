<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\FamilyRepository;

/**
 * Valida la família activa de la sessió contra la pertinença real (family_user) a
 * CADA petició i fixa el FamilyContext. Si l'usuari ja no hi pertany, se'n tria una altra.
 */
final class RequireFamily implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $userId = (int) Auth::id();
        $families = new FamilyRepository();
        $familyId = Session::get('active_family_id');
        $role = is_int($familyId) ? $families->roleOf($userId, $familyId) : null;

        if ($role === null) {
            $available = $families->familiesOf($userId);
            if ($available === []) {
                Session::put('active_family_id', null);
                return Response::redirect(Auth::isSuperadmin() ? '/admin' : '/sense-familia');
            }
            $familyId = $available[0]['id'];
            $role = $available[0]['role'];
            Session::put('active_family_id', $familyId);
        }

        $family = $families->find((int) $familyId);
        FamilyContext::set(new FamilyContext((int) $familyId, (string) $family['name'], $userId, $role));
        try {
            return $next($request);
        } finally {
            FamilyContext::set(null);
        }
    }
}
