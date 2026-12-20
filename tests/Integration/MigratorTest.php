<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\Migrator;
use Tests\DatabaseTestCase;

final class MigratorTest extends DatabaseTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/viatges-mig-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testLesMigracionsDelProjecteCreenLesTaulesDelNucli(): void
    {
        $tables = Db::connection()->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['migrations', 'settings', 'sessions', 'jobs', 'audit_log', 'updates_log'] as $t) {
            self::assertContains($t, $tables);
        }
    }

    public function testAplicaEnOrdreUnSolCopIDetectaCanvis(): void
    {
        file_put_contents($this->dir . '/002_b.sql', 'INSERT INTO t_prova (v) VALUES (2);');
        file_put_contents($this->dir . '/001_a.sql', 'CREATE TABLE t_prova (v INT); INSERT INTO t_prova (v) VALUES (1);');
        file_put_contents($this->dir . '/nom_incorrecte.sql', 'SELECT 1;');
        $m = new Migrator(Db::connection(), $this->dir);

        self::assertSame(['001_a.sql', '002_b.sql'], $m->migrate());
        self::assertSame([], $m->migrate());
        self::assertSame([1, 2], array_map('intval', Db::connection()->query('SELECT v FROM t_prova ORDER BY v')->fetchAll(\PDO::FETCH_COLUMN)));

        file_put_contents($this->dir . '/001_a.sql', '-- modificada');
        self::assertSame(['001_a.sql'], $m->modified());
        Db::connection()->exec('DROP TABLE t_prova');
    }

    public function testUnaMigracioQueFallaNoEsRegistra(): void
    {
        file_put_contents($this->dir . '/001_ok.sql', 'CREATE TABLE t_ok (v INT);');
        file_put_contents($this->dir . '/002_ko.sql', 'CREATE TABLE t_ko (v INT); SELECT * FROM taula_inexistent;');
        $m = new Migrator(Db::connection(), $this->dir);
        try {
            $m->migrate();
            self::fail('Havia de fallar');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('002_ko.sql', $e->getMessage());
        }
        self::assertSame(['002_ko.sql'], $m->pending());
        Db::connection()->exec('DROP TABLE IF EXISTS t_ok, t_ko');
    }
}
