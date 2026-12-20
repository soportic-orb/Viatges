<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use Tests\DatabaseTestCase;

/**
 * Prova real de l'OTA: un repositori remot (bare), un "servidor" clonat a v0.1.0 i
 * dos tags nous. v0.2.0 s'ha d'aplicar bé; v0.3.0 té una migració que falla i
 * s'ha de fer rollback del codi i de la BD.
 */
final class OtaTest extends DatabaseTestCase
{
    private string $tmp;
    private string $dev;
    private string $server;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['git', 'mysqldump', 'mysql'] as $bin) {
            if (trim((string) shell_exec('command -v ' . $bin)) === '') {
                self::markTestSkipped("Cal {$bin} per a aquest test.");
            }
        }
        self::resetDatabase(); // el servidor parteix d'una BD buida
        $this->tmp = sys_get_temp_dir() . '/viatges-ota-' . bin2hex(random_bytes(4));
        $this->dev = $this->tmp . '/dev';
        $this->server = $this->tmp . '/server';
        mkdir($this->dev, 0777, true);

        // Còpia del projecte (fitxers versionables) com a repositori de desenvolupament.
        $root = Config::basePath();
        $files = array_filter(explode("\n", $this->sh(['git', 'ls-files', '--cached', '--others', '--exclude-standard'], $root)));
        foreach ($files as $file) {
            if (!is_file($root . '/' . $file)) {
                continue;
            }
            @mkdir(dirname($this->dev . '/' . $file), 0777, true);
            copy($root . '/' . $file, $this->dev . '/' . $file);
        }
        $this->setVersion('0.1.0');
        $this->sh(['git', 'init', '--quiet', '--initial-branch=main'], $this->dev);
        $this->commitAndTag('v0.1.0');

        $this->sh(['git', 'init', '--quiet', '--bare', $this->tmp . '/remote.git'], $this->tmp);
        $this->sh(['git', 'remote', 'add', 'origin', $this->tmp . '/remote.git'], $this->dev);
        $this->sh(['git', 'push', '--quiet', 'origin', 'main', '--tags'], $this->dev);

        // "Servidor": clon a v0.1.0, vendor compartit i .env apuntant a la BD de tests.
        $this->sh(['git', 'clone', '--quiet', $this->tmp . '/remote.git', $this->server], $this->tmp);
        $this->sh(['git', 'checkout', '--quiet', 'v0.1.0'], $this->server);
        symlink($root . '/vendor', $this->server . '/vendor');
        $env = (string) file_get_contents($root . '/.env');
        $env = (string) preg_replace('/^DB_DATABASE=.*$/m', 'DB_DATABASE=' . Config::get('database.database'), $env);
        file_put_contents($this->server . '/.env', $env);
        $this->php(['bin/migrate.php']);
    }

    protected function tearDown(): void
    {
        if (isset($this->tmp) && is_dir($this->tmp)) {
            $this->sh(['rm', '-rf', $this->tmp], sys_get_temp_dir());
        }
        Db::setConnection(null);
        parent::tearDown();
    }

    public function testActualitzacioCorrectaIRollbackDeMigracioFallida(): void
    {
        // v0.2.0: migració correcta.
        file_put_contents($this->dev . '/database/migrations/900_ota_ok.sql', 'CREATE TABLE ota_ok (id INT PRIMARY KEY); INSERT INTO ota_ok VALUES (1);');
        $this->setVersion('0.2.0');
        $this->commitAndTag('v0.2.0');

        // v0.3.0: crea una taula i després falla.
        file_put_contents($this->dev . '/database/migrations/901_ota_ko.sql', 'CREATE TABLE ota_parcial (id INT); INSERT INTO taula_que_no_existeix VALUES (1);');
        $this->setVersion('0.3.0');
        $this->commitAndTag('v0.3.0');
        $this->sh(['git', 'push', '--quiet', 'origin', 'main', '--tags'], $this->dev);

        $list = $this->php(['bin/ota.php', '--list']);
        self::assertStringContainsString('Versió actual: v0.1.0', $list['output']);
        self::assertStringContainsString('v0.3.0', $list['output']);

        // 1. Actualització correcta.
        $ok = $this->php(['bin/ota.php', '--ref=v0.2.0']);
        self::assertSame(0, $ok['code'], $ok['output']);
        self::assertSame('0.2.0', trim((string) file_get_contents($this->server . '/VERSION')));
        self::assertTrue($this->tableExists('ota_ok'));
        self::assertFileDoesNotExist($this->server . '/storage/maintenance.json');
        self::assertFileExists($this->server . '/storage/opcache-reset.flag');
        self::assertCount(1, glob($this->server . '/storage/backups/db-*.sql.gz') ?: []);

        // 2. Actualització que falla → rollback.
        $ko = $this->php(['bin/ota.php', '--ref=v0.3.0']);
        self::assertSame(1, $ko['code'], $ko['output']);
        self::assertStringContainsString('rollback', $ko['output']);
        self::assertSame('0.2.0', trim((string) file_get_contents($this->server . '/VERSION')));
        self::assertSame(
            $this->sh(['git', 'rev-parse', 'v0.2.0^{commit}'], $this->server),
            $this->sh(['git', 'rev-parse', 'HEAD'], $this->server)
        );
        self::assertTrue($this->tableExists('ota_ok'), 'Les dades anteriors es conserven');
        self::assertFalse($this->tableExists('ota_parcial'), 'La taula de la migració fallida ha desaparegut');
        self::assertFileDoesNotExist($this->server . '/storage/maintenance.json');

        $pdo = Db::connection();
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM migrations WHERE filename = '901_ota_ko.sql'")->fetchColumn());
        $log = $pdo->query('SELECT to_ref, status FROM updates_log ORDER BY id')->fetchAll();
        self::assertSame([['to_ref' => 'v0.2.0', 'status' => 'success'], ['to_ref' => 'v0.3.0', 'status' => 'rolled_back']], $log);

        // 3. Tornar a demanar la mateixa versió no fa res.
        $same = $this->php(['bin/ota.php', '--ref=v0.2.0']);
        self::assertSame(0, $same['code']);
        self::assertStringContainsString('Ja estava actualitzat', $same['output']);
    }

    public function testRefusaActualitzarAmbCanvisLocals(): void
    {
        $this->setVersion('0.2.0');
        $this->commitAndTag('v0.2.0');
        $this->sh(['git', 'push', '--quiet', 'origin', 'main', '--tags'], $this->dev);
        file_put_contents($this->server . '/CLAUDE.md', "canvi local\n", FILE_APPEND);

        $res = $this->php(['bin/ota.php', '--ref=v0.2.0']);
        self::assertSame(1, $res['code']);
        self::assertStringContainsString('canvis locals', $res['output']);
        self::assertSame('0.1.0', trim((string) file_get_contents($this->server . '/VERSION')));
        self::assertFileDoesNotExist($this->server . '/storage/maintenance.json');
    }

    private function setVersion(string $v): void
    {
        file_put_contents($this->dev . '/VERSION', $v . "\n");
    }

    private function commitAndTag(string $tag): void
    {
        $this->sh(['git', 'add', '-A'], $this->dev);
        $this->sh(['git', '-c', 'user.email=test@example.invalid', '-c', 'user.name=Test', 'commit', '--quiet', '-m', $tag], $this->dev);
        $this->sh(['git', 'tag', $tag], $this->dev);
    }

    private function tableExists(string $table): bool
    {
        Db::setConnection(null);
        return Db::first('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]) !== null;
    }

    /** @param list<string> $args @return array{code: int, output: string} */
    private function php(array $args): array
    {
        return \App\Services\Ota\Process::run(array_merge([PHP_BINARY], $args), $this->server);
    }

    /** @param list<string> $cmd */
    private function sh(array $cmd, string $cwd): string
    {
        $res = \App\Services\Ota\Process::run($cmd, $cwd);
        if ($res['code'] !== 0) {
            throw new \RuntimeException(implode(' ', $cmd) . ': ' . $res['output']);
        }
        return $res['output'];
    }
}
