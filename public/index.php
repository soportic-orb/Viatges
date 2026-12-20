<?php

declare(strict_types=1);

/**
 * Punt d'entrada únic de l'aplicació (document root: /public).
 */

use App\Core\App;
use App\Core\Request;

$basePath = dirname(__DIR__);

// Després d'una actualització OTA, buida l'OPcache de PHP-FPM a la primera petició.
$opcacheFlag = $basePath . '/storage/opcache-reset.flag';
if (is_file($opcacheFlag) && @unlink($opcacheFlag) && function_exists('opcache_reset')) {
    opcache_reset();
}

require $basePath . '/vendor/autoload.php';

App::boot($basePath);
// Claus i SMTP desats al panell, per sobre del .env.
\App\Services\Settings\SettingsStore::apply();
App::handle(Request::fromGlobals())->send();
