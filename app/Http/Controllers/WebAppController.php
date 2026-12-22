<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;

/**
 * Webapp instal·lable (0.14.0): manifest i pàgina «sense connexió». El service worker és un fitxer
 * estàtic (public/sw.js) i només desa al dispositiu els fitxers de /assets/ i aquesta pàgina.
 */
final class WebAppController
{
    public const THEME_LIGHT = '#F7F8F9';
    public const THEME_DARK = '#303336';

    /**
     * Manifest en l'idioma de l'usuari. El navegador el demana sense galetes, per això l'idioma va a
     * l'enllaç (`?lang=`).
     */
    public function manifest(Request $request): Response
    {
        $locale = Lang::normalize((string) $request->query('lang', '')) ?? Lang::locale();
        $manifest = Lang::with($locale, static function () use ($locale): array {
            $icon = static fn (string $file, string $size, string $purpose = 'any'): array => [
                'src' => '/assets/app/' . $file, 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose,
            ];
            return [
                'id' => '/',
                'name' => 'Viatges',
                'short_name' => 'Viatges',
                'description' => t('Propostes de viatges, escapades i activitats per a la vostra família.'),
                'lang' => $locale,
                'dir' => 'ltr',
                'start_url' => '/',
                'scope' => '/',
                'display' => 'standalone',
                'background_color' => self::THEME_LIGHT,
                'theme_color' => self::THEME_LIGHT,
                'icons' => [
                    $icon('icon-192.png', '192x192'),
                    $icon('icon-512.png', '512x512'),
                    $icon('icon-maskable-512.png', '512x512', 'maskable'),
                ],
                'shortcuts' => [
                    ['name' => t('Inici'), 'url' => '/', 'icons' => [$icon('icon-192.png', '192x192')]],
                    ['name' => t('Calendari'), 'url' => '/calendari', 'icons' => [$icon('icon-192.png', '192x192')]],
                    ['name' => t('Activitats'), 'url' => '/activitats', 'icons' => [$icon('icon-192.png', '192x192')]],
                ],
            ];
        });
        return new Response(
            (string) json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            200,
            ['Content-Type' => 'application/manifest+json; charset=UTF-8', 'Cache-Control' => 'no-cache'],
        );
    }

    /**
     * Pàgina que el service worker mostra quan no hi ha connexió (sense cap dada de la família). El
     * service worker en desa les dues versions (`?lang=ca` i `?lang=es`).
     */
    public function offline(Request $request): Response
    {
        $locale = Lang::normalize((string) $request->query('lang', '')) ?? Lang::locale();
        return Lang::with($locale, static fn (): Response => View::page('app.offline'))->withHeader('Cache-Control', 'no-store');
    }
}
