<?php

declare(strict_types=1);

use App\Core\Config;

return [
    'name' => 'Viatges',
    'env' => Config::env('APP_ENV', 'production'),
    'debug' => (bool) Config::env('APP_DEBUG', false),
    'url' => rtrim((string) Config::env('APP_URL', 'http://localhost:8000'), '/'),
    'key' => (string) Config::env('APP_KEY', ''),
    'timezone' => (string) Config::env('APP_TIMEZONE', 'Europe/Madrid'),
    // Crèdit (autor i font) a sobre de les fotos. Plataforma privada de la família: amagat per defecte (0.16.1).
    'photo_credits' => filter_var(Config::env('APP_PHOTO_CREDITS', false), FILTER_VALIDATE_BOOL),
    'locale' => 'ca',
    'session' => [
        'name' => 'viatges_sid',
        'lifetime' => 60 * 60 * 24 * 14, // 14 dies
    ],
];
