<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Repositories\DestinationPhotoRepository;

/**
 * Serveix les còpies locals (WebP) de les fotos d'Openverse i Commons, amb memòria cau llarga.
 */
final class PhotoController extends Controller
{
    public function show(Request $request): Response
    {
        $photo = (new DestinationPhotoRepository())->find($this->intParam($request->param('id')));
        $name = (string) ($photo['local_path'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}\.webp$/', $name)) {
            return $this->notFound();
        }
        $file = Config::basePath('storage/photos/' . $name);
        if (!is_file($file)) {
            return $this->notFound();
        }
        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'Content-Length' => (string) filesize($file),
        ]);
    }
}
