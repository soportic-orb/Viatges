<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Invitacions per correu. Només es desa el hash SHA-256 del token.
 */
final class InvitationRepository
{
    public const TTL_HOURS = 72;

    public function create(string $email, ?int $familyId, ?string $role, bool $superadmin, string $tokenHash, ?int $invitedBy): int
    {
        Db::query(
            'INSERT INTO invitations (email, family_id, role, is_superadmin, token_hash, invited_by, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP() + INTERVAL ' . self::TTL_HOURS . ' HOUR)',
            [mb_strtolower(trim($email)), $familyId, $role, $superadmin ? 1 : 0, $tokenHash, $invitedBy]
        );
        return (int) Db::connection()->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first('SELECT * FROM invitations WHERE id = ?', [$id]);
    }

    /** Invitació vàlida (no acceptada, no revocada, no caducada) pel hash del token. */
    public function findValidByHash(string $tokenHash): ?array
    {
        return Db::first(
            'SELECT i.*, f.name AS family_name FROM invitations i LEFT JOIN families f ON f.id = i.family_id
             WHERE i.token_hash = ? AND i.accepted_at IS NULL AND i.revoked_at IS NULL AND i.expires_at > UTC_TIMESTAMP()',
            [$tokenHash]
        );
    }

    public function markAccepted(int $id): void
    {
        Db::query('UPDATE invitations SET accepted_at = UTC_TIMESTAMP() WHERE id = ?', [$id]);
    }

    public function revoke(int $id): void
    {
        Db::query('UPDATE invitations SET revoked_at = UTC_TIMESTAMP() WHERE id = ? AND accepted_at IS NULL', [$id]);
    }

    /** Revoca les invitacions pendents a la mateixa adreça i família (en tornar a convidar). */
    public function revokePendingFor(string $email, ?int $familyId): void
    {
        Db::query(
            'UPDATE invitations SET revoked_at = UTC_TIMESTAMP()
             WHERE email = ? AND family_id <=> ? AND accepted_at IS NULL AND revoked_at IS NULL',
            [mb_strtolower(trim($email)), $familyId]
        );
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 100): array
    {
        return Db::all(
            'SELECT i.*, f.name AS family_name, u.name AS invited_by_name,
                    CASE WHEN i.accepted_at IS NOT NULL THEN \'acceptada\'
                         WHEN i.revoked_at IS NOT NULL THEN \'revocada\'
                         WHEN i.expires_at <= UTC_TIMESTAMP() THEN \'caducada\'
                         ELSE \'pendent\' END AS state
             FROM invitations i
             LEFT JOIN families f ON f.id = i.family_id
             LEFT JOIN users u ON u.id = i.invited_by
             ORDER BY i.created_at DESC, i.id DESC LIMIT ' . max(1, $limit)
        );
    }

    /**
     * Invitacions pendents (no acceptades, no revocades, no caducades) d'una família.
     *
     * @return list<array<string, mixed>>
     */
    public function pendingForFamily(int $familyId): array
    {
        return Db::all(
            'SELECT id, email, role, expires_at, created_at FROM invitations
             WHERE family_id = ? AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()
             ORDER BY created_at DESC, id DESC',
            [$familyId]
        );
    }
}
