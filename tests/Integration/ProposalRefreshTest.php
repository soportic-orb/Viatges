<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Providers\Ai\MockAiClient;
use App\Providers\Mock;
use App\Services\Ai\AiService;
use App\Services\Engine\ProposalRefresh;
use App\Services\Providers\Providers;
use App\Services\Queue\Queue;
use Tests\HttpTestCase;

/**
 * Refer les propostes des del panell (0.12.0): el botó ho programa, la feina nocturna torna a executar el
 * motor als períodes futurs i recalcula les guardades al seu lloc (mateix id, vots i estat), dins la franja
 * de nit, amb límit per nit i aturada si s'esgota el pressupost de Claude.
 */
final class ProposalRefreshTest extends HttpTestCase
{
    private const NIGHT = '2026-12-22 02:00:00';

    private mixed $perNight = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->perNight = Config::get('engine.refresh.per_night');
        MockAiClient::reset();
        AiService::fake(null);
        Providers::reset();
        Mock::resetCounters();

        $family = $this->createFamily('Família Zebrina');
        $this->addMember($family, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Pare']);
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nena', 'birth_month' => '4', 'birth_year' => (string) ((int) date('Y') - 6)]);
        $this->post('/familia/preferencies', [
            'origin_place' => 'Girona', 'budget_per_night' => '150', 'getaway_max' => '400',
            'trip_max_travel_hours' => '8', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train'],
            'trip_types' => ['beach'], 'child_effort_level' => 'medium', 'child_effort_max_minutes' => '90',
        ]);
        $this->post('/calendari', ['starts_on' => (new \DateTimeImmutable('+30 days'))->format('Y-m-d'),
            'ends_on' => (new \DateTimeImmutable('+32 days'))->format('Y-m-d'), 'kind' => 'getaway']);
        $window = (int) Db::first('SELECT id FROM availability_windows')['id'];
        $this->post("/calendari/{$window}/propostes");
        $this->runJobs();
        // Les propostes «d'abans de les millores»: calculades ahir.
        Db::query('UPDATE proposal_runs SET created_at = created_at - INTERVAL 1 DAY');
        $this->logout();
    }

    protected function tearDown(): void
    {
        Config::set('engine.refresh.per_night', $this->perNight);
        MockAiClient::reset();
        Providers::reset();
        parent::tearDown();
    }

    private function runJobs(): void
    {
        $handlers = Config::get('jobs', []);
        for ($i = 0; $i < 300 && ($job = Queue::reserve('test')) !== null; $i++) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
    }

    /** Executa la feina de nit fins que acaba (com faria el worker, pas a pas). */
    private function runNight(): array
    {
        $refresh = new ProposalRefresh();
        $result = ['continue' => true];
        for ($i = 0; $i < 30 && $result['continue']; $i++) {
            $result = $refresh->tick(new \DateTimeImmutable(self::NIGHT, new \DateTimeZone('Europe/Madrid')));
            $this->runJobs();
        }
        return $result;
    }

    public function testNomesElSuperadminElPotDemanar(): void
    {
        $this->loginAs('anna@example.com');
        $this->assertSame(403, $this->post('/admin/propostes/refer')->status);
        $this->assertNull((new ProposalRefresh())->state());
    }

    public function testRefaLesPropostesIRecalculaLesGuardades(): void
    {
        $proposals = Db::all('SELECT * FROM proposals ORDER BY total_cents');
        $this->assertGreaterThan(1, count($proposals));
        $saved = $proposals[0];
        $unsaved = array_map('intval', array_column(array_slice($proposals, 1), 'id'));
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$saved['id']}/guarda");
        $this->post("/propostes/{$saved['id']}/ho-farem");
        $this->post("/propostes/{$saved['id']}/vota", ['value' => '1']);
        $votes = Db::all('SELECT * FROM votes');
        $this->logout();

