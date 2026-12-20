<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;

/**
 * Exigeix un token CSRF vàlid a totes les peticions que modifiquen dades.
 */
final class VerifyCsrf implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $token = $request->input(Csrf::FIELD) ?? $request->header('x-csrf-token');
            if (!Csrf::verify(is_string($token) ? $token : null)) {
                throw new HttpException(419, 'La sessió ha caducat. Torna-ho a provar.');
            }
        }
        return $next($request);
    }
}
