<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Jobs\Job;
use App\Providers\Ai\AiRequest;
use App\Providers\Ai\MockAiClient;
use App\Providers\Mock;
use App\Services\Ai\AiService;
use App\Services\Providers\Providers;
use App\Services\Queue\Queue;
use Tests\HttpTestCase;

/**
 * Motor de propostes de punta a punta amb proveïdors simulats: generació des del calendari,
 * fases encadenades a la cua, composició del pla, rebuig d'ids inexistents, mode estimat
 * i que a Claude no li arriba cap dada personal.
 */
final class EngineTest extends HttpTestCase
{
    private int $family;
    private int $window;
    private string $start;

    protected function setUp(): void
    {
        parent::setUp();
        MockAiClient::reset();
        AiService::fake(null);
        Providers::reset();
        Mock::resetCounters();

        $this->family = $this->createFamily('Família Zebrina');
        $this->addMember($this->family, $this->createUser('anna@example.com', 'Anna Secretària'), 'family_admin');
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Pare Quirze']);
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nena Ulrica', 'birth_month' => '4', 'birth_year' => '2019']);
        $this->post('/familia/transport', ['kind' => 'car', 'name' => 'Cotxe Blauet', 'consumption_l_100km' => '6.5', 'fuel_type' => 'diesel']);
        $this->post('/familia/preferencies', [
            'origin_place' => 'Girona', 'origin_airports' => ['BCN', 'GRO'], 'budget_per_night' => '150', 'getaway_max' => '400',
            'trip_max_travel_hours' => '8', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['car', 'train', 'plane'],
            'trip_types' => ['beach'], 'child_interests' => ['animals', 'water'], 'child_effort_level' => 'medium', 'child_effort_max_minutes' => '90',
        ]);
        $this->start = (new \DateTimeImmutable('+40 days'))->format('Y-m-d');
        $end = (new \DateTimeImmutable('+42 days'))->format('Y-m-d');
        $this->post('/calendari', ['starts_on' => $this->start, 'ends_on' => $end, 'kind' => 'getaway', 'note' => 'Nota privada Zebrina']);
        $this->window = (int) Db::first('SELECT id FROM availability_windows')['id'];
    }

    protected function tearDown(): void
    {
        MockAiClient::reset();
        Providers::reset();
        parent::tearDown();
    }

    /** Processa la cua com el worker (sense límit de temps) i retorna quantes feines ha fet. */
    private function drain(int $max = 30): int
    {
        $handlers = Config::get('jobs', []);
        $done = 0;
        while ($done < $max && ($job = Queue::reserve('test')) !== null) {
            $handler = new $handlers[$job['type']]();
            self::assertInstanceOf(Job::class, $handler);
            try {
                Queue::complete((int) $job['id'], $handler->handle((int) $job['id'], $job['payload']));
            } catch (\Throwable $e) {
                Queue::fail((int) $job['id'], $e->getMessage());
            }
            $done++;
        }
        return $done;
    }

    private function generate(): int
    {
        $res = $this->post("/calendari/{$this->window}/propostes");
        self::assertSame(302, $res->status);
        self::assertMatchesRegularExpression('#^/propostes/execucions/\d+$#', (string) $res->headers['Location']);
        return (int) basename((string) $res->headers['Location']);
    }