        $this->loginAs('root@example.com');
        $this->assertStringContainsString('Refés totes les propostes aquesta nit', $this->get('/admin')->body);
        $this->assertRedirect($this->post('/admin/propostes/refer'), '/admin');
        $this->assertNotNull(Db::first("SELECT 1 FROM audit_log WHERE action = 'proposals.refresh_requested'"));
        $this->assertRedirect($this->post('/admin/propostes/refer'), '/admin');
        $page = $this->get('/admin')->body;
        $this->assertStringContainsString('Atura el refet', $page);
        $this->assertStringContainsString('0 fets · 1 pendents', $page, 'un període pendent');
        $this->assertStringContainsString('0 fetes · 1 pendents', $page, 'una guardada pendent');

        // De dia no fa res.
        $day = (new ProposalRefresh())->tick(new \DateTimeImmutable('2026-12-22 14:00:00', new \DateTimeZone('Europe/Madrid')));
        $this->assertSame(['continue' => false, 'started' => 0, 'reason' => 'day'], $day);

        $result = $this->runNight();
        $this->assertSame('finished', $result['reason']);

        $after = Db::first('SELECT * FROM proposals WHERE id = ?', [$saved['id']]);
        $this->assertNotNull($after, 'la guardada conserva l\'id');
        $this->assertSame('saved', $after['status']);
        $this->assertNotNull($after['planned_at'], 'conserva «Genial, ho farem!»');
        $this->assertNotSame((int) $saved['proposal_run_id'], (int) $after['proposal_run_id'], 's\'ha recalculat');
        $this->assertSame($votes, Db::all('SELECT * FROM votes'));
        foreach ($unsaved as $id) {
            $this->assertNull(Db::first('SELECT id FROM proposals WHERE id = ?', [$id]), 'les noves se substitueixen');
        }
        $this->assertGreaterThan(1, (int) Db::first("SELECT COUNT(*) AS n FROM proposals WHERE status = 'new'")['n'], 'hi ha propostes noves');
        $this->assertSame(0, (int) Db::first("SELECT COUNT(*) AS n FROM proposal_runs WHERE status IN ('pending', 'running')")['n']);

        $progress = (new ProposalRefresh())->progress();
        $this->assertFalse($progress['active']);
        $this->assertSame(1, $progress['windows_done']);
        $this->assertSame(1, $progress['proposals_done']);
        $this->assertStringContainsString('Últim refet acabat', $this->get('/admin')->body);

