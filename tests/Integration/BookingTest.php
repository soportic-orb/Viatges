<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\Mailer;
use App\Providers\Ai\MockAiClient;
use App\Providers\Booking\MockBookingProvider;
use App\Providers\Mock;
use App\Services\Ai\AiService;
use App\Services\Providers\Providers;
use Tests\HttpTestCase;

/**
 * Reserves d'hotels i vols amb Nuitee (0.18.0), amb el proveïdor simulat: tria de l'habitació, pagament
 * simulat, confirmació, historial i cancel·lació; vol amb les dades de viatge desades xifrades; errors.
 */
final class BookingTest extends HttpTestCase
{
    private int $proposal;
    private int $adult;
    private int $child;

    protected function setUp(): void
    {
        parent::setUp();
        MockAiClient::reset();
        AiService::fake(null);
        Providers::reset();
        Mock::resetCounters();
        MockBookingProvider::reset();

        $family = $this->createFamily('Família Zebrina');
        $this->addMember($family, $this->createUser('anna@example.com', 'Anna Pujol'), 'family_admin');
        $this->addMember($family, $this->createUser('bernat@example.com', 'Bernat'), 'member');
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Mare']);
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
        $row = Db::first("SELECT p.id FROM proposals p JOIN proposal_items i ON i.proposal_id = p.id
            WHERE i.kind = 'lodging' AND JSON_UNQUOTE(JSON_EXTRACT(i.data, '$.hotel_id')) LIKE 'mock-%' ORDER BY p.id LIMIT 1");
        self::assertNotNull($row, 'el motor desa l\'identificador de l\'hotel a l\'allotjament');
        $this->proposal = (int) $row['id'];
        $this->adult = (int) Db::first("SELECT id FROM travelers WHERE kind = 'adult'")['id'];
        $this->child = (int) Db::first("SELECT id FROM travelers WHERE kind = 'child'")['id'];
        $this->logout();
    }

    private function runJobs(): void
    {
        $handlers = \App\Core\Config::get('jobs', []);
        for ($i = 0; $i < 300 && ($job = \App\Services\Queue\Queue::reserve('test')) !== null; $i++) {
            \App\Services\Queue\Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
    }

    private function hotelId(): string
    {
        return (string) Db::first("SELECT JSON_UNQUOTE(JSON_EXTRACT(data, '$.hotel_id')) AS h FROM proposal_items
            WHERE proposal_id = ? AND kind = 'lodging' AND JSON_EXTRACT(data, '$.hotel_id') IS NOT NULL ORDER BY id LIMIT 1", [$this->proposal])['h'];
    }

    /** @return array<string, mixed> */
    private function holder(): array
    {
        return ['first_name' => 'Bernat', 'last_name' => 'Soler Vila', 'email' => 'bernat@example.com', 'phone_prefix' => '34', 'phone' => '612 345 678'];
    }

    private function bookHotel(): int
    {
        $hotel = $this->hotelId();
        $page = $this->get("/propostes/{$this->proposal}/hotels/{$hotel}");
        self::assertSame(200, $page->status);
        self::assertSame(1, preg_match('/name="offer_id" value="([^"]+)"/', $page->body, $m));
        $res = $this->post("/propostes/{$this->proposal}/hotels/{$hotel}", ['offer_id' => $m[1], 'holder' => $this->holder()]);
        $id = (int) Db::first('SELECT MAX(id) AS id FROM bookings')['id'];
        $this->assertRedirect($res, "/reserves/{$id}/pagament");
        return $id;
    }

    public function testReservaUnHotelAmbElPagamentSimulat(): void
    {
        $this->loginAs('bernat@example.com'); // qualsevol membre pot reservar (decisió de l'usuari)
        $page = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString("/propostes/{$this->proposal}/hotels/" . $this->hotelId(), $page, 'botó «Reserva» a l\'allotjament');

        $id = $this->bookHotel();
        $b = Db::first('SELECT * FROM bookings WHERE id = ?', [$id]);
        $this->assertSame('pending_payment', $b['status']);
        $this->assertSame('hotel', $b['kind']);
        $this->assertGreaterThan(0, (int) $b['amount_cents']);
        $this->assertStringNotContainsString('612345678', (string) $b['details'], 'el telèfon del titular es desa xifrat');

        $pay = $this->get("/reserves/{$id}/pagament");
        $this->assertSame(200, $pay->status);
        $this->assertStringContainsString('Simula el pagament', $pay->body);
        $this->assertStringNotContainsString('payment-wrapper.liteapi.travel', $pay->body, 'en mode simulat no es carrega Nuitee');
        $this->assertRedirect($this->get("/reserves/{$id}/confirma"), "/reserves/{$id}/pagament");

        $this->assertRedirect($this->post("/reserves/{$id}/confirma"), "/reserves/{$id}");
        $b = Db::first('SELECT * FROM bookings WHERE id = ?', [$id]);
        $this->assertSame('confirmed', $b['status']);
        $this->assertStringStartsWith('MOCKH', (string) $b['provider_booking_id']);
        $this->assertNull($b['payment_secret']);
        $this->assertStringNotContainsString('holder_sealed', (string) $b['details'], 'les dades del titular s\'esborren en confirmar');
        $book = array_values(array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'bookHotel'))[0];
        $this->assertSame(['first_name', 'last_name', 'email', 'phone'], $book[1][2]);

        $mails = Mailer::sent();
        $this->assertSame('bernat@example.com', end($mails)['to']);
        $this->assertStringContainsString((string) $b['provider_booking_id'], end($mails)['html']);

        // Una segona confirmació no torna a reservar.
        $this->post("/reserves/{$id}/confirma");
        $this->assertCount(1, array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'bookHotel'));

        $this->assertStringContainsString("/reserves/{$id}", $this->get('/reserves')->body);
        $this->assertStringContainsString("/reserves/{$id}", $this->get("/propostes/{$this->proposal}")->body, 'la proposta mostra les seves reserves');
        $show = $this->get("/reserves/{$id}")->body;
        $this->assertStringContainsString('Confirmada', $show);
        $this->assertStringContainsString('Bernat Soler Vila', $show);

        $this->assertSame(200, $this->get("/reserves/{$id}/cancela")->status);
        $this->assertRedirect($this->post("/reserves/{$id}/cancela"), "/reserves/{$id}");
        $this->assertSame('cancelled', Db::first('SELECT status FROM bookings WHERE id = ?', [$id])['status']);
        $this->assertSame(404, $this->get("/reserves/{$id}/cancela")->status, 'una reserva cancel·lada no es torna a cancel·lar');
        $this->assertSame(3, (int) Db::first("SELECT COUNT(*) AS n FROM audit_log WHERE action IN ('booking.started', 'booking.confirmed', 'booking.cancelled')")['n']);
    }

    public function testLOfertaTriadaEsRecuperaDeLaSessio(): void
    {
        $this->loginAs('anna@example.com');
        $hotel = $this->hotelId();
        $this->get("/propostes/{$this->proposal}/hotels/{$hotel}");
        $res = $this->post("/propostes/{$this->proposal}/hotels/{$hotel}", ['offer_id' => 'una-oferta-inventada', 'holder' => $this->holder()]);
        $this->assertRedirect($res, "/propostes/{$this->proposal}/hotels/{$hotel}");
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM bookings')['n']);
    }

    public function testErrorsDelProveidorNoCobrenRes(): void
    {
        $this->loginAs('anna@example.com');
        MockBookingProvider::$failOn = ['prebookHotel' => 'expired'];
        $hotel = $this->hotelId();
        $page = $this->get("/propostes/{$this->proposal}/hotels/{$hotel}");
        preg_match('/name="offer_id" value="([^"]+)"/', $page->body, $m);
        $res = $this->post("/propostes/{$this->proposal}/hotels/{$hotel}", ['offer_id' => $m[1], 'holder' => $this->holder()]);
        $this->assertRedirect($res, "/propostes/{$this->proposal}/hotels/{$hotel}");
        $this->assertStringContainsString('ja no està disponible', $this->get("/propostes/{$this->proposal}/hotels/{$hotel}")->body);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM bookings')['n']);

        // El book falla: la reserva queda «no s'ha pogut fer» i no es pot tornar a pagar.
        MockBookingProvider::$failOn = ['bookHotel' => 'rejected'];
        $id = $this->bookHotel();
        $this->post("/reserves/{$id}/confirma");
        $b = Db::first('SELECT * FROM bookings WHERE id = ?', [$id]);
        $this->assertSame('failed', $b['status']);
        $this->assertStringContainsString('no ha pogut fer la reserva', $this->get("/reserves/{$id}")->body);
        $this->assertCount(0, Mailer::sent());

        // Un error de pagament deixa la reserva pendent per tornar-ho a provar.
        MockBookingProvider::$failOn = ['bookHotel' => 'payment'];
        $id = $this->bookHotel();
        $this->assertRedirect($this->post("/reserves/{$id}/confirma"), "/reserves/{$id}/pagament");
        $this->assertSame('pending_payment', Db::first('SELECT status FROM bookings WHERE id = ?', [$id])['status']);

        // Es pot anul·lar sense pagar.
        $this->assertRedirect($this->post("/reserves/{$id}/anula"), "/propostes/{$this->proposal}");
        $this->assertSame('abandoned', Db::first('SELECT status FROM bookings WHERE id = ?', [$id])['status']);
        $this->assertStringNotContainsString("/reserves/{$id}\"", $this->get('/reserves')->body);
    }

    public function testReservaUnVolIDesaLesDadesDeViatgeXifrades(): void
    {
        $offer = [
            'offer_id' => 'mock-flight-1', 'expires_at' => null, 'price_cents' => 41250, 'currency' => 'EUR', 'airline' => 'Vueling',
            'stops' => 0, 'duration_min' => 95, 'category' => 'best', 'refundable' => false, 'checked_bag' => true, 'fare' => 'Basic',
            'legs' => [['from' => 'BCN', 'to' => 'LIS', 'departs_at' => '2027-01-28T08:00', 'arrives_at' => '2027-01-28T09:35', 'flight_number' => 'VY8460']],
            'return_legs' => [['from' => 'LIS', 'to' => 'BCN', 'departs_at' => '2027-01-30T18:00', 'arrives_at' => '2027-01-30T21:15', 'flight_number' => 'VY8461']],
        ];
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [$offer], 'origins' => ['BCN']]), $this->proposal]);
        $this->loginAs('bernat@example.com');
        $page = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString("/propostes/{$this->proposal}/vols/1/reserva", $page);
        // Tota la targeta porta al detall del vol (0.19.1): trams d'anada i tornada, escales i tarifa, sense cridar Nuitee.
        $this->assertStringContainsString("href=\"/propostes/{$this->proposal}/vols/1\" class=\"flight-card-link\"", $page);
        $calls = count(MockBookingProvider::$log);
        $detail = $this->get("/propostes/{$this->proposal}/vols/1");
        $this->assertSame(200, $detail->status);
        foreach (['Vol BCN → LIS', 'Anada', 'Tornada', 'VY8460', 'VY8461', '18:00', 'Basic', 'No reemborsable', "/propostes/{$this->proposal}/vols/1/reserva"] as $text) {
            $this->assertStringContainsString($text, $detail->body);
        }
        $this->assertSame($calls, count(MockBookingProvider::$log));
        $this->assertRedirect($this->get("/propostes/{$this->proposal}/vols/7"), "/propostes/{$this->proposal}#vols");

        // Preus caducats (0.19.3): la secció ho diu i el botó per tornar a buscar és el principal.
        $expired = $offer;
        $expired['expires_at'] = gmdate('Y-m-d\\TH:i:s\\Z', time() - 60);
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [$expired], 'origins' => ['BCN']]), $this->proposal]);
        $stale = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString('Els preus d&apos;aquests vols han caducat.', $stale);
        $this->assertStringNotContainsString("/propostes/{$this->proposal}/vols/1/reserva", $stale);
        $this->assertStringContainsString('Aquest preu ja ha caducat.', $this->get("/propostes/{$this->proposal}/vols/1")->body);
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [$offer], 'origins' => ['BCN']]), $this->proposal]);

        $form = $this->get("/propostes/{$this->proposal}/vols/1/reserva");
        $this->assertSame(200, $form->status);
        $this->assertStringContainsString('Vueling', $form->body);

        $childYear = (int) date('Y') - 6;
        $pax = [
            $this->adult => ['first_name' => 'Marta', 'last_name' => 'Pujol Ferrer', 'birth_date' => '1985-02-10', 'gender' => 'F', 'nationality' => 'es',
                'doc_type' => 'id_card', 'doc_number' => '12345678z', 'doc_country' => 'ES', 'doc_expiry' => '2031-05-01'],
            $this->child => ['first_name' => 'Laia', 'last_name' => 'Pujol Ferrer', 'birth_date' => "{$childYear}-04-15", 'gender' => 'F', 'nationality' => 'ES',
                'doc_type' => 'passport', 'doc_number' => 'PAB123456', 'doc_country' => 'ES', 'doc_expiry' => '2030-09-01'],
        ];
        // Falta el document de l'adult: torna al formulari sense desar res. (La nena, de 6 anys, no en necessita: 0.19.0.)
        $missing = $pax;
        $missing[$this->adult]['doc_number'] = '';
        $this->assertRedirect($this->post("/propostes/{$this->proposal}/vols/1/reserva", ['pax' => $missing, 'contact' => $this->holder()]),
            "/propostes/{$this->proposal}/vols/1/reserva");
        $this->assertStringContainsString('Cal per reservar el vol.', $this->get("/propostes/{$this->proposal}/vols/1/reserva")->body);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM bookings')['n']);

        // Una data de naixement que no casa amb el mes i l'any de la fitxa de l'infant.
        $wrong = $pax;
        $wrong[$this->child]['birth_date'] = ($childYear - 1) . '-04-15';
        $this->post("/propostes/{$this->proposal}/vols/1/reserva", ['pax' => $wrong, 'contact' => $this->holder()]);
        $this->assertStringContainsString('No coincideix amb el mes', $this->get("/propostes/{$this->proposal}/vols/1/reserva")->body);

        $res = $this->post("/propostes/{$this->proposal}/vols/1/reserva", ['pax' => $pax, 'contact' => $this->holder()]);
        $id = (int) Db::first('SELECT MAX(id) AS id FROM bookings')['id'];
        $this->assertRedirect($res, "/reserves/{$id}/extres");
        $prebook = array_values(array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'prebookFlight'))[0];
        $this->assertSame(['adult', 'child'], $prebook[1][2]);

        $stored = (string) Db::first('SELECT travel_doc FROM travelers WHERE id = ?', [$this->adult])['travel_doc'];
        $this->assertNotSame('', $stored);
        $this->assertStringNotContainsString('12345678Z', $stored, 'el document es desa xifrat');
        $this->assertStringNotContainsString('Marta', $stored);
        $this->assertSame('12345678Z', \App\Services\Booking\TravelDocuments::open($stored)['doc_number']);

        $b = Db::first('SELECT * FROM bookings WHERE id = ?', [$id]);
        $this->assertSame(41250, (int) $b['amount_cents']);
        $this->assertStringNotContainsString('12345678Z', (string) $b['details'], 'a la reserva només hi queden els noms');
        $this->assertStringNotContainsString('1985-02-10', (string) $b['details']);
        $this->assertStringContainsString('Marta Pujol Ferrer', (string) $b['details']);

        $this->post("/reserves/{$id}/confirma");
        $this->assertSame('confirmed', Db::first('SELECT status FROM bookings WHERE id = ?', [$id])['status']);
        $this->assertStringContainsString('no és reemborsable', $this->get("/reserves/{$id}/cancela")->body);
        $this->post("/reserves/{$id}/cancela");
        $this->assertSame('cancelled_with_charges', Db::first('SELECT status FROM bookings WHERE id = ?', [$id])['status']);

        // La segona vegada el formulari ja porta les dades desades.
        $this->assertStringContainsString('PAB123456', $this->get("/propostes/{$this->proposal}/vols/1/reserva")->body);
        $log = (string) @file_get_contents(\App\Core\Config::basePath('storage/logs/providers-' . date('Y-m-d') . '.log'));
        $this->assertStringNotContainsString('12345678Z', $log, 'el document mai arriba als registres');
    }

    public function testQuiHiVaLimitaLesCerquesILesReserves(): void
    {
        $offer = [
            'offer_id' => 'mock-flight-1', 'expires_at' => null, 'price_cents' => 20000, 'currency' => 'EUR', 'airline' => 'Vueling',
            'carriers' => [['code' => 'VY', 'name' => 'Vueling', 'logo' => 'https://evil.example/logo.png']],
            'stops' => 0, 'duration_min' => 95, 'category' => 'best',
            'legs' => [['from' => 'BCN', 'to' => 'LIS', 'departs_at' => '2027-01-28T08:00', 'arrives_at' => '2027-01-28T09:35', 'flight_number' => 'VY8460']],
            'return_legs' => [],
        ];
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [$offer], 'origins' => ['BCN']]), $this->proposal]);
        Db::query('INSERT INTO price_watches (family_id, proposal_id, user_id, threshold_pct, baseline_cents, is_active)
            SELECT family_id, id, (SELECT id FROM users WHERE email = ?), 10, 99900, 1 FROM proposals WHERE id = ?', ['anna@example.com', $this->proposal]);
        $this->loginAs('bernat@example.com'); // qualsevol membre
        $page = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString('id="qui-hi-va"', $page);
        $this->assertStringContainsString('Tota la família', $page);
        // Logotip d'un servidor no permès: no es carrega; es mostra el codi de la companyia.
        $this->assertStringNotContainsString('evil.example', $page);
        $this->assertStringContainsString('carrier-badge', $page);

        // Cap adult: no es desa.
        $this->assertRedirect($this->post("/propostes/{$this->proposal}/viatgers", ['travelers' => [$this->child]]), "/propostes/{$this->proposal}#qui-hi-va");
        $this->assertNull(Db::first('SELECT traveler_ids FROM proposals WHERE id = ?', [$this->proposal])['traveler_ids']);

        // Només la mare: la llista de vols es buida i la vigilància pren referència nova.
        $this->post("/propostes/{$this->proposal}/viatgers", ['travelers' => [$this->adult, 999999]]);
        $row = Db::first('SELECT traveler_ids, flights FROM proposals WHERE id = ?', [$this->proposal]);
        $this->assertSame([$this->adult], json_decode((string) $row['traveler_ids'], true));
        $this->assertNull($row['flights']);
        $this->assertSame(0, (int) Db::first('SELECT baseline_cents FROM price_watches WHERE proposal_id = ?', [$this->proposal])['baseline_cents']);
        $this->assertStringContainsString('1 viatger de 2', $this->get("/propostes/{$this->proposal}")->body);
        $p = \App\Core\FamilyContext::runAs((int) Db::first('SELECT family_id FROM proposals WHERE id = ?', [$this->proposal])['family_id'],
            fn (): array => (new \App\Services\Follow\PriceWatchService())->params((new \App\Repositories\Family\ProposalRepository())->find($this->proposal)));
        $this->assertSame([1, []], [$p['adults'], $p['ages']]);

        // Les habitacions es busquen per a 1 adult i la reserva de vol només demana la mare.
        $hotel = $this->hotelId();
        $this->get("/propostes/{$this->proposal}/hotels/{$hotel}");
        $rates = array_values(array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'hotelOffers'));
        $this->assertSame(1, $rates[count($rates) - 1][1][3]);
        $this->assertSame([], $rates[count($rates) - 1][1][4]);
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [$offer], 'origins' => ['BCN']]), $this->proposal]);
        $form = $this->get("/propostes/{$this->proposal}/vols/1/reserva")->body;
        $this->assertStringContainsString("pax[{$this->adult}][first_name]", $form);
        $this->assertStringNotContainsString("pax[{$this->child}][first_name]", $form);

        // Tota la família altra vegada: la nena (6 anys) pot volar sense document.
        $this->post("/propostes/{$this->proposal}/viatgers", ['travelers' => [$this->adult, $this->child]]);
        $this->assertNull(Db::first('SELECT traveler_ids FROM proposals WHERE id = ?', [$this->proposal])['traveler_ids']);
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [$offer], 'origins' => ['BCN']]), $this->proposal]);
        $this->assertStringContainsString('Els menors de 14 anys', $this->get("/propostes/{$this->proposal}/vols/1/reserva")->body);
        $childYear = (int) date('Y') - 6;
        $res = $this->post("/propostes/{$this->proposal}/vols/1/reserva", ['contact' => $this->holder(), 'pax' => [
            $this->adult => ['first_name' => 'Marta', 'last_name' => 'Pujol', 'birth_date' => '1985-02-10', 'gender' => 'F', 'nationality' => 'ES',
                'doc_type' => 'id_card', 'doc_number' => '12345678Z', 'doc_country' => 'ES', 'doc_expiry' => '2031-05-01'],
            $this->child => ['first_name' => 'Laia', 'last_name' => 'Pujol', 'birth_date' => "{$childYear}-04-15", 'gender' => 'F', 'nationality' => 'ES'],
        ]]);
        $id = (int) Db::first('SELECT MAX(id) AS id FROM bookings')['id'];
        $this->assertRedirect($res, "/reserves/{$id}/extres");
        $this->assertStringContainsString('"carriers"', (string) Db::first('SELECT details FROM bookings WHERE id = ?', [$id])['details']);
    }

    public function testLaFitxaDeLHotelMostraServeisIHabitacions(): void
    {
        $this->loginAs('anna@example.com');
        $hotel = $this->hotelId();
        $page = $this->get("/propostes/{$this->proposal}/hotels/{$hotel}");
        $this->assertSame(200, $page->status);
        foreach (['Serveis de l\'hotel', 'Piscina exterior', 'Entrada i sortida', '15:00', 'Informació important', 'Què inclou l\'habitació',
            'Televisor de pantalla plana', '28 m²', 'fins a 4 persones'] as $text) {
            $this->assertStringContainsString(e($text), $page->body, $text);
        }
        $this->assertStringContainsString('Fotos, habitacions i reserva', $this->get("/propostes/{$this->proposal}/hotels")->body);
        // La fitxa es desa a la memòria cau compartida: la segona visita no torna a preguntar al proveïdor.
        $this->get("/propostes/{$this->proposal}/hotels/{$hotel}");
        $details = array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'hotelDetails');
        $this->assertCount(1, $details);
        // Si la fitxa falla, les habitacions es poden reservar igualment.
        Db::query('DELETE FROM cache_hotels');
        MockBookingProvider::$failOn = ['hotelDetails' => 'unavailable'];
        $page = $this->get("/propostes/{$this->proposal}/hotels/{$hotel}");
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('name="offer_id"', $page->body);
        $this->assertStringNotContainsString('Piscina exterior', $page->body);
    }

    public function testTriaSeientsIMaletesAbansDePagar(): void
    {
        $offer = [
            'offer_id' => 'mock-flight-1', 'expires_at' => null, 'price_cents' => 41250, 'currency' => 'EUR', 'airline' => 'Vueling',
            'baggage' => [['type' => 'cabin', 'pieces' => 1, 'weight_kg' => 10.0, 'passenger_type' => null]],
            'stops' => 0, 'duration_min' => 95, 'category' => 'best',
            'legs' => [['from' => 'BCN', 'to' => 'LIS', 'departs_at' => '2027-01-28T08:00', 'arrives_at' => '2027-01-28T09:35', 'flight_number' => 'VY8460']],
            'return_legs' => [['from' => 'LIS', 'to' => 'BCN', 'departs_at' => '2027-01-30T18:00', 'arrives_at' => '2027-01-30T21:15', 'flight_number' => 'VY8461']],
        ];
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [$offer], 'origins' => ['BCN']]), $this->proposal]);
        $this->loginAs('anna@example.com');
        $form = $this->get("/propostes/{$this->proposal}/vols/1/reserva")->body;
        $this->assertStringContainsString('1 maleta de cabina · 10 kg', $form);
        $this->assertStringContainsString('podreu triar el seient', $form);
        $childYear = (int) date('Y') - 6;
        $this->post("/propostes/{$this->proposal}/vols/1/reserva", ['contact' => $this->holder(), 'pax' => [
            $this->adult => ['first_name' => 'Marta', 'last_name' => 'Pujol', 'birth_date' => '1985-02-10', 'gender' => 'F', 'nationality' => 'ES',
                'doc_type' => 'id_card', 'doc_number' => '12345678Z', 'doc_country' => 'ES', 'doc_expiry' => '2031-05-01'],
            $this->child => ['first_name' => 'Laia', 'last_name' => 'Pujol', 'birth_date' => "{$childYear}-04-15", 'gender' => 'F', 'nationality' => 'ES'],
        ]]);
        $id = (int) Db::first('SELECT MAX(id) AS id FROM bookings')['id'];
        $base = (int) Db::first('SELECT amount_cents FROM bookings WHERE id = ?', [$id])['amount_cents'];

        // Pantalla d'extres: plànol de seients de cada tram i passatger, maletes i altres serveis.
        $page = $this->get("/reserves/{$id}/extres");
        $this->assertSame(200, $page->status);
        foreach (['BCN → LIS', 'LIS → BCN', 'Marta Pujol', 'Laia Pujol', 'Plànol de seients', 'Seient 4C', '1 maleta facturada · 23 kg',
            'Embarcament prioritari', 'Més espai per a les cames'] as $text) {
            $this->assertStringContainsString(e($text), $page->body, $text);
        }
        $this->assertMatchesRegularExpression('/name="seat\[0\]\[0\]" value="24" class="seat-input" disabled/', $page->body, '5A està ocupat');
        $this->assertStringContainsString('Tria seients, maletes i extres', $this->get("/reserves/{$id}/pagament")->body);

        // El mateix seient per a dos passatgers, o un d'ocupat: no es desa res.
        $this->assertRedirect($this->post("/reserves/{$id}/extres", ['seat' => [0 => [0 => '0', 1 => '0']]]), "/reserves/{$id}/extres");
        $this->assertStringContainsString('ja l&apos;heu triat per a un altre passatger', $this->get("/reserves/{$id}/extres")->body);
        $this->post("/reserves/{$id}/extres", ['seat' => [0 => [0 => '24']]]);
        $this->assertStringContainsString('ja està ocupat', $this->get("/reserves/{$id}/extres")->body);
        $this->post("/reserves/{$id}/extres", ['bag' => [0 => [0 => [300 => '3']]]]);
        $this->assertSame([], array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'attachFlightServices'));

        // 4C (7,50 €) i 4B (5 €) a l'anada, 2 maletes de 23 kg (64 €) i embarcament prioritari a la tornada (6 €).
        $tx = (string) Db::first('SELECT transaction_id FROM bookings WHERE id = ?', [$id])['transaction_id'];
        $res = $this->post("/reserves/{$id}/extres", ['seat' => [0 => [0 => '20', 1 => '19']], 'bag' => [0 => [0 => [300 => '2', 301 => '0']]],
            'other' => [1 => [0 => ['305']]]]);
        $this->assertRedirect($res, "/reserves/{$id}/pagament");
        $attach = array_values(array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'attachFlightServices'));
        $this->assertSame(['S1-SEAT-4C', 'S1-BAG-23', 'S1-SEAT-4B', 'S2-PRIO'], $attach[0][1][1]);
        $b = Db::first('SELECT * FROM bookings WHERE id = ?', [$id]);
        $this->assertSame($base + 8250, (int) $b['amount_cents']);
        $this->assertNotSame($tx, $b['transaction_id'], 'es paga amb la transacció nova');
        $pay = $this->get("/reserves/{$id}/pagament")->body;
        $this->assertStringContainsString('Inclou aquests extres', $pay);
        $this->assertStringContainsString('2 × Maleta facturada · 23 kg', $pay);
        $this->assertStringContainsString('Canvia els extres', $pay);
        // La selecció es recorda en tornar a la pantalla d'extres; sense canvis no es torna a cridar Nuitee.
        $this->assertMatchesRegularExpression('/value="20" class="seat-input" checked/', $this->get("/reserves/{$id}/extres")->body);
        $this->post("/reserves/{$id}/extres", ['seat' => [0 => [0 => '20', 1 => '19']], 'bag' => [0 => [0 => [300 => '2']]], 'other' => [1 => [0 => ['305']]]]);
        $this->assertCount(1, array_filter(MockBookingProvider::$log, static fn (array $c): bool => $c[0] === 'attachFlightServices'));

        // Un seient que s'ocupa mentrestant: Nuitee ho diu i es torna a triar.
        MockBookingProvider::$failOn = ['attachFlightServices' => 'seat_taken'];
        $this->post("/reserves/{$id}/extres", ['seat' => [0 => [0 => '0']]]);
        $this->assertStringContainsString('ja no està lliure', $this->get("/reserves/{$id}/extres")->body);
        MockBookingProvider::$failOn = [];

        // Un cop pagada, a la reserva només queden els extres triats.
        $this->post("/reserves/{$id}/confirma");
        $b = Db::first('SELECT * FROM bookings WHERE id = ?', [$id]);
        $this->assertSame('confirmed', $b['status']);
        $details = json_decode((string) $b['details'], true);
        $this->assertSame(['lines'], array_keys($details['extras']));
        $this->assertCount(4, $details['extras']['lines']);
        $show = $this->get("/reserves/{$id}")->body;
        $this->assertStringContainsString('Seient 4C', $show);
        $this->assertStringContainsString('1 maleta de cabina · 10 kg', $show);
        $this->assertRedirect($this->get("/reserves/{$id}/extres"), "/reserves/{$id}/pagament");
    }

    public function testLaPaginaDePagamentRealTeLaCspDeNuitee(): void
    {
        $this->loginAs('anna@example.com');
        $id = $this->bookHotel();
        MockBookingProvider::$mode = 'sandbox';
        $res = $this->get("/reserves/{$id}/pagament");
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('payment-wrapper.liteapi.travel/dist/liteAPIPayment.js', $res->body);
        $this->assertStringContainsString('id="pagament-nuitee"', $res->body);
        $this->assertStringContainsString('data-public-key="sandbox"', $res->body);
        $this->assertStringContainsString('https://js.stripe.com', $res->headers['Content-Security-Policy'] ?? '');
        $this->assertStringContainsString('payment=(self', $res->headers['Permissions-Policy'] ?? '');
        $this->assertStringNotContainsString('<script>', $res->body, 'sense scripts en línia');
        // En mode real la confirmació només arriba per la tornada de Nuitee (GET), mai per un POST.
        $this->assertRedirect($this->post("/reserves/{$id}/confirma"), "/reserves/{$id}/pagament");
        $this->assertRedirect($this->get("/reserves/{$id}/confirma", ['redirect_status' => 'failed']), "/reserves/{$id}/pagament");
        $this->assertSame('pending_payment', Db::first('SELECT status FROM bookings WHERE id = ?', [$id])['status']);
    }

    public function testElsViatgesPassatsNoEsReserven(): void
    {
        Db::query('UPDATE proposals SET starts_on = ?, ends_on = ? WHERE id = ?', [
            (new \DateTimeImmutable('-5 days'))->format('Y-m-d'), (new \DateTimeImmutable('-3 days'))->format('Y-m-d'), $this->proposal]);
        $this->loginAs('anna@example.com');
        $this->assertSame(404, $this->get("/propostes/{$this->proposal}/hotels/" . $this->hotelId())->status);
        $this->assertSame(404, $this->get("/propostes/{$this->proposal}/hotels")->status);
        $this->assertStringNotContainsString("/propostes/{$this->proposal}/hotels/", $this->get("/propostes/{$this->proposal}")->body);
    }

    public function testElFormulariDeViatgerDesaLesDadesXifrades(): void
    {
        $this->loginAs('anna@example.com');
        $res = $this->post("/familia/viatgers/{$this->adult}", ['kind' => 'adult', 'display_name' => 'Mare', 'doc' => [
            'first_name' => 'Marta', 'last_name' => 'Pujol', 'doc_number' => 'X1234567L', 'nationality' => 'ES']]);
        $this->assertRedirect($res, '/familia');
        $stored = (string) Db::first('SELECT travel_doc FROM travelers WHERE id = ?', [$this->adult])['travel_doc'];
        $this->assertStringNotContainsString('X1234567L', $stored);
        $this->assertStringContainsString('X1234567L', $this->get("/familia/viatgers/{$this->adult}/edita")->body);

        $res = $this->post("/familia/viatgers/{$this->adult}", ['kind' => 'adult', 'display_name' => 'Mare', 'doc' => ['nationality' => 'Espanya']]);
        $this->assertRedirect($res, "/familia/viatgers/{$this->adult}/edita");
        $this->assertStringContainsString('codi de país de 2 lletres', $this->get("/familia/viatgers/{$this->adult}/edita")->body);

        $zip = $this->get('/familia/exporta');
        if ($zip->status === 200) {
            $this->assertStringNotContainsString('payment_secret', $zip->body);
        }
    }
}
