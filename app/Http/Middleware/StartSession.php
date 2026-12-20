<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class StartSession implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        Session::start($request);
        // Idioma: el del compte si s'ha entrat; si no, el triat en aquesta sessió (o el detectat).
        $user = Auth::user();
        $locale = $user !== null ? Lang::normalize((string) ($user['locale'] ?? '')) : Lang::normalize(Session::get('locale'));
        if ($locale !== null) {
            Lang::set($locale);
        }
        return $next($request);
    }
}
