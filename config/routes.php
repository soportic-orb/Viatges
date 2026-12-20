<?php

declare(strict_types=1);

use App\Core\Router;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FamiliesController;
use App\Http\Controllers\Admin\InvitationsController;
use App\Http\Controllers\Admin\UpdatesController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\StyleGuideController;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RequireFamily;
use App\Http\Middleware\RequireSuperadmin;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\VerifyCsrf;

/**
 * Declaració de rutes. Els camins de la interfície són en català.
 *
 * Capes d'autorització:
 *  - web: sessió + CSRF;
 *  - auth: usuari autenticat;
 *  - family: família activa validada contra family_user (FamilyContext);
 *  - admin: superadmin (sense accés a dades privades de famílies).
 */
return static function (Router $router): void {
    // Comprovació de salut (sense sessió: l'usa l'OTA i la monitorització).
    $router->get('/salut', [HealthController::class, 'show'], 'health');

    $router->group('', [StartSession::class, VerifyCsrf::class], static function (Router $r): void {
        // Visitants.
        $r->group('', [RedirectIfAuthenticated::class], static function (Router $r): void {
            $r->get('/entrar', [AuthController::class, 'showLogin'], 'login');
            $r->post('/entrar', [AuthController::class, 'login']);
            $r->get('/contrasenya/oblidada', [PasswordController::class, 'showForgot'], 'password.forgot');
            $r->post('/contrasenya/oblidada', [PasswordController::class, 'forgot']);
        });
        // Enllaços d'un sol ús (també amb sessió iniciada).
        $r->get('/contrasenya/restablir/{token:[A-Za-z0-9_-]+}', [PasswordController::class, 'showReset'], 'password.reset');
        $r->post('/contrasenya/restablir/{token:[A-Za-z0-9_-]+}', [PasswordController::class, 'reset']);
        $r->get('/invitacio/{token:[A-Za-z0-9_-]+}', [InvitationController::class, 'show'], 'invitation');
        $r->post('/invitacio/{token:[A-Za-z0-9_-]+}', [InvitationController::class, 'accept']);

        // Usuaris autenticats.
        $r->group('', [Authenticate::class], static function (Router $r): void {
            $r->post('/sortir', [AuthController::class, 'logout'], 'logout');
            $r->get('/sense-familia', [AuthController::class, 'noFamily'], 'no-family');
            $r->post('/familia/activa', [FamilyController::class, 'switch'], 'family.switch');

            // Amb família activa.
            $r->group('', [RequireFamily::class], static function (Router $r): void {
                $r->get('/', [HomeController::class, 'index'], 'home');
                $r->get('/familia', [FamilyController::class, 'show'], 'family.show');
                $r->get('/guia-estil', [StyleGuideController::class, 'show'], 'styleguide');
            });

            // Panell de superadmin.
            $r->group('/admin', [RequireSuperadmin::class], static function (Router $r): void {
                $r->get('/', [DashboardController::class, 'index'], 'admin');
                $r->get('/registre', [DashboardController::class, 'audit'], 'admin.audit');

                $r->get('/families', [FamiliesController::class, 'index'], 'admin.families');
                $r->get('/families/nova', [FamiliesController::class, 'create'], 'admin.families.create');
                $r->post('/families', [FamiliesController::class, 'store']);
                $r->get('/families/{id:\d+}', [FamiliesController::class, 'show'], 'admin.families.show');
                $r->get('/families/{id:\d+}/edita', [FamiliesController::class, 'edit'], 'admin.families.edit');
                $r->post('/families/{id:\d+}', [FamiliesController::class, 'update']);
                $r->post('/families/{id:\d+}/membres/{user:\d+}', [FamiliesController::class, 'member'], 'admin.families.member');

                $r->get('/usuaris', [UsersController::class, 'index'], 'admin.users');
                $r->get('/usuaris/{id:\d+}', [UsersController::class, 'edit'], 'admin.users.edit');
                $r->post('/usuaris/{id:\d+}', [UsersController::class, 'update']);

                $r->get('/invitacions', [InvitationsController::class, 'index'], 'admin.invitations');
                $r->post('/invitacions', [InvitationsController::class, 'store']);
                $r->post('/invitacions/{id:\d+}/reenvia', [InvitationsController::class, 'resend'], 'admin.invitations.resend');
                $r->post('/invitacions/{id:\d+}/revoca', [InvitationsController::class, 'revoke'], 'admin.invitations.revoke');

                $r->get('/actualitzacions', [UpdatesController::class, 'index'], 'admin.updates');
                $r->post('/actualitzacions', [UpdatesController::class, 'store']);
            });
        });
    });
};
