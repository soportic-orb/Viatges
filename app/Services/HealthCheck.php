<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Db;
use App\Core\Migrator;
use App\Core\Version;

/**
 * Comprovació de salut del sistema. La fan servir /salut, bin/health.php i l'OTA.
 */
final class HealthCheck
{
    /**
     * @return array{ok: bool, version: string, checks: array<string, array{ok: bool, detail: string}>, warnings: list<string>}
     */
    public function run(): array
    {
        $checks = [];
        $warnings = [];

        $checks['php'] = [
            'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'detail' => PHP_VERSION,
        ];

        $missing = array_values(array_filter(
            ['pdo_mysql', 'mbstring', 'intl', 'curl', 'gd', 'zip', 'sodium', 'openssl', 'json'],
            fn (string $ext): bool => !extension_loaded($ext)
        ));
        $checks['extensions'] = [
            'ok' => $missing === [],
            'detail' => $missing === [] ? t('totes presents') : t('falten: :list', ['list' => implode(', ', $missing)]),
        ];

        try {
            Db::query('SELECT 1');
            $checks['database'] = ['ok' => true, 'detail' => t('connexió correcta')];
            $migrator = new Migrator(Db::connection(), Config::basePath('database/migrations'));
            $pending = $migrator->pending();
            $checks['migrations'] = [
                'ok' => $pending === [],
                'detail' => $pending === [] ? t('al dia') : tn(':n pendent', ':n pendents', count($pending)),
            ];
            foreach ($migrator->modified() as $file) {
                $warnings[] = t('La migració :file ha canviat després d\'aplicar-se.', ['file' => $file]);
            }
        } catch (\Throwable $e) {
            $checks['database'] = ['ok' => false, 'detail' => t('sense connexió')];
            $checks['migrations'] = ['ok' => false, 'detail' => t('no comprovades')];
        }

        $notWritable = array_values(array_filter(
            ['storage', 'storage/logs', 'storage/cache', 'storage/backups', 'storage/photos', 'storage/tmp'],
            fn (string $dir): bool => !is_dir(Config::basePath($dir)) || !is_writable(Config::basePath($dir))
        ));
        $checks['storage'] = [
            'ok' => $notWritable === [],
            'detail' => $notWritable === [] ? t('escrivible') : t('no escrivible: :list', ['list' => implode(', ', $notWritable)]),
        ];

        $missingPackages = \App\Services\Ota\Dependencies::missing(Config::basePath());
        $checks['dependencies'] = [
            'ok' => $missingPackages === [],
            'detail' => $missingPackages === []
                ? t('totes instal·lades')
                : t('falten a vendor/ (executa composer install --no-dev): :list', ['list' => implode(', ', $missingPackages)]),
        ];

        $checks['assets'] = [
            'ok' => is_file(Config::basePath('public/assets/css/app.css')) && is_file(Config::basePath('public/assets/icons/sprite.svg')),
            'detail' => t('CSS compilat i icones'),
        ];

        $hours = (new \App\Services\Backup\BackupService())->hoursSinceLast();
        if ($hours === null || $hours > (int) Config::get('backup.max_age_hours', 36)) {
            $warnings[] = $hours === null
                ? t('Encara no hi ha cap còpia de seguretat diària (es fa cada nit a les 2:40 si el worker funciona).')
                : t('L\'última còpia de seguretat és de fa :n hores: comprova el cron del worker.', ['n' => $hours]);
        }
        if (Config::get('app.key') === '') {
            $warnings[] = t('APP_KEY no està definida.');
        }
        $missingKeys = $this->missingEnvKeys();
        if ($missingKeys !== []) {
            $warnings[] = t('Claus de .env.example que no són al .env (s\'usa el valor per defecte): :list', ['list' => implode(', ', $missingKeys)]);
        }

        $ok = array_reduce($checks, fn (bool $carry, array $c): bool => $carry && $c['ok'], true);
        return ['ok' => $ok, 'version' => Version::current(), 'checks' => $checks, 'warnings' => $warnings];
    }

    /** @return list<string> Claus de .env.example que no hi són al .env. */
    public function missingEnvKeys(): array
    {
        $example = Config::basePath('.env.example');
        $env = Config::basePath('.env');
        if (!is_file($example) || !is_file($env)) {
            return [];
        }
        $keys = fn (string $file): array => array_map(
            fn (string $line): string => trim(explode('=', $line, 2)[0]),
            array_filter(file($file, FILE_IGNORE_NEW_LINES) ?: [], fn (string $l): bool => (bool) preg_match('/^\s*[A-Z0-9_]+\s*=/', $l))
        );
        return array_values(array_diff($keys($example), $keys($env)));
    }
}
