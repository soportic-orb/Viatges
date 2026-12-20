<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Exigeix un usuari autenticat i actiu.
 */
final class Authenticate implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::check()) {
            if ($request->wantsJson()) {
                throw new HttpException(401, 'Cal iniciar sessió.');
            }
            if ($request->method === 'GET') {
                Session::put('intended', $request->path);
            }
            return Response::redirect('/entrar');
        }
        return $next($request);
    }
}
