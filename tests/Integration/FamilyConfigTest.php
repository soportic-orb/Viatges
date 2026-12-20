<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use Tests\HttpTestCase;

final class FamilyConfigTest extends HttpTestCase
{
    private int $familyId;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->familyId = $this->createFamily('Soler');
        $this->adminId = $this->createUser('anna@example.com', 'Anna');
        $this->addMember($this->familyId, $this->adminId, 'family_admin');
        $this->addMember($this->familyId, $this->createUser('pau@example.com', 'Pau'), 'member');
    }

    public function testAfegirUnInfantNomesDesaMesIAny(): void
    {
        $this->loginAs('anna@example.com');
        $year = (int) date('Y') - 6;
        $this->assertRedirect($this->post('/familia/viatgers', [
            'kind' => 'child', 'display_name' => 'Petita', 'birth_month' => '3', 'birth_year' => (string) $year, 'user_id' => (string) $this->adminId,
        ]), '/familia');
        $row = Db::first('SELECT * FROM travelers');
        self::assertSame($this->familyId, (int) $row['family_id']);
        self::assertSame(3, (int) $row['birth_month']);
        self::assertSame($year, (int) $row['birth_year']);
        self::assertNull($row['user_id'], 'Un infant no es pot vincular a cap compte');
        self::assertStringContainsString('Petita', $this->get('/familia')->body);
    }

    public function testValidacioDelsInfants(): void
    {
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Sense data']);
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Futur', 'birth_month' => '1', 'birth_year' => (string) ((int) date('Y') + 1)]);
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Gran', 'birth_month' => '1', 'birth_year' => (string) ((int) date('Y') - 30)]);
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Mes', 'birth_month' => '13', 'birth_year' => '2020']);
        $this->post('/familia/viatgers', ['kind' => 'alien', 'display_name' => 'X']);
        self::assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM travelers')['n']);
    }

    public function testAdultVinculatNomesAMembresDeLaFamilia(): void
    {
        $outsider = $this->createUser('fora@example.com', 'Fora');
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Intrús', 'user_id' => (string) $outsider]);
        self::assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM travelers')['n']);

        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Anna', 'user_id' => (string) $this->adminId]);
        self::assertSame($this->adminId, (int) Db::first('SELECT user_id FROM travelers')['user_id']);
        // El mateix compte no es pot vincular a dos viatgers.
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Anna bis', 'user_id' => (string) $this->adminId]);
        self::assertSame(1, (int) Db::first('SELECT COUNT(*) AS n FROM travelers')['n']);
    }

    public function testEditarIEsborrarViatger(): void
    {
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Avi']);
        $id = (int) Db::first('SELECT id FROM travelers')['id'];
        self::assertSame(200, $this->get("/familia/viatgers/{$id}/edita")->status);
        $this->post("/familia/viatgers/{$id}", ['kind' => 'adult', 'display_name' => 'Avi Joan']);
        self::assertSame('Avi Joan', Db::first('SELECT display_name FROM travelers')['display_name']);
        $this->post("/familia/viatgers/{$id}/esborra");
        self::assertNull(Db::first('SELECT id FROM travelers'));
        self::assertContains('traveler.deleted', array_column(Db::all('SELECT action FROM audit_log'), 'action'));
    }

    public function testPreferenciesPerDefecteIDesades(): void
    {
        $this->loginAs('anna@example.com');
        $body = $this->get('/familia/preferencies')->body;
        self::assertStringContainsString('value="BCN" checked', $body);

        $this->assertRedirect($this->post('/familia/preferencies', [
            'origin_airports' => ['GRO', 'XXX'],
            'origin_station' => 'Girona',
            'origin_place' => 'Salt',
            'budget_per_night' => '120',
            'getaway_max' => '250',
            'trip_max_travel_hours' => '6,5',
            'getaway_max_travel_hours' => '2',
            'trip_types' => ['beach', 'mountain', 'hack'],
            'lodging_types' => ['camping'],
            'transport_modes' => ['car', 'campervan'],
            'child_effort_level' => 'low',
            'child_effort_max_minutes' => '90',
            'child_interests' => ['animals'],
            'getaway_scope' => ['catalonia'],
            'getaway_weekly_email' => '1',
        ]), '/familia/preferencies');
        $row = Db::first('SELECT * FROM preferences');
        self::assertSame($this->familyId, (int) $row['family_id']);
        self::assertSame(['GRO'], json_decode((string) $row['origin_airports'], true));
        self::assertSame(['beach', 'mountain'], json_decode((string) $row['trip_types'], true));
        self::assertSame(12000, (int) $row['budget_per_night_cents']);
        self::assertSame(390, (int) $row['trip_max_travel_minutes']);
        self::assertSame(1, (int) $row['getaway_weekly_email']);

        // Desar de nou actualitza la mateixa fila.
        $this->post('/familia/preferencies', [
            'budget_per_night' => '100', 'getaway_max' => '250', 'trip_max_travel_hours' => '6', 'getaway_max_travel_hours' => '2',
            'transport_modes' => ['car'], 'child_effort_level' => 'low', 'child_effort_max_minutes' => '90', 'getaway_weekly_email' => '0',
        ]);
        self::assertSame(1, (int) Db::first('SELECT COUNT(*) AS n FROM preferences')['n']);
        self::assertSame(0, (int) Db::first('SELECT getaway_weekly_email FROM preferences')['getaway_weekly_email']);
    }

    public function testPreferenciesInvalides(): void
    {
        $this->loginAs('anna@example.com');
        $this->post('/familia/preferencies', [
            'budget_per_night' => '-5', 'getaway_max' => 'molt', 'trip_max_travel_hours' => '99', 'getaway_max_travel_hours' => '2',
            'transport_modes' => [], 'child_effort_level' => 'extrem', 'child_effort_max_minutes' => '90',
        ]);
        self::assertNull(Db::first('SELECT id FROM preferences'));
        $body = $this->get('/familia/preferencies')->body;
        self::assertStringContainsString('Tria com a mínim un mitjà de transport.', $body);
    }

    public function testVehicles(): void
    {
        $this->loginAs('anna@example.com');
        $this->post('/familia/transport', ['kind' => 'campervan', 'name' => 'Autocaravana', 'consumption_l_100km' => '11,5', 'fuel_type' => 'diesel', 'max_km_day' => '400', 'height_m' => '3,1', 'avoid_tolls' => '1']);
        $this->post('/familia/transport', ['kind' => 'car', 'name' => 'Cotxe', 'consumption_l_100km' => '6', 'fuel_type' => 'gasoline_95', 'max_km_day' => '400', 'height_m' => '3']);
        $this->post('/familia/transport', ['kind' => 'car', 'name' => 'Dolent', 'consumption_l_100km' => '90', 'fuel_type' => 'kerosè']);
        $rows = Db::all('SELECT * FROM transport_profiles ORDER BY id');
        self::assertCount(2, $rows);
        self::assertSame('11.5', $rows[0]['consumption_l_100km']);
        self::assertSame('3.10', $rows[0]['height_m']);
        self::assertSame(1, (int) $rows[0]['avoid_tolls']);
        self::assertNull($rows[1]['max_km_day'], 'Els camps d\'autocaravana no es desen per a un cotxe');
        self::assertNull($rows[1]['height_m']);
    }

    public function testUnMembreVeuLaFamiliaPeroNoLaPotEditar(): void
    {
        $this->loginAs('pau@example.com');
        $body = $this->get('/familia')->body;
        self::assertStringContainsString('Només els administradors', $body);
        self::assertStringNotContainsString('/familia/viatgers/nou', $body);
        foreach (['/familia/viatgers/nou', '/familia/preferencies', '/familia/transport/nou'] as $path) {
            self::assertSame(403, $this->get($path)->status, $path);
        }
        self::assertSame(403, $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'X'])->status);
        self::assertSame(403, $this->post('/familia/preferencies', ['budget_per_night' => '1'])->status);
        self::assertSame(403, $this->post('/familia/membres', ['email' => 'x@example.com', 'role' => 'family_admin'])->status);
        self::assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM travelers')['n']);
    }
}