        // Una nit més no torna a refer res.
        $runs = (int) Db::first('SELECT COUNT(*) AS n FROM proposal_runs')['n'];
        $this->assertFalse((new ProposalRefresh())->tick(new \DateTimeImmutable(self::NIGHT, new \DateTimeZone('Europe/Madrid')))['continue']);
        $this->assertSame($runs, (int) Db::first('SELECT COUNT(*) AS n FROM proposal_runs')['n']);
    }

    public function testEsborraLesPropostesForaDeTemporada(): void
    {
        $names = array_column(Db::all('SELECT id, destination_name FROM proposals'), 'id', 'destination_name');
        $this->assertArrayHasKey('Cadaqués', $names);
        $this->assertArrayHasKey('Salou', $names);
        $other = array_values(array_diff_key($names, ['Cadaqués' => 1, 'Salou' => 1]));
        $this->assertNotEmpty($other);
        [$beach, $planned, $city] = [(int) $names['Cadaqués'], (int) $names['Salou'], (int) $other[0]];

        $this->loginAs('anna@example.com');
        foreach ([$beach, $planned, $city] as $id) {
            $this->post("/propostes/{$id}/guarda");
        }
        $this->post("/propostes/{$planned}/ho-farem");
        $this->logout();
        // Totes al gener de l'any vinent: la platja ja no és temporada.
        $year = (int) date('Y') + 1;
        Db::query('UPDATE proposals SET starts_on = ?, ends_on = ?', ["{$year}-01-15", "{$year}-01-17"]);

        $this->loginAs('root@example.com');
        $this->post('/admin/propostes/refer');
        $this->assertSame('finished', $this->runNight()['reason']);

        $this->assertNull(Db::first('SELECT id FROM proposals WHERE id = ?', [$beach]), 'la platja guardada al gener s\'esborra');
        $this->assertNotNull(Db::first('SELECT id FROM proposals WHERE id = ?', [$planned]), '«Genial, ho farem!» es manté sempre');
        $this->assertNotNull(Db::first('SELECT id FROM proposals WHERE id = ?', [$city]), 'la resta es manté i es recalcula');
        $this->assertNotNull(Db::first("SELECT 1 FROM audit_log WHERE action = 'proposal.out_of_season_deleted' AND target_id = ?", [$beach]));

        $progress = (new ProposalRefresh())->progress();
        $this->assertGreaterThanOrEqual(1, $progress['removed']);
        $this->assertSame(2, $progress['proposals_done'], 'només es recalculen les que es mantenen');
        $this->assertStringContainsString('fora de temporada esborrad', $this->get('/admin')->body);

        // A Claude només li arriben la destinació i les dates, cap dada de la família.
        $checks = array_values(array_filter(MockAiClient::$requests, static fn ($r): bool => $r->task === 'season_check'));
        $this->assertNotEmpty($checks);
        foreach ($checks as $r) {
            $this->assertSame(['destination', 'country', 'kind', 'theme', 'month', 'season', 'nights'], array_keys($r->input));
            $this->assertStringNotContainsString('Nena', json_encode($r->input, JSON_UNESCAPED_UNICODE));
        }
    }

    public function testLimitPerNitIPressupost(): void
    {
        // Una que no sigui de platja: el període és d'aquí a un mes i, a l'hivern, la platja s'esborraria.
        $id = (int) Db::first("SELECT id FROM proposals WHERE destination_name NOT IN ('Cadaqués', 'Salou') ORDER BY id LIMIT 1")['id'];
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$id}/guarda");
        $this->logout();
        $this->loginAs('root@example.com');
        $this->post('/admin/propostes/refer');

        // Pressupost de Claude esgotat: no comença res i ho diu al panell.
        Db::query("UPDATE spend_budgets SET budget_micro = 0 WHERE provider = 'claude'");
        $paused = (new ProposalRefresh())->tick(new \DateTimeImmutable(self::NIGHT, new \DateTimeZone('Europe/Madrid')));
        $this->assertSame('budget', $paused['reason']);
        $this->assertStringContainsString('s&apos;ha esgotat el pressupost de Claude', $this->get('/admin')->body);
        Db::query("UPDATE spend_budgets SET budget_micro = NULL WHERE provider = 'claude'");

        // Una execució per nit: el període aquesta nit, la guardada la nit següent.
        Config::set('engine.refresh.per_night', 1);
        $night = $this->runNight();
        $this->assertSame('night_limit', $night['reason']);
        $this->assertSame(1, (new ProposalRefresh())->progress()['windows_done']);
        $this->assertSame(1, (new ProposalRefresh())->progress()['pending_proposals']);
        $next = (new ProposalRefresh())->tick(new \DateTimeImmutable('2026-12-23 01:10:00', new \DateTimeZone('Europe/Madrid')));
        $this->assertSame(1, $next['started']);
        $this->runJobs();
        $this->assertSame(1, (new ProposalRefresh())->progress()['proposals_done']);

        // Aturar-lo.
        $this->assertRedirect($this->post('/admin/propostes/refer/atura'), '/admin');
        $this->assertFalse((new ProposalRefresh())->active());
        $this->assertNotNull(Db::first("SELECT 1 FROM audit_log WHERE action = 'proposals.refresh_cancelled'"));
    }

    public function testLaFeinaEsProgramaDeNit(): void
    {
        $this->assertSame(['proposals.refresh', 1, 5, null], \App\Services\Schedule\Scheduler::TASKS['proposals-refresh']);
        $this->assertTrue(ProposalRefresh::isNight(new \DateTimeImmutable('2026-12-22 05:59:00', new \DateTimeZone('Europe/Madrid'))));
        $this->assertFalse(ProposalRefresh::isNight(new \DateTimeImmutable('2026-12-22 06:00:00', new \DateTimeZone('Europe/Madrid'))));
        $this->assertFalse(ProposalRefresh::isNight(new \DateTimeImmutable('2026-12-22 00:59:00', new \DateTimeZone('Europe/Madrid'))));
    }
}
