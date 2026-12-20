<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Requisits de contrasenya: llargada (és el que més compta) i res d'obvi.
 */
final class PasswordPolicy
{
    public const MIN = 10;
    public const MAX = 200;

    public static function check(string $password, string $email = ''): ?string
    {
        $len = mb_strlen($password);
        if ($len < self::MIN) {
            return t('La contrasenya ha de tenir com a mínim :min caràcters.', ['min' => self::MIN]);
        }
        if ($len > self::MAX) {
            return t('La contrasenya és massa llarga.');
        }
        $lower = mb_strtolower($password);
        $local = mb_strtolower(explode('@', $email)[0]);
        if (mb_strlen($local) >= 4 && str_contains($lower, $local)) {
            return t('La contrasenya no pot contenir el teu correu.');
        }
        if (count(array_unique(mb_str_split($password))) < 4) {
            return t('La contrasenya és massa repetitiva.');
        }
        return null;
    }
}
