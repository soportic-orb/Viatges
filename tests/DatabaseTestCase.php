<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Db;
use App\Core\Migrator;
use PHPUnit\Framework\TestCase;

/**
 * Base per als tests que fan servir MySQL: buida la BD de tests i aplica les migracions.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Db::setConnection(null);
        self::resetDatabase();
        (new Migrator(Db::connection(), Config::basePath('database/migrations')))->migrate();
    }

    public static function resetDatabase(): void
    {
        $pdo = Db::connection();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DROP TABLE `' . str_replace('`', '``', (string) $table) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
