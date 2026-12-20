<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Http\Controllers\Planner\ProposalsController;
use App\Repositories\UserRepository;

/**
 * Canvi d'idioma (selector de la capçalera). Es desa al compte, a la sessió i en una galeta
 * perquè també s'apliqui a les pàgines sense sessió (errors, pàgina d'entrada).
 */
final class LocaleController extends Controller
{
    /** POST /idioma */
    public function switch(Request $request): Response
    {
        $locale = Lang::normalize((string) $request->input('locale', '')) ?? Lang::DEFAULT;
        Session::put('locale', $locale);
        if (Auth::id() !== null) {
            (new UserRepository())->setLocale((int) Auth::id(), $locale);
        }
        Lang::set($locale);
        $cookie = sprintf('%s=%s; Path=/; Max-Age=31536000; SameSite=Lax%s', Lang::COOKIE, $locale, $request->isSecure() ? '; Secure' : '');
        return Response::redirect(ProposalsController::back($request, '/'))
            ->withHeader('Set-Cookie', $cookie);
    }
}
