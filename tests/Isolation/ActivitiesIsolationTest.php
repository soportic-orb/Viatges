<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Repositories\Family\ActivityCustomRepository;
use Tests\HttpTestCase;

/**
 * Les marques (preferides, amagades) i les activitats pròpies són de cada família: una altra
 * família no les veu, no les pot esborrar i no li afecten les propostes.
 */
final class ActivitiesIsolationTest extends HttpTestCase
{
    public function testActivitatsPersonalitzadesNoEsComparteixen(): void
    {
        $soler = $this->createFamily('Soler');
        $vidal = $this->createFamily('Vidal');
        $this->addMember($soler, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->addMember($vidal, $this->createUser('pere@example.com', 'Pere'), 'family_admin');

        $this->loginAs('pere@example.com');
        $this->post('/familia/preferencies', ['origin_place' => 'Girona', 'budget_per_night' => '100', 'getaway_max' => '300',
            'trip_max_travel_hours' => '6', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train']]);
        $this->assertSame(200, $this->get('/activitats', ['zona' => 'origen'])->status);
        $activity = (int) Db::first('SELECT id FROM activities ORDER BY id LIMIT 1')['id'];
        $this->post("/activitats/{$activity}/amaga");
        $this->post('/activitats', ['zone' => 'origen', 'name' => 'Racó secret Vidal', 'kind' => 'sport']);
        $own = (int) Db::first('SELECT id FROM activities_custom WHERE activity_id IS NULL')['id'];
        $this->logout();

        $this->loginAs('anna@example.com');
        $this->post('/familia/preferencies', ['origin_place' => 'Girona', 'budget_per_night' => '100', 'getaway_max' => '300',
            'trip_max_travel_hours' => '6', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train']]);
        $before = json_encode(Db::all('SELECT * FROM activities_custom'), JSON_THROW_ON_ERROR);

        $body = $this->get('/activitats', ['zona' => 'origen', 'totes' => '1'])->body;
        $this->assertStringNotContainsString('Racó secret Vidal', $body);
        $this->assertStringContainsString("/activitats/{$activity}/amaga", $body, 'la marca d\'amagada d\'una altra família no afecta');
        $this->assertSame(404, $this->post("/activitats/propies/{$own}/esborra")->status);
        $this->assertSame($before, json_encode(Db::all('SELECT * FROM activities_custom'), JSON_THROW_ON_ERROR));
        $this->assertSame([], FamilyContext::runAs($soler, static fn (): array => (new ActivityCustomRepository())->flags()));
        $this->assertNull(FamilyContext::runAs($soler, static fn (): ?array => (new ActivityCustomRepository())->findOwn($own)));
    }
}
