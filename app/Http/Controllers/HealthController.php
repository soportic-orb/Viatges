<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Config;
use App\Core\Maintenance;
use App\Core\Request;
use App\Core\Response;
use App\Services\HealthCheck;

/**
 * GET /salut: estat mínim per a la monitorització. No exposa detalls interns.
 * És pública: el resultat de la comprovació es reaprofita durant uns segons perquè les peticions
 * repetides no facin la feina completa cada vegada.
 */
final class HealthController
{
    private const CACHE_SECONDS = 30;

    public function show(Request $request): Response
    {
        $result = $this->result();
        $status = Maintenance::isActive() ? 'manteniment' : ($result['ok'] ? 'ok' : 'error');
        return Response::json(['status' => $status, 'version' => $result['version']], $result['ok'] ? 200 : 503);
    }

    /** @return array{ok: bool, version: string} */
    private function result(): array
    {
        $file = Config::basePath('storage/cache/health.json');
        if (is_file($file) && filemtime($file) > time() - self::CACHE_SECONDS) {
            $cached = json_decode((string) file_get_contents($file), true);
            if (is_array($cached) && isset($cached['ok'], $cached['version'])) {
                return ['ok' => (bool) $cached['ok'], 'version' => (string) $cached['version']];
            }
        }
        $full = (new HealthCheck())->run();
        $result = ['ok' => (bool) $full['ok'], 'version' => (string) $full['version']];
        @file_put_contents($file, json_encode($result), LOCK_EX);
        return $result;
    }
}
