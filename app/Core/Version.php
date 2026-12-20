<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Versió instal·lada (fitxer VERSION a l'arrel; ha de coincidir amb el tag de git).
 */
final class Version
{
    public static function current(): string
    {
        $file = Config::basePath('VERSION');
        return is_file($file) ? trim((string) file_get_contents($file)) : '0.0.0';
    }
}
