<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Version;
use Tests\HttpTestCase;

/**
 * Webapp instal·lable (0.14.0): manifest en tots dos idiomes, icones, pàgina «sense connexió» sense
 * dades de família, etiquetes del <head>, service worker i ajudes d'instal·lació.
 */
final class WebAppTest extends HttpTestCase
{
    public function testManifestEnCatalaICastella(): void
    {
        $res = $this->get('/app/manifest', ['lang' => 'ca']);
        $this->assertSame(200, $res->status);
        $this->assertStringStartsWith('application/manifest+json', $res->headers['Content-Type']);
        $m = json_decode($res->body, true);
        $this->assertSame('Viatges', $m['name']);
        $this->assertSame('ca', $m['lang']);
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('/', $m['start_url']);
        $this->assertSame(['Inici', 'Calendari', 'Activitats'], array_column($m['shortcuts'], 'name'));
        $this->assertContains('maskable', array_column($m['icons'], 'purpose'));
        // Totes les icones existeixen i fan la mida declarada.
        foreach (array_merge($m['icons'], ...array_column($m['shortcuts'], 'icons')) as $icon) {
            $file = dirname(__DIR__, 2) . '/public' . $icon['src'];
            $this->assertFileExists($file);
            [$w, $h] = getimagesize($file);
            $this->assertSame($icon['sizes'], "{$w}x{$h}");
        }

        $es = json_decode($this->get('/app/manifest', ['lang' => 'es'])->body, true);
        $this->assertSame('es', $es['lang']);
        $this->assertSame(['Inicio', 'Calendario', 'Actividades'], array_column($es['shortcuts'], 'name'));
        $this->assertStringContainsString('vuestra familia', $es['description']);
    }

    public function testPaginaSenseConnexioSenseDadesDeFamilia(): void
    {
        $family = $this->createFamily('Família Rovellona');
        $this->addMember($family, $this->createUser('pau@example.com', 'Pau Ombrívol'), 'family_admin');

        $res = $this->get('/app/sense-connexio');
        $this->assertSame(200, $res->status, 'també sense sessió: el service worker la desa');
        $this->assertSame('no-store', $res->headers['Cache-Control']);
        $this->assertStringContainsString('Ara no tens connexió', $res->body);
        $this->assertStringNotContainsString('action="/idioma"', $res->body, 'sense xarxa no es pot canviar d\'idioma');
        $this->assertMatchesRegularExpression('#href="/assets/css/app\.css\?v=[0-9a-f]+"#', $res->body);
        $es = $this->get('/app/sense-connexio', ['lang' => 'es'])->body;
        $this->assertStringContainsString('Ahora no tienes conexión', $es);
        $this->assertStringContainsString('<html lang="es">', $es);

        $this->loginAs('pau@example.com');
        $body = $this->get('/app/sense-connexio')->body;
        $this->assertStringNotContainsString('Rovellona', $body);
        $this->assertStringNotContainsString('Ombrívol', $body);
    }

    public function testCapcaleraIAjudesDInstallacio(): void
    {
        $family = $this->createFamily('Família Instal·ladora');
        $this->addMember($family, $this->createUser('mar@example.com', 'Mar'), 'family_admin');
        $this->loginAs('mar@example.com');

        $page = $this->get('/');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('<link rel="manifest" href="/app/manifest?lang=ca">', $page->body);
        $this->assertStringContainsString('<meta name="app-version" content="' . e(Version::current()) . '">', $page->body);
        $this->assertStringContainsString('rel="apple-touch-icon"', $page->body);
        $this->assertStringContainsString('name="theme-color"', $page->body);
        $this->assertStringContainsString('assets/js/pwa.js', $page->body);
        $this->assertStringContainsString('x-data="installApp"', $page->body);
        $this->assertStringContainsString('x-data="iosInstallHint"', $page->body);
        $csp = $page->headers['Content-Security-Policy'];
        $this->assertStringContainsString("manifest-src 'self'", $csp);
        $this->assertStringContainsString("worker-src 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);

        // També a les pàgines d'accés (layout de visitants).
        $this->logout();
        $this->assertStringContainsString('rel="manifest"', $this->get('/entrar')->body);
    }

    public function testServiceWorkerNomesDesaFitxersEstatics(): void
    {
        $root = dirname(__DIR__, 2) . '/public';
        $sw = (string) file_get_contents($root . '/sw.js');
        $this->assertStringContainsString("const OFFLINE = '/app/sense-connexio';", $sw);
        $this->assertStringContainsString("const LANGS = ['ca', 'es'];", $sw);
        $this->assertStringContainsString("url.pathname.startsWith('/assets/')", $sw);
        $this->assertStringContainsString(".split('#')[0]", $sw, 'el sprite surt amb diversos #fragments: sense repetits');
        // Les pàgines (navegació) no es desen mai: només es mostra la pàgina sense connexió si falla la xarxa.
        $navigate = substr($sw, (int) strpos($sw, "request.mode === 'navigate'"), (int) strpos($sw, "url.pathname.startsWith('/assets/')") - (int) strpos($sw, "request.mode === 'navigate'"));
        $this->assertStringNotContainsString('cache.put', $navigate);
        $pwa = (string) file_get_contents($root . '/assets/js/pwa.js');
        $this->assertStringContainsString("register('/sw.js?v='", $pwa);
        $this->assertStringContainsString('beforeinstallprompt', $pwa);
    }
}