    public function testExecucioCompletaAmbMocks(): void
    {
        $runId = $this->generate();
        $page = $this->get("/propostes/execucions/{$runId}");
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('Estem preparant les propostes', $page->body);
        $state = json_decode($this->get("/propostes/execucions/{$runId}/estat")->body, true);
        $this->assertSame('pending', $state['status']);
        $this->assertFalse($state['finished']);

        $this->assertSame(5, $this->drain(), 'una feina per fase: descoberta, pre-filtre, preus, puntuació i fotos');

        $run = Db::first('SELECT * FROM proposal_runs WHERE id = ?', [$runId]);
        $this->assertSame('done', $run['status']);
        $this->assertSame(100, (int) $run['progress']);
        $state = json_decode($this->get("/propostes/execucions/{$runId}/estat")->body, true);
        $this->assertTrue($state['finished']);

        $proposals = Db::all('SELECT * FROM proposals WHERE proposal_run_id = ? ORDER BY score DESC', [$runId]);
        $this->assertNotEmpty($proposals);
        $this->assertLessThanOrEqual((int) Config::get('engine.priced_candidates'), count($proposals));
        foreach ($proposals as $p) {
            $this->assertSame($this->family, (int) $p['family_id']);
            $this->assertSame($this->start, $p['starts_on']);
            $this->assertGreaterThan(0, (int) $p['total_cents']);
            $this->assertNotNull($p['photo_id'], 'cada proposta té foto');
            $this->assertLessThanOrEqual(180, (int) $p['travel_minutes'], 'respecta el trajecte màxim de les escapades');
            $breakdown = json_decode((string) $p['score_breakdown'], true);
            $this->assertEqualsCanonicalizing(['price', 'fit', 'activities', 'travel', 'novelty'], array_keys($breakdown));
            $kinds = array_column(Db::all('SELECT kind FROM proposal_items WHERE proposal_id = ?', [$p['id']]), 'kind');
            $this->assertContains('transport', $kinds);
            $this->assertContains('lodging', $kinds);
            $this->assertContains('activity', $kinds);
        }
        // Escapada de 3 h des de Girona: res de Lisboa ni Roma.
        $this->assertNotContains('pt-lisboa', array_column($proposals, 'destination_key'));
        $this->assertNotContains('it-roma', array_column($proposals, 'destination_key'));

        // Les dades compartides es reaprofiten: activitats i destinacions al catàleg global.
        $this->assertGreaterThan(0, (int) Db::first('SELECT COUNT(*) n FROM activities')['n']);
        $this->assertGreaterThan(0, (int) Db::first('SELECT COUNT(*) n FROM destinations')['n']);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM api_usage WHERE provider = 'claude' AND endpoint = 'discover_destinations'")['n']);

        $body = $this->get("/propostes/execucions/{$runId}")->body;
        $this->assertStringContainsString(e($proposals[0]['destination_name']), $body);
        $this->assertStringContainsString('/propostes/' . $proposals[0]['id'], $body);
        $this->assertRedirect($this->get('/propostes'), '/');
        $this->assertStringContainsString('/propostes/' . $proposals[0]['id'], $this->get('/')->body);
        $this->assertStringContainsString('/propostes/' . $proposals[0]['id'], $this->get('/escapades')->body);
    }

