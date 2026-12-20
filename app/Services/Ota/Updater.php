<?php

declare(strict_types=1);

namespace App\Services\Ota;

use App\Core\Maintenance;
use App\Core\Version;
use PDO;

/**
 * Actualització OTA: manteniment → còpia de la BD → checkout del tag → composer
 * (si cal) → migracions → health check. Si un pas falla, rollback del codi i de la BD.
 *
 * Les migracions i el health check s'executen en processos nous perquè facin
 * servir el codi ja actualitzat (aquest procés només coordina).
 */
final class Updater
{
    /** @var list<array{step: string, ok: bool, detail: string, at: string}> */
    private array $steps = [];
    /** @var callable(string): void */
    private $output;
    private ?int $logId = null;
    private bool $composerChanged = false;
    private string $logFile;

    /**
     * @param array{remote: string, backups_keep: int, git: string, composer: string, mysqldump: string, mysql: string, php: string} $config
     * @param callable(string): void|null $output
     */
    public function __construct(
        private readonly string $basePath,
        private readonly array $config,
        private readonly ?PDO $pdo,
        private readonly ?DatabaseBackup $backup,
        ?callable $output = null,
    ) {
        $this->output = $output ?? static function (string $line): void {
        };
        $this->logFile = $basePath . '/storage/logs/ota-' . date('Ymd-His') . '.log';
    }

    /** Tags de versió disponibles (vX.Y.Z), del més nou al més antic. */
    public function availableTags(bool $fetch = true): array
    {
        if ($fetch) {
            $this->git(['fetch', '--tags', '--force', '--quiet', $this->config['remote']]);
        }
        $tags = array_filter(explode("\n", $this->git(['tag', '--list', 'v*'])), fn (string $t): bool => (bool) preg_match('/^v\d+\.\d+\.\d+$/', $t));
        usort($tags, fn (string $a, string $b): int => version_compare(ltrim($b, 'v'), ltrim($a, 'v')));
        return array_values($tags);
    }

    public function currentRef(): string
    {
        $tag = $this->tryGit(['describe', '--tags', '--exact-match', 'HEAD']);
        return $tag ?? substr($this->git(['rev-parse', 'HEAD']), 0, 12);
    }

