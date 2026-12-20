<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Un middleware rep la petició i el següent pas de la cadena.
 */
interface Middleware
{
    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response;
}
