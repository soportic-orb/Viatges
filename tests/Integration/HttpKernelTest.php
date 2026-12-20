<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Csrf;
use App\Core\Maintenance;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Http\Middleware\VerifyCsrf;
use Tests\DatabaseTestCase;

final class HttpKernelTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        Maintenance::disable();
        App::setRouter(null);
        $_SESSION = [];
        parent::tearDown();
    }

    public function testSalutRespon200AmbVersio(): void
    {
        $res = App::handle(new Request('GET', '/salut'));
        self::assertSame(200, $res->status);
        $data = json_decode($res->body, true);
        self::assertSame('ok', $data['status']);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $data['version']);
    }

    public function testRutaInexistentDona404AmbCapcaleresDeSeguretat(): void
    {
        $res = App::handle(new Request('GET', '/no-existeix'));
        self::assertSame(404, $res->status);
        self::assertStringContainsString('No hem trobat', $res->body);
        self::assertArrayHasKey('Content-Security-Policy', $res->headers);
        self::assertSame('DENY', $res->headers['X-Frame-Options']);
    }

    public function testElModeMantenimentDona503PeroDeixaPassarSalut(): void
    {
        Maintenance::enable();
        self::assertSame(503, App::handle(new Request('GET', '/'))->status);
        $health = App::handle(new Request('GET', '/salut'));
        self::assertSame('manteniment', json_decode($health->body, true)['status']);
    }

    public function testCsrfObligatoriEnPeticionsPost(): void
    {
        $router = new Router();
        $router->group('', [VerifyCsrf::class], function (Router $r): void {
            $r->post('/accio', fn (): Response => new Response('fet'));
        });
        App::setRouter($router);
        $_SESSION = [];
        $token = Csrf::token();

        self::assertSame(419, App::handle(new Request('POST', '/accio'))->status);
        self::assertSame(419, App::handle(new Request('POST', '/accio', [], ['_token' => 'dolent']))->status);
        $ok = App::handle(new Request('POST', '/accio', [], ['_token' => $token]));
        self::assertSame(200, $ok->status);
        self::assertSame('fet', $ok->body);
        $viaHeader = App::handle(new Request('POST', '/accio', [], [], ['x-csrf-token' => $token]));
        self::assertSame(200, $viaHeader->status);
    }
}
