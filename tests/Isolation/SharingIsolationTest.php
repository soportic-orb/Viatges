<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Services\Sharing\SharedAccess;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Compartició i aïllament: la projecció pública no porta dades privades, una tercera família no hi
 * té accés i cap id manipulat dona accés a recursos d'una altra família.
 */
final class SharingIsolationTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
    }

    public function testLaProjeccioNoPortaDadesPrivades(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $source = Db::first('SELECT * FROM proposals WHERE id = ?', [$this->proposal]);
        $composition = json_decode((string) $source['composition'], true);
        $this->assertSame('done', $source['compose_status']);

        $this->loginAs('pere@example.com');
        $body = $this->get("/compartits/{$shareId}")->body . $this->get('/compartits')->body;
        $start = (string) $source['starts_on'];
        foreach ([
            'Nena Ulrica', 'Nota privada Soler', 'Anna', 'Marc', // viatgers, calendari i usuaris
            $start, format_date($start, false), (new \DateTimeImmutable($start))->format('d/m/Y'), // dates exactes
            'google.com/travel', // enllaços de cerca amb dates
            (string) $composition['why'], // textos redactats a partir de les edats
        ] as $private) {
            // Sense dígits enganxats: «25 de febr.» (una data de la família receptora) no és «5 de febr.».
            $this->assertDoesNotMatchRegularExpression('/(?<!\d)' . preg_quote(e($private), '/') . '(?!\d)/u', $body, "dada privada a la projecció: {$private}");
        }
        foreach ((array) $composition['tips'] as $tip) {
            $this->assertStringNotContainsString(e((string) $tip), $body);
        }

        $share = FamilyContext::runAs($this->vidal, static fn (): ?array => (new SharedAccess())->find($shareId));
        $projection = FamilyContext::runAs($this->vidal, static fn (): array => (new SharedAccess())->projection($share));
        foreach (['starts_on', 'ends_on', 'reason', 'composition', 'score', 'score_breakdown', 'travel_minutes', 'proposal_run_id',
            'budget_per_night_cents', 'getaway_max_cents', 'travellers'] as $key) {
            $this->assertArrayNotHasKey($key, $projection);
        }
        $json = json_encode($projection, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($start, (string) $json);
        $this->assertStringNotContainsString('"minutes"', (string) $json);
        $this->assertStringNotContainsString('budget', (string) $json);
    }

    public function testUnaTerceraFamiliaNoHiTeAcces(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $this->loginAs('jordi@example.com');
        $before = json_encode([Db::all('SELECT * FROM shares'), Db::all('SELECT * FROM comments'), Db::all('SELECT id FROM proposal_runs')]);
        $this->assertStringNotContainsString("/compartits/{$shareId}", $this->get('/compartits')->body);
        $this->assertSame(404, $this->get("/compartits/{$shareId}")->status);
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Intrús'])->status);
        $this->assertSame(404, $this->post("/compartits/{$shareId}/clona", ['window_id' => (string) $this->vidalWindow])->status);
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/revoca")->status);
        $this->assertSame($before, json_encode([Db::all('SELECT * FROM shares'), Db::all('SELECT * FROM comments'), Db::all('SELECT id FROM proposal_runs')]));
    }

    public function testLaDestinatariaNoTocaRecursosDeLaPropietaria(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $this->loginAs('anna@example.com');
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Comentari de Soler']);
        $annaComment = (int) Db::first('SELECT id FROM comments')['id'];
        $this->logout();

        $this->loginAs('pere@example.com'); // family_admin de Vidal
        $before = json_encode([Db::all('SELECT * FROM shares'), Db::all('SELECT * FROM comments'), Db::all('SELECT * FROM proposals')]);
        $this->assertSame(404, $this->get("/propostes/{$this->proposal}")->status);
        $this->assertSame(404, $this->post("/propostes/{$this->proposal}/comparteix", ['target' => (string) $this->puig])->status);
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/revoca")->status);
        $this->assertSame(404, $this->post("/comentaris/{$annaComment}/esborra")->status);
        $this->assertSame($before, json_encode([Db::all('SELECT * FROM shares'), Db::all('SELECT * FROM comments'), Db::all('SELECT * FROM proposals')]));
        // El fil d'altres comparticions de la mateixa proposta no és visible.
        $this->assertNull(FamilyContext::runAs($this->vidal, static fn (): ?array => (new SharedAccess())->findOwned($shareId)));
    }

    public function testElsFilsDeDiferentsFamiliesNoEsBarregen(): void
    {
        $vidalShare = $this->shareWith((string) $this->vidal);
        $puigShare = $this->shareWith((string) $this->puig);
        $this->loginAs('jordi@example.com');
        $this->post("/comparticions/{$puigShare}/comentaris", ['body' => 'Missatge només per a Soler']);
        $this->assertSame(404, $this->post("/comparticions/{$vidalShare}/comentaris", ['body' => 'Colar-me al fil de Vidal'])->status);
        $this->logout();

        $this->loginAs('pere@example.com');
        $this->assertStringNotContainsString('Missatge només per a Soler', $this->get("/compartits/{$vidalShare}")->body);
    }

    public function testAmbTotesLesFamiliesCadaUnaConversaNomesAmbLaPropietaria(): void
    {
        $shareId = $this->shareWith('totes');
        \App\Core\Mailer::fake();

        $this->loginAs('pere@example.com');
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Pregunta privada dels Vidal']);
        $this->logout();
        $this->loginAs('jordi@example.com');
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Dubte dels Puig']);
        $page = $this->get("/compartits/{$shareId}")->body;
        $this->assertStringContainsString('Dubte dels Puig', $page);
        $this->assertStringNotContainsString('Pregunta privada dels Vidal', $page);
        $this->logout();

        // La propietària veu les dues converses per separat i respon només als Vidal.
        $this->loginAs('anna@example.com');
        $owner = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString('Conversa amb Els Vidal', $owner);
        $this->assertStringContainsString('Conversa amb Família Puig', $owner);
        Db::query('DELETE FROM jobs');
        $this->assertRedirect($this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Resposta només per als Vidal', 'family' => (string) $this->vidal]),
            "/propostes/{$this->proposal}#fil-{$shareId}");
        $mails = array_map(static fn (array $j): string => (string) json_decode((string) $j['payload'], true)['to'], Db::all("SELECT payload FROM jobs WHERE type = 'mail.send'"));
        $this->assertSame(['pere@example.com'], $mails, 'L\'avís només va a la família de la conversa');
        // No pot obrir una conversa amb una família que no hi ha escrit, ni deixar-se la família.
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'x', 'family' => (string) $this->soler])->status);
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'x'])->status);
        $this->logout();

        $this->loginAs('jordi@example.com');
        $this->assertStringNotContainsString('Resposta només per als Vidal', $this->get("/compartits/{$shareId}")->body);
        // Un family manipulat per una destinatària s'ignora: el comentari va a la seva pròpia conversa.
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Intent dels Puig', 'family' => (string) $this->vidal]);
        $this->assertSame($this->puig, (int) Db::first("SELECT thread_family_id FROM comments WHERE body = 'Intent dels Puig'")['thread_family_id']);
        $this->logout();

        $this->loginAs('pere@example.com');
        $vidal = $this->get("/compartits/{$shareId}")->body;
        $this->assertStringContainsString('Resposta només per als Vidal', $vidal);
        $this->assertStringNotContainsString('Dubte dels Puig', $vidal);
        $this->assertStringNotContainsString('Intent dels Puig', $vidal);
    }
}
