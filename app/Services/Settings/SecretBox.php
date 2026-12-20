<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Core\Config;

/**
 * Xifratge de valors secrets (claus d'API, contrasenya SMTP) amb libsodium i una clau derivada
 * d'APP_KEY. Si APP_KEY canvia, els valors antics no es poden desxifrar: open() torna null.
 */
final class SecretBox
{
    private const PREFIX = 'v1:';

    public static function available(): bool
    {
        return (string) Config::get('app.key', '') !== '';
    }

    public static function seal(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function open(string $sealed): ?string
    {
        if (!str_starts_with($sealed, self::PREFIX) || !self::available()) {
            return null;
        }
        $raw = base64_decode(substr($sealed, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            self::key()
        );
        return $plain === false ? null : $plain;
    }

    private static function key(): string
    {
        $appKey = (string) Config::get('app.key', '');
        if ($appKey === '') {
            throw new \RuntimeException('APP_KEY no està definida: no es poden desar secrets.');
        }
        // Clau pròpia per a aquest ús, derivada d'APP_KEY.
        return sodium_crypto_generichash('viatges-settings|' . $appKey, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
