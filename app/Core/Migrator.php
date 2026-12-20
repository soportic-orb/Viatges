<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Executa les migracions SQL numerades (database/migrations/NNN_nom.sql) i les
 * registra a la taula `migrations` amb el checksum del fitxer.
 *
 * Les migracions són només cap endavant: el rollback d'una actualització es fa
 * restaurant la còpia de seguretat de la BD.
 */
final class Migrator
{
    public function __construct(private readonly PDO $pdo, private readonly string $path)
    {
    }

    public function ensureTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                filename VARCHAR(190) NOT NULL UNIQUE,
                checksum CHAR(64) NOT NULL,
                applied_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
    }

    /** @return list<string> Noms de fitxer ordenats. */
    public function files(): array
    {
        $files = array_map('basename', glob($this->path . '/*.sql') ?: []);
        $files = array_values(array_filter($files, fn (string $f): bool => (bool) preg_match('/^\d{3,}_[a-z0-9_]+\.sql$/', $f)));
        sort($files, SORT_STRING);
        return $files;
    }

    /** @return array<string, string> filename => checksum */
    public function applied(): array
    {
        $this->ensureTable();
        $rows = $this->pdo->query('SELECT filename, checksum FROM migrations ORDER BY filename')->fetchAll(PDO::FETCH_KEY_PAIR);
        return $rows === false ? [] : $rows;
    }

    /** @return list<string> */
    public function pending(): array
    {
        $applied = $this->applied();
        return array_values(array_filter($this->files(), fn (string $f): bool => !isset($applied[$f])));
    }

    /** @return list<string> Migracions aplicades el contingut de les quals ha canviat. */
    public function modified(): array
    {
        $modified = [];
        foreach ($this->applied() as $file => $checksum) {
            $full = $this->path . '/' . $file;
            if (is_file($full) && hash_file('sha256', $full) !== $checksum) {
                $modified[] = $file;
            }
        }
        return $modified;
    }

    /**
     * Aplica les migracions pendents. S'atura a la primera que falla.
     *
     * @param callable(string): void|null $output
     * @return list<string> Migracions aplicades.
     */
    public function migrate(?callable $output = null): array
    {
        $done = [];
        foreach ($this->pending() as $file) {
            $output && $output("Aplicant {$file}…");
            $full = $this->path . '/' . $file;
            $sql = (string) file_get_contents($full);
            foreach (SqlSplitter::split($sql) as $statement) {
                try {
                    $this->pdo->exec($statement);
                } catch (\PDOException $e) {
                    throw new \RuntimeException("La migració {$file} ha fallat: " . $e->getMessage(), 0, $e);
                }
            }
            $stmt = $this->pdo->prepare('INSERT INTO migrations (filename, checksum, applied_at) VALUES (?, ?, UTC_TIMESTAMP())');
            $stmt->execute([$file, hash_file('sha256', $full)]);
            $done[] = $file;
        }
        return $done;
    }
}
