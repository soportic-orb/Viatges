<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Db;
use App\Core\Lang;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Response;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Idiomes (F7 bis): detecció de l'idioma, selector de la capçalera, idioma desat al compte,
 * correus en l'idioma del destinatari i textos de Claude en tots dos idiomes.
 */
final class LocaleTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
    }

    protected function tearDown(): void
    {
        Lang::set(Lang::DEFAULT);
        parent::tearDown();
    }

    /** @param array<string, string> $headers */
    private function getWithHeaders(string $path, array $headers): Response
    {
        return App::handle(new Request('GET', $path, [], [], $headers, ['REMOTE_ADDR' => '10.0.0.1']));
    }

    public function testDetectaLIdiomaDelNavegadorIDeLaGaleta(): void
    {
        $this->assertStringContainsString('<html lang="ca"', $this->get('/entrar')->body);
        $this->assertStringContainsString('<html lang="es"', $this->getWithHeaders('/entrar', ['accept-language' => 'es-ES,es;q=0.9'])->body);
        // La galeta del selector mana sobre el navegador.
        $res = $this->getWithHeaders('/entrar', ['accept-language' => 'es-ES', 'cookie' => 'viatges_lang=ca']);
        $this->assertStringContainsString('<html lang="ca"', $res->body);
        // Un valor desconegut no canvia res.
        $this->assertStringContainsString('<html lang="ca"', $this->getWithHeaders('/entrar', ['cookie' => 'viatges_lang=fr'])->body);
    }

    public function testElSelectorDesaLIdiomaAlCompteIAMbUnaGaleta(): void
    {
        $this->loginAs('anna@example.com');
        $res = $this->post('/idioma', ['locale' => 'es', 'back' => '/guardats']);
        $this->assertRedirect($res, '/guardats');
        $this->assertStringContainsString('viatges_lang=es', $res->headers['Set-Cookie'] ?? '');
        $this->assertSame('es', Db::first('SELECT locale FROM users WHERE email = ?', ['anna@example.com'])['locale']);

        $page = $this->get('/guardats')->body;
        $this->assertStringContainsString('<html lang="es"', $page);
        $this->assertStringContainsString('Guardados', $page);
        $this->assertMatchesRegularExpression('/value="es"[^>]*aria-pressed="true"/', $page);

        // En una sessió nova (sense galeta), l'idioma del compte es recupera en entrar.
        $this->logout();
        $this->loginAs('anna@example.com');
        $this->assertStringContainsString('<html lang="es"', $this->get('/guardats')->body);

        // Només s'accepten idiomes suportats; un valor estrany torna al català.
        $this->post('/idioma', ['locale' => 'xx', 'back' => '/']);
        $this->assertSame('ca', Db::first('SELECT locale FROM users WHERE email = ?', ['anna@example.com'])['locale']);
    }

    public function testElSelectorNoRedirigeixFora(): void
    {
        $res = $this->post('/idioma', ['locale' => 'es', 'back' => 'https://exemple.cat/']);
        $this->assertRedirect($res, '/');
    }

    public function testElsCorreusSurtenEnLIdiomaDelDestinatari(): void
    {
        Db::query("UPDATE users SET locale = 'es' WHERE email = ?", ['marc@example.com']);
        // Qui demana el restabliment navega en català, però el correu va en l'idioma del compte.
        $this->post('/contrasenya/oblidada', ['email' => 'marc@example.com']);
        $this->post('/contrasenya/oblidada', ['email' => 'anna@example.com']);
        $this->drainQueue();
        $mails = Mailer::sent();
        $byTo = [];
        foreach ($mails as $m) {
            $byTo[$m['to']] = $m;
        }
        $this->assertSame('Restablece la contraseña de Viatges', $byTo['marc@example.com']['subject']);
        $this->assertStringContainsString('lang="es"', $byTo['marc@example.com']['html']);
        $this->assertSame('Restableix la contrasenya de Viatges', $byTo['anna@example.com']['subject']);
        $this->assertStringContainsString('lang="ca"', $byTo['anna@example.com']['html']);
        // L'idioma de la petició no queda canviat després d'enviar un correu en castellà.
        $this->assertSame('ca', Lang::locale());
    }

    public function testElsTextosDeClaudeEsMostrenEnLIdiomaDeLUsuari(): void
    {
        $this->loginAs('anna@example.com');
        $ca = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString('Encaixa amb el que busqueu', $ca);
        $this->assertStringContainsString('Arribada i primer tomb', $ca);

        $this->post('/idioma', ['locale' => 'es', 'back' => '/']);
        $es = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString('Encaja con lo que buscáis', $es);
        $this->assertStringContainsString('Llegada y primer paseo', $es);
        $this->assertStringContainsString('Reservad con antelación', $es);
        $this->assertStringNotContainsString('Encaixa amb el que busqueu', $es);

        // El motiu de la proposta (es veu mentre el pla no està compost).
        Db::query("UPDATE proposals SET compose_status = 'failed' WHERE id = ?", [$this->proposal]);
        $this->assertStringContainsString('Buena opción para estas fechas', $this->get("/propostes/{$this->proposal}")->body);
        // Propostes antigues sense text en castellà: es mostra el català.
        Db::query('UPDATE proposals SET reason_es = NULL WHERE id = ?', [$this->proposal]);
        $this->assertStringContainsString('Bona opció per a aquestes dates', $this->get("/propostes/{$this->proposal}")->body);
    }
}
