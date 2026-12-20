<?php

declare(strict_types=1);

namespace App\Core;

use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * Desa les sessions a la taula `sessions` (permet tancar sessions d'un usuari i
 * sobreviu a canvis de servidor PHP).
 */
final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private readonly int $lifetime)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $row = Db::first(
            'SELECT payload FROM sessions WHERE id = ? AND last_activity > ?',
            [$id, time() - $this->lifetime]
        );
        return $row === null ? '' : (string) $row['payload'];
    }

    public function write(string $id, string $data): bool
    {
        $userId = $_SESSION['user_id'] ?? null;
        $familyId = $_SESSION['active_family_id'] ?? null;
        Db::query(
            'INSERT INTO sessions (id, user_id, active_family_id, payload, ip, user_agent, last_activity)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), active_family_id = VALUES(active_family_id),
                payload = VALUES(payload), ip = VALUES(ip), user_agent = VALUES(user_agent), last_activity = VALUES(last_activity)',
            [
                $id,
                is_int($userId) ? $userId : null,
                is_int($familyId) ? $familyId : null,
                $data,
                substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                time(),
            ]
        );
        return true;
    }

    public function destroy(string $id): bool
    {
        Db::query('DELETE FROM sessions WHERE id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return Db::query('DELETE FROM sessions WHERE last_activity < ?', [time() - $this->lifetime])->rowCount();
    }

    public function validateId(string $id): bool
    {
        return Db::first('SELECT 1 FROM sessions WHERE id = ?', [$id]) !== null;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        Db::query('UPDATE sessions SET last_activity = ? WHERE id = ?', [time(), $id]);
        return true;
    }
}
