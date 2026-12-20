<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Config;
use App\Services\AuditLog;
use App\Services\Ota\DatabaseBackup;

/**
 * Còpies de seguretat de la BD (F8): una cada nit (feina `backup.db`) i les que demani el superadmin.
 * Només la BD: les fotos es tornen a baixar dels proveïdors. Es guarden a storage/backups/ amb
 * el prefix `daily-` o `manual-` i es conserven BACKUP_KEEP_DAYS dies; les de l'OTA (`db-…-pre-ota`)
 * tenen la seva pròpia retenció (OTA_BACKUPS_KEEP) i aquí només es llisten.
 */
final class BackupService
{
    public const KINDS = ['daily', 'manual'];
    private const NAME = '/^(?:(daily|manual)-\d{8}-\d{6}|db-\d{8}-\d{6}-pre-ota)\.sql\.gz$/';

    public function __construct(private readonly ?DatabaseBackup $backup = null, private readonly ?string $dir = null)
    {
    }

    public function dir(): string
    {
        return $this->dir ?? Config::basePath('storage/backups');
    }

    /** @return array{name: string, size: int} */
    public function create(string $kind = 'daily', ?int $userId = null): array
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException("Tipus de còpia desconegut: {$kind}");
        }
        $dir = $this->dir();
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = $kind . '-' . date('Ymd-His') . '.sql.gz';
        ($this->backup ?? DatabaseBackup::fromConfig())->dump($dir . '/' . $name);
        @chmod($dir . '/' . $name, 0640);
        $deleted = $this->prune();
        $size = (int) filesize($dir . '/' . $name);
        AuditLog::record('backup.created', 'backup', null, ['file' => $name, 'size' => $size, 'pruned' => $deleted, 'by' => $userId]);
        return ['name' => $name, 'size' => $size];
    }

    /**
     * Esborra les còpies diàries i manuals de més de BACKUP_KEEP_DAYS dies. Sempre en conserva
     * almenys la més recent, encara que sigui antiga (per exemple, si el worker ha estat aturat).
     *
     * @return int Fitxers esborrats
     */
    public function prune(?int $now = null): int
    {
        $now ??= time();
        $limit = $now - max(1, (int) Config::get('backup.keep_days', 14)) * 86400;
        $own = array_values(array_filter($this->list(), static fn (array $b): bool => $b['kind'] !== 'ota'));
        $deleted = 0;
        foreach (array_slice($own, 1) as $b) { // la llista ve de més nova a més antiga
            if ($b['mtime'] < $limit && @unlink($this->dir() . '/' . $b['name'])) {
                $deleted++;
            }
        }
        return $deleted;
    }

    /** @return list<array{name: string, kind: string, size: int, mtime: int}> De més nova a més antiga */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->dir() . '/*.sql.gz') ?: [] as $file) {
            $name = basename($file);
            if (!preg_match(self::NAME, $name, $m)) {
                continue;
            }
            $out[] = ['name' => $name, 'kind' => ($m[1] ?? '') !== '' ? $m[1] : 'ota', 'size' => (int) filesize($file), 'mtime' => (int) filemtime($file)];
        }
        usort($out, static fn (array $a, array $b): int => [$b['mtime'], $b['name']] <=> [$a['mtime'], $a['name']]);
        return $out;
    }

    /** Ruta d'una còpia existent pel nom (sense camins: el nom ha de complir el patró). */
    public function path(string $name): ?string
    {
        if (!preg_match(self::NAME, $name)) {
            return null;
        }
        $file = $this->dir() . '/' . $name;
        return is_file($file) ? $file : null;
    }

    /** Hores des de l'última còpia (diària o manual), o null si no n'hi ha cap. */
    public function hoursSinceLast(?int $now = null): ?float
    {
        foreach ($this->list() as $b) {
            if ($b['kind'] !== 'ota') {
                return round((($now ?? time()) - $b['mtime']) / 3600, 1);
            }
        }
        return null;
    }
}
