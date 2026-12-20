<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Maintenance;
use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

/**
 * Durant el manteniment (p. ex. una actualització OTA) es respon 503,
 * excepte a la comprovació de salut.
 */
final class CheckMaintenance implements Middleware
{
    private const ALLOWED = ['/salut'];

    public function handle(Request $request, callable $next): Response
    {
        if (Maintenance::isActive() && !in_array($request->path, self::ALLOWED, true)) {
            $response = $request->wantsJson()
                ? Response::json(['error' => 'manteniment'], 503)
                : View::page('errors.maintenance', [], 503);
            return $response->withHeader('Retry-After', '60');
        }
        return $next($request);
    }
}
