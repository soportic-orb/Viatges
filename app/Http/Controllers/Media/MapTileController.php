<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Core\Config;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Providers\Http\HttpClient;

/**
 * Teseles del mapa a través del servidor (providers.map.proxy). El servidor les demana a OSM amb el
 * User-Agent de l'aplicació i el Referer del web, i les guarda a storage/cache/tiles uns dies (memòria
 * cau compartida per totes les famílies). Així el mapa no depèn que el navegador enviï el Referer (si
 * no l'envia, OSM respon «Access blocked») i l'IP de les famílies no arriba a OSM.
 */
final class MapTileController extends Controller
{
    /** Imatge PNG transparent d'1×1 quan no hi ha tesela (no trenca el mapa). */
    private const EMPTY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function show(Request $request): Response
    {
        $z = (int) $request->param('z');
        $x = (int) $request->param('x');
        $y = (int) $request->param('y');
        $max = (int) Config::get('providers.map.max_zoom', 19);
        if ($z > min($max, 19) || $x >= (1 << $z) || $y >= (1 << $z)) {
            return $this->notFound();
        }
        $file = Config::basePath("storage/cache/tiles/{$z}/{$x}/{$y}.png");
        $days = max(1, (int) Config::get('providers.map.cache_days', 7));
        $fresh = is_file($file) && filemtime($file) > time() - $days * 86400;
        if (!$fresh) {
            $png = $this->fetch($z, $x, $y);
            if ($png !== null) {
                $this->store($file, $png);
                return self::image($png, $days);
            }
            if (!is_file($file)) {
                // Sense tesela: imatge buida amb memòria cau curta, perquè es torni a provar aviat.
                return new Response((string) base64_decode(self::EMPTY_PNG), 200, [
                    'Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=60',
                ]);
            }
        }
        return self::image((string) file_get_contents($file), $days);
    }

    private function fetch(int $z, int $x, int $y): ?string
    {
        $template = (string) Config::get('providers.map.tile_url', '');
        if (parse_url($template, PHP_URL_SCHEME) !== 'https') {
            return null;
        }
        $url = strtr($template, ['{z}' => (string) $z, '{x}' => (string) $x, '{y}' => (string) $y, '{s}' => 'a']);
        try {
            $referer = rtrim((string) Config::get('app.url', ''), '/') . '/';
            $png = (new HttpClient())->download($url, 10.0, $referer !== '/' ? ['Referer' => $referer] : []);
        } catch (\Throwable $e) {
            Logger::log('warning', 'No s\'ha pogut obtenir una tesela del mapa', ['z' => $z, 'error' => $e->getMessage()]);
            return null;
        }
        // Només imatges PNG (OSM respon amb una imatge d'error si bloqueja; no es desa si no és PNG).
        return str_starts_with($png, "\x89PNG") ? $png : null;
    }

    private function store(string $file, string $png): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $png) !== false) {
            @rename($tmp, $file);
        }
    }

    private static function image(string $png, int $days): Response
    {
        return new Response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=' . ($days * 86400),
            'Content-Length' => (string) strlen($png),
        ]);
    }
}
