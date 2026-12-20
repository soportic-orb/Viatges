<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Famílies i pertinença (taules de sistema). La pertinença és la base de l'aïllament:
 * cap usuari pot activar una família de la qual no és membre.
 */
final class FamilyRepository
{
    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first('SELECT * FROM families WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function allWithCounts(): array
    {
        return Db::all(
            'SELECT f.*, COUNT(fu.user_id) AS members
             FROM families f LEFT JOIN family_user fu ON fu.family_id = f.id
             GROUP BY f.id ORDER BY f.name'
        );
    }

    /** @return list<array<string, mixed>> */
    public function allActive(): array
    {
        return Db::all('SELECT id, name FROM families WHERE is_active = 1 ORDER BY name');
    }

    /**
     * Famílies a les quals es pot compartir (actives, sense la pròpia), amb el nom visible en compartir.
     *
     * @return array<int, string> id => nom visible
     */
    public function shareTargets(int $exceptFamilyId): array
    {
        $out = [];
        foreach (Db::all("SELECT id, COALESCE(NULLIF(share_display_name, ''), name) AS label FROM families
                          WHERE is_active = 1 AND id <> ? ORDER BY label", [$exceptFamilyId]) as $f) {
            $out[(int) $f['id']] = (string) $f['label'];
        }
        return $out;
    }

    /** Nom visible en compartir d'una família. */
    public function displayName(int $familyId): string
    {
        $f = Db::first("SELECT COALESCE(NULLIF(share_display_name, ''), name) AS label FROM families WHERE id = ?", [$familyId]);
        return (string) ($f['label'] ?? '');
    }

    public function create(string $name, ?string $shareName): int
    {
        Db::query('INSERT INTO families (name, share_display_name) VALUES (?, ?)', [$name, $shareName]);
        return (int) Db::connection()->lastInsertId();
    }

    public function update(int $id, string $name, ?string $shareName, bool $active): void
    {
        Db::query('UPDATE families SET name = ?, share_display_name = ?, is_active = ? WHERE id = ?', [$name, $shareName, $active ? 1 : 0, $id]);
    }

    /**
     * Rol de l'usuari a la família, només si la família és activa.
     */
    public function roleOf(int $userId, int $familyId): ?string
    {
        $row = Db::first(
            'SELECT fu.role FROM family_user fu JOIN families f ON f.id = fu.family_id
             WHERE fu.user_id = ? AND fu.family_id = ? AND f.is_active = 1',
            [$userId, $familyId]
        );
        return $row === null ? null : (string) $row['role'];
    }

    /** @return list<array{id: int, name: string, role: string}> Famílies actives de l'usuari. */
    public function familiesOf(int $userId): array
    {
        return array_map(fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'role' => (string) $r['role']], Db::all(
            'SELECT f.id, f.name, fu.role FROM family_user fu JOIN families f ON f.id = fu.family_id
             WHERE fu.user_id = ? AND f.is_active = 1 ORDER BY f.name',
            [$userId]
        ));
    }

    /** @return list<array<string, mixed>> Totes les pertinences de l'usuari (també famílies inactives). */
    public function membershipsOf(int $userId): array
    {
        return Db::all(
            'SELECT f.id, f.name, f.is_active, fu.role FROM family_user fu JOIN families f ON f.id = fu.family_id
             WHERE fu.user_id = ? ORDER BY f.name',
            [$userId]
        );
    }

    /** @return list<array<string, mixed>> */
    public function members(int $familyId): array
    {
        return Db::all(
            'SELECT u.id, u.name, u.email, u.locale, u.is_active, fu.role FROM family_user fu JOIN users u ON u.id = fu.user_id
             WHERE fu.family_id = ? ORDER BY fu.role, u.name',
            [$familyId]
        );
    }

    public function addMember(int $familyId, int $userId, string $role): void
    {
        Db::query(
            'INSERT INTO family_user (family_id, user_id, role) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE role = VALUES(role)',
            [$familyId, $userId, $role]
        );
    }

    public function removeMember(int $familyId, int $userId): void
    {
        Db::query('DELETE FROM family_user WHERE family_id = ? AND user_id = ?', [$familyId, $userId]);
    }

    public function countAdmins(int $familyId): int
    {
        // Només compten els administradors amb el compte actiu.
        return (int) (Db::first(
            "SELECT COUNT(*) AS n FROM family_user fu JOIN users u ON u.id = fu.user_id
             WHERE fu.family_id = ? AND fu.role = 'family_admin' AND u.is_active = 1",
            [$familyId]
        )['n'] ?? 0);
    }
}
