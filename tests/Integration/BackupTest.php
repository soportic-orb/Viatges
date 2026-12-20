<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Services\Backup\BackupService;
use App\Services\Ota\DatabaseBackup;
use App\Services\Schedule\Scheduler;
use Tests\HttpTestCase;

/**
 * Còpies de seguretat (F8): còpia real amb mysqldump, retenció, noms segurs, programació nocturna
 * i panell de superadmin (sense descàrrega).
 */
final class BackupTest extends HttpTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['mysqldump', 'mysql'] as $bin) {
            if (trim((string) shell_exec('command -v ' . $bin)) === '') {
                self::markTestSkipped("Cal {$bin} per a aquest test.");
            }
        }
        $this->dir = sys_get_temp_dir() . '/viatges-backups-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function service(): BackupService
    {
        return new BackupService(DatabaseBackup::fromConfig(), $this->dir);
    }

    public function testFaUnaCopiaRealQueEsPotRestaurar(): void
    {
        $this->createUser('copia@example.com', 'Abans de la còpia');
        $b = $this->service()->create('daily');
        $this->assertMatchesRegularExpression('/^daily-\d{8}-\d{6}\.sql\.gz$/', $b['name']);
        $this->assertGreaterThan(1000, $b['size']);
        $sql = (string) gzdecode((string) file_get_contents($this->dir . '/' . $b['name']));
        $this->assertStringContainsString('copia@example.com', $sql);
        clearstatcache();
        $this->assertSame('0640', substr(sprintf('%o', fileperms($this->dir . '/' . $b['name'])), -4));
        $this->assertNotNull(Db::first("SELECT id FROM audit_log WHERE action = 'backup.created'"));

        // Restaurar: l'usuari creat després de la còpia desapareix.
        $this->createUser('despres@example.com', 'Després');
        DatabaseBackup::fromConfig()->restore($this->dir . '/' . $b['name']);
        $this->assertNotNull(Db::first('SELECT id FROM users WHERE email = ?', ['copia@example.com']));
        $this->assertNull(Db::first('SELECT id FROM users WHERE email = ?', ['despres@example.com']));
    }

    public function testRetencioIPatroDeNoms(): void
    {
        $now = time();
        $touch = function (string $name, int $daysAgo) use ($now): void {
            file_put_contents($this->dir . '/' . $name, 'x');
            touch($this->dir . '/' . $name, $now - $daysAgo * 86400);
        };
        $touch('daily-20261101-024000.sql.gz', 30);
        $touch('manual-20261120-100000.sql.gz', 20);
        $touch('daily-20261210-024000.sql.gz', 10);
        $touch('daily-20261219-024000.sql.gz', 1);
        $touch('db-20261001-120000-pre-ota.sql.gz', 60); // de l'OTA: aquí no es toca
        $touch('notes.txt', 90);

        $this->assertSame(2, $this->service()->prune($now));
        $names = array_column($this->service()->list(), 'name');
        $this->assertSame(['daily-20261219-024000.sql.gz', 'daily-20261210-024000.sql.gz', 'db-20261001-120000-pre-ota.sql.gz'], $names);
        $this->assertSame('ota', $this->service()->list()[2]['kind']);

        // Si només en queda una d'antiga, no s'esborra.
        unlink($this->dir . '/daily-20261219-024000.sql.gz');
        $touch('daily-20261210-024000.sql.gz', 40);
        $this->assertSame(0, $this->service()->prune($now));

        // Noms amb camins o desconeguts: rebutjats.
        $this->assertNull($this->service()->path('../.env'));
        $this->assertNull($this->service()->path('notes.txt'));
        $this->assertNotNull($this->service()->path('daily-20261210-024000.sql.gz'));
        $this->assertSame(round(40 * 24, 1), $this->service()->hoursSinceLast($now));
    }

    public function testEsProgramaCadaNitIEsPotDemanarDesDelPanell(): void
    {
        $tz = new \DateTimeZone('Europe/Madrid');
        $this->assertNotContains('db-backup', (new Scheduler())->tick(new \DateTimeImmutable('2027-01-12 02:39', $tz)));
        $this->assertContains('db-backup', (new Scheduler())->tick(new \DateTimeImmutable('2027-01-12 02:41', $tz)));
        $this->assertNotNull(Db::first("SELECT id FROM jobs WHERE type = 'backup.db'"));
        Db::query('DELETE FROM jobs');

        $this->createUser('root@example.com', 'Root', true);
        $this->createUser('anna@example.com', 'Anna');
        $this->loginAs('anna@example.com');
        $this->assertSame(403, $this->get('/admin/copies')->status);
        $this->logout();

        $this->loginAs('root@example.com');
        $page = $this->get('/admin/copies');
        $this->assertSame(200, $page->status);
        $this->assertStringNotContainsString('download', $page->body);
        $this->assertRedirect($this->post('/admin/copies'), '/admin/copies');
        $job = Db::first("SELECT payload FROM jobs WHERE type = 'backup.db'");
        $this->assertSame('manual', json_decode((string) $job['payload'], true)['kind']);
        // Una segona petició mentre la primera és a la cua no n'encua cap altra.
        $this->post('/admin/copies');
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM jobs WHERE type = 'backup.db'")['n']);
    }
}
