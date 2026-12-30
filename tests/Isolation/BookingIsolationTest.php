<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Providers\Booking\MockBookingProvider;
use App\Repositories\Family\BookingRepository;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Aïllament de les reserves (0.18.0): una família no pot veure, pagar, confirmar, cancel·lar ni anul·lar les
 * reserves d'una altra, ni reservar sobre les seves propostes, encara que les tingui compartides.
 */
final class BookingIsolationTest extends HttpTestCase
{
    use SharingScenario;

    private int $booking;

    protected function setUp(): void
    {
        parent::setUp();
        MockBookingProvider::reset();
        $this->setUpSharing();
        $row = Db::first("SELECT proposal_id, JSON_UNQUOTE(JSON_EXTRACT(data, '$.hotel_id')) AS h FROM proposal_items
            WHERE kind = 'lodging' AND family_id = ? AND JSON_EXTRACT(data, '$.hotel_id') IS NOT NULL ORDER BY id LIMIT 1", [$this->soler]);
        $this->proposal = (int) $row['proposal_id'];
        Db::query('UPDATE proposals SET flights = ? WHERE id = ?', [json_encode(['offers' => [[
            'offer_id' => 'mock-flight-1', 'expires_at' => null, 'price_cents' => 30000, 'currency' => 'EUR', 'airline' => 'Vueling',
            'stops' => 0, 'legs' => [], 'return_legs' => []]]]), $this->proposal]);

        $this->loginAs('marc@example.com');
        $page = $this->get("/propostes/{$this->proposal}/hotels/{$row['h']}");
        preg_match('/name="offer_id" value="([^"]+)"/', $page->body, $m);
        $this->post("/propostes/{$this->proposal}/hotels/{$row['h']}", ['offer_id' => $m[1], 'holder' => [
            'first_name' => 'Marc', 'last_name' => 'Soler', 'email' => 'marc@example.com', 'phone_prefix' => '34', 'phone' => '600111222']]);
        $this->booking = (int) Db::first('SELECT id FROM bookings')['id'];
        $this->post("/reserves/{$this->booking}/confirma");
        $this->assertSame('confirmed', Db::first('SELECT status FROM bookings WHERE id = ?', [$this->booking])['status']);
        $this->logout();
    }

    public function testUnaAltraFamiliaNoVeuNiTocaLesReserves(): void
    {
        $this->shareWith((string) $this->vidal);
        $hotel = (string) Db::first("SELECT JSON_UNQUOTE(JSON_EXTRACT(data, '$.hotel_id')) AS h FROM proposal_items
            WHERE proposal_id = ? AND kind = 'lodging' AND JSON_EXTRACT(data, '$.hotel_id') IS NOT NULL LIMIT 1", [$this->proposal])['h'];
        $calls = count(MockBookingProvider::$log);
        foreach (['pere@example.com', 'jordi@example.com'] as $email) {
            $this->loginAs($email);
            $id = $this->booking;
            $this->assertSame(404, $this->get("/reserves/{$id}")->status);
            $this->assertSame(404, $this->get("/reserves/{$id}/pagament")->status);
            $this->assertSame(404, $this->get("/reserves/{$id}/extres")->status);
            $this->assertSame(404, $this->post("/reserves/{$id}/extres", ['seat' => [[0]]])->status);
            $this->assertSame(404, $this->get("/reserves/{$id}/confirma")->status);
            $this->assertSame(404, $this->post("/reserves/{$id}/confirma")->status);
            $this->assertSame(404, $this->get("/reserves/{$id}/cancela")->status);
            $this->assertSame(404, $this->post("/reserves/{$id}/cancela")->status);
            $this->assertSame(404, $this->post("/reserves/{$id}/anula")->status);
            $this->assertSame(404, $this->get("/propostes/{$this->proposal}/hotels")->status);
            $this->assertSame(404, $this->get("/propostes/{$this->proposal}/hotels/{$hotel}")->status);
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/hotels/{$hotel}", ['offer_id' => 'x'])->status);
            $this->assertSame(404, $this->get("/propostes/{$this->proposal}/vols/1")->status);
            $this->assertSame(404, $this->get("/propostes/{$this->proposal}/vols/1/reserva")->status);
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/vols/1/reserva", ['pax' => []])->status);
            // «Qui hi va» (0.19.0): ni amb els ids dels viatgers de l'altra família.
            $theirs = array_map(static fn (array $r): int => (int) $r['id'], Db::all('SELECT id FROM travelers WHERE family_id = ?', [$this->soler]));
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/viatgers", ['travelers' => $theirs])->status);
            $list = $this->get('/reserves');
            $this->assertSame(200, $list->status);
            $this->assertStringNotContainsString("/reserves/{$id}", $list->body);
            $this->logout();
        }
        $this->assertSame($calls, count(MockBookingProvider::$log), 'cap crida a Nuitee des d\'una altra família');
        $this->assertSame('confirmed', Db::first('SELECT status FROM bookings WHERE id = ?', [$this->booking])['status']);
        $this->assertNull(Db::first('SELECT traveler_ids FROM proposals WHERE id = ?', [$this->proposal])['traveler_ids']);

        // La vista compartida no mostra cap botó de reserva ni les reserves de la família propietària.
        $this->loginAs('pere@example.com');
        $shared = $this->get('/compartits/' . (int) Db::first('SELECT id FROM shares')['id'])->body;
        $this->assertStringNotContainsString('/reserves/', $shared);
        $this->assertStringNotContainsString('/reserva"', $shared);
    }

    public function testElRepositoriNomesVeuLaFamiliaActiva(): void
    {
        FamilyContext::runAs($this->vidal, function (): void {
            $repo = new BookingRepository();
            $this->assertNull($repo->find($this->booking));
            $this->assertSame([], $repo->forProposal($this->proposal));
            $this->assertSame(['upcoming' => [], 'past' => []], $repo->history());
        });
        FamilyContext::runAs($this->soler, function (): void {
            $this->assertNotNull((new BookingRepository())->find($this->booking));
        });
    }
}