    public function testEscapadesEuropeesAmbVolDirecteIPerQueAra(): void
    {
        $this->post('/familia/preferencies', [
            'origin_place' => 'Girona', 'origin_airports' => ['BCN', 'GRO'], 'budget_per_night' => '150', 'getaway_max' => '1500',
            'trip_max_travel_hours' => '8', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['car', 'train', 'plane'],
            'trip_types' => ['beach'], 'child_interests' => ['animals'], 'child_effort_level' => 'medium', 'child_effort_max_minutes' => '90',
            'getaway_scope' => ['catalonia', 'europe_flights'],
        ]);
        $runId = $this->generate();
        $this->drain();

        $input = MockAiClient::$requests[0]->input;
        $this->assertSame(\App\Services\Engine\Season::name(new \DateTimeImmutable($this->start)), $input['season']);
        $this->assertTrue($input['europe']['wanted']);
        $this->assertSame(150, $input['europe']['flight_max_minutes']);

        $proposals = Db::all('SELECT * FROM proposals WHERE proposal_run_id = ?', [$runId]);
        $abroad = array_values(array_filter($proposals, static fn (array $p): bool => !in_array($p['country'], ['ES', 'AD'], true)));
        $this->assertNotEmpty($abroad, 'almenys una escapada europea');
        $flights = array_values(array_filter($abroad, static fn (array $p): bool => $p['transport_mode'] === 'plane'));
        $this->assertNotEmpty($flights, 'almenys una escapada europea amb vol directe');
        foreach ($flights as $p) {
            $this->assertLessThanOrEqual(150, (int) $p['travel_minutes'], 'només el temps de vol');
        }

        // 0.17.0: la proposta en avió desa la llista de vols de la mateixa cerca (sense cerques noves) i la mostra.
        $usage = (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE provider LIKE '%flight%' OR endpoint LIKE '%flight%'")['n'];
        $list = json_decode((string) $flights[0]['flights'], true);
        $this->assertGreaterThan(1, count($list['offers']), 'més d\'un vol a la llista');
        $this->assertLessThanOrEqual(10, count($list['offers']));
        $prices = array_column($list['offers'], 'price_cents');
        $sorted = $prices;
        sort($sorted);
        $this->assertSame($sorted, $prices, 'ordenats per preu');
        $page = $this->get('/propostes/' . $flights[0]['id'])->body;
        $this->assertStringContainsString('id="vols"', $page);
        $this->assertStringContainsString('Mira-ho a Google Flights', $page);
        $this->assertStringContainsString(e(format_eur((int) $list['offers'][1]['price_cents'])), $page, 'també la segona opció');

        // A una proposta sense avió, «Busca vols» fa la cerca només quan es prem.
        $origins = json_decode((string) Db::first('SELECT origin_airports FROM preferences WHERE family_id = ?', [$this->family])['origin_airports'], true) ?: [];
        $ground = null;
        foreach ($proposals as $p) {
            $iata = Db::first('SELECT airport_iata FROM destinations WHERE destination_key = ?', [$p['destination_key']])['airport_iata'] ?? null;
            if ($p['transport_mode'] !== 'plane' && $iata !== null && !in_array($iata, $origins, true)) {
                $ground = $p;
                break;
            }
        }
        $this->assertNotNull($ground, 'una proposta sense avió amb aeroport a la destinació');
        $this->assertNull($ground['flights']);
        $this->assertStringContainsString('/propostes/' . $ground['id'] . '/vols', $this->get('/propostes/' . $ground['id'])->body);
        $this->assertSame($usage, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE provider LIKE '%flight%' OR endpoint LIKE '%flight%'")['n'],
            'veure la pàgina no busca vols');
        $this->assertRedirect($this->post('/propostes/' . $ground['id'] . '/vols'), '/propostes/' . $ground['id'] . '#vols');
        $this->assertGreaterThan($usage, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE provider LIKE '%flight%' OR endpoint LIKE '%flight%'")['n'],
            'el botó sí que fa la cerca');
        $saved = json_decode((string) Db::first('SELECT flights FROM proposals WHERE id = ?', [$ground['id']])['flights'], true);
        $this->assertNotEmpty($saved['offers']);
        $this->assertStringContainsString('Torna a buscar', $this->get('/propostes/' . $ground['id'])->body);

        // Si el servei de vols falla, el motiu surt dins la secció «Vols» i la llista trobada abans es manté.
        $other = null;
        foreach ($proposals as $p) {
            $iata = Db::first('SELECT airport_iata FROM destinations WHERE destination_key = ?', [$p['destination_key']])['airport_iata'] ?? null;
            if ($p['transport_mode'] !== 'plane' && $iata !== null && !in_array($iata, $origins, true) && (int) $p['id'] !== (int) $ground['id']) {
                $other = $p;
                break;
            }
        }
        \App\Services\Providers\Providers::fake('flights', new class implements \App\Providers\Flights\FlightProvider {
            public function source(): string
            {
                return 'failing_flights'; // una altra font: sense memòria cau
            }

            public function quotaProvider(): string
            {
                return 'serpapi';
            }

            public function search(\App\Providers\Flights\FlightQuery $query): array
            {
                throw new \App\Providers\ProviderException('HTTP 503 de serpapi.com', 503);
            }
        });
        $this->post('/propostes/' . $ground['id'] . '/vols');
        $kept = json_decode((string) Db::first('SELECT flights FROM proposals WHERE id = ?', [$ground['id']])['flights'], true);
        $this->assertSame($saved['offers'], $kept['offers'], 'una fallada no esborra la llista');
        $this->assertSame('provider_error', $kept['last_error']);
        $this->assertStringContainsString('El servei de vols no ha respost', $this->get('/propostes/' . $ground['id'])->body);
        if ($other !== null) {
            $this->post('/propostes/' . $other['id'] . '/vols');
            $page = $this->get('/propostes/' . $other['id'])->body;
            $section = substr($page, (int) strpos($page, 'id="vols"'));
            $this->assertStringContainsString('El servei de vols no ha respost', $section, 'el motiu, dins la secció');
            $this->assertStringContainsString('Torna a provar', $section);
            $this->assertStringContainsString('Mira-ho a Google Flights', $section);
        }
        $this->assertStringContainsString('busySubmit', $this->get('/propostes/' . $ground['id'])->body, 'el botó avisa que està buscant');
        foreach ($proposals as $p) {
            $this->assertNotEmpty($p['why_now']);
            $this->assertNotEmpty($p['why_now_es']);
        }
        $this->assertStringContainsString('Per què ara', $this->get('/propostes/execucions/' . $runId)->body);
        $this->assertStringContainsString(e($abroad[0]['why_now']), $this->get('/propostes/' . $abroad[0]['id'])->body);
    }

    public function testElsViatgesInclouenDestinacionsEuropees(): void
    {
        $start = (new \DateTimeImmutable('+80 days'))->format('Y-m-d');
        $this->post('/calendari', ['starts_on' => $start, 'ends_on' => (new \DateTimeImmutable('+86 days'))->format('Y-m-d'), 'kind' => 'trip']);
        $window = (int) Db::first('SELECT id FROM availability_windows WHERE starts_on = ?', [$start])['id'];
        $res = $this->post("/calendari/{$window}/propostes");
        $runId = (int) basename((string) $res->headers['Location']);
        $this->drain();

        $discover = array_values(array_filter(MockAiClient::$requests, static fn ($r): bool => $r->task === 'discover_destinations' && $r->input['kind'] === 'trip'));
        $this->assertNotEmpty($discover);
        $input = $discover[0]->input;
        $this->assertTrue($input['europe']['wanted']);
        $this->assertSame(4, $input['europe']['min_candidates']);
        $countries = array_column(Db::all('SELECT country FROM proposals WHERE proposal_run_id = ?', [$runId]), 'country');
        $this->assertNotEmpty($countries);
        $this->assertNotEmpty(array_diff($countries, ['ES', 'AD']), 'almenys una proposta de fora d\'Espanya');
    }

    public function testComposicioEnObrirElDetall(): void
    {
        $this->generate();
        $this->drain();
        $p = Db::first('SELECT * FROM proposals ORDER BY score DESC LIMIT 1');

        $page = $this->get('/propostes/' . $p['id']);
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('Preparant el pla dia a dia', $page->body);
        $this->assertSame('pending', Db::first('SELECT compose_status FROM proposals WHERE id = ?', [$p['id']])['compose_status']);
        $this->get('/propostes/' . $p['id']);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM jobs WHERE type = 'engine.compose'")['n'], 'no es duplica la feina');

        $this->drain();
        $row = Db::first('SELECT * FROM proposals WHERE id = ?', [$p['id']]);
        $this->assertSame('done', $row['compose_status']);
        $days = Db::all("SELECT * FROM proposal_items WHERE proposal_id = ? AND kind = 'day' ORDER BY day_number", [$p['id']]);
        $this->assertCount(3, $days, 'tres dies per a dues nits');
        $request = end(MockAiClient::$requests);
        $this->assertSame('compose_plan', $request->task);
        // Època de l'any: estació i hores de llum calculades al servidor.
        $this->assertContains($request->input['season'], ['winter', 'spring', 'summer', 'autumn']);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}$/', (string) $request->input['daylight']['sunset']);
        $this->assertSame('claude-sonnet-5-5', $request->model);
        // L'esquema de la crida enumera només els ids de l'entrada: parades (activitats i punts d'interès) i
        // passeig (punts d'interès). On menjar ja no passa per Claude (0.13.0): l'esquema no n'admet cap.
        $dayProps = $request->schema['properties']['days']['items']['properties'];
        $this->assertNotSame([], $request->input['activities']);
        $this->assertNotSame([], $request->input['sights']);
        $this->assertArrayNotHasKey('restaurants', $request->input);
        $this->assertSame(array_merge(array_column($request->input['activities'], 'id'), array_column($request->input['sights'], 'id')),
            $dayProps['slots']['items']['properties']['stops']['items']['properties']['place_id']['enum']);
        $this->assertSame(0, $dayProps['lunch_ids']['maxItems']);
        $this->assertSame(0, $dayProps['dinner_ids']['maxItems']);
        $this->assertSame(array_column($request->input['sights'], 'id'), $request->schema['properties']['walk']['properties']['point_ids']['items']['enum']);
        // Els llocs arriben sense enllaços ni coordenades (només nom, tipus i distància).
        $this->assertArrayNotHasKey('lat', $request->input['sights'][0]);

        // El pla desa els llocs sencers: parades per franja, on menjar i passeig amb distància.
        $day2 = json_decode((string) $days[1]['data'], true);
        $this->assertSame('morning', $day2['slots'][0]['part']);
        $this->assertArrayHasKey('lat', $day2['slots'][0]['stops'][0]['place']);
        // On menjar el tria el servidor a prop de les parades de cada dia, restaurants primer.
        $meals = array_merge(...array_map(static fn (array $d): array => array_merge(...array_values(array_intersect_key(
            json_decode((string) $d['data'], true), ['lunch' => 1, 'dinner' => 1]))), $days));
        $this->assertNotSame([], $meals, 'algun dia té on menjar');
        $this->assertContains($meals[0]['type'], ['restaurant', 'cafe']);
        $this->assertArrayHasKey('lat', $meals[0]);
        $this->assertSame(date('Y-m-d'), $day2['meals_checked_on']);
        $this->assertArrayHasKey('dinner', $day2['meal_anchors']);
        $composition = json_decode((string) $row['composition'], true);
        $this->assertSame(2, $composition['version']);
        $this->assertNotSame([], $composition['walk']['points']);
        $this->assertGreaterThan(0, $composition['walk']['distance_m']);

        $body = $this->get('/propostes/' . $p['id'])->body;
        $this->assertStringContainsString('Pla dia a dia', $body);
        // Plegat per defecte (0.19.0): <details> sense «open», amb el text per desplegar-lo.
        $this->assertStringContainsString('<details class="collapsible mt-8" id="pla-dia-a-dia">', $body);
        $this->assertStringContainsString('Mostra el pla', $body);
        $this->assertStringContainsString('On dinar', $body);
        $this->assertStringContainsString('Passeig a peu', $body);
        $this->assertStringContainsString('mapa-dia-2', $body);
        $this->assertStringContainsString('vendor/leaflet/leaflet.js', $body);
        $this->assertStringContainsString('Desglossament del preu', $body);
        $this->assertTrue(json_decode($this->get('/propostes/' . $p['id'] . '/estat')->body, true)['finished']);
    }

