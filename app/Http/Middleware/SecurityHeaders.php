<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Middleware;
use App\Core\Request;
use App\Core\Response;

/**
 * Capçaleres de seguretat. La CSP no permet scripts en línia: Alpine es fa servir
 * amb la build CSP i els components es registren a public/assets/js/app.js.
 */
final class SecurityHeaders implements Middleware
{
    /** Orígens d'imatges externes permesos (fotos amb hotlinking). */
    private const IMG_HOSTS = 'https://images.unsplash.com https://upload.wikimedia.org';

    public function handle(Request $request, callable $next): Response
    {
        $response = $next($request);
        $response->headers += [
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: "
                . self::IMG_HOSTS . "; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];
        if ($request->isSecure()) {
            $response->headers += ['Strict-Transport-Security' => 'max-age=31536000'];
        }
        return $response;
    }
}
