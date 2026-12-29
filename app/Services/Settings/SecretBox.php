<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Core\Config;

/**
 * Xifratge de valors secrets (claus d'API, contrasenya SMTP) amb libsodium i una clau derivada
 * d'APP_KEY. Si APP_KEY canvia, els valors antics no es poden desxifrar: open() torna null.
 * Cada ús té la seva clau derivada ($purpose): 'settings' (claus i SMTP), 'travel-doc' (dades de viatge dels
 * viatgers, 0.18.0) i 'payment' (secretKey del pagament d'una reserva).
 */
final class SecretBox
{
    private const PREFIX = 'v1:';

    public static function available(): bool
    {
        return (string) Config::get('app.key', '') !== '';
    }

    public static function seal(string $plain, string $purpose = 'settings'): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key($purpose)));
    }

    public static function open(string $sealed, string $purpose = 'settings'): ?string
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
            self::key($purpose)
        );
        return $plain === false ? null : $plain;
    }

    private static function key(string $purpose): string
    {
        $appKey = (string) Config::get('app.key', '');
        if ($appKey === '') {
            throw new \RuntimeException('APP_KEY no està definida: no es poden desar secrets.');
        }
        // Clau pròpia per a cada ús, derivada d'APP_KEY ('settings' manté la derivació d'abans).
        return sodium_crypto_generichash('viatges-' . $purpose . '|' . $appKey, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