    public function testPlansSenseOnMenjarEsCompletenEnObrirLos(): void
    {
        $this->generate();
        $this->drain();
        $p = Db::first('SELECT * FROM proposals ORDER BY score DESC LIMIT 1');
        $this->get('/propostes/' . $p['id']);
        $this->drain();

        // Un pla compost abans de 0.13.0: Claude no hi havia trobat restaurants.
        foreach (Db::all("SELECT id, data FROM proposal_items WHERE proposal_id = ? AND kind = 'day'", [$p['id']]) as $row) {
            $data = json_decode((string) $row['data'], true);
            unset($data['meals_checked_on'], $data['meal_anchors']);
            $data['lunch'] = [];
            $data['dinner'] = [];
            Db::query('UPDATE proposal_items SET data = ? WHERE id = ?', [json_encode($data), $row['id']]);
        }
        $calls = MockAiClient::$requests;

        $body = $this->get('/propostes/' . $p['id'])->body;
        $this->assertStringContainsString('Estem buscant on menjar', $body);
        $this->assertStringContainsString('Busca restaurants a prop', $body);
        $this->get('/propostes/' . $p['id']);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM jobs WHERE type = 'engine.meals'")['n'], 'com a molt una cerca al dia');

        $this->drain();
        $this->assertSame($calls, MockAiClient::$requests, 'sense tornar a cridar Claude');
        $days = Db::all("SELECT data FROM proposal_items WHERE proposal_id = ? AND kind = 'day'", [$p['id']]);
        $withMeals = array_filter($days, static function (array $d): bool {
            $data = json_decode((string) $d['data'], true);
            return $data['lunch'] !== [] || $data['dinner'] !== [];
        });
        $this->assertNotSame([], $withMeals);
        $body = $this->get('/propostes/' . $p['id'])->body;
        $this->assertStringNotContainsString('Estem buscant on menjar', $body);

        // Cercat i sense resultats: avís i enllaç al mapa d'OSM a la zona del dia, sense tornar a encuar res.
        $row = Db::first("SELECT id, data FROM proposal_items WHERE proposal_id = ? AND kind = 'day' ORDER BY day_number LIMIT 1", [$p['id']]);
        $data = json_decode((string) $row['data'], true);
        $data['lunch'] = [];
        $data['dinner'] = [];
        Db::query('UPDATE proposal_items SET data = ? WHERE id = ?', [json_encode($data), $row['id']]);
        $body = $this->get('/propostes/' . $p['id'])->body;
        $this->assertStringContainsString('No hem trobat restaurants a prop', $body);
        $this->assertStringContainsString('https://www.openstreetmap.org/?mlat=', $body);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM jobs WHERE type = 'engine.meals'")['n']);
    }

