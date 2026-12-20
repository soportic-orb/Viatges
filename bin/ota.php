<?php

declare(strict_types=1);

/**
 * Actualització OTA per línia d'ordres (el panell de superadmin la llançarà com a feina a F1).
 *
 * Ús: php bin/ota.php --list                 tags disponibles i versió actual
 *     php bin/ota.php --ref=v0.2.0           actualitza a aquest tag
 *     php bin/ota.php --ref=v0.2.0 --no-fetch  sense git fetch (repositori ja al dia)
 *
 * Seqüència: manteniment → còpia de la BD → checkout → composer (si cal) →
 * migracions → health check; si falla, rollback del codi i de la BD.
 */

use App\Core\Config;
use App\Core\Db;
use App\Services\Ota\DatabaseBackup;
use App\Services\Ota\Updater;

$basePath = require __DIR__ . '/bootstrap.php';
$options = cli_options($argv);

/** @var array{remote: string, backups_keep: int, git: string, composer: string, mysqldump: string, mysql: string, php: string} $config */
$config = Config::get('ota');

$pdo = null;
$backup = null;
try {
    $pdo = Db::connection();
    $backup = new DatabaseBackup($pdo, [
        'host' => (string) Config::get('database.host'),
        'port' => (int) Config::get('database.port'),
        'database' => (string) Config::get('database.database'),
        'username' => (string) Config::get('database.username'),
        'password' => (string) Config::get('database.password'),
    ], $basePath . '/storage/tmp', $config['mysqldump'], $config['mysql']);
} catch (\Throwable $e) {
    fwrite(STDERR, "ERROR: no hi ha connexió amb la BD. No es pot actualitzar sense còpia de seguretat.\n");
    exit(1);
}

$updater = new Updater($basePath, $config, $pdo, $backup, fn (string $line) => print($line . PHP_EOL));

try {
    if (isset($options['list'])) {
        echo 'Versió actual: ' . $updater->currentRef() . PHP_EOL;
        foreach ($updater->availableTags(!isset($options['no-fetch'])) as $tag) {
            echo '  ' . $tag . PHP_EOL;
        }
        exit(0);
    }
    $ref = $options['ref'] ?? null;
    if (!is_string($ref) || $ref === '') {
        fwrite(STDERR, "Indica la versió: php bin/ota.php --ref=vX.Y.Z (o --list)\n");
        exit(2);
    }
    $result = $updater->update($ref, !isset($options['no-fetch']));
    echo PHP_EOL . match ($result['status']) {
        'success' => "Actualització completada: {$result['from']} → {$result['to']}",
        'up_to_date' => 'Ja estava actualitzat.',
        'rolled_back' => "L'actualització ha fallat i s'ha fet rollback a {$result['from']}. Motiu: {$result['error']}",
        default => "L'actualització no s'ha pogut fer: {$result['error']}",
    } . PHP_EOL;
    exit(in_array($result['status'], ['success', 'up_to_date'], true) ? 0 : 1);
} catch (\Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
