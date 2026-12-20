<?php

declare(strict_types=1);

/**
 * Arrencada dels tests: carrega el .env i força la BD de tests (mai la de producció).
 */

use App\Core\App;
use App\Core\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

App::boot(dirname(__DIR__));
$testDb = (string) Config::get('database.test_database', 'viatges_test');
if ($testDb === '' || $testDb === Config::get('database.database')) {
    fwrite(STDERR, "DB_DATABASE_TEST ha d'estar definida i ser diferent de DB_DATABASE.\n");
    exit(1);
}
Config::set('database.database', $testDb);
