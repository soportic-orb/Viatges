<?php

declare(strict_types=1);

/**
 * Executa les migracions pendents.
 *
 * Ús: php bin/migrate.php            aplica les pendents
 *     php bin/migrate.php --status   mostra l'estat sense aplicar res
 */

use App\Core\Config;
use App\Core\Db;
use App\Core\Migrator;

require __DIR__ . '/bootstrap.php';
$options = cli_options($argv);

try {
    $migrator = new Migrator(Db::connection(), Config::basePath('database/migrations'));
    if (isset($options['status'])) {
        $applied = $migrator->applied();
        foreach ($migrator->files() as $file) {
            echo (isset($applied[$file]) ? '[x] ' : '[ ] ') . $file . PHP_EOL;
        }
        foreach ($migrator->modified() as $file) {
            echo "AVÍS: {$file} ha canviat després d'aplicar-se." . PHP_EOL;
        }
        exit(0);
    }
    $done = $migrator->migrate(fn (string $line) => print($line . PHP_EOL));
    echo $done === [] ? "No hi ha migracions pendents.\n" : count($done) . " migracions aplicades.\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
