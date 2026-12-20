<?php

declare(strict_types=1);

use App\Core\Config;

return [
    'host' => (string) Config::env('DB_HOST', '127.0.0.1'),
    'port' => (int) Config::env('DB_PORT', 3306),
    'database' => (string) Config::env('DB_DATABASE', 'viatges'),
    'username' => (string) Config::env('DB_USERNAME', 'viatges'),
    'password' => (string) Config::env('DB_PASSWORD', ''),
    'test_database' => (string) Config::env('DB_DATABASE_TEST', 'viatges_test'),
];
