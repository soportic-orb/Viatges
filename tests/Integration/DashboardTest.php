<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Providers\Ai\MockAiClient;
use App\Providers\Mock;
use App\Providers\Places\MockPlacesProvider;
use App\Repositories\Family\ActivityCustomRepository;
use App\Services\Ai\AiService;
use App\Services\Engine\ActivityCatalog;
use App\Services\Providers\CallContext;
use App\Services\Providers\Providers;
use App\Services\Queue\Queue;
use Tests\HttpTestCase;

/**
 * Interfície principal (F5): tauler, escapades amb filtre de preu, guardar/descartar/recuperar
 * propostes i activitats (preferides, amagades i pròpies).
 */
final class DashboardTest extends HttpTestCase
{
    private int $family;

    protected function setUp(): void
    {
        parent::setUp();
        MockAiClient::reset();
        AiService::fake(null);
        Providers::reset();
        Mock::resetCounters();

        $this->family = $this->createFamily('Família Zebrina');
        $this->addMember($this->family, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Pare']);
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nena', 'birth_month' => '4', 'birth_year' => (string) ((int) date('Y') - 6)]);
        $this->post('/familia/preferencies', [
            'origin_place' => 'Girona', 'budget_per_night' => '150', 'getaway_max' => '400',
            'trip_max_travel_hours' => '8', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train'],
            'trip_types' => ['beach'], 'child_effort_level' => 'medium', 'child_effort_max_minutes' => '90',
        ]);
    }

    protected function tearDown(): void
    {
        MockAiClient::reset();
        Providers::reset();
        parent::tearDown();
    }

    /** Crea una finestra d'escapada, genera propostes i processa la cua. @return list<array<string, mixed>> */
    private function proposals(): array
    {
        $start = (new \DateTimeImmutable('+30 days'))->format('Y-m-d');
        $this->post('/calendari', ['starts_on' => $start, 'ends_on' => (new \DateTimeImmutable('+32 days'))->format('Y-m-d'), 'kind' => 'getaway']);
        $window = (int) Db::first('SELECT id FROM availability_windows')['id'];
        $this->post("/calendari/{$window}/propostes");
        $handlers = Config::get('jobs', []);
        while (($job = Queue::reserve('test')) !== null) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
        $rows = Db::all('SELECT * FROM proposals ORDER BY total_cents');
        self::assertNotEmpty($rows);
        return $rows;
    }

    public function testTaulerSenseDatesConvidaAAfegirNe(): void
    {
        $body = $this->get('/')->body;
        $this->assertStringContainsString('Hola, <em>Anna</em>', $body);
        $this->assertStringContainsString('/calendari', $body);
        $this->assertSame(200, $this->get('/escapades')->status);
    }

    public function testTaulerIEscapadesAmbFiltreDePreu(): void
    {
        $rows = $this->proposals();
        $home = $this->get('/')->body;
        // L'inici mostra les dues primeres propostes del període per puntuació (no per preu: els preus
        // simulats canvien amb la data i el test fallava segons el dia).
        $top = Db::first("SELECT id FROM proposals ORDER BY status = 'saved' DESC, score DESC, id");
        $this->assertStringContainsString('/propostes/' . $top['id'], $home);

        // El filtre de preu només deixa les propostes per sota del límit.
        $cheap = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['total_cents'] <= 50000));
        $dear = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['total_cents'] > 15000));
        $body = $this->get('/escapades', ['preu' => '15000'])->body;
        $this->assertStringContainsString('aria-current="page"', $body);
        foreach ($dear as $r) {
            $this->assertStringNotContainsString('/propostes/' . $r['id'] . '"', $body);
        }
        if ($cheap !== []) {
            $this->assertStringContainsString('/propostes/' . $cheap[0]['id'], $this->get('/escapades', ['preu' => '50000'])->body);
        }
        // Un valor de filtre fora de la llista s'ignora.
        $this->assertStringContainsString('/propostes/' . $rows[0]['id'], $this->get('/escapades', ['preu' => '7'])->body);
    }

    public function testCalendariDeTresMesosMostraLesPropostesDelPeriode(): void
    {
        $this->proposals();
        $window = Db::first('SELECT * FROM availability_windows');
        $id = (int) $window['id'];
        $count = (int) Db::first('SELECT COUNT(*) n FROM proposals')['n'];

        $body = $this->get('/')->body;
        $this->assertStringContainsString('id="calendari-propostes"', $body);
        $this->assertMatchesRegularExpression('#href="/\?mes=\d{4}-\d{2}&amp;finestra=' . $id . '\#periode"[^>]*class="[^"]*cal-getaway#', $body);
        $this->assertStringContainsString(tn(':n proposta', ':n propostes', $count), $body);
        $this->assertStringNotContainsString('id="periode-finestra-', $body, 'sense triar cap període no es mostra el bloc');

        $month = substr((string) $window['starts_on'], 0, 7);
        $body = $this->get('/', ['finestra' => (string) $id])->body;
        $this->assertStringContainsString('id="periode-finestra-' . $id . '"', $body);
        $this->assertStringContainsString('aria-current="true"', $body);
        $this->assertStringContainsString('href="/?mes=' . $month . '&amp;finestra=' . $id . '#periode"', $body, 'la graella comença al mes del període triat');

        // Un mes fora de rang o una finestra que no és de la família no trenquen la pàgina.
        $this->assertSame(200, $this->get('/', ['mes' => '1999-01', 'finestra' => '999999'])->status);
        $this->assertStringNotContainsString('id="periode-finestra-', $this->get('/', ['finestra' => '999999'])->body);
    }

    public function testGuardaDescartaIRecupera(): void
    {
        $id = (int) $this->proposals()[0]['id'];

        $this->assertRedirect($this->post("/propostes/{$id}/guarda", ['back' => '/escapades?preu=50000']), '/escapades?preu=50000');
        $this->assertSame('saved', Db::first('SELECT status FROM proposals WHERE id = ?', [$id])['status']);
        $home = $this->get('/')->body;
        $this->assertStringContainsString('id="guardades"', $home);
        $this->assertStringContainsString('aria-pressed="true"', $home);

        // Guardar és un commutador.
        $this->post("/propostes/{$id}/guarda", ['back' => '/']);
        $this->assertSame('new', Db::first('SELECT status FROM proposals WHERE id = ?', [$id])['status']);

        $this->assertRedirect($this->post("/propostes/{$id}/descarta", ['back' => '/', 'reason' => 'dislike']), '/');
        $this->assertSame('discarded', Db::first('SELECT status FROM proposals WHERE id = ?', [$id])['status']);
        $this->assertStringNotContainsString('/propostes/' . $id . '"', $this->get('/')->body);
        $this->assertStringContainsString("/propostes/{$id}/restaura", $this->get('/escapades', ['descartades' => '1'])->body);
        $this->assertStringContainsString('Heu descartat aquesta proposta', $this->get("/propostes/{$id}")->body);

        $this->post("/propostes/{$id}/restaura", ['back' => '/escapades']);
        $this->assertSame('new', Db::first('SELECT status FROM proposals WHERE id = ?', [$id])['status']);
    }

    public function testMotiuDeDescartar(): void
    {
        $rows = $this->proposals();
        [$been, $dislike, $later] = [(int) $rows[0]['id'], (int) $rows[1]['id'], (int) $rows[2]['id']];
        $key = static fn (int $id): string => (string) Db::first('SELECT destination_key FROM proposals WHERE id = ?', [$id])['destination_key'];

        // El modal amb els tres motius surt a les targetes.
        $home = $this->get('/')->body;
        $this->assertStringContainsString('name="reason" value="been"', $home);
        $this->assertStringContainsString('name="reason" value="later"', $home);

        // Sense motiu (o amb un de desconegut) no es descarta res.
        $this->post("/propostes/{$been}/descarta", ['back' => '/']);
        $this->post("/propostes/{$been}/descarta", ['back' => '/', 'reason' => 'fart']);
        $this->assertSame('new', Db::first('SELECT status FROM proposals WHERE id = ?', [$been])['status']);

        $this->post("/propostes/{$been}/descarta", ['back' => '/', 'reason' => 'been']);
        $this->post("/propostes/{$dislike}/descarta", ['back' => '/', 'reason' => 'dislike']);
        $this->post("/propostes/{$later}/descarta", ['back' => '/', 'reason' => 'later']);
        foreach ([$been => 'been', $dislike => 'dislike', $later => 'later'] as $id => $reason) {
            $row = Db::first('SELECT status, discard_reason FROM proposals WHERE id = ?', [$id]);
            $this->assertSame(['discarded', $reason], [$row['status'], $row['discard_reason']]);
        }

        [$history, $committed, $laterHere] = FamilyContext::runAs($this->family, static function () use ($rows): array {
            $repo = new \App\Repositories\Family\ProposalRepository();
            $windowId = (int) Db::first('SELECT r.availability_window_id AS w FROM proposals p JOIN proposal_runs r ON r.id = p.proposal_run_id WHERE p.id = ?', [(int) $rows[2]['id']])['w'];
            return [$repo->history(), $repo->committedKeys(), $repo->laterKeysForWindow($windowId)];
        });
        $avoid = array_column($history['discarded'], 'key');
        // Ja hi hem estat i no ens agrada: no es tornen a proposar. Ja hi hem estat, en cap altre període.
        $this->assertContains($key($been), $avoid);
        $this->assertContains($key($dislike), $avoid);
        $this->assertContains($key($been), $committed);
        $this->assertNotContains($key($dislike), $committed);
        // Per més endavant: fora de l'historial (es pot tornar a proposar), però no en aquestes mateixes dates.
        $this->assertNotContains($key($later), $avoid);
        $this->assertNotContains($key($later), $committed);
        $this->assertSame([$key($later)], $laterHere);

        // En recuperar-la, el motiu s'esborra.
        $this->post("/propostes/{$later}/restaura", ['back' => '/']);
        $this->assertNull(Db::first('SELECT discard_reason FROM proposals WHERE id = ?', [$later])['discard_reason']);
    }

    public function testLaTornadaNomesAcceptaCaminsLocals(): void
    {
        $id = (int) $this->proposals()[0]['id'];
        foreach (['//evil.example', '/\\evil.example', 'https://evil.example/', 'javascript:alert(1)'] as $back) {
            $res = $this->post("/propostes/{$id}/guarda", ['back' => $back]);
            $this->assertRedirect($res, "/propostes/{$id}");
        }
        $res = $this->post('/activitats', ['back' => '//evil.example', 'zone' => 'origen', 'name' => 'Lloc', 'kind' => 'sport']);
        $this->assertRedirect($res, '/activitats');
    }

    public function testDetallAmbAllotjamentRecomanatIAccions(): void
    {
        $id = (int) $this->proposals()[0]['id'];
        $body = $this->get("/propostes/{$id}")->body;
        $this->assertStringContainsString('On dormir', $body);
        $this->assertStringContainsString("/propostes/{$id}/guarda", $body);
        $this->assertStringContainsString('Desglossament del preu', $body);
        // Amb el pla compost, l'allotjament triat queda marcat com a recomanat.
        $handlers = Config::get('jobs', []);
        while (($job = Queue::reserve('test')) !== null) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
        $this->assertStringContainsString('Recomanat', $this->get("/propostes/{$id}")->body);
    }

    public function testActivitatsPreferidesIAmagades(): void
    {
        $page = $this->get('/activitats', ['zona' => 'origen']);
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('Prop de casa (Girona)', $page->body);
        $this->assertStringContainsString('OpenStreetMap', $page->body);
        $activity = Db::first('SELECT * FROM activities ORDER BY id LIMIT 1');
        $this->assertNotNull($activity, 'la primera visita alimenta el catàleg global');
        $id = (int) $activity['id'];

        $this->assertRedirect($this->post("/activitats/{$id}/preferida", ['back' => '/activitats?zona=origen']), '/activitats?zona=origen');
        $this->assertStringContainsString(e($activity['name']), $this->get('/activitats', ['zona' => 'origen', 'preferides' => '1'])->body);

        $this->post("/activitats/{$id}/amaga");
        $this->assertStringNotContainsString("/activitats/{$id}/", $this->get('/activitats', ['zona' => 'origen'])->body);
        $this->assertStringContainsString("/activitats/{$id}/mostra", $this->get('/activitats', ['zona' => 'origen', 'amagades' => '1'])->body);

        // El motor no fa servir les activitats amagades.
        $around = FamilyContext::runAs($this->family, static fn (): array => (new ActivityCatalog())->around(
            (float) $activity['lat'], (float) $activity['lon'], [6], 'high', [], new CallContext(null),
            (new ActivityCustomRepository())->flags()
        ));
        $this->assertNotContains($id, array_map('intval', array_column($around['items'], 'id')));

        $this->post("/activitats/{$id}/mostra");
        $this->assertStringContainsString("/activitats/{$id}/amaga", $this->get('/activitats', ['zona' => 'origen'])->body);
        $this->assertSame(404, $this->post('/activitats/999999/amaga')->status);
    }

    public function testFiltresDEdatITipus(): void
    {
        $this->get('/activitats', ['zona' => 'origen']);
        $museum = Db::first("SELECT * FROM activities WHERE min_age >= 4 ORDER BY id LIMIT 1");
        $this->assertNotNull($museum);
        $this->assertStringNotContainsString("/activitats/{$museum['id']}/amaga", $this->get('/activitats', ['zona' => 'origen', 'edat' => '1'])->body);
        $other = $museum['kind'] === 'cultural' ? 'sport' : 'cultural';
        $this->assertStringNotContainsString("/activitats/{$museum['id']}/amaga", $this->get('/activitats', ['zona' => 'origen', 'tipus' => $other])->body);
        $this->assertStringContainsString("/activitats/{$museum['id']}/amaga", $this->get('/activitats', ['zona' => 'origen', 'tipus' => $museum['kind'], 'edat' => '6'])->body);
    }

    public function testActivitatsPropies(): void
    {
        $res = $this->post('/activitats', ['zone' => 'origen', 'name' => 'Granja dels avis', 'kind' => 'sport', 'min_age' => '2',
            'max_age' => '10', 'url' => 'https://granja.example/', 'note' => 'Millor al matí']);
        $this->assertRedirect($res, '/activitats');
        $own = Db::first('SELECT * FROM activities_custom WHERE activity_id IS NULL');
        $this->assertSame($this->family, (int) $own['family_id']);
        $this->assertSame('Prop de casa (Girona)', $own['zone_label']);
        $body = $this->get('/activitats', ['zona' => 'origen'])->body;
        $this->assertStringContainsString('Granja dels avis', $body);
        $this->assertStringContainsString('Millor al matí', $body);

        // Validació: enllaç no web i edats al revés.
        $this->post('/activitats', ['zone' => 'origen', 'name' => 'X', 'kind' => 'sport', 'url' => 'javascript:alert(1)', 'min_age' => '9', 'max_age' => '3']);
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM activities_custom')['n']);
        $this->post('/activitats', ['zone' => 'zona-inventada', 'name' => 'X', 'kind' => 'sport']);
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM activities_custom')['n']);

        $this->assertRedirect($this->post("/activitats/propies/{$own['id']}/esborra"), '/activitats');
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM activities_custom')['n']);
        $this->assertSame(404, $this->post("/activitats/propies/{$own['id']}/esborra")->status);
    }

    public function testActivitatsDeTotCatalunyaEsCarreguenEnSegonPla(): void
    {
        $first = $this->get('/activitats');
        $this->assertSame(200, $first->status);
        $this->assertStringContainsString('Tot Catalunya', $first->body);
        $this->assertStringContainsString('carregant les activitats', $first->body);
        $regions = (array) Config::get('regions.communities.CT.zones');
        $count = static fn (): int => (int) Db::first("SELECT COUNT(*) n FROM jobs WHERE type = 'activities.region'")['n'];
        $this->assertSame(count($regions), $count(), 'una feina per zona');
        $this->get('/activitats', ['zona' => 'girona']);
        $this->assertSame(count($regions), $count(), 'no es repeteixen feines pendents');

        $handlers = Config::get('jobs', []);
        while (($job = Queue::reserve('test')) !== null) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
        $this->assertSame(count($regions), MockPlacesProvider::$calls, 'una consulta d\'àrea per zona');
        $state = json_decode((string) Db::first("SELECT value FROM settings WHERE `key` = 'activities.regions'")['value'], true);
        $this->assertEqualsCanonicalizing($regions, array_keys($state));

        $body = $this->get('/activitats')->body;
        $this->assertStringNotContainsString('carregant les activitats', $body);
        $this->assertStringContainsString('km de casa', $body);
        $this->assertStringContainsString('Primer les que tenen descripció o foto; dins de cada grup, per distància des de casa.', $body);

        // Una zona concreta només mostra el que hi ha dins la seva caixa.
        $box = Config::get('regions.zones.lleida');
        $inside = (int) Db::first('SELECT COUNT(*) n FROM activities WHERE lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?',
            [$box[0], $box[2], $box[1], $box[3]])['n'];
        $this->assertGreaterThan(0, $inside);
        $outside = Db::first('SELECT id FROM activities WHERE NOT (lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?) LIMIT 1',
            [$box[0], $box[2], $box[1], $box[3]]);
        $lleida = $this->get('/activitats', ['zona' => 'lleida', 'totes' => '1'])->body;
        $this->assertStringContainsString(tn(':n activitat', ':n activitats', $inside), $lleida);
        $this->assertStringNotContainsString("/activitats/{$outside['id']}/amaga", $lleida);

        // Ja carregades: cap feina nova fins que caduquin.
        $this->get('/activitats');
        $this->assertSame(0, (int) Db::first("SELECT COUNT(*) n FROM jobs WHERE type = 'activities.region' AND status = 'pending'")['n']);
    }

    public function testFamiliaDeMadridVeuActivitatsIFestiusDeLaSevaComunitat(): void
    {
        $form = [
            'origin_place' => 'Madrid', 'budget_per_night' => '150', 'getaway_max' => '400',
            'trip_max_travel_hours' => '8', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train'],
            'child_effort_level' => 'medium', 'child_effort_max_minutes' => '90',
        ];
        $this->post('/familia/preferencies', $form);
        $this->assertSame('MD', Db::first('SELECT origin_region FROM preferences WHERE family_id = ?', [$this->family])['origin_region']);
        $this->assertStringContainsString('<option value="MD" selected>', $this->get('/familia/preferencies')->body);

        // Activitats: la comunitat sencera per defecte, sense cap zona de Catalunya, i només es carrega Madrid.
        $page = $this->get('/activitats')->body;
        $this->assertStringContainsString('Tota la comunitat (Comunitat de Madrid)', $page);
        $this->assertStringNotContainsString('Tot Catalunya', $page);
        $this->assertStringNotContainsString('Zona de Girona', $page);
        $regions = array_column(Db::all("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload, '$.region')) AS r FROM jobs WHERE type = 'activities.region'"), 'r');
        $this->assertSame(['madrid'], $regions);
        $handlers = Config::get('jobs', []);
        while (($job = Queue::reserve('test')) !== null) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
        $box = Config::get('regions.zones.madrid');
        $inside = (int) Db::first('SELECT COUNT(*) n FROM activities WHERE lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?',
            [$box[0], $box[2], $box[1], $box[3]])['n'];
        $this->assertGreaterThan(0, $inside);
        $this->assertStringContainsString(tn(':n activitat', ':n activitats', $inside), $this->get('/activitats', ['totes' => '1'])->body);
        // Una zona d'una altra comunitat no s'accepta: torna a la de la família.
        $this->assertStringContainsString('Tota la comunitat (Comunitat de Madrid)', $this->get('/activitats', ['zona' => 'girona'])->body);

        // Mapa: activitats de Madrid i enllaç a la comunitat.
        preg_match('#<script type="application/json" id="mapa-general-dades">(.*?)</script>#s', $this->get('/mapa', ['tipus' => 'activitats'])->body, $m);
        $data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        foreach (array_filter($data['points'], static fn (array $p): bool => $p['type'] === 'activity') as $p) {
            $this->assertTrue($p['lat'] >= $box[0] && $p['lat'] <= $box[2] && $p['lon'] >= $box[1] && $p['lon'] <= $box[3]);
        }

        // Festius: els de la comunitat de Madrid, no els de Catalunya.
        $soon = (new \DateTimeImmutable('today'))->modify('+20 days');
        Db::query('INSERT INTO holidays (region, date, name) VALUES (?, ?, ?), (?, ?, ?)', [
            'MD', $soon->format('Y-m-d'), 'Festa de prova de Madrid', 'CT', $soon->modify('+1 day')->format('Y-m-d'), 'Festa de prova de Catalunya',
        ]);
        $calendar = $this->get('/calendari')->body;
        $this->assertStringContainsString('Festa de prova de Madrid', $calendar);
        $this->assertStringNotContainsString('Festa de prova de Catalunya', $calendar);
        $this->assertStringContainsString('Nacionals i de Comunitat de Madrid', $calendar);

        // La família pot corregir la comunitat a mà; es manté mentre no canviï la població.
        $this->post('/familia/preferencies', ['origin_region' => 'CM'] + $form);
        $this->assertSame('CM', Db::first('SELECT origin_region FROM preferences WHERE family_id = ?', [$this->family])['origin_region']);
        $this->post('/familia/preferencies', ['origin_region' => 'CM'] + $form);
        $this->assertSame('CM', Db::first('SELECT origin_region FROM preferences WHERE family_id = ?', [$this->family])['origin_region']);
        $this->assertStringContainsString('Tota la comunitat (Castella-la Manxa)', $this->get('/activitats')->body);
        // En canviar de població, es torna a deduir.
        $this->post('/familia/preferencies', ['origin_place' => 'Girona', 'origin_region' => 'CM'] + $form);
        $this->assertSame('CT', Db::first('SELECT origin_region FROM preferences WHERE family_id = ?', [$this->family])['origin_region']);
    }

    public function testMapaAmbEscapadesActivitatsIFiltres(): void
    {
        $proposals = $this->proposals();
        $this->get('/activitats', ['zona' => 'origen']);
        $hidden = Db::first('SELECT * FROM activities ORDER BY id LIMIT 1');
        $this->post("/activitats/{$hidden['id']}/amaga");

        $page = $this->get('/mapa');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('vendor/leaflet/leaflet.js', $page->body);
        $this->assertStringContainsString('data-map-filter="getaway" checked', $page->body);
        $this->assertStringContainsString('data-map-filter="activity" checked', $page->body);
        preg_match('#<script type="application/json" id="mapa-general-dades">(.*?)</script>#s', $page->body, $m);
        $data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $types = array_count_values(array_column($data['points'], 'type'));
        $this->assertSame(1, $types['home']);
        $this->assertGreaterThan(0, $types['getaway']);
        $this->assertGreaterThan(0, $types['activity']);
        $links = array_merge(...array_column($data['points'], 'links'));
        $this->assertContains('/propostes/' . $proposals[0]['id'], array_column($links, 'href'));
        $this->assertNotContains((string) $hidden['name'] . '|' . $hidden['lat'], array_map(
            static fn (array $p): string => $p['title'] . '|' . number_format($p['lat'], 6, '.', ''),
            array_filter($data['points'], static fn (array $p): bool => $p['type'] === 'activity')
        ), 'les activitats amagades no surten al mapa');

        // Des d'Escapades i d'Activitats el mapa s'obre filtrat.
        $this->assertStringContainsString('/mapa?tipus=escapades', $this->get('/escapades')->body);
        $this->assertStringContainsString('/mapa?tipus=activitats', $this->get('/activitats', ['zona' => 'origen'])->body);
        $this->assertStringContainsString('href="/mapa"', $this->get('/')->body);
        $filtered = $this->get('/mapa', ['tipus' => 'escapades'])->body;
        $this->assertStringContainsString('data-map-filter="getaway" checked', $filtered);
        $this->assertStringNotContainsString('data-map-filter="activity" checked', $filtered);

        // Les teseles passen pel servidor (MapTileTest); sense intermediari, la CSP permet el servidor de mapes.
        Config::set('providers.map.proxy', false);
        $direct = $this->get('/mapa');
        $this->assertStringContainsString('https://tile.openstreetmap.org', $direct->headers['Content-Security-Policy'] ?? '');
        $this->assertStringContainsString('data-tiles="https://tile.openstreetmap.org/{z}/{x}/{y}.png"', $direct->body);
        Config::set('providers.map.proxy', true);
    }
}
