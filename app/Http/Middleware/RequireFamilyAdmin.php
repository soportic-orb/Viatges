<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\FamilyContext;
use App\Core\HttpException;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;

/**
 * Només el family_admin de la família activa. Va després de RequireFamily.
 */
final class RequireFamilyAdmin implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!FamilyContext::require()->isAdmin()) {
            throw new HttpException(403);
        }
        return $next($request);
    }
}
