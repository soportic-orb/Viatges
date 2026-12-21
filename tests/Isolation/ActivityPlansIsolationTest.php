<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Repositories\Family\ActivityPlanRepository;
use Tests\HttpTestCase;

/**
 * L'agenda d'activitats (0.11.0) és de cada família: una altra família no la veu al calendari ni a la
 * fitxa, no la pot esborrar i no pot agendar les activitats pròpies d'una altra.
 */
final class ActivityPlansIsolationTest extends HttpTestCase
{
    private const PREFS = ['origin_place' => 'Girona', 'budget_per_night' => '100', 'getaway_max' => '300',
        'trip_max_travel_hours' => '6', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train']];

    public function testLAgendaNoEsComparteix(): void
    {
        $soler = $this->createFamily('Soler');
        $vidal = $this->createFamily('Vidal');
        $this->addMember($soler, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->addMember($vidal, $this->createUser('pere@example.com', 'Pere'), 'family_admin');
        $day = (new \DateTimeImmutable('+5 days'))->format('Y-m-d');

        $this->loginAs('pere@example.com');
        $this->post('/familia/preferencies', self::PREFS);
        $this->get('/activitats', ['zona' => 'origen']);
        $activity = Db::first('SELECT id, name FROM activities ORDER BY id LIMIT 1');
        $this->post("/activitats/{$activity['id']}/agenda", ['planned_on' => $day, 'note' => 'Nota privada Vidal']);
        $this->post('/activitats', ['zone' => 'origen', 'name' => 'Racó secret Vidal', 'kind' => 'sport']);
        $own = (int) Db::first('SELECT id FROM activities_custom WHERE activity_id IS NULL')['id'];
        $this->post("/activitats/propies/{$own}/agenda", ['planned_on' => $day]);
        $plan = (int) Db::first('SELECT id FROM activity_plans ORDER BY id LIMIT 1')['id'];
        $this->assertSame(2, (int) Db::first('SELECT COUNT(*) AS n FROM activity_plans')['n']);
        $this->logout();

        $this->loginAs('anna@example.com');
        $this->post('/familia/preferencies', self::PREFS);
        $before = json_encode(Db::all('SELECT * FROM activity_plans ORDER BY id'), JSON_THROW_ON_ERROR);

        foreach (['/', '/calendari', "/activitats/{$activity['id']}"] as $page) {
            $body = $this->get($page)->body;
            $this->assertStringNotContainsString('Nota privada Vidal', $body, $page);
            $this->assertStringNotContainsString('Racó secret Vidal', $body, $page);
            $this->assertStringNotContainsString("/activitats/agenda/{$plan}/esborra", $body, $page);
        }
        $this->assertStringNotContainsString('cal-activity-dot"', $this->get('/calendari')->body);

        $this->assertSame(404, $this->post("/activitats/agenda/{$plan}/esborra")->status);
        $this->assertSame(404, $this->post("/activitats/propies/{$own}/agenda", ['planned_on' => $day])->status);
        $this->assertSame($before, json_encode(Db::all('SELECT * FROM activity_plans ORDER BY id'), JSON_THROW_ON_ERROR));

        $this->assertSame([], FamilyContext::runAs($soler, static fn (): array => (new ActivityPlanRepository())->between('2000-01-01', '2100-01-01')));
        $this->assertCount(2, FamilyContext::runAs($vidal, static fn (): array => (new ActivityPlanRepository())->between('2000-01-01', '2100-01-01')));
    }
}
