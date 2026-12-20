<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Db;

/**
 * Límit d'intents (inici de sessió, recuperació de contrasenya) per correu i per IP.
 */
final class RateLimiter
{
    public const WINDOW_MINUTES = 15;
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 20;

    public function tooManyAttempts(string $scope, ?string $email, string $ip): bool
    {
        $since = gmdate('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);
        if ($email !== null) {
            $byEmail = (int) (Db::first(
                'SELECT COUNT(*) AS n FROM login_attempts WHERE scope = ? AND email = ? AND success = 0 AND attempted_at > ?',
                [$scope, mb_strtolower($email), $since]
            )['n'] ?? 0);
            if ($byEmail >= self::MAX_PER_EMAIL) {
                return true;
            }
        }
        $byIp = (int) (Db::first(
            'SELECT COUNT(*) AS n FROM login_attempts WHERE scope = ? AND ip = ? AND success = 0 AND attempted_at > ?',
            [$scope, $ip, $since]
        )['n'] ?? 0);
        return $byIp >= self::MAX_PER_IP;
    }

    public function hit(string $scope, ?string $email, string $ip, bool $success): void
    {
        Db::query(
            'INSERT INTO login_attempts (scope, email, ip, success, attempted_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())',
            [$scope, $email !== null ? mb_strtolower($email) : null, $ip, $success ? 1 : 0]
        );
        if ($success && $email !== null) {
            // Un accés correcte reinicia el comptador d'aquest correu.
            Db::query('DELETE FROM login_attempts WHERE scope = ? AND email = ? AND success = 0', [$scope, mb_strtolower($email)]);
        }
    }

    public function prune(): void
    {
        Db::query('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
    }
}