    public function testRebutjaIdsInexistentsDeClaude(): void
    {
        $this->generate();
        $this->drain();
        $p = Db::first('SELECT * FROM proposals ORDER BY score DESC LIMIT 1');
        MockAiClient::handle('compose_plan', static fn (AiRequest $r): array => [
            'why' => 'Prova',
            'days' => array_map(static fn (int $d): array => ['day_number' => $d, 'title' => 'Dia', 'summary' => 'Res', 'pace' => 'calm',
                'slots' => [['part' => 'morning', 'stops' => [['place_id' => 'a999', 'time' => '10:00', 'duration_min' => 60, 'why' => 'x', 'why_es' => 'x']]]],
                'lunch_ids' => ['r999'], 'dinner_ids' => []], range(1, (int) $r->input['days_count'])),
            'lodging' => ['lodging_id' => 'h77', 'reason' => 'Inventat'],
            'tips' => [],
        ]);
        $before = count(MockAiClient::$requests);
        $this->get('/propostes/' . $p['id']);
        $this->drain();

        $this->assertSame(2, count(MockAiClient::$requests) - $before, 'sortida no vàlida: un sol reintent');
        $this->assertSame('failed', Db::first('SELECT compose_status FROM proposals WHERE id = ?', [$p['id']])['compose_status']);
        $this->assertSame(0, (int) Db::first("SELECT COUNT(*) n FROM proposal_items WHERE kind = 'day'")['n']);
        $this->assertStringContainsString('Torna-ho a provar', $this->get('/propostes/' . $p['id'])->body);

        // En tornar-ho a provar amb una sortida vàlida, es compon.
        MockAiClient::reset();
        $this->post('/propostes/' . $p['id'] . '/composa');
        $this->drain();
        $this->assertSame('done', Db::first('SELECT compose_status FROM proposals WHERE id = ?', [$p['id']])['compose_status']);
    }

