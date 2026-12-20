<?php

declare(strict_types=1);

namespace App\Services\Queue;

use App\Core\Db;

/**
 * Cua de feines sobre la taula `jobs` (sense Redis). El worker l'executa per cron cada minut.
 */
final class Queue
{
    /** @param array<string, mixed> $payload */
    public static function push(string $type, array $payload = [], ?int $familyId = null, int $maxAttempts = 3, int $delaySeconds = 0, int $priority = 0): int
    {
        Db::query(
            'INSERT INTO jobs (type, payload, family_id, max_attempts, priority, available_at)
             VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP() + INTERVAL ? SECOND)',
            [$type, json_encode($payload, JSON_UNESCAPED_UNICODE), $familyId, $maxAttempts, $priority, $delaySeconds]
        );
        return (int) Db::connection()->lastInsertId();
    }

    /**
     * Reserva la feina pendent més prioritària (SKIP LOCKED: diversos workers no agafen la mateixa).
     *
     * @return array<string, mixed>|null
     */
    public static function reserve(string $workerId): ?array
    {
        return Db::transaction(function () use ($workerId): ?array {
            $job = Db::first(
                "SELECT * FROM jobs WHERE status = 'pending' AND available_at <= UTC_TIMESTAMP()
                 ORDER BY priority DESC, id LIMIT 1 FOR UPDATE SKIP LOCKED"
            );
            if ($job === null) {
                return null;
            }
            Db::query(
                "UPDATE jobs SET status = 'running', attempts = attempts + 1, reserved_at = UTC_TIMESTAMP(), reserved_by = ? WHERE id = ?",
                [$workerId, $job['id']]
            );
            $job['attempts'] = (int) $job['attempts'] + 1;
            $job['payload'] = json_decode((string) $job['payload'], true) ?: [];
            return $job;
        });
    }

    /** @param array<string, mixed>|null $result */
    public static function complete(int $id, ?array $result = null): void
    {
        Db::query(
            "UPDATE jobs SET status = 'done', progress = 100, result = ?, error = NULL WHERE id = ?",
            [$result === null ? null : json_encode($result, JSON_UNESCAPED_UNICODE), $id]
        );
    }

    /** Falla: es reintenta amb espera exponencial fins a max_attempts. */
    public static function fail(int $id, string $error): void
    {
        $job = Db::first('SELECT attempts, max_attempts FROM jobs WHERE id = ?', [$id]);
        if ($job === null) {
            return;
        }
        $final = (int) $job['attempts'] >= (int) $job['max_attempts'];
        $delay = min(3600, 60 * (2 ** max(0, (int) $job['attempts'] - 1)));
        Db::query(
            "UPDATE jobs SET status = ?, error = ?, reserved_at = NULL, reserved_by = NULL,
                    available_at = UTC_TIMESTAMP() + INTERVAL ? SECOND WHERE id = ?",
            [$final ? 'failed' : 'pending', mb_substr($error, 0, 5000), $final ? 0 : $delay, $id]
        );
    }

    public static function progress(int $id, int $percent, ?string $label = null): void
    {
        Db::query('UPDATE jobs SET progress = ?, progress_label = ? WHERE id = ?', [max(0, min(100, $percent)), $label, $id]);
    }

    /** Torna a la cua les feines que porten massa estona en marxa (worker mort). */
    public static function releaseStale(int $minutes = 10): int
    {
        return Db::query(
            "UPDATE jobs SET status = IF(attempts >= max_attempts, 'failed', 'pending'), reserved_at = NULL, reserved_by = NULL,
                    error = CONCAT(COALESCE(error, ''), '\nFeina encallada: alliberada.')
             WHERE status = 'running' AND reserved_at < UTC_TIMESTAMP() - INTERVAL ? MINUTE",
            [$minutes]
        )->rowCount();
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::first('SELECT id, type, status, progress, progress_label, error, result, attempts, created_at, updated_at FROM jobs WHERE id = ?', [$id]);
    }
}
