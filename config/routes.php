<?php

declare(strict_types=1);

use App\Core\Router;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\StyleGuideController;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\VerifyCsrf;

/**
 * Declaració de rutes. Els camins de la interfície són en català.
 */
return static function (Router $router): void {
    // Comprovació de salut (sense sessió: l'usa l'OTA i la monitorització).
    $router->get('/salut', [HealthController::class, 'show'], 'health');

    // Rutes web amb sessió i CSRF.
    $router->group('', [StartSession::class, VerifyCsrf::class], static function (Router $r): void {
        $r->get('/', [StyleGuideController::class, 'show'], 'home');
    });
};