    public function testCapDadaPersonalArribaAClaude(): void
    {
        $this->generate();
        $this->drain();
        $p = Db::first('SELECT id FROM proposals LIMIT 1');
        $this->get('/propostes/' . $p['id']);
        $this->drain();

        $tasks = array_map(static fn (AiRequest $r): string => $r->task, MockAiClient::$requests);
        $this->assertContains('discover_destinations', $tasks);
        $this->assertContains('compose_plan', $tasks);
        $payload = json_encode(array_map(static fn (AiRequest $r): array => ['system' => $r->system, 'input' => $r->input], MockAiClient::$requests),
            JSON_UNESCAPED_UNICODE);
        foreach (['Zebrina', 'Anna', 'Secretària', 'Quirze', 'Ulrica', 'Blauet', 'anna@example.com', 'Nota privada', 'Girona', '2019',
            'birth', 'display_name', 'email', 'origin_place', 'user_id', 'family_id'] as $secret) {
            $this->assertStringNotContainsString($secret, $payload, "«{$secret}» no pot arribar a Claude");
        }
        // Sí que hi arriben les edats a la data del viatge i el nombre de viatgers.
        $discover = MockAiClient::$requests[array_search('discover_destinations', $tasks, true)]->input;
        $expectedAge = \App\Services\Family\Age::at(4, 2019, new \DateTimeImmutable($this->start));
        $this->assertSame(['adults' => 1, 'children_ages' => [$expectedAge], 'total' => 2], $discover['travellers']);
        // L'origen, només aproximat (un decimal, ~10 km).
        $this->assertSame(42.0, $discover['origin']['approx_lat']);
        $this->assertSame(2.8, $discover['origin']['approx_lon']);
    }

    public function testLocalitzaLaPoblacioDeSortidaSiNoTeCoordenades(): void
    {
        // Com si s'hagués desat quan el geocodificador no estava configurat.
        Db::query('UPDATE preferences SET origin_lat = NULL, origin_lon = NULL');
        $this->assertStringContainsString('Encara no s', $this->get('/familia/preferencies')->body);

        $runId = $this->generate();
        $this->drain();

        $run = Db::first('SELECT * FROM proposal_runs WHERE id = ?', [$runId]);
        $this->assertSame('done', $run['status']);
        $this->assertStringNotContainsString('Barcelona', (string) $run['notice']);
        $prefs = Db::first('SELECT origin_lat, origin_lon, origin_label FROM preferences');
        $this->assertNotNull($prefs['origin_lat'], 'les coordenades es desen per a les properes execucions');
        $this->assertNotEmpty($prefs['origin_label']);
        $page = $this->get('/familia/preferencies')->body;
        $this->assertStringNotContainsString('Encara no s', $page);
        $this->assertStringContainsString('Els trajectes es calculen des de: ' . e((string) $prefs['origin_label']), $page);
        // La consulta al geocodificador porta el país (i, per tant, una clau de memòria cau pròpia).
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM cache_places WHERE JSON_UNQUOTE(JSON_EXTRACT(query, '$.country')) = 'ES'")['n']);
    }

