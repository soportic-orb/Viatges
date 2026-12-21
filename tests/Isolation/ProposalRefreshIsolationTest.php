<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Config;
use App\Core\Db;
use App\Providers\Ai\MockAiClient;
use App\Services\Ai\AiService;
use App\Services\Engine\ProposalRefresh;
use App\Services\Providers\Providers;
use App\Services\Queue\Queue;
use Tests\HttpTestCase;

/**
 * Refer les propostes (0.12.0) passa per totes les famílies, però cada execució queda dins la seva família
 * i el panell del superadmin només en mostra comptadors (cap destinació ni nom de família).
 */
final class ProposalRefreshIsolationTest extends HttpTestCase
{
    private function runJobs(): void
    {
        $handlers = Config::get('jobs', []);
        for ($i = 0; $i < 300 && ($job = Queue::reserve('test')) !== null; $i++) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
    }

    public function testCadaFamiliaNomesLesSeves(): void
    {
        MockAiClient::reset();
        AiService::fake(null);
        Providers::reset();
        foreach (['Soler' => 'anna@example.com', 'Vidal' => 'pere@example.com'] as $name => $email) {
            $family = $this->createFamily($name);
            $this->addMember($family, $this->createUser($email, $name), 'family_admin');
            $this->loginAs($email);
            $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Adult']);
            $this->post('/familia/preferencies', ['origin_place' => $name === 'Soler' ? 'Girona' : 'Lleida', 'budget_per_night' => '150',
                'getaway_max' => '400', 'trip_max_travel_hours' => '8', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train']]);
            $this->post('/calendari', ['starts_on' => (new \DateTimeImmutable('+20 days'))->format('Y-m-d'),
                'ends_on' => (new \DateTimeImmutable('+22 days'))->format('Y-m-d'), 'kind' => 'getaway']);
            $window = (int) Db::first('SELECT id FROM availability_windows WHERE family_id = ?', [$family])['id'];
            $this->post("/calendari/{$window}/propostes");
            $this->runJobs();
            $this->logout();
        }
        Db::query('UPDATE proposal_runs SET created_at = created_at - INTERVAL 1 DAY');
        $before = (int) Db::first('SELECT MAX(id) AS id FROM proposal_runs')['id'];

        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('root@example.com');
        $this->post('/admin/propostes/refer');
        $refresh = new ProposalRefresh();
        for ($i = 0, $r = ['continue' => true]; $i < 20 && $r['continue']; $i++) {
            $r = $refresh->tick(new \DateTimeImmutable('2026-12-22 03:00:00', new \DateTimeZone('Europe/Madrid')));
            $this->runJobs();
        }

        $new = Db::all('SELECT r.family_id, w.family_id AS window_family FROM proposal_runs r
            JOIN availability_windows w ON w.id = r.availability_window_id WHERE r.id > ?', [$before]);
        $this->assertCount(2, $new, 'un període per família');
        foreach ($new as $row) {
            $this->assertSame((int) $row['window_family'], (int) $row['family_id']);
        }
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM proposals p JOIN proposal_runs r ON r.id = p.proposal_run_id
            WHERE r.family_id <> p.family_id')['n']);

        $admin = $this->get('/admin')->body;
        foreach (Db::all('SELECT DISTINCT destination_name FROM proposals') as $p) {
            $this->assertStringNotContainsString(e((string) $p['destination_name']), $admin);
        }
        $this->assertStringNotContainsString('Soler', $admin);
        $this->assertStringNotContainsString('Vidal', $admin);
    }
}
