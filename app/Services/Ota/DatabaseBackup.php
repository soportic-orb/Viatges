<?php

declare(strict_types=1);

namespace App\Services\Ota;

use PDO;

/**
 * Còpia i restauració de la BD amb mysqldump/mysql.
 * Les credencials van en un fitxer temporal 0600, mai a la línia d'ordres.
 */
final class DatabaseBackup
{
    /**
     * @param array{host: string, port: int, database: string, username: string, password: string} $db
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly array $db,
        private readonly string $tmpDir,
        private readonly string $mysqldump = 'mysqldump',
        private readonly string $mysql = 'mysql',
    ) {
    }

    /** Instància amb les credencials de la BD de l'aplicació (config/database.php i config/ota.php). */
    public static function fromConfig(): self
    {
        return new self(\App\Core\Db::connection(), [
            'host' => (string) \App\Core\Config::get('database.host'),
            'port' => (int) \App\Core\Config::get('database.port'),
            'database' => (string) \App\Core\Config::get('database.database'),
            'username' => (string) \App\Core\Config::get('database.username'),
            'password' => (string) \App\Core\Config::get('database.password'),
        ], \App\Core\Config::basePath('storage/tmp'), (string) \App\Core\Config::get('ota.mysqldump', 'mysqldump'),
            (string) \App\Core\Config::get('ota.mysql', 'mysql'));
    }

    /** Crea una còpia comprimida (.sql.gz). */
    public function dump(string $file): void
    {
        $defaults = $this->defaultsFile();
        $sqlFile = $file . '.tmp.sql';
        try {
            $result = Process::run([
                $this->mysqldump,
                '--defaults-extra-file=' . $defaults,
                '--single-transaction', '--quick', '--triggers',
                '--no-tablespaces', '--default-character-set=utf8mb4',
                $this->db['database'],
            ], $this->tmpDir, [], $sqlFile);
            if ($result['code'] !== 0) {
                throw new \RuntimeException('mysqldump ha fallat: ' . $result['output']);
            }
            $this->gzip($sqlFile, $file);
        } finally {
            @unlink($defaults);
            @unlink($sqlFile);
        }
        if (!is_file($file) || filesize($file) === 0) {
            throw new \RuntimeException('La còpia de seguretat és buida.');
        }
    }

    /**
     * Restaura una còpia. Primer esborra TOTES les taules, de manera que també
     * desapareixen les creades per una migració fallida.
     */
    public function restore(string $file): void
    {
        $this->dropAllTables();
        $defaults = $this->defaultsFile();
        $sqlFile = $this->tmpDir . '/restore-' . bin2hex(random_bytes(4)) . '.sql';
        try {
            $this->gunzip($file, $sqlFile);
            $result = Process::run([
                $this->mysql,
                '--defaults-extra-file=' . $defaults,
                '--default-character-set=utf8mb4',
                $this->db['database'],
            ], $this->tmpDir, [], null, $sqlFile);
            if ($result['code'] !== 0) {
                throw new \RuntimeException('La restauració ha fallat: ' . $result['output']);
            }
        } finally {
            @unlink($defaults);
            @unlink($sqlFile);
        }
    }

    public function dropAllTables(): void
    {
        $tables = $this->pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as [$name, $type]) {
                $kind = $type === 'VIEW' ? 'VIEW' : 'TABLE';
                $this->pdo->exec("DROP {$kind} IF EXISTS `" . str_replace('`', '``', (string) $name) . '`');
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /** Esborra les còpies més antigues i en conserva $keep. */
    public static function prune(string $dir, int $keep): void
    {
        $files = glob($dir . '/db-*.sql.gz') ?: [];
        rsort($files, SORT_STRING);
        foreach (array_slice($files, max(1, $keep)) as $old) {
            @unlink($old);
        }
    }

    private function defaultsFile(): string
    {
        $file = $this->tmpDir . '/my-' . bin2hex(random_bytes(6)) . '.cnf';
        $quote = fn (string $v): string => '"' . addcslashes($v, "\\\"") . '"';
        $content = "[client]\n"
            . 'user=' . $quote($this->db['username']) . "\n"
            . 'password=' . $quote($this->db['password']) . "\n"
            . 'host=' . $quote($this->db['host']) . "\n"
            . 'port=' . (int) $this->db['port'] . "\n";
        touch($file);
        chmod($file, 0600);
        file_put_contents($file, $content);
        return $file;
    }

    private function gzip(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb6');
        if ($in === false || $out === false) {
            throw new \RuntimeException('No es pot comprimir la còpia.');
        }
        while (!feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);
    }

    private function gunzip(string $source, string $target): void
    {
        $in = gzopen($source, 'rb');
        $out = fopen($target, 'wb');
        if ($in === false || $out === false) {
            throw new \RuntimeException('No es pot descomprimir la còpia.');
        }
        while (!gzeof($in)) {
            fwrite($out, (string) gzread($in, 1 << 20));
        }
        gzclose($in);
        fclose($out);
    }
}
