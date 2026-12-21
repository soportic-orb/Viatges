<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tests\HttpTestCase;

/** Teseles del mapa servides pel servidor (OSM rebutja les peticions de navegadors sense Referer). */
final class MapTileTest extends HttpTestCase
{
    private const PNG = "\x89PNG\r\n\x1a\nfals";

    /** @var list<array<string, mixed>> */
    private array $history = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        $family = $this->createFamily('Família Teseles');
        $this->addMember($family, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
    }

    protected function tearDown(): void
    {
        HttpClient::fake(null);
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        foreach (['3/1/2', '3/1/3'] as $tile) {
            @unlink(Config::basePath("storage/cache/tiles/{$tile}.png"));
        }
    }

    /** @param list<Response> $responses */
    private function upstream(array $responses): void
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        HttpClient::fake(new Client(['handler' => $stack]));
    }

    public function testElServidorDemanaLaTeselaAOsmIlaDesa(): void
    {
        $this->assertSame(302, $this->get('/mapa/teseles/3/1/2')->status, 'només usuaris autenticats');
        $this->loginAs('anna@example.com');
        $this->upstream([new Response(200, ['Content-Type' => 'image/png'], self::PNG)]);

        $res = $this->get('/mapa/teseles/3/1/2');
        $this->assertSame(200, $res->status);
        $this->assertSame('image/png', $res->headers['Content-Type']);
        $this->assertSame(self::PNG, $res->body);
        $request = $this->history[0]['request'];
        $this->assertSame('https://tile.openstreetmap.org/3/1/2.png', (string) $request->getUri());
        $this->assertStringStartsWith('Viatges/', $request->getHeaderLine('User-Agent'));
        $this->assertSame(rtrim((string) Config::get('app.url'), '/') . '/', $request->getHeaderLine('Referer'));

        // Segona vegada, de la memòria cau: cap petició nova.
        $this->assertSame(self::PNG, $this->get('/mapa/teseles/3/1/2')->body);
        $this->assertCount(1, $this->history);

        // Coordenades fora de rang.
        $this->assertSame(404, $this->get('/mapa/teseles/3/8/0')->status);
        $this->assertSame(404, $this->get('/mapa/teseles/20/0/0')->status);
    }

    public function testSiOsmBloquejaNoEsDesaRes(): void
    {
        $this->loginAs('anna@example.com');
        $this->upstream([new Response(403, ['Content-Type' => 'image/png'], self::PNG), new Response(403, [], 'blocked')]);
        $res = $this->get('/mapa/teseles/3/1/3');
        $this->assertSame(200, $res->status);
        $this->assertNotSame(self::PNG, $res->body, 'imatge buida, no la d\'error');
        $this->assertStringContainsString('max-age=60', $res->headers['Cache-Control']);
        $this->assertFileDoesNotExist(Config::basePath('storage/cache/tiles/3/1/3.png'));
    }

    public function testElsMapesFanServirLesTeselesDelServidor(): void
    {
        $this->loginAs('anna@example.com');
        $page = $this->get('/mapa');
        $this->assertStringContainsString('data-tiles="/mapa/teseles/{z}/{x}/{y}"', $page->body);
        $this->assertStringNotContainsString('tile.openstreetmap.org', $page->headers['Content-Security-Policy'] ?? '');
    }
}
