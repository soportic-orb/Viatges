<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Config;
use App\Core\Db;
use App\Services\Ota\DatabaseBackup;
use App\Services\Ota\Updater;
use App\Services\Queue\Queue;

/**
 * Actualització OTA llançada des del panell de superadmin.
 * Després de l'OTA el worker s'atura: el codi carregat en memòria ja no és el del disc.
 */
final class OtaUpdateJob implements Job
{
    public function handle(int $jobId, array $payload): ?array
    {
        $ref = (string) ($payload['ref'] ?? '');
        if (!preg_match('/^v\d+\.\d+\.\d+$/', $ref)) {
            throw new \InvalidArgumentException('Versió no vàlida.');
        }
        $basePath = Config::basePath();
        /** @var array{remote: string, backups_keep: int, git: string, composer: string, mysqldump: string, mysql: string, php: string} $config */
        $config = Config::get('ota');
        $config['php'] = self::cliPhp($config['php']);
        $backup = new DatabaseBackup(Db::connection(), [
            'host' => (string) Config::get('database.host'),
            'port' => (int) Config::get('database.port'),
            'database' => (string) Config::get('database.database'),
            'username' => (string) Config::get('database.username'),
            'password' => (string) Config::get('database.password'),
        ], $basePath . '/storage/tmp', $config['mysqldump'], $config['mysql']);

        $steps = 0;
        $updater = new Updater($basePath, $config, Db::connection(), $backup, function (string $line) use ($jobId, &$steps): void {
            $steps++;
            try {
                Queue::progress($jobId, min(95, $steps * 12), mb_substr($line, 0, 190));
            } catch (\Throwable) {
                // Durant la restauració de la BD la taula pot no existir un moment.
            }
        });
        $userId = isset($payload['user_id']) ? (int) $payload['user_id'] : null;
        $result = $updater->update($ref, true, $userId);
        if (!in_array($result['status'], ['success', 'up_to_date'], true)) {
            // No es reintenta (max_attempts = 1): el resultat queda al registre.
            throw new \RuntimeException(($result['status'] === 'rolled_back' ? 'Rollback fet. ' : '') . (string) $result['error']);
        }
        return ['status' => $result['status'], 'from' => $result['from'], 'to' => $result['to']];
    }

    public function stopsWorker(): bool
    {
        return true;
    }

    /** El worker és CLI, però per si de cas: mai executar els scripts amb php-fpm. */
    private static function cliPhp(string $php): string
    {
        return str_contains(basename($php), 'fpm') ? 'php' : $php;
    }
}
