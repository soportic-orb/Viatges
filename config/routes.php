<?php

declare(strict_types=1);

use App\Core\Router;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ErrorsController;
use App\Http\Controllers\Admin\FamiliesController;
use App\Http\Controllers\Admin\HolidaysController;
use App\Http\Controllers\Admin\InvitationsController;
use App\Http\Controllers\Admin\BackupsController;
use App\Http\Controllers\Admin\QuotasController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SpendingController;
use App\Http\Controllers\Admin\UpdatesController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Family\CalendarController;
use App\Http\Controllers\Family\DataController;
use App\Http\Controllers\Family\MembersController;
use App\Http\Controllers\Family\PreferencesController;
use App\Http\Controllers\Family\TransportController;
use App\Http\Controllers\Family\TravelersController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Media\MapTileController;
use App\Http\Controllers\Media\PhotoController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\Sharing\SharingController;
use App\Http\Controllers\Planner\ActivitiesController;
use App\Http\Controllers\Planner\BookingsController;
use App\Http\Controllers\Planner\DashboardController;
use App\Http\Controllers\Planner\FollowController;
use App\Http\Controllers\Planner\MapController;
use App\Http\Controllers\Planner\ProposalsController;
use App\Http\Controllers\StyleGuideController;
use App\Http\Controllers\WebAppController;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RequireFamily;
use App\Http\Middleware\RequireFamilyAdmin;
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
 *  - family admin: a més, rol family_admin a la família activa;
 *  - admin: superadmin (sense accés a dades privades de famílies).
 */
