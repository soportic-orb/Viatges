<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Usuaris (taula de sistema, sense family_id).
 */
final class UserRepository
{
    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return Db::first('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    /** L'idioma del compte nou és el que fa servir la persona en crear-lo. */
    public function create(string $email, string $name, string $password, bool $superadmin = false): int
    {
        Db::query(
            'INSERT INTO users (email, name, locale, password_hash, is_superadmin) VALUES (?, ?, ?, ?, ?)',
            [mb_strtolower(trim($email)), $name, \App\Core\Lang::locale(), self::hash($password), $superadmin ? 1 : 0]
        );
        return (int) Db::connection()->lastInsertId();
    }

    public function updatePassword(int $id, string $password): void
    {
        Db::query('UPDATE users SET password_hash = ? WHERE id = ?', [self::hash($password), $id]);
    }

    public function setLocale(int $id, string $locale): void
    {
        Db::query('UPDATE users SET locale = ? WHERE id = ?', [\App\Core\Lang::normalize($locale) ?? \App\Core\Lang::DEFAULT, $id]);
    }

    public function updateHash(int $id, string $hash): void
    {
        Db::query('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $id]);
    }

    public function update(int $id, string $name, bool $active, bool $superadmin): void
    {
        Db::query('UPDATE users SET name = ?, is_active = ?, is_superadmin = ? WHERE id = ?', [$name, $active ? 1 : 0, $superadmin ? 1 : 0, $id]);
    }

    public function touchLogin(int $id, ?int $familyId): void
    {
        Db::query('UPDATE users SET last_login_at = UTC_TIMESTAMP(), last_family_id = COALESCE(?, last_family_id) WHERE id = ?', [$familyId, $id]);
    }

    public function setLastFamily(int $id, int $familyId): void
    {
        Db::query('UPDATE users SET last_family_id = ? WHERE id = ?', [$familyId, $id]);
    }

    public function countActiveSuperadmins(): int
    {
        return (int) (Db::first('SELECT COUNT(*) AS n FROM users WHERE is_superadmin = 1 AND is_active = 1')['n'] ?? 0);
    }

    /** @return list<array<string, mixed>> Usuaris amb les seves famílies (text agregat). */
    public function allWithFamilies(): array
    {
        return Db::all(
            "SELECT u.id, u.email, u.name, u.is_superadmin, u.is_active, u.last_login_at,
                    GROUP_CONCAT(CONCAT(f.name, ' (', IF(fu.role = 'family_admin', 'administrador', 'membre'), ')')
                                 ORDER BY f.name SEPARATOR ', ') AS families
             FROM users u
             LEFT JOIN family_user fu ON fu.user_id = u.id
             LEFT JOIN families f ON f.id = fu.family_id
             GROUP BY u.id
             ORDER BY u.name"
        );
    }

    /** Tanca totes les sessions d'un usuari (p. ex. en desactivar-lo o canviar la contrasenya). */
    public function destroySessions(int $id): void
    {
        Db::query('DELETE FROM sessions WHERE user_id = ?', [$id]);
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }
}
