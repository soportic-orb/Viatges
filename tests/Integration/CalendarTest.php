<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use DateTimeImmutable;
use Tests\HttpTestCase;

final class CalendarTest extends HttpTestCase
{
    private int $familyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->familyId = $this->createFamily('Soler');
        $this->addMember($this->familyId, $this->createUser('pau@example.com', 'Pau'), 'member');
        $this->loginAs('pau@example.com');
    }

    private function day(string $modify): string
    {
        return (new DateTimeImmutable('today'))->modify($modify)->format('Y-m-d');
    }

    public function testGraellaDeTresMesosMarcaLesFinestresIEsNavega(): void
    {
        $start = $this->day('+3 days');
        $end = $this->day('+5 days');
        $this->post('/calendari', ['starts_on' => $start, 'ends_on' => $end, 'kind' => 'getaway']);
        $id = (int) Db::first('SELECT id FROM availability_windows')['id'];

        $body = $this->get('/calendari')->body;
        // Els dies de la finestra enllacen a editar-la; els lliures són botons per seleccionar.
        self::assertStringContainsString('href="/calendari/' . $id . '/edita" data-date="' . $start . '" data-marked="1"', $body);
        self::assertStringContainsString('cal-getaway is-first', $body);
        self::assertStringContainsString('data-date="' . $this->day('+10 days') . '"', $body);
        self::assertStringContainsString('x-data="rangePicker"', $body);
        $thisMonth = (new DateTimeImmutable('first day of this month'));
        self::assertStringNotContainsString('?mes=' . $thisMonth->modify('-3 months')->format('Y-m'), $body, 'No es pot anar a mesos passats');
        self::assertStringContainsString('?mes=' . $thisMonth->modify('+3 months')->format('Y-m'), $body);

        // Fora de límits, la graella es queda dins del període permès.
        $far = $this->get('/calendari', ['mes' => '2099-01'])->body;
        self::assertStringContainsString('?mes=' . $thisMonth->modify('+18 months')->format('Y-m'), $far);
        self::assertSame(200, $this->get('/calendari', ['mes' => 'bogus'])->status);

        // Des de la graella, després d'afegir es torna als mateixos mesos.
        $month = $thisMonth->modify('+3 months')->format('Y-m');
        $this->assertRedirect($this->post('/calendari', [
            'starts_on' => $this->day('+100 days'), 'ends_on' => $this->day('+102 days'), 'kind' => 'trip', 'mes' => $month,
        ]), '/calendari?mes=' . $month . '#graella');
        $this->assertRedirect($this->post('/calendari', [
            'starts_on' => $this->day('+120 days'), 'ends_on' => $this->day('+121 days'), 'kind' => 'trip', 'mes' => '../x',
        ]), '/calendari');
    }

    public function testEnDesarDatesEsBusquenPropostesAutomaticament(): void
    {
        $this->post('/calendari', ['starts_on' => $this->day('+10 days'), 'ends_on' => $this->day('+12 days'), 'kind' => 'getaway']);
        self::assertStringContainsString('Ja estem buscant propostes per a aquestes dates.', html_entity_decode($this->get('/calendari')->body, ENT_QUOTES | ENT_HTML5));
        $id = (int) Db::first('SELECT id FROM availability_windows')['id'];
        self::assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM proposal_runs WHERE availability_window_id = ?', [$id])['n']);
        self::assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM jobs WHERE type = 'engine.phase'")['n']);

        // Desar sense canviar dates no en llança cap més; canviar-les reutilitza l'execució pendent.
        $this->post("/calendari/{$id}", ['starts_on' => $this->day('+10 days'), 'ends_on' => $this->day('+12 days'), 'kind' => 'getaway', 'note' => 'Nota']);
        $this->post("/calendari/{$id}", ['starts_on' => $this->day('+11 days'), 'ends_on' => $this->day('+13 days'), 'kind' => 'getaway']);
        self::assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM proposal_runs')['n']);

        // Molts caps de setmana de cop: només els més propers ara; la resta, amb la tasca diària.
        $this->post('/calendari/caps-de-setmana', ['from' => $this->day('+20 days'), 'to' => $this->day('+120 days')]);
        $weekends = (int) Db::first("SELECT COUNT(*) n FROM availability_windows WHERE id <> ?", [$id])['n'];
        self::assertGreaterThan(6, $weekends);
        self::assertSame(1 + 3, (int) Db::first('SELECT COUNT(*) n FROM proposal_runs')['n']);
        $first = Db::first("SELECT MIN(starts_on) d FROM availability_windows WHERE id <> ?", [$id])['d'];
        self::assertNotNull(Db::first('SELECT r.id FROM proposal_runs r JOIN availability_windows w ON w.id = r.availability_window_id WHERE w.starts_on = ?', [$first]),
            'el cap de setmana més proper ja té propostes en marxa');

        self::assertSame(['families' => 1, 'started' => 3], (new \App\Services\Engine\AutoProposals())->runAll());
        self::assertSame(1 + 6, (int) Db::first('SELECT COUNT(*) n FROM proposal_runs')['n']);
        self::assertSame(['families' => 1, 'started' => min(3, $weekends - 6)], (new \App\Services\Engine\AutoProposals())->runAll());
    }

    public function testUnMembreAfegeixIEditaFinestres(): void
    {
        self::assertSame(200, $this->get('/calendari')->status);
        $this->assertRedirect($this->post('/calendari', [
            'starts_on' => $this->day('+10 days'), 'ends_on' => $this->day('+17 days'), 'kind' => 'trip',
            'trip_type' => 'beach', 'transport_modes' => ['plane', 'bogus'], 'note' => 'Vacances',
        ]), '/calendari');
        $row = Db::first('SELECT * FROM availability_windows');
        self::assertSame($this->familyId, (int) $row['family_id']);
        self::assertSame(['plane'], json_decode((string) $row['transport_modes'], true));
        self::assertStringContainsString('Vacances', $this->get('/calendari')->body);

        $id = (int) $row['id'];
        self::assertSame(200, $this->get("/calendari/{$id}/edita")->status);
        $this->post("/calendari/{$id}", ['starts_on' => $this->day('+11 days'), 'ends_on' => $this->day('+17 days'), 'kind' => 'getaway']);
        self::assertSame('getaway', Db::first('SELECT kind FROM availability_windows')['kind']);
        $this->post("/calendari/{$id}/esborra");
        self::assertNull(Db::first('SELECT id FROM availability_windows'));
    }

    public function testValidacioDeFinestres(): void
    {
        $bad = [
            ['starts_on' => $this->day('+5 days'), 'ends_on' => $this->day('+2 days'), 'kind' => 'trip'],
            ['starts_on' => $this->day('-10 days'), 'ends_on' => $this->day('-3 days'), 'kind' => 'trip'],
            ['starts_on' => $this->day('+1 day'), 'ends_on' => $this->day('+90 days'), 'kind' => 'trip'],
            ['starts_on' => '2027-02-30', 'ends_on' => '2027-03-02', 'kind' => 'trip'],
            ['starts_on' => $this->day('+1 day'), 'ends_on' => $this->day('+2 days'), 'kind' => 'cruise'],
        ];
        foreach ($bad as $data) {
            $this->post('/calendari', $data);
        }
        self::assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM availability_windows')['n']);

        $this->post('/calendari', ['starts_on' => $this->day('+10 days'), 'ends_on' => $this->day('+15 days'), 'kind' => 'trip']);
        $this->post('/calendari', ['starts_on' => $this->day('+14 days'), 'ends_on' => $this->day('+20 days'), 'kind' => 'trip']);
        self::assertSame(1, (int) Db::first('SELECT COUNT(*) AS n FROM availability_windows')['n'], 'No es permeten finestres solapades');
    }

    public function testMarcaCapsDeSetmanaLliuresAmbFestiusLocals(): void
    {
        // Sense festius generals, perquè el resultat no depengui de la data en què s'executa el test.
        Db::query('DELETE FROM holidays');
        $monday = (new DateTimeImmutable('monday next week'))->modify('+7 days');
        $friday = $monday->modify('+4 days')->format('Y-m-d');
        // Festiu local el divendres de la segona setmana: aquell cap de setmana té 3 dies.
        $this->post('/calendari/festius', ['date' => $friday, 'name' => 'Festa major']);
        // Una finestra ja ocupa el primer cap de setmana del període.
        $this->post('/calendari', ['starts_on' => $monday->modify('-2 days')->format('Y-m-d'), 'ends_on' => $monday->modify('-2 days')->format('Y-m-d'), 'kind' => 'trip']);

        $this->post('/calendari/caps-de-setmana', ['from' => $monday->modify('-7 days')->format('Y-m-d'), 'to' => $monday->modify('+13 days')->format('Y-m-d')]);
        $rows = Db::all("SELECT starts_on, ends_on, note FROM availability_windows WHERE kind = 'getaway' ORDER BY starts_on");
        self::assertCount(2, $rows);
        self::assertSame($friday, $rows[0]['starts_on']);
        self::assertSame($monday->modify('+6 days')->format('Y-m-d'), $rows[0]['ends_on']);
        self::assertStringContainsString('Festa major', (string) $rows[0]['note']);

        // Tornar-ho a fer no duplica res.
        $this->post('/calendari/caps-de-setmana', ['from' => $monday->modify('-7 days')->format('Y-m-d'), 'to' => $monday->modify('+13 days')->format('Y-m-d')]);
        self::assertSame(3, (int) Db::first('SELECT COUNT(*) AS n FROM availability_windows')['n']);
    }

    public function testPeriodeDeCapsDeSetmanaNoValid(): void
    {
        $this->post('/calendari/caps-de-setmana', ['from' => $this->day('-7 days'), 'to' => $this->day('+7 days')]);
        $this->post('/calendari/caps-de-setmana', ['from' => $this->day('+1 day'), 'to' => $this->day('+400 days')]);
        self::assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM availability_windows')['n']);
    }

    public function testFestiusLocalsIGenerals(): void
    {
        $date = $this->day('+20 days');
        $this->post('/calendari/festius', ['date' => $date, 'name' => 'Festa major']);
        $this->post('/calendari/festius', ['date' => $date, 'name' => 'Duplicat']);
        self::assertSame(1, (int) Db::first('SELECT COUNT(*) AS n FROM family_holidays')['n']);
        Db::query("INSERT INTO holidays (region, date, name) VALUES ('CT', ?, 'Festiu general de prova')", [$this->day('+30 days')]);
        $body = $this->get('/calendari')->body;
        self::assertStringContainsString('Festa major', $body);
        self::assertStringContainsString('Festiu general de prova', $body);

        $id = (int) Db::first('SELECT id FROM family_holidays')['id'];
        $this->post("/calendari/festius/{$id}/esborra");
        self::assertNull(Db::first('SELECT id FROM family_holidays'));
    }

    public function testLaMigracioCarregaElsFestiusOficials(): void
    {
        self::assertSame(12, (int) Db::first("SELECT COUNT(*) AS n FROM holidays WHERE region = 'CT' AND YEAR(date) = 2026")['n']);
        self::assertSame(12, (int) Db::first("SELECT COUNT(*) AS n FROM holidays WHERE region = 'CT' AND YEAR(date) = 2027")['n']);
        self::assertSame('Divendres Sant', Db::first("SELECT name FROM holidays WHERE region = 'CT' AND date = '2027-03-26'")['name']);
        // Migració 014: totes les comunitats i Ceuta i Melilla (BOE), amb les nacionals i les pròpies.
        foreach ([2026, 2027] as $year) {
            self::assertSame(19, (int) Db::first('SELECT COUNT(DISTINCT region) AS n FROM holidays WHERE YEAR(date) = ?', [$year])['n']);
        }
        self::assertSame('Fiesta de la Comunidad de Madrid', Db::first("SELECT name FROM holidays WHERE region = 'MD' AND date = '2026-05-02'")['name']);
        self::assertNull(Db::first("SELECT id FROM holidays WHERE region = 'MD' AND date = '2026-12-26'"), 'Sant Esteve només és festiu a Catalunya i les Balears');
        self::assertSame(12, (int) Db::first("SELECT COUNT(*) AS n FROM holidays WHERE region = 'AN' AND YEAR(date) = 2027")['n']);
    }
}
