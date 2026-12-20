<?php

declare(strict_types=1);

namespace App\Core;

use Dotenv\Dotenv;

/**
 * Configuració de l'aplicació: llegeix el .env i els fitxers de config/.
 * Totes les claus tenen valor per defecte al codi perquè una actualització OTA
 * que afegeixi claus noves no trenqui una instal·lació amb un .env antic.
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];
    private static string $basePath = '';

    public static function load(string $basePath, ?string $envFile = '.env'): void
    {
        self::$basePath = rtrim($basePath, '/');
        if ($envFile !== null && is_file(self::$basePath . '/' . $envFile)) {
            Dotenv::createImmutable(self::$basePath, $envFile)->safeLoad();
        }
        self::$items = [];
        foreach (glob(self::$basePath . '/config/*.php') ?: [] as $file) {
            $key = basename($file, '.php');
            if ($key === 'routes') {
                continue;
            }
            self::$items[$key] = require $file;
        }
    }

    public static function basePath(string $path = ''): string
    {
        return self::$basePath . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }

    /** Llegeix un valor amb notació de punts, p. ex. "app.name". */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $part) {
            if (!isset($ref[$part]) || !is_array($ref[$part])) {
                $ref[$part] = [];
            }
            $ref = &$ref[$part];
        }
        $ref = $value;
    }

    /** Llegeix una variable d'entorn amb conversió de booleans. */
    public static function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return match (strtolower((string) $value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            default => $value,
        };
    }
}