return static function (Router $router): void {
    // Comprovació de salut (sense sessió: l'usa l'OTA i la monitorització).
    $router->get('/salut', [HealthController::class, 'show'], 'health');

    $router->group('', [StartSession::class, VerifyCsrf::class], static function (Router $r): void {
        // Idioma de la interfície (visitants i usuaris).
        $r->post('/idioma', [LocaleController::class, 'switch'], 'locale');
        // Webapp instal·lable: manifest i pàgina «sense connexió» (sense dades de família).
        $r->get('/app/manifest', [WebAppController::class, 'manifest'], 'webapp.manifest');
        $r->get('/app/sense-connexio', [WebAppController::class, 'offline'], 'webapp.offline');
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

            // Còpies locals de fotos de destinació (dades compartides, sense dades privades).
            $r->get('/media/fotos/{id:\d+}', [PhotoController::class, 'show'], 'media.photo');
            // Teseles del mapa a través del servidor (memòria cau compartida; vegeu providers.map).
            $r->get('/mapa/teseles/{z:\d+}/{x:\d+}/{y:\d+}', [MapTileController::class, 'show'], 'map.tile');

            // Amb família activa.
            $r->group('', [RequireFamily::class], static function (Router $r): void {
                $r->get('/', [DashboardController::class, 'index'], 'home');
                $r->get('/escapades', [DashboardController::class, 'getaways'], 'getaways');
                $r->get('/familia', [FamilyController::class, 'show'], 'family.show');
                $r->get('/guia-estil', [StyleGuideController::class, 'show'], 'styleguide');

                // Calendari: qualsevol adult membre (decisió Q9).
                $r->get('/calendari', [CalendarController::class, 'index'], 'calendar');
                $r->post('/calendari', [CalendarController::class, 'store']);
                $r->post('/calendari/caps-de-setmana', [CalendarController::class, 'weekends'], 'calendar.weekends');
                $r->post('/calendari/festius', [CalendarController::class, 'storeHoliday'], 'calendar.holidays');
                $r->post('/calendari/festius/{id:\d+}/esborra', [CalendarController::class, 'destroyHoliday']);
                $r->get('/calendari/{id:\d+}/edita', [CalendarController::class, 'edit'], 'calendar.edit');
                $r->post('/calendari/{id:\d+}', [CalendarController::class, 'update']);
                $r->post('/calendari/{id:\d+}/esborra', [CalendarController::class, 'destroy']);

                // Motor de propostes: qualsevol adult membre (decisió Q9).
                $r->post('/calendari/{id:\d+}/propostes', [ProposalsController::class, 'generate'], 'proposals.generate');
                $r->get('/propostes', [ProposalsController::class, 'index'], 'proposals');
                $r->get('/propostes/execucions/{id:\d+}', [ProposalsController::class, 'run'], 'proposals.run');
                $r->get('/propostes/execucions/{id:\d+}/estat', [ProposalsController::class, 'runState']);
                $r->get('/propostes/{id:\d+}', [ProposalsController::class, 'show'], 'proposals.show');
                $r->get('/propostes/{id:\d+}/estat', [ProposalsController::class, 'composeState']);
                $r->post('/propostes/{id:\d+}/composa', [ProposalsController::class, 'compose']);
                $r->post('/propostes/{id:\d+}/guarda', [ProposalsController::class, 'save'], 'proposals.save');
                $r->post('/propostes/{id:\d+}/descarta', [ProposalsController::class, 'discard'], 'proposals.discard');
                $r->post('/propostes/{id:\d+}/restaura', [ProposalsController::class, 'restore'], 'proposals.restore');
                $r->post('/propostes/{id:\d+}/ho-farem', [ProposalsController::class, 'plan'], 'proposals.plan');
                $r->post('/propostes/{id:\d+}/moure', [ProposalsController::class, 'move'], 'proposals.move');
                $r->post('/propostes/{id:\d+}/vols', [ProposalsController::class, 'searchFlights'], 'proposals.flights');
                $r->get('/propostes/{id:\d+}/vols/{n:\d+}', [ProposalsController::class, 'flight'], 'proposals.flight');
                $r->post('/propostes/{id:\d+}/viatgers', [ProposalsController::class, 'travelers'], 'proposals.travelers');
                // Activitats: catàleg per zones amb preferides, amagades i pròpies de la família.
                $r->get('/activitats', [ActivitiesController::class, 'index'], 'activities');
                $r->post('/activitats', [ActivitiesController::class, 'store'], 'activities.store');
                $r->get('/activitats/{id:\d+}', [ActivitiesController::class, 'detail'], 'activities.show');
                $r->post('/activitats/{id:\d+}/agenda', [ActivitiesController::class, 'plan']);
                $r->post('/activitats/propies/{id:\d+}/agenda', [ActivitiesController::class, 'planOwn']);
                $r->post('/activitats/agenda/{id:\d+}/esborra', [ActivitiesController::class, 'unplan']);
                $r->post('/activitats/{id:\d+}/preferida', [ActivitiesController::class, 'favorite']);
                $r->post('/activitats/{id:\d+}/amaga', [ActivitiesController::class, 'hide']);
                $r->post('/activitats/{id:\d+}/mostra', [ActivitiesController::class, 'show']);
                $r->post('/activitats/propies/{id:\d+}/esborra', [ActivitiesController::class, 'destroy']);
                // Reserves d'hotels i vols amb Nuitee (0.18.0): qualsevol membre de la família.
                $r->get('/reserves', [BookingsController::class, 'index'], 'bookings');
                $r->get('/reserves/{id:\d+}', [BookingsController::class, 'show'], 'bookings.show');
                $r->get('/reserves/{id:\d+}/extres', [BookingsController::class, 'extras'], 'bookings.extras');
                $r->post('/reserves/{id:\d+}/extres', [BookingsController::class, 'saveExtras']);
                $r->get('/reserves/{id:\d+}/pagament', [BookingsController::class, 'payment'], 'bookings.payment');
                $r->get('/reserves/{id:\d+}/confirma', [BookingsController::class, 'confirm']);
                $r->post('/reserves/{id:\d+}/confirma', [BookingsController::class, 'confirm']);
                $r->get('/reserves/{id:\d+}/cancela', [BookingsController::class, 'cancelForm'], 'bookings.cancel');
                $r->post('/reserves/{id:\d+}/cancela', [BookingsController::class, 'cancel']);
                $r->post('/reserves/{id:\d+}/anula', [BookingsController::class, 'abandon']);
                $r->get('/propostes/{id:\d+}/hotels', [BookingsController::class, 'hotels'], 'bookings.hotels');
                $r->get('/propostes/{id:\d+}/hotels/{hotel:[A-Za-z0-9_-]+}', [BookingsController::class, 'hotel'], 'bookings.hotel');
                $r->post('/propostes/{id:\d+}/hotels/{hotel:[A-Za-z0-9_-]+}', [BookingsController::class, 'startHotel']);
                $r->get('/propostes/{id:\d+}/vols/{n:\d+}/reserva', [BookingsController::class, 'flight'], 'bookings.flight');
                $r->post('/propostes/{id:\d+}/vols/{n:\d+}/reserva', [BookingsController::class, 'startFlight']);
                // Mapa amb viatges, escapades i activitats de la família.
                $r->get('/mapa', [MapController::class, 'index'], 'map');

                // Seguiment (F7): guardats, vigilància de preu, vots i viatges fets.
                $r->get('/guardats', [FollowController::class, 'index'], 'follow');
                $r->post('/propostes/{id:\d+}/vigila', [FollowController::class, 'watch']);
                $r->post('/propostes/{id:\d+}/deixa-de-vigilar', [FollowController::class, 'unwatch']);
                $r->post('/propostes/{id:\d+}/vota', [FollowController::class, 'vote']);
                $r->post('/propostes/{id:\d+}/fet', [FollowController::class, 'markDone']);
                $r->post('/viatges-fets/{id:\d+}/esborra', [FollowController::class, 'deleteDone']);

                // Compartir entre famílies (vegeu App\Services\Sharing\SharedAccess).
                $r->get('/compartits', [SharingController::class, 'index'], 'sharing');
                $r->get('/compartits/{id:\d+}', [SharingController::class, 'show'], 'sharing.show');
                $r->post('/compartits/{id:\d+}/clona', [SharingController::class, 'clone']);
                $r->post('/comparticions/{id:\d+}/comentaris', [SharingController::class, 'comment']);
                $r->post('/comentaris/{id:\d+}/esborra', [SharingController::class, 'deleteComment']);
                $r->group('', [RequireFamilyAdmin::class], static function (Router $r): void {
                    $r->post('/propostes/{id:\d+}/comparteix', [SharingController::class, 'share'], 'sharing.create');
                    $r->post('/comparticions/{id:\d+}/revoca', [SharingController::class, 'revoke']);
                });

                // Configuració de la família: només family_admin.
                $r->group('/familia', [RequireFamilyAdmin::class], static function (Router $r): void {
                    $r->get('/viatgers/nou', [TravelersController::class, 'create'], 'travelers.create');
                    $r->post('/viatgers', [TravelersController::class, 'store']);
                    $r->get('/viatgers/{id:\d+}/edita', [TravelersController::class, 'edit'], 'travelers.edit');
                    $r->post('/viatgers/{id:\d+}', [TravelersController::class, 'update']);
                    $r->post('/viatgers/{id:\d+}/esborra', [TravelersController::class, 'destroy']);

                    $r->get('/preferencies', [PreferencesController::class, 'edit'], 'preferences');
                    $r->post('/preferencies', [PreferencesController::class, 'update']);

                    $r->get('/transport/nou', [TransportController::class, 'create'], 'transport.create');
                    $r->post('/transport', [TransportController::class, 'store']);
                    $r->get('/transport/{id:\d+}/edita', [TransportController::class, 'edit'], 'transport.edit');
                    $r->post('/transport/{id:\d+}', [TransportController::class, 'update']);
                    $r->post('/transport/{id:\d+}/esborra', [TransportController::class, 'destroy']);

                    $r->post('/membres', [MembersController::class, 'invite'], 'members.invite');
                    $r->post('/membres/{user:\d+}/rol', [MembersController::class, 'role']);
                    $r->post('/membres/{user:\d+}/baixa', [MembersController::class, 'remove']);
                    $r->post('/invitacions/{id:\d+}/revoca', [MembersController::class, 'revokeInvitation']);

                    // Dades de la família (RGPD): exportació i esborrat.
                    $r->get('/dades', [DataController::class, 'show'], 'family.data');
                    $r->post('/dades/exporta', [DataController::class, 'export']);
                    $r->post('/dades/esborra', [DataController::class, 'destroy']);
                });
            });

            // Panell de superadmin.
            $r->group('/admin', [RequireSuperadmin::class], static function (Router $r): void {
                $r->get('/', [AdminDashboardController::class, 'index'], 'admin');
                $r->get('/registre', [AdminDashboardController::class, 'audit'], 'admin.audit');
                $r->post('/propostes/refer', [AdminDashboardController::class, 'refreshProposals']);
                $r->post('/propostes/refer/atura', [AdminDashboardController::class, 'cancelRefresh']);
                $r->get('/errors', [ErrorsController::class, 'index'], 'admin.errors');
                $r->post('/errors/exporta', [ErrorsController::class, 'export']);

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

                $r->get('/festius', [HolidaysController::class, 'index'], 'admin.holidays');
                $r->post('/festius', [HolidaysController::class, 'store']);
                $r->post('/festius/{id:\d+}/esborra', [HolidaysController::class, 'destroy']);

                $r->get('/consum', [QuotasController::class, 'index'], 'admin.quotas');
                $r->post('/consum/peatges', [QuotasController::class, 'updateToll']);
                $r->post('/consum/{provider:[a-z_]+}', [QuotasController::class, 'update']);

                $r->get('/despesa', [SpendingController::class, 'index'], 'admin.spending');
                $r->post('/despesa/canvi', [SpendingController::class, 'rate']);
                $r->post('/despesa/{provider:[a-z_]+}', [SpendingController::class, 'update']);

                $r->get('/configuracio', [SettingsController::class, 'index'], 'admin.settings');
                $r->post('/configuracio', [SettingsController::class, 'update']);
                $r->post('/configuracio/prova-correu', [SettingsController::class, 'testMail']);
                $r->post('/configuracio/prova/{service:[a-z]+}', [SettingsController::class, 'testKey']);

                $r->get('/actualitzacions', [UpdatesController::class, 'index'], 'admin.updates');
                $r->post('/actualitzacions', [UpdatesController::class, 'store']);

                $r->get('/copies', [BackupsController::class, 'index'], 'admin.backups');
                $r->post('/copies', [BackupsController::class, 'store']);
            });
        });
    });
};
