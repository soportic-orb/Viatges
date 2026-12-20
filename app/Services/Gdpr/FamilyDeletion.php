<?php

declare(strict_types=1);

namespace App\Services\Gdpr;

use App\Core\Config;
use App\Core\Db;
use App\Repositories\FamilyRepository;
use App\Services\Sharing\SharedAccess;

/**
 * Esborrat RGPD d'una família (F8), immediat i sense marxa enrere (les còpies de seguretat
 * el conserven fins que caduquen):
 * - totes les dades de la família (cascada des de `families`) i els seus fitxers pujats;
 * - les comparticions que havia enviat i els comentaris que havia escrit (cascada);
 * - les propostes que altres famílies n'havien clonat es queden, sense l'enllaç a l'origen;
 * - els comptes dels membres que no són de cap altra família (llevat dels superadmin), amb les seves sessions;
 * - el registre d'accions de la família i dels comptes esborrats queda anonimitzat (sense usuari, IP ni detalls).
 */
final class FamilyDeletion
{
    /** @return array{users_deleted: int, clones_detached: int} */
    public function delete(int $familyId): array
    {
        $members = (new FamilyRepository())->members($familyId);
        $result = Db::transaction(function () use ($familyId, $members): array {
            $doomed = [];
            foreach ($members as $m) {
                $other = Db::first('SELECT 1 AS x FROM family_user WHERE user_id = ? AND family_id <> ? LIMIT 1', [$m['id'], $familyId]);
                $super = Db::first('SELECT is_superadmin FROM users WHERE id = ?', [$m['id']]);
                if ($other === null && (int) ($super['is_superadmin'] ?? 0) === 0) {
                    $doomed[] = ['id' => (int) $m['id'], 'email' => (string) $m['email']];
                }
            }
            $ids = array_column($doomed, 'id');
            $clones = SharedAccess::detachFamily($familyId);

            Db::query('UPDATE audit_log SET user_id = NULL, ip = NULL, meta = NULL WHERE family_id = ?', [$familyId]);
            Db::query('DELETE FROM sessions WHERE active_family_id = ?', [$familyId]);
            Db::query('UPDATE users SET last_family_id = NULL WHERE last_family_id = ?', [$familyId]);
            Db::query('DELETE FROM families WHERE id = ?', [$familyId]);

            if ($ids !== []) {
                $in = implode(',', array_fill(0, count($ids), '?'));
                Db::query("UPDATE audit_log SET user_id = NULL, ip = NULL, meta = NULL WHERE user_id IN ({$in})", $ids);
                Db::query("DELETE FROM sessions WHERE user_id IN ({$in})", $ids);
                $emails = array_column($doomed, 'email');
                Db::query('DELETE FROM login_attempts WHERE email IN (' . implode(',', array_fill(0, count($emails), '?')) . ')', $emails);
                Db::query("DELETE FROM users WHERE id IN ({$in})", $ids);
            }
            return ['users_deleted' => count($ids), 'clones_detached' => $clones];
        });

        self::removeDir(Config::basePath('storage/uploads/' . $familyId));
        // Sense usuari ni família: només queda constància que s'ha esborrat una família.
        Db::query('INSERT INTO audit_log (user_id, family_id, action, target_type, target_id, meta) VALUES (NULL, NULL, ?, ?, ?, ?)', [
            'family.deleted', 'family', $familyId, json_encode($result),
        ]);
        return $result;
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