    public function testPoblacioQueNoEsTrobaDonaUnAvisPropi(): void
    {
        Db::query("UPDATE preferences SET origin_place = 'Llocinexistent', origin_lat = NULL, origin_lon = NULL");
        $runId = $this->generate();
        $this->drain();

        $run = Db::first('SELECT * FROM proposal_runs WHERE id = ?', [$runId]);
        $this->assertStringContainsString('No s\'ha pogut localitzar la població de sortida', (string) $run['notice']);
        $this->assertStringNotContainsString('No teniu població de sortida', (string) $run['notice']);
        $this->assertSame(0, (int) Db::first("SELECT COUNT(*) n FROM cache_places WHERE source = 'mock_geocode' AND query LIKE '%llocinexistent%'")['n'],
            'una geocodificació sense resultats no es desa a la memòria cau');
    }

    public function testQuotaEsgotadaDonaPreusEstimats(): void
    {
        Db::query("UPDATE api_quotas SET monthly_limit = 0 WHERE provider = 'serpapi'");
        $runId = $this->generate();
        $this->drain();

        $run = Db::first('SELECT * FROM proposal_runs WHERE id = ?', [$runId]);
        $this->assertSame('done', $run['status'], 'sense quota el motor no falla');
        $this->assertStringContainsString('alguns preus són estimats', (string) $run['notice']);
        $this->assertSame(0, (int) Db::first("SELECT COUNT(*) n FROM proposal_items WHERE kind = 'lodging' AND price_kind = 'consulted'")['n']);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM proposals WHERE total_is_estimate = 0')['n']);
        $body = $this->get("/propostes/execucions/{$runId}")->body;
        $this->assertStringContainsString('Total estimat', $body);
        $this->assertStringNotContainsString('badge-estimate', $body, 'sense pastilla de preu estimat');
    }

    public function testSiClaudeFallaLExecucioAcabaAmbUnMissatge(): void
    {
        MockAiClient::handle('discover_destinations', static fn (): ?array => null);
        $runId = $this->generate();
        $this->drain();

        $run = Db::first('SELECT * FROM proposal_runs WHERE id = ?', [$runId]);
        $this->assertSame('failed', $run['status']);
        $this->assertStringContainsString('Torneu-ho a provar', (string) $run['error']);
        $body = $this->get("/propostes/execucions/{$runId}")->body;
        $this->assertStringContainsString('Torna-ho a provar', $body);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM proposals')['n']);
    }

    public function testLesDestinacionsDescartadesNoTornen(): void
    {
        $this->generate();
        $this->drain();
        $first = Db::first('SELECT * FROM proposals ORDER BY score DESC LIMIT 1');
        Db::query("UPDATE proposals SET status = 'discarded' WHERE id = ?", [$first['id']]);

        $runId = $this->generate();
        $this->drain();
        $keys = array_column(Db::all('SELECT destination_key FROM proposals WHERE proposal_run_id = ?', [$runId]), 'destination_key');
        $this->assertNotContains($first['destination_key'], $keys);
        $discover = array_values(array_filter(MockAiClient::$requests, static fn (AiRequest $r): bool => $r->task === 'discover_destinations'));
        $this->assertContains($first['destination_name'], end($discover)->input['history']['avoid']);
        // Les propostes noves de l'execució anterior se substitueixen; la descartada es conserva.
        $this->assertNotNull(Db::first('SELECT id FROM proposals WHERE id = ?', [$first['id']]));
        $this->assertSame(0, (int) Db::first("SELECT COUNT(*) n FROM proposals WHERE proposal_run_id <> ? AND status = 'new'", [$runId])['n']);
    }

    public function testUnaSolaExecucioAlhoraPerFinestra(): void
    {
        $a = $this->generate();
        $b = $this->generate();
        $this->assertSame($a, $b);
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM proposal_runs')['n']);
    }
}
