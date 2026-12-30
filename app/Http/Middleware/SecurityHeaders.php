<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Config;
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
                . self::IMG_HOSTS . self::providerImageHosts() . self::tileHost() . "; font-src 'self'; connect-src 'self'; manifest-src 'self'; worker-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'",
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

    /** Servidors d'imatges de Nuitee (logotips i fotos d'hotels), com els filtra provider_image(). */
    public static function providerImageHosts(): string
    {
        $out = '';
        foreach (preg_split('/[\s,]+/', (string) Config::get('providers.liteapi.image_hosts', '')) ?: [] as $host) {
            $host = strtolower(trim($host));
            if (preg_match('/^(\*\.)?[a-z0-9.-]+\.[a-z]{2,}$/', $host) === 1) {
                $out .= ' https://' . $host;
            }
        }
        return $out;
    }

    /** Origen del servidor de mapes (MAP_TILE_URL), si el navegador hi va directament i és un URL https vàlid. */
    private static function tileHost(): string
    {
        if (Config::get('providers.map.proxy', true)) {
            return ''; // teseles servides pel mateix servidor ('self')
        }
        $url = (string) Config::get('providers.map.tile_url', '');
        $host = parse_url($url, PHP_URL_HOST);
        return parse_url($url, PHP_URL_SCHEME) === 'https' && is_string($host) && preg_match('/^[a-z0-9.-]+$/i', $host)
            ? ' https://' . $host : '';
    }
}