    /**
     * @return array{status: string, from: string, to: string, steps: list<array{step: string, ok: bool, detail: string, at: string}>, error: ?string}
     */
    public function update(string $ref, bool $fetch = true, ?int $userId = null): array
    {
        $lock = fopen($this->basePath . '/storage/ota.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException('Ja hi ha una actualització en curs.');
        }

        $fromCommit = '';
        $fromRef = '';
        $backupFile = null;
        $codeChanged = false;
        $status = 'failed';
        $error = null;
        $lockHashBefore = $this->composerLockHash();

        try {
            // 1. Comprovacions prèvies (sense tocar res).
            $this->step('Comprovacions prèvies', function () use (&$fromCommit, &$fromRef, $ref, $fetch): string {
                $dirty = $this->git(['status', '--porcelain', '--untracked-files=no']);
                if ($dirty !== '') {
                    throw new \RuntimeException("L'arbre de treball té canvis locals:\n" . $dirty);
                }
                if ($fetch) {
                    $this->git(['fetch', '--tags', '--force', '--quiet', $this->config['remote']]);
                }
                if ($this->tryGit(['rev-parse', '--verify', '--quiet', $ref . '^{commit}']) === null) {
                    throw new \RuntimeException("La referència {$ref} no existeix.");
                }
                $fromCommit = $this->git(['rev-parse', 'HEAD']);
                $fromRef = $this->currentRef();
                return "{$fromRef} → {$ref}";
            });

            if ($this->git(['rev-parse', $ref . '^{commit}']) === $fromCommit) {
                $this->say("Ja és a {$ref}. No cal actualitzar.");
                return ['status' => 'up_to_date', 'from' => $fromRef, 'to' => $ref, 'steps' => $this->steps, 'error' => null];
            }

            // 2. Manteniment.
            $this->step('Mode manteniment activat', function (): string {
                Maintenance::enable('Actualització en curs');
                return '';
            });
            $this->openLog($fromRef, $ref, $userId);

            // 3. Còpia de la BD.
            if ($this->backup !== null) {
                $this->step('Còpia de seguretat de la BD', function () use (&$backupFile): string {
                    $dir = $this->basePath . '/storage/backups';
                    $backupFile = $dir . '/db-' . date('Ymd-His') . '-pre-ota.sql.gz';
                    $this->backup->dump($backupFile);
                    DatabaseBackup::prune($dir, $this->config['backups_keep']);
                    return basename($backupFile) . ' (' . round(filesize($backupFile) / 1024) . ' KB)';
                });
            }

            try {
                // 4. Codi.
                $this->step('Checkout del codi', function () use ($ref, &$codeChanged): string {
                    $codeChanged = true;
                    $this->git(['checkout', '--quiet', $ref]);
                    if (preg_match('/^v(\d+\.\d+\.\d+)$/', $ref, $m)) {
                        $version = Version::current();
                        if ($version !== $m[1]) {
                            throw new \RuntimeException("El fitxer VERSION ({$version}) no coincideix amb el tag {$ref}.");
                        }
                    }
                    return $this->git(['rev-parse', '--short', 'HEAD']);
                });

                // 5. Dependències: si ha canviat composer.lock o si a vendor/ hi falta algun paquet
                //    (p. ex. una instal·lació inicial incompleta).
                if ($this->composerLockHash() !== $lockHashBefore || Dependencies::missing($this->basePath) !== []) {
                    $this->composerChanged = true;
                    $this->step('Dependències (composer install)', fn (): string => $this->composerInstall());
                }

                // 6. Migracions (procés nou, codi nou).
                $this->step('Migracions', fn (): string => $this->php('bin/migrate.php'));

                // 7. Health check (procés nou, codi nou).
                $this->step('Comprovació de salut', fn (): string => $this->php('bin/health.php'));

                $status = 'success';
            } catch (\Throwable $e) {
                $error = $e->getMessage();
                $this->rollback($fromCommit, $codeChanged, $backupFile);
                $status = 'rolled_back';
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            $status = 'failed';
        } finally {
            if (Maintenance::isActive()) {
                Maintenance::disable();
                $this->steps[] = ['step' => 'Mode manteniment desactivat', 'ok' => true, 'detail' => '', 'at' => date(DATE_ATOM)];
                $this->say('[ok] Mode manteniment desactivat');
            }
            @touch($this->basePath . '/storage/opcache-reset.flag');
            $this->closeLog($status, $error, $backupFile);
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return ['status' => $status, 'from' => $fromRef, 'to' => $ref, 'steps' => $this->steps, 'error' => $error];
    }

    private function rollback(string $fromCommit, bool $codeChanged, ?string $backupFile): void
    {
        $this->say('Fent rollback…');
        if ($codeChanged && $fromCommit !== '') {
            $this->step('Rollback del codi', function () use ($fromCommit): string {
                $this->git(['checkout', '--quiet', '--force', $fromCommit]);
                // Si el tag nou canviava les dependències, cal tornar a les anteriors.
                if ($this->composerChanged) {
                    $this->composerInstall();
                }
                return substr($fromCommit, 0, 12);
            }, false);
        }
        if ($backupFile !== null && $this->backup !== null) {
            $this->step('Restauració de la BD', function () use ($backupFile): string {
                $this->backup->restore($backupFile);
                return basename($backupFile);
            }, false);
        }
    }

    /**
     * Executa un pas i el registra. Si $rethrow és fals, un error no atura el flux.
     *
     * @param callable(): string $callback
     */
    private function step(string $name, callable $callback, bool $rethrow = true): void
    {
        try {
            $detail = $callback();
            $this->steps[] = ['step' => $name, 'ok' => true, 'detail' => $detail, 'at' => date(DATE_ATOM)];
            $this->say("[ok] {$name}" . ($detail !== '' ? ": {$detail}" : ''));
        } catch (\Throwable $e) {
            $this->steps[] = ['step' => $name, 'ok' => false, 'detail' => $e->getMessage(), 'at' => date(DATE_ATOM)];
            $this->say("[ERROR] {$name}: " . $e->getMessage());
            if ($rethrow) {
                throw $e;
            }
        }
    }

    private function say(string $line): void
    {
        ($this->output)($line);
        @file_put_contents($this->logFile, '[' . date('H:i:s') . '] ' . $line . PHP_EOL, FILE_APPEND);
    }

    /** @param list<string> $args */
    private function git(array $args): string
    {
        $result = Process::run(array_merge([$this->config['git']], $args), $this->basePath);
        if ($result['code'] !== 0) {
            throw new \RuntimeException('git ' . $args[0] . ': ' . $result['output']);
        }
        return $result['output'];
    }

    /** @param list<string> $args */
    private function tryGit(array $args): ?string
    {
        $result = Process::run(array_merge([$this->config['git']], $args), $this->basePath);
        return $result['code'] === 0 ? $result['output'] : null;
    }

    private function php(string $script): string
    {
        $result = Process::run([$this->config['php'], $script], $this->basePath);
        if ($result['code'] !== 0) {
            throw new \RuntimeException($result['output']);
        }
        $lines = array_filter(explode("\n", $result['output']));
        return (string) end($lines);
    }

    private function composerInstall(): string
    {
        $result = Process::run([
            $this->config['composer'], 'install', '--no-dev', '--no-interaction', '--no-progress', '--optimize-autoloader',
        ], $this->basePath);
        if ($result['code'] !== 0) {
            throw new \RuntimeException('composer install: ' . $result['output']);
        }
        return 'fet';
    }

    private function composerLockHash(): string
    {
        $file = $this->basePath . '/composer.lock';
        return is_file($file) ? (string) hash_file('sha256', $file) : '';
    }

    private function openLog(string $from, string $to, ?int $userId): void
    {
        if ($this->pdo === null) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO updates_log (from_ref, to_ref, from_version, status, started_by, started_at)
                 VALUES (?, ?, ?, 'running', ?, UTC_TIMESTAMP())"
            );
            $stmt->execute([$from, $to, Version::current(), $userId]);
            $this->logId = (int) $this->pdo->lastInsertId();
        } catch (\Throwable $e) {
            $this->say('Avís: no s\'ha pogut registrar a updates_log: ' . $e->getMessage());
        }
    }

    private function closeLog(string $status, ?string $error, ?string $backupFile): void
    {
        if ($this->pdo === null || $this->logId === null) {
            return;
        }
        try {
            // Després d'una restauració, la fila torna a existir (es va inserir abans de la còpia).
            $stmt = $this->pdo->prepare(
                'UPDATE updates_log SET status = ?, to_version = ?, steps = ?, error = ?, backup_file = ?, finished_at = UTC_TIMESTAMP() WHERE id = ?'
            );
            $stmt->execute([
                $status === 'up_to_date' ? 'success' : $status,
                Version::current(),
                json_encode($this->steps, JSON_UNESCAPED_UNICODE),
                $error,
                $backupFile !== null ? basename($backupFile) : null,
                $this->logId,
            ]);
        } catch (\Throwable $e) {
            $this->say('Avís: no s\'ha pogut actualitzar updates_log: ' . $e->getMessage());
        }
    }
}
