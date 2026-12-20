<?php

declare(strict_types=1);

namespace App\Core;

use App\Repositories\FamilyRepository;
use App\Repositories\UserRepository;

/**
 * Usuari autenticat de la petició en curs.
 */
final class Auth
{
    /** @var array<string, mixed>|null */
    private static ?array $user = null;
    private static bool $loaded = false;

    /** Hash fals per igualar el temps de resposta quan el correu no existeix. */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$eVhnYnY1d2lKSXpGYm5EUw$KTcNaAjaU38htPVAuzK2UaGJnRjPlAV6Xb+fZxN06fs';

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = Session::get('user_id');
            $user = is_int($id) ? (new UserRepository())->find($id) : null;
            self::$user = $user !== null && (int) $user['is_active'] === 1 ? $user : null;
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isSuperadmin(): bool
    {
        return (int) (self::user()['is_superadmin'] ?? 0) === 1;
    }

    /**
     * Comprova les credencials. Retorna l'usuari o null. No inicia la sessió.
     *
     * @return array<string, mixed>|null
     */
    public static function verify(string $email, string $password): ?array
    {
        $users = new UserRepository();
        $user = $users->findByEmail($email);
        if ($user === null) {
            password_verify($password, self::DUMMY_HASH);
            return null;
        }
        if (!password_verify($password, (string) $user['password_hash']) || (int) $user['is_active'] !== 1) {
            return null;
        }
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_ARGON2ID)) {
            $users->updateHash((int) $user['id'], UserRepository::hash($password));
        }
        return $user;
    }

    /** Inicia la sessió: regenera l'ID i tria la família activa. */
    public static function login(array $user): void
    {
        Session::regenerate();
        $userId = (int) $user['id'];
        Session::put('user_id', $userId);
        $families = (new FamilyRepository())->familiesOf($userId);
        $ids = array_column($families, 'id');
        $last = $user['last_family_id'] !== null ? (int) $user['last_family_id'] : null;
        $active = $last !== null && in_array($last, $ids, true) ? $last : ($ids[0] ?? null);
        Session::put('active_family_id', $active);
        (new UserRepository())->touchLogin($userId, $active);
        self::$user = null;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::reset();
    }

    /** Oblida l'usuari carregat (entre peticions dels tests). */
    public static function reset(): void
    {
        self::$user = null;
        self::$loaded = false;
        FamilyContext::set(null);
    }
}
