<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Config;
use App\Core\Db;
use App\Core\Mailer;
use App\Services\Queue\Queue;
use App\Repositories\UserRepository;
use App\Services\AuditLog;

/**
 * Recuperació de contrasenya amb enllaç d'un sol ús (1 hora).
 * La resposta a l'usuari és sempre la mateixa, existeixi o no el correu.
 */
final class PasswordResetService
{
    public const TTL_MINUTES = 60;

    public function __construct(private readonly UserRepository $users = new UserRepository())
    {
    }

    /**
     * Demana la recuperació. Només posa a la cua una feina amb l'id de l'usuari: la resposta triga
     * igual tant si el correu existeix com si no, i el token no es desa mai a la cua.
     */
    public function request(string $email): void
    {
        $user = $this->users->findByEmail($email);
        if ($user === null || (int) $user['is_active'] !== 1) {
            return;
        }
        Queue::push('auth.password_reset', ['user_id' => (int) $user['id']], null, 2);
    }

    /** Genera el token i envia el correu (des de la cua). */
    public function send(int $userId): void
    {
        $user = $this->users->find($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            return;
        }
        $token = Token::generate();
        Db::query('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL', [$user['id']]);
        Db::query(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ' . self::TTL_MINUTES . ' MINUTE)',
            [$user['id'], Token::hash($token)]
        );
        Mailer::send((string) $user['email'], 'Restableix la contrasenya de Viatges', 'password-reset', [
            'name' => $user['name'],
            'url' => Config::get('app.url') . '/contrasenya/restablir/' . $token,
            'minutes' => self::TTL_MINUTES,
        ], (string) ($user['locale'] ?? 'ca'));
    }

    public function isValid(string $token): bool
    {
        return $this->findValid($token) !== null;
    }

    /** Canvia la contrasenya, invalida el token i tanca totes les sessions de l'usuari. */
    public function reset(string $token, string $password): int
    {
        return Db::transaction(function () use ($token, $password): int {
            $row = Db::first(
                'SELECT r.id, r.user_id FROM password_resets r JOIN users u ON u.id = r.user_id
                 WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > UTC_TIMESTAMP() AND u.is_active = 1 FOR UPDATE',
                [Token::hash($token)]
            );
            if ($row === null) {
                throw new \RuntimeException(t('L\'enllaç no és vàlid o ha caducat.'));
            }
            $userId = (int) $row['user_id'];
            $this->users->updatePassword($userId, $password);
            Db::query('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = ?', [$row['id']]);
            $this->users->destroySessions($userId);
            AuditLog::record('user.password_reset', 'user', $userId);
            return $userId;
        });
    }

    /** @return array<string, mixed>|null */
    private function findValid(string $token): ?array
    {
        return Db::first(
            'SELECT id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [Token::hash($token)]
        );
    }
}
