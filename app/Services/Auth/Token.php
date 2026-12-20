<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Tokens d'un sol ús (invitacions, recuperació). A la BD només se'n desa el hash.
 */
final class Token
{
    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
