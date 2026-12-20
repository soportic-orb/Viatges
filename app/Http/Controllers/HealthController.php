<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Maintenance;
use App\Core\Request;
use App\Core\Response;
use App\Services\HealthCheck;

/**
 * GET /salut: estat mínim per a la monitorització. No exposa detalls interns.
 */
final class HealthController
{
    public function show(Request $request): Response
    {
        $result = (new HealthCheck())->run();
        $status = Maintenance::isActive() ? 'manteniment' : ($result['ok'] ? 'ok' : 'error');
        return Response::json(['status' => $status, 'version' => $result['version']], $result['ok'] ? 200 : 503);
    }
}
