<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testCoincideixAmbParametresIRestriccions(): void
    {
        $r = new Router();
        $r->get('/propostes/{id:\d+}', 'detall', 'proposals.show');
        $match = $r->match('GET', '/propostes/42');
        self::assertSame('detall', $match['handler']);
        self::assertSame(['id' => '42'], $match['params']);
        self::assertNull($r->match('GET', '/propostes/abc'));
    }

    public function testHeadEsTractaComGet(): void
    {
        $r = new Router();
        $r->get('/', 'inici');
        self::assertSame('inici', $r->match('HEAD', '/')['handler']);
    }

    public function testMetodeNoPermesDona405(): void
    {
        $r = new Router();
        $r->get('/calendari', 'veure');
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(405);
        $r->match('POST', '/calendari');
    }

    public function testGrupsAcumulenPrefixIMiddleware(): void
    {
        $r = new Router();
        $r->group('/admin', ['A'], function (Router $r): void {
            $r->group('/families', ['B'], function (Router $r): void {
                $r->get('/{id}', 'h', 'admin.families.show', ['C']);
            });
        });
        $match = $r->match('GET', '/admin/families/7');
        self::assertSame(['A', 'B', 'C'], $match['middleware']);
        self::assertSame('/admin/families/7', $r->url('admin.families.show', ['id' => 7]));
    }

    public function testElsCaractersLiterarisNoSonRegex(): void
    {
        $r = new Router();
        $r->get('/fitxer.json', 'json');
        self::assertNull($r->match('GET', '/fitxerXjson'));
        self::assertNotNull($r->match('GET', '/fitxer.json'));
    }

    public function testNomDuplicatFalla(): void
    {
        $r = new Router();
        $r->get('/a', 'a', 'x');
        $this->expectException(\LogicException::class);
        $r->get('/b', 'b', 'x');
    }
}
