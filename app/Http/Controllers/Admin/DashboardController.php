<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Core\Auth;
use App\Services\AuditLog;
use App\Services\Engine\ProposalRefresh;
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
            'refresh' => (new ProposalRefresh())->progress(),
            'refreshHours' => [ProposalRefresh::startHour(), ProposalRefresh::endHour()],
        ]);
    }

    /** POST /admin/propostes/refer: programa per a la nit el refet de totes les propostes vigents. */
    public function refreshProposals(Request $request): Response
    {
        if (!(new ProposalRefresh())->request(Auth::id())) {
            return $this->redirect('/admin', t('Ja hi ha un refet de propostes en curs.'));
        }
        AuditLog::record('proposals.refresh_requested');
        return $this->redirect('/admin', t('Les propostes es refaran aquesta nit, entre les :from i les :to h.', [
            'from' => sprintf('%02d:00', ProposalRefresh::startHour()), 'to' => sprintf('%02d:00', ProposalRefresh::endHour())]));
    }

    /** POST /admin/propostes/refer/atura */
    public function cancelRefresh(Request $request): Response
    {
        if ((new ProposalRefresh())->cancel()) {
            AuditLog::record('proposals.refresh_cancelled');
        }
        return $this->redirect('/admin', t('S\'ha aturat el refet de propostes. Les execucions ja començades acabaran.'));
    }

    public function audit(Request $request): Response
    {
        return $this->view('admin.audit', ['title' => t('Registre d\'activitat'), 'entries' => AuditLog::recent(200)]);
    }
}
