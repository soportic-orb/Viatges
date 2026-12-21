<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Providers\Ai\MockAiClient;
use App\Services\Engine\Engine;
use App\Services\Engine\FamilyFeedback;
use App\Services\Engine\NoteSanitizer;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * 0.10.0: una destinació no es repeteix entre períodes (llevat d'un tema diferencial), «Genial, ho farem!»,
 * moure una proposta a un altre període i valoracions (estrelles, nota i «m'agrada») que aprèn l'assistent.
 */
final class ProposalFeedbackTest extends HttpTestCase
{
    use SharingScenario;

    private int $window;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
        $this->window = (int) Db::first('SELECT id FROM availability_windows WHERE family_id = ?', [$this->soler])['id'];
    }

    /** Anna afegeix un altre cap de setmana d'escapada i en torna l'id (sense generar propostes). */
    private function secondWindow(int $days = 47): int
    {
        $this->post('/calendari', ['starts_on' => (new \DateTimeImmutable("+{$days} days"))->format('Y-m-d'),
            'ends_on' => (new \DateTimeImmutable('+' . ($days + 2) . ' days'))->format('Y-m-d'), 'kind' => 'getaway']);
        return (int) Db::first('SELECT id FROM availability_windows WHERE family_id = ? ORDER BY id DESC LIMIT 1', [$this->soler])['id'];
    }

    /** @return list<array<string, mixed>> */
    private function proposalsOf(int $windowId): array
    {
        return Db::all('SELECT p.* FROM proposals p JOIN proposal_runs r ON r.id = p.proposal_run_id WHERE r.availability_window_id = ?', [$windowId]);
    }

    /** @return array<string, mixed> Entrada de l'última descoberta enviada a Claude */
    private function lastDiscoverInput(): array
    {
        $requests = array_values(array_filter(MockAiClient::$requests, static fn ($r): bool => $r->task === 'discover_destinations'));
        return end($requests)->input;
    }

    public function testUnaDestinacioNoEsRepeteixEntrePeriodesSiNoEsAmbUnTemaNou(): void
    {
        $trip = ['committed_keys' => ['cadaques-es'], 'elsewhere' => ['tarragona-es' => ['', 'Tarraco romana']]];
        $this->assertTrue(Engine::isRepeat('cadaques-es', 'Un tema qualsevol', $trip), 'les que ja faran, mai');
        $this->assertTrue(Engine::isRepeat('tarragona-es', '', $trip), 'la proposta general no es repeteix');
        $this->assertTrue(Engine::isRepeat('tarragona-es', ' tarraco ROMANA ', $trip), 'el mateix tema tampoc');
        $this->assertFalse(Engine::isRepeat('tarragona-es', 'Platges i Port Aventura', $trip));
        $this->assertFalse(Engine::isRepeat('girona-es', '', $trip));

        $this->loginAs('anna@example.com');
        MockAiClient::$requests = [];
        $second = $this->secondWindow();
        $this->post("/calendari/{$second}/propostes");
        $this->drainQueue();

        $first = $this->proposalsOf($this->window);
        $this->assertNotSame([], $first);
        $input = $this->lastDiscoverInput();
        $this->assertEqualsCanonicalizing(array_values(array_unique(array_column($first, 'destination_name'))), array_column($input['already_proposed'], 'name'));

        $firstKeys = array_column($first, 'destination_key');
        foreach ($this->proposalsOf($second) as $p) {
            if (in_array($p['destination_key'], $firstKeys, true)) {
                $this->assertNotNull($p['theme'], $p['destination_name'] . ' només es repeteix amb un tema diferencial');
            }
        }
        $repeated = array_values(array_filter($this->proposalsOf($second), static fn (array $p): bool => $p['theme'] !== null));
        if ($repeated !== []) {
            $this->assertStringContainsString($repeated[0]['destination_name'] . ' · Ruta alternativa', $this->get('/propostes/' . $repeated[0]['id'])->body);
        }
    }

    public function testGenialHoFaremNoEsTornaAProposarEnCapAltrePeriode(): void
    {
        $this->loginAs('anna@example.com');
        $p = Db::first('SELECT * FROM proposals WHERE id = ?', [$this->proposal]);
        $this->assertRedirect($this->post("/propostes/{$this->proposal}/ho-farem", ['back' => '/']), '/');
        $row = Db::first('SELECT status, planned_at, planned_by FROM proposals WHERE id = ?', [$this->proposal]);
        $this->assertSame('saved', $row['status']);
        $this->assertNotNull($row['planned_at']);
        $this->assertStringContainsString('Ho farem', $this->get("/propostes/{$this->proposal}")->body);

        MockAiClient::$requests = [];
        $second = $this->secondWindow();
        $this->post("/calendari/{$second}/propostes");
        $this->drainQueue();
        $this->assertContains((string) $p['destination_name'], $this->lastDiscoverInput()['never_again']);
        $this->assertNotContains($p['destination_key'], array_column($this->proposalsOf($second), 'destination_key'),
            'ni amb un altre tema');

        // Commutador: es pot desmarcar; i treure-la de les guardades també la desmarca.
        $this->post("/propostes/{$this->proposal}/ho-farem");
        $this->assertNull(Db::first('SELECT planned_at FROM proposals WHERE id = ?', [$this->proposal])['planned_at']);
        $this->post("/propostes/{$this->proposal}/ho-farem");
        $this->post("/propostes/{$this->proposal}/guarda");
        $row = Db::first('SELECT status, planned_at FROM proposals WHERE id = ?', [$this->proposal]);
        $this->assertSame(['new', null], [$row['status'], $row['planned_at']]);
    }

    public function testMoureUnaPropostaAUnAltrePeriodeRecalculaLesDates(): void
    {
        $this->loginAs('anna@example.com');
        $second = $this->secondWindow(54);
        $before = Db::first('SELECT * FROM proposals WHERE id = ?', [$this->proposal]);
        $this->post("/propostes/{$this->proposal}/guarda");
        $this->post("/propostes/{$this->proposal}/vota", ['value' => '1']);
        $this->assertStringContainsString('Mou i recalcula', $this->get("/propostes/{$this->proposal}")->body);

        // Al mateix període no es pot.
        $this->post("/propostes/{$this->proposal}/moure", ['window_id' => (string) $this->window]);
        $this->assertSame(0, (int) Db::first("SELECT COUNT(*) n FROM proposal_runs WHERE availability_window_id = ? AND phase = 'clone'", [$this->window])['n']);

        $response = $this->post("/propostes/{$this->proposal}/moure", ['window_id' => (string) $second]);
        $run = (int) Db::first('SELECT id FROM proposal_runs WHERE availability_window_id = ? ORDER BY id DESC LIMIT 1', [$second])['id'];
        $this->assertRedirect($response, '/propostes/execucions/' . $run);
        $this->drainQueue();

        $after = Db::first('SELECT * FROM proposals WHERE id = ?', [$this->proposal]);
        $window = Db::first('SELECT * FROM availability_windows WHERE id = ?', [$second]);
        $this->assertSame([$window['starts_on'], $window['ends_on']], [$after['starts_on'], $after['ends_on']]);
        $this->assertSame($run, (int) $after['proposal_run_id']);
        $this->assertSame('saved', $after['status'], 'conserva l\'estat');
        $this->assertSame($before['destination_key'], $after['destination_key']);
        $this->assertSame('none', $after['compose_status'], 'el pla dia a dia es torna a redactar');
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM votes WHERE proposal_id = ?', [$this->proposal])['n'], 'conserva els vots');
        $this->assertGreaterThan(0, (int) Db::first("SELECT COUNT(*) n FROM proposal_items WHERE proposal_id = ? AND kind = 'transport'", [$this->proposal])['n']);
        // En crear el període ja s'hi han generat propostes (potser la mateixa destinació amb un altre tema):
        // en moure-hi la proposta, les noves de la mateixa destinació se substitueixen.
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM proposals WHERE destination_key = ? AND family_id = ?', [$before['destination_key'], $this->soler])['n']);

        // Una proposta que ja ha començat no es mou.
        Db::query('UPDATE proposals SET starts_on = CURDATE() WHERE id = ?', [$this->proposal]);
        $this->assertSame(404, $this->post("/propostes/{$this->proposal}/moure", ['window_id' => (string) $this->window])->status);
    }

    public function testValoracioINotaNetejadaArribenALAssistent(): void
    {
        $this->loginAs('anna@example.com');
        $other = (int) Db::first('SELECT id FROM proposals WHERE family_id = ? AND id <> ? ORDER BY id LIMIT 1', [$this->soler, $this->proposal])['id'];
        // Una proposta que encara no ha començat no es pot valorar.
        $this->assertSame(404, $this->post("/propostes/{$this->proposal}/fet", ['rating' => '5'])->status);
        Db::query('UPDATE proposals SET starts_on = CURDATE() - INTERVAL 10 DAY, ends_on = CURDATE() - INTERVAL 8 DAY WHERE id = ?', [$this->proposal]);
        $this->assertStringContainsString('L&apos;heu fet? Valoreu-lo', $this->get("/propostes/{$this->proposal}")->body);
        // No cal haver-la guardat.
        $this->assertRedirect($this->post("/propostes/{$this->proposal}/fet", ['rating' => '5', 'back' => "/propostes/{$this->proposal}",
            'note' => 'A la Ulrica li va encantar el castell; escriviu a anna@example.com o al 600 123 456, fotos a https://exemple.cat/x. Massa cotxe, això sí.']),
            "/propostes/{$this->proposal}");
        $this->assertSame(5, (int) Db::first('SELECT rating FROM trips_done WHERE proposal_id = ?', [$this->proposal])['rating']);
        $this->post("/propostes/{$other}/vota", ['value' => '-1']);

        $feedback = FamilyContext::runAs($this->soler, static fn (): array => (new FamilyFeedback())->forAi());
        $this->assertCount(2, $feedback);
        $this->assertSame(5, $feedback[0]['rating']);
        foreach (['Ulrica', 'anna@example.com', '600 123 456', 'https://', 'Soler'] as $private) {
            $this->assertStringNotContainsString($private, $feedback[0]['note']);
        }
        $this->assertStringContainsString('va encantar el castell', $feedback[0]['note']);
        $this->assertStringContainsString('Massa cotxe', $feedback[0]['note']);
        $this->assertFalse($feedback[1]['liked']);

        // La propera descoberta rep les valoracions i no torna a proposar la destinació feta.
        MockAiClient::$requests = [];
        $second = $this->secondWindow();
        $this->post("/calendari/{$second}/propostes");
        $this->drainQueue();
        $input = $this->lastDiscoverInput();
        $this->assertSame($feedback, $input['feedback']);
        $done = (string) Db::first('SELECT destination_name FROM proposals WHERE id = ?', [$this->proposal])['destination_name'];
        $this->assertContains($done, $input['never_again']);
        $this->assertStringNotContainsString('Ulrica', (string) json_encode(array_map(static fn ($r) => $r->input, MockAiClient::$requests)));
    }

    public function testElNetejadorTreuNomsCorreusTelefonsIEnllacos(): void
    {
        $clean = (new NoteSanitizer(['Anna Soler', 'Pau', 'Família Riera']))->clean(
            "L'Anna i en Pau s'ho van passar molt bé amb la família. Riera! Truqueu al +34 600-12-34-56 o a pau.r@correu.cat; www.web.cat");
        $this->assertStringNotContainsString('Anna', $clean);
        $this->assertStringNotContainsString('Pau', $clean);
        $this->assertStringNotContainsString('Riera', $clean);
        $this->assertStringNotContainsString('600', $clean);
        $this->assertStringNotContainsString('@', $clean);
        $this->assertStringNotContainsString('www', $clean);
        $this->assertStringContainsString('molt bé amb la família', $clean, 'les paraules comunes es queden');
        $this->assertLessThanOrEqual(NoteSanitizer::MAX_LENGTH, mb_strlen((new NoteSanitizer([]))->clean(str_repeat('bé ', 400))));
    }
}
