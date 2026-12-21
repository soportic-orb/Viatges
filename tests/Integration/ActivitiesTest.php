<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Providers\Ai\MockAiClient;
use App\Providers\Mock;
use App\Services\Ai\AiService;
use App\Services\Providers\Providers;
use App\Services\Queue\Queue;
use Tests\HttpTestCase;

/**
 * Activitats útils (0.11.0): població, descripció, fotos i text per a famílies (amb els mocks),
 * fitxa de detall, «Mostrar al mapa», filtre de població, «Mostra'n més» i agenda al calendari.
 */
final class ActivitiesTest extends HttpTestCase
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
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nena', 'birth_month' => '4', 'birth_year' => (string) ((int) date('Y') - 6)]);
        $this->post('/familia/preferencies', [
            'origin_place' => 'Girona', 'budget_per_night' => '150', 'getaway_max' => '400',
            'trip_max_travel_hours' => '8', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train'],
        ]);
    }

    protected function tearDown(): void
    {
        MockAiClient::reset();
        Providers::reset();
        parent::tearDown();
    }

    private function runJobs(): void
    {
        $handlers = Config::get('jobs', []);
        for ($i = 0; $i < 200 && ($job = Queue::reserve('test')) !== null; $i++) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
        // Els reintents de l'enriquiment queden diferits: s'avancen perquè el test no hagi d'esperar.
        Db::query("UPDATE jobs SET available_at = UTC_TIMESTAMP() WHERE status = 'pending'");
        for ($i = 0; $i < 200 && ($job = Queue::reserve('test')) !== null; $i++) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
    }

    public function testEnriquimentIFitxaDeDetall(): void
    {
        $this->assertSame(200, $this->get('/activitats', ['zona' => 'origen'])->status);
        $this->assertGreaterThan(0, (int) Db::first("SELECT COUNT(*) AS n FROM jobs WHERE type = 'activities.enrich'")['n'], 'la llista programa l\'enriquiment');
        $this->runJobs();

        $this->assertGreaterThan(0, (int) Db::first('SELECT COUNT(*) AS n FROM activity_details WHERE municipality IS NOT NULL')['n']);
        $rich = Db::first('SELECT a.* FROM activities a JOIN activity_details d ON d.activity_id = a.id
            WHERE d.summary_ca IS NOT NULL AND d.photo_url IS NOT NULL ORDER BY a.id LIMIT 1');
        $this->assertNotNull($rich, 'els mocks donen resum de la Viquipèdia i foto de Commons');
        $id = (int) $rich['id'];

        // La llista ja mostra la foto amb l'atribució, la població i l'enllaç a la fitxa.
        $list = $this->get('/activitats', ['zona' => 'origen', 'totes' => '1'])->body;
        $this->assertStringContainsString("href=\"/activitats/{$id}\"", $list);
        $this->assertStringContainsString('Wikimedia Commons', $list);
        $this->assertStringContainsString("/mapa?activitat={$id}", $list);

        // Primera visita a la fitxa: el text per a famílies es prepara a la cua.
        $first = $this->get("/activitats/{$id}");
        $this->assertSame(200, $first->status);
        $this->assertStringContainsString(e((string) $rich['name']), $first->body);
        $this->assertStringContainsString('Dades pràctiques', $first->body);
        $this->assertStringContainsString('Viquipèdia', $first->body);
        $this->assertStringContainsString('Estem preparant la fitxa', $first->body);
        $this->runJobs();

        $details = Db::first('SELECT guide, guide_model FROM activity_details WHERE activity_id = ?', [$id]);
        $this->assertNotNull($details['guide']);
        $guide = json_decode((string) $details['guide'], true, 16, JSON_THROW_ON_ERROR);
        $this->assertNotSame('', $guide['ca']['what'] ?? '');
        $this->assertNotSame('', $guide['es']['what'] ?? '');
        $usage = Db::first("SELECT family_id FROM api_usage WHERE model IS NOT NULL ORDER BY id DESC LIMIT 1");
        $this->assertSame($this->family, (int) ($usage['family_id'] ?? 0), 'el cost de l\'IA s\'imputa a la família');

        $second = $this->get("/activitats/{$id}")->body;
        $this->assertStringContainsString('Per què val la pena amb nens', $second);
        $this->assertStringNotContainsString('Estem preparant la fitxa', $second);

        $this->assertSame(404, $this->get('/activitats/999999')->status);
    }

    public function testMostrarAlMapaObreLActivitat(): void
    {
        $this->get('/activitats', ['zona' => 'origen']);
        $activity = Db::first('SELECT * FROM activities ORDER BY id DESC LIMIT 1');
        $body = html_entity_decode($this->get('/mapa', ['tipus' => 'activitats', 'activitat' => (string) $activity['id']])->body, ENT_QUOTES);
        $this->assertMatchesRegularExpression('/"focus":true/', $body);
        $this->assertStringContainsString('"href":"\/activitats\/' . (int) $activity['id'] . '"', $body);
    }

    public function testFiltreDePoblacioIMostraNMes(): void
    {
        $this->get('/activitats', ['zona' => 'origen']);
        $this->runJobs();
        $place = Db::first('SELECT COALESCE(a.locality, d.municipality) AS place FROM activities a
            JOIN activity_details d ON d.activity_id = a.id WHERE COALESCE(a.locality, d.municipality) IS NOT NULL LIMIT 1')['place'] ?? null;
        $this->assertNotNull($place);

        $all = $this->get('/activitats', ['zona' => 'origen'])->body;
        $this->assertStringContainsString('<option value="' . e((string) $place) . '"', $all, 'el selector de població');
        $filtered = $this->get('/activitats', ['zona' => 'origen', 'poblacio' => (string) $place, 'totes' => '1'])->body;
        foreach (Db::all('SELECT a.id, COALESCE(a.locality, d.municipality) AS place FROM activities a
            LEFT JOIN activity_details d ON d.activity_id = a.id') as $row) {
            if ($row['place'] !== $place) {
                $this->assertStringNotContainsString("href=\"/activitats/{$row['id']}\"", $filtered);
            }
        }

        // Els llocs d'interès genèrics sense descripció surten al final, darrere de «Mostra'n més».
        $bare = Db::first("SELECT a.id FROM activities a LEFT JOIN activity_details d ON d.activity_id = a.id
            WHERE a.subtype = 'attraction' AND a.osm_description IS NULL AND d.photo_url IS NULL
              AND d.summary_ca IS NULL AND d.summary_es IS NULL AND d.description_ca IS NULL AND d.description_es IS NULL
              AND (a.wikidata IS NULL OR d.wiki_checked_at IS NOT NULL) LIMIT 1");
        if ($bare !== null) {
            $this->assertStringNotContainsString("href=\"/activitats/{$bare['id']}\"", $all);
            $this->assertStringContainsString('totes=1', $all);
            $this->assertStringContainsString("href=\"/activitats/{$bare['id']}\"", $this->get('/activitats', ['zona' => 'origen', 'totes' => '1'])->body);
        }
    }

    public function testAgendarIMostrarAlCalendari(): void
    {
        $this->get('/activitats', ['zona' => 'origen']);
        $activity = Db::first('SELECT * FROM activities ORDER BY id LIMIT 1');
        $id = (int) $activity['id'];
        $day = (new \DateTimeImmutable('+10 days'))->format('Y-m-d');

        // Validació: dia passat, hora mal escrita.
        $this->post("/activitats/{$id}/agenda", ['planned_on' => (new \DateTimeImmutable('-1 day'))->format('Y-m-d')]);
        $this->post("/activitats/{$id}/agenda", ['planned_on' => $day, 'starts_at' => '25:00']);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM activity_plans')['n']);

        $res = $this->post("/activitats/{$id}/agenda", ['planned_on' => $day, 'starts_at' => '10:30', 'note' => 'Amb els cosins', 'back' => "/activitats/{$id}"]);
        $this->assertRedirect($res, "/activitats/{$id}");
        $plan = Db::first('SELECT * FROM activity_plans');
        $this->assertSame($this->family, (int) $plan['family_id']);
        $this->assertSame('10:30:00', $plan['starts_at']);

        $this->assertStringContainsString('Amb els cosins', $this->get("/activitats/{$id}")->body);
        foreach (['/', '/calendari'] as $page) {
            $body = $this->get($page)->body;
            $this->assertStringContainsString('Activitats agendades', $body, $page);
            $this->assertStringContainsString(e((string) $activity['name']), $body, $page);
            $this->assertStringContainsString('cal-activity-dot', $body, $page);
        }
        $this->assertStringContainsString('Agendada:', $this->get('/activitats', ['zona' => 'origen', 'totes' => '1'])->body);

        // Activitat pròpia.
        $this->post('/activitats', ['zone' => 'origen', 'name' => 'Berenar al parc', 'kind' => 'sport']);
        $own = (int) Db::first('SELECT id FROM activities_custom WHERE activity_id IS NULL')['id'];
        $this->post("/activitats/propies/{$own}/agenda", ['planned_on' => $day]);
        $this->assertStringContainsString('Berenar al parc', $this->get('/calendari')->body);

        $this->assertRedirect($this->post("/activitats/agenda/{$plan['id']}/esborra", ['back' => '/calendari']), '/calendari');
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) AS n FROM activity_plans')['n']);
        $this->assertSame(404, $this->post('/activitats/agenda/999999/esborra')->status);
    }
}
