<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Version;
use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\Ota\Updater;
use App\Services\Queue\Queue;

/**
 * Actualitzacions OTA des del panell. L'actualització s'executa com a feina al worker
 * (cron), no dins la petició web, i cal confirmar-la amb la contrasenya.
 */
final class UpdatesController extends Controller
{
    public function index(Request $request): Response
    {
        $updater = $this->updater();
        $tags = [];
        $current = null;
        $gitError = null;
        try {
            $current = $updater->currentRef();
            $tags = $updater->availableTags($request->query('cerca') === '1');
        } catch (\Throwable $e) {
            $gitError = $e->getMessage();
        }
        return $this->view('admin.updates.index', [
            'title' => t('Actualitzacions'),
            'version' => Version::current(),
            'current' => $current,
            'tags' => $tags,
            'gitError' => $gitError,
            'log' => Db::all('SELECT * FROM updates_log ORDER BY id DESC LIMIT 20'),
            'job' => Db::first("SELECT id, status, progress, progress_label, error, payload FROM jobs WHERE type = 'ota.update' ORDER BY id DESC LIMIT 1"),
        ]);
    }

    public function store(Request $request): Response
    {
        $ref = (string) $request->input('ref', '');
        $back = '/admin/actualitzacions';
        if (!preg_match('/^v\d+\.\d+\.\d+$/', $ref)) {
            return $this->invalid($back, ['ref' => t('Tria una versió.')]);
        }
        $user = Auth::user();
        if (!password_verify((string) $request->input('password'), (string) ($user['password_hash'] ?? ''))) {
            return $this->invalid($back, ['password' => t('La contrasenya no és correcta.')], ['ref' => $ref]);
        }
        if (Db::first("SELECT id FROM jobs WHERE type = 'ota.update' AND status IN ('pending', 'running')") !== null) {
            return $this->redirect($back, t('Ja hi ha una actualització en cua o en curs.'));
        }
        $jobId = Queue::push('ota.update', ['ref' => $ref, 'user_id' => Auth::id()], null, 1, 0, 100);
        AuditLog::record('ota.requested', 'job', $jobId, ['ref' => $ref]);
        return $this->redirect($back, t('Actualització a :ref programada. Començarà en menys d\'un minut (cron del worker).', ['ref' => $ref]));
    }

    private function updater(): Updater
    {
        /** @var array{remote: string, backups_keep: int, git: string, composer: string, mysqldump: string, mysql: string, php: string} $config */
        $config = Config::get('ota');
        return new Updater(Config::basePath(), $config, null, null);
    }
}
