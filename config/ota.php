<?php

declare(strict_types=1);

use App\Core\Config;

return [
    'remote' => (string) Config::env('OTA_REMOTE', 'origin'),
    'backups_keep' => (int) Config::env('OTA_BACKUPS_KEEP', 10),
    'git' => (string) Config::env('OTA_GIT_BIN', 'git'),
    'composer' => (string) Config::env('OTA_COMPOSER_BIN', 'composer'),
    'mysqldump' => (string) Config::env('OTA_MYSQLDUMP_BIN', 'mysqldump'),
    'mysql' => (string) Config::env('OTA_MYSQL_BIN', 'mysql'),
    'php' => PHP_BINARY,
];
