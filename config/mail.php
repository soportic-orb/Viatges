<?php

declare(strict_types=1);

use App\Core\Config;

return [
    'host' => (string) Config::env('MAIL_HOST', ''),
    'port' => (int) Config::env('MAIL_PORT', 587),
    'username' => (string) Config::env('MAIL_USERNAME', ''),
    'password' => (string) Config::env('MAIL_PASSWORD', ''),
    'encryption' => (string) Config::env('MAIL_ENCRYPTION', 'tls'),
    'from_address' => (string) Config::env('MAIL_FROM_ADDRESS', 'viatges@soportic.es'),
    'from_name' => (string) Config::env('MAIL_FROM_NAME', 'Viatges'),
];
