<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Db;
use App\Core\FamilyContext;

/**
 * Registre d'accions sensibles (usuaris, rols, famílies, comparticions, actualitzacions).
 */
final class AuditLog
{
    /** @param array<string, mixed> $meta */
    public static function record(string $action, ?string $targetType = null, ?int $targetId = null, array $meta = [], ?int $familyId = null): void
    {
        Db::query(
            'INSERT INTO audit_log (user_id, family_id, action, target_type, target_id, meta, ip) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                Auth::id(),
                $familyId ?? FamilyContext::current()?->familyId,
                $action,
                $targetType,
                $targetId,
                $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
                isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
            ]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function recent(int $limit = 100): array
    {
        return Db::all(
            'SELECT a.*, u.name AS user_name, f.name AS family_name FROM audit_log a
             LEFT JOIN users u ON u.id = a.user_id LEFT JOIN families f ON f.id = a.family_id
             ORDER BY a.id DESC LIMIT ' . max(1, $limit)
        );
    }
}
