<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\HealthCheck;

/**
 * Inici del panell de superadmin. No mostra dades privades de cap família.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $count = fn (string $sql): int => (int) (Db::first($sql)['n'] ?? 0);
        return $this->view('admin.dashboard', [
            'title' => t('Administració'),
            'stats' => [
                'families' => $count('SELECT COUNT(*) AS n FROM families WHERE is_active = 1'),
                'users' => $count('SELECT COUNT(*) AS n FROM users WHERE is_active = 1'),
                'invitations' => $count('SELECT COUNT(*) AS n FROM invitations WHERE accepted_at IS NULL AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()'),
                'jobs' => $count("SELECT COUNT(*) AS n FROM jobs WHERE status IN ('pending', 'running')"),
            ],
            'health' => (new HealthCheck())->run(),
        ]);
    }

    public function audit(Request $request): Response
    {
        return $this->view('admin.audit', ['title' => t('Registre d\'activitat'), 'entries' => AuditLog::recent(200)]);
    }
}
