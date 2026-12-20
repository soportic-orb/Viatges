<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Protecció CSRF: un token per sessió, enviat al camp `_token` o a la capçalera X-CSRF-Token.
 */
final class Csrf
{
    public const FIELD = '_token';

    public static function token(): string
    {
        $token = $_SESSION['_csrf'] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION['_csrf'] = $token;
        }
        return $token;
    }

    public static function verify(?string $token): bool
    {
        $expected = $_SESSION['_csrf'] ?? null;
        return is_string($expected) && $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e(self::token()) . '">';
    }
}
