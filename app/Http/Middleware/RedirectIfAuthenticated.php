<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;

/**
 * Les pàgines d'entrada no tenen sentit amb la sessió ja iniciada.
 */
final class RedirectIfAuthenticated implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        return Auth::check() ? Response::redirect('/') : $next($request);
    }
}
