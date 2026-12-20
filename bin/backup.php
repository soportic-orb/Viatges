<?php

declare(strict_types=1);

/**
 * Còpies de seguretat de la BD (F8).
 *
 * Ús: php bin/backup.php                       fa una còpia ara (storage/backups/manual-*.sql.gz)
 *     php bin/backup.php --list                llista les còpies
 *     php bin/backup.php --restore=<fitxer>    restaura una còpia (demana confirmació; --yes per no demanar-la)
 *
 * La restauració activa el mode manteniment, fa abans una còpia de seguretat de l'estat actual,
 * esborra totes les taules, importa la còpia i aplica les migracions pendents (la còpia pot ser
 * d'una versió anterior). Si falla, torna a l'estat d'abans.
 */

use App\Core\Config;
use App\Core\Db;
use App\Core\Maintenance;
use App\Core\Migrator;
use App\Services\AuditLog;
use App\Services\Backup\BackupService;
use App\Services\Ota\DatabaseBackup;

require __DIR__ . '/bootstrap.php';

$args = array_slice($argv, 1);
$service = new BackupService();
$restore = null;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--restore=')) {
        $restore = substr($arg, 10);
    }
}

if (in_array('--list', $args, true)) {
    foreach ($service->list() as $b) {
        printf("%s  %-7s %8.1f KB  %s\n", date('Y-m-d H:i', $b['mtime']), $b['kind'], $b['size'] / 1024, $b['name']);
    }
    exit(0);
}

if ($restore === null) {
    $b = $service->create('manual');
    printf("Còpia feta: %s (%.1f KB)\n", $b['name'], $b['size'] / 1024);
    exit(0);
}

$file = $service->path(basename($restore));
if ($file === null) {
    fwrite(STDERR, "No hi ha cap còpia amb aquest nom a storage/backups/. Mira-les amb --list.\n");
    exit(1);
}
if (!in_array('--yes', $args, true)) {
    echo "Això substituirà TOTA la base de dades per la còpia " . basename($file) . ".\nEscriu «restaura» per continuar: ";
    if (trim((string) fgets(STDIN)) !== 'restaura') {
        echo "Cancel·lat.\n";
        exit(1);
    }
}

$db = DatabaseBackup::fromConfig();
Maintenance::enable('Restauració d\'una còpia de seguretat');
$safety = null;
try {
    $safety = $service->create('manual');
    echo "Còpia de l'estat actual: {$safety['name']}\n";
    $db->restore($file);
    $applied = (new Migrator(Db::connection(), Config::basePath('database/migrations')))->migrate();
    AuditLog::record('backup.restored', 'backup', null, ['file' => basename($file), 'safety' => $safety['name'], 'migrations' => count($applied)]);
    echo 'Restaurada ' . basename($file) . '. Migracions aplicades després: ' . count($applied) . "\n";
    $code = 0;
} catch (\Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    if ($safety !== null) {
        fwrite(STDERR, "Es torna a l'estat d'abans ({$safety['name']})...\n");
        $db->restore($service->dir() . '/' . $safety['name']);
    }
    $code = 1;
} finally {
    Maintenance::disable();
}
exit($code);
