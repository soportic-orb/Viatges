<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Mode manteniment basat en un fitxer a storage/ (no depèn de la BD, perquè
 * ha de funcionar durant una actualització OTA).
 */
final class Maintenance
{
    public static function file(): string
    {
        return Config::basePath('storage/maintenance.json');
    }

    public static function isActive(): bool
    {
        return is_file(self::file());
    }

    public static function enable(string $reason = 'Actualització en curs'): void
    {
        file_put_contents(self::file(), (string) json_encode([
            'since' => date(DATE_ATOM),
            'reason' => $reason,
        ], JSON_UNESCAPED_UNICODE));
    }

    public static function disable(): void
    {
        if (is_file(self::file())) {
            unlink(self::file());
        }
    }
}
