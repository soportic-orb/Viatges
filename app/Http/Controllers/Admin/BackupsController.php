<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\Backup\BackupService;
use App\Services\Queue\Queue;

/**
 * Còpies de seguretat (F8). El panell les llista i en pot demanar una; no permet descarregar-les
 * ni restaurar-les, perquè contenen les dades privades de totes les famílies: això es fa al servidor
 * amb `php bin/backup.php` (vegeu el README).
 */
final class BackupsController extends Controller
{
    public function index(Request $request): Response
    {
        $service = new BackupService();
        return $this->view('admin.backups', [
            'title' => t('Còpies de seguretat'),
            'backups' => $service->list(),
            'keepDays' => (int) Config::get('backup.keep_days', 14),
            'job' => Db::first("SELECT id, status, error FROM jobs WHERE type = 'backup.db' ORDER BY id DESC LIMIT 1"),
        ]);
    }

    public function store(Request $request): Response
    {
        $back = '/admin/copies';
        if (Db::first("SELECT id FROM jobs WHERE type = 'backup.db' AND status IN ('pending', 'running')") !== null) {
            return $this->redirect($back, t('Ja hi ha una còpia en cua o en curs.'));
        }
        $jobId = Queue::push('backup.db', ['kind' => 'manual', 'user_id' => Auth::id()], null, 1, 0, 50);
        AuditLog::record('backup.requested', 'job', $jobId);
        return $this->redirect($back, t('Còpia programada. Es farà en menys d\'un minut (cron del worker).'));
    }
}
