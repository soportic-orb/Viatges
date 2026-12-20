<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;

/**
 * Només superadmin. Va després d'Authenticate.
 */
final class RequireSuperadmin implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::isSuperadmin()) {
            throw new HttpException(403);
        }
        return $next($request);
    }
}
