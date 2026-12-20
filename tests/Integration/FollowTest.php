<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Core\Mailer;
use App\Repositories\Family\TripDoneRepository;
use App\Services\Follow\PriceWatchService;
use App\Services\Follow\WeeklyGetaways;
use App\Services\Providers\Providers;
use Tests\Fixtures\FakeHotelProvider;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Seguiment (F7): vigilància de preus i alertes, vots, viatges fets, escapades del divendres
 * i avisos de compartició i comentaris.
 */
final class FollowTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
    }

    /** Anna guarda la proposta i en vigila el preu amb el llindar indicat. */
    private function watch(int $threshold = 10): void
    {
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$this->proposal}/guarda");
        $this->assertRedirect($this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => (string) $threshold, 'back' => '/guardats']), '/guardats');
        $this->logout();
    }

    /** @return array<string, int> títol => preu de les opcions d'allotjament de la proposta */
    private function lodging(): array
    {
        $out = [];
        foreach (Db::all("SELECT title, price_cents FROM proposal_items WHERE proposal_id = ? AND kind = 'lodging' ORDER BY position", [$this->proposal]) as $r) {
            $out[(string) $r['title']] = (int) $r['price_cents'];
        }
        return $out;
    }

    private function mailsTo(string $email, string $subjectPart): int
    {
        return count(array_filter(Mailer::sent(), static fn (array $m): bool => $m['to'] === $email && str_contains($m['subject'], $subjectPart)));
    }

    public function testAvisaQuanElPreuBaixaElLlindarINomesUnCop(): void
    {
        $this->watch(10);
        $baseline = (int) Db::first('SELECT total_cents FROM proposals WHERE id = ?', [$this->proposal])['total_cents'];
        $watch = Db::first('SELECT * FROM price_watches WHERE proposal_id = ?', [$this->proposal]);
        $this->assertSame($baseline, (int) $watch['baseline_cents']);

        // Una baixada petita (per sota del llindar) no avisa.
        $lodging = $this->lodging();
        $included = (int) array_values($lodging)[0];
        $smallDrop = [array_key_first($lodging) => $included - 100] + $lodging;
        Providers::fake('hotels', new FakeHotelProvider($smallDrop));
        (new PriceWatchService())->runAll();
        $this->assertSame(0, $this->mailsTo('anna@example.com', 'Ha baixat el preu'));
        $this->assertSame($baseline - 100, (int) Db::first('SELECT total_cents FROM proposals WHERE id = ?', [$this->proposal])['total_cents']);
        $this->assertSame(-100, (int) Db::first('SELECT price_delta_cents FROM proposals WHERE id = ?', [$this->proposal])['price_delta_cents']);

        // Baixada de més del 10 % del total: avís a qui vigila (i només a ella).
        $drop = (int) ceil($baseline * 0.12);
        $big = [array_key_first($lodging) => $included - $drop] + $lodging;
        Providers::fake('hotels', new FakeHotelProvider($big));
        $result = (new PriceWatchService())->runAll();
        $this->assertSame(1, $result['alerts']);
        $this->assertSame(1, $this->mailsTo('anna@example.com', 'Ha baixat el preu'));
        $this->assertSame(0, $this->mailsTo('marc@example.com', 'Ha baixat el preu'));
        $mail = array_values(array_filter(Mailer::sent(), static fn (array $m): bool => str_contains($m['subject'], 'Ha baixat el preu')))[0];
        $this->assertStringContainsString("/propostes/{$this->proposal}", $mail['html']);

        // El mateix preu l'endemà no torna a avisar.
        Providers::fake('hotels', new FakeHotelProvider($big));
        (new PriceWatchService())->runAll();
        $this->assertSame(1, $this->mailsTo('anna@example.com', 'Ha baixat el preu'));

        // Historial: un total per comprovació, i surt a /guardats.
        $this->assertSame(3, (int) Db::first('SELECT COUNT(*) n FROM price_history WHERE proposal_id = ? AND item_id IS NULL', [$this->proposal])['n']);
        $this->loginAs('anna@example.com');
        $page = $this->get('/guardats')->body;
        $this->assertStringContainsString('3 consultes', $page);
        $this->assertStringContainsString('Deixa de vigilar', $page);
    }

    public function testAvisaSiLAllotjamentRecomanatJaNoEsDisponible(): void
    {
        $this->watch();
        $lodging = $this->lodging();
        $others = array_slice($lodging, 1, null, true); // l'opció recomanada (la primera) desapareix
        Providers::fake('hotels', new FakeHotelProvider($others));
        (new PriceWatchService())->runAll();
        $this->assertSame(1, $this->mailsTo('anna@example.com', 'Allotjament no disponible'));
        $this->assertSame('unavailable', Db::first("SELECT availability_status FROM proposal_items WHERE proposal_id = ? AND kind = 'lodging' AND position = 0",
            [$this->proposal])['availability_status']);
        Providers::fake('hotels', new FakeHotelProvider($others));
        (new PriceWatchService())->runAll();
        $this->assertSame(1, $this->mailsTo('anna@example.com', 'Allotjament no disponible'), 'només s\'avisa un cop');
    }

    public function testAmbPreusEstimatsNoAvisa(): void
    {
        $this->watch();
        Providers::fake('hotels', new FakeHotelProvider(null)); // el proveïdor falla
        (new PriceWatchService())->runAll();
        $this->assertSame([], array_filter(Mailer::sent(), static fn (array $m): bool => str_contains($m['subject'], 'preu') || str_contains($m['subject'], 'Allotjament')));
        $row = Db::first('SELECT is_estimate FROM price_history WHERE proposal_id = ? AND item_id IS NULL', [$this->proposal]);
        $this->assertSame(1, (int) $row['is_estimate']);
        $this->assertSame('unchecked', Db::first("SELECT availability_status FROM proposal_items WHERE proposal_id = ? AND kind = 'lodging' AND position = 0",
            [$this->proposal])['availability_status']);
    }

    public function testVigilanciaValidaIEsDesactiva(): void
    {
        $this->loginAs('anna@example.com');
        // Només propostes guardades.
        $this->assertSame(404, $this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => '10'])->status);
        $this->post("/propostes/{$this->proposal}/guarda");
        $this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => '95']);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM price_watches')['n']);
        $this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => '20']);
        $this->assertSame(20, (int) Db::first('SELECT threshold_pct FROM price_watches')['threshold_pct']);
        $this->post("/propostes/{$this->proposal}/deixa-de-vigilar");
        $this->assertSame(0, (int) Db::first('SELECT is_active FROM price_watches')['is_active']);
        $this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => '15']);
        $this->assertSame(1, (int) Db::first('SELECT is_active FROM price_watches')['is_active']);
        $this->logout();

        // Quan el viatge comença, la vigilància es desactiva sola.
        Db::query('UPDATE proposals SET starts_on = CURDATE() WHERE id = ?', [$this->proposal]);
        Providers::fake('hotels', new FakeHotelProvider($this->lodging()));
        $this->assertSame(0, (new PriceWatchService())->runAll()['checked']);
        $this->assertSame(0, (int) Db::first('SELECT is_active FROM price_watches')['is_active']);
    }

    public function testVotsDeLaFamilia(): void
    {
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$this->proposal}/guarda");
        $this->post("/propostes/{$this->proposal}/vota", ['value' => '1']);
        $this->logout();
        $this->loginAs('marc@example.com');
        $this->post("/propostes/{$this->proposal}/vota", ['value' => '-1']);
        $this->post("/propostes/{$this->proposal}/vota", ['value' => '1']); // canvia el vot
        $this->assertSame(2, (int) Db::first('SELECT SUM(value) s FROM votes WHERE proposal_id = ?', [$this->proposal])['s']);
        $this->post("/propostes/{$this->proposal}/vota", ['value' => '1']); // el mateix vot el retira
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM votes')['n']);
        $this->assertSame(404, $this->post("/propostes/{$this->proposal}/vota", ['value' => '5'])->status);
        $page = $this->get('/guardats');
        $this->assertSame(200, $page->status);
        $this->assertMatchesRegularExpression('/A favor <span class="font-bold">1<\/span>/', $page->body);
        $this->assertStringContainsString('aria-pressed="false"', $this->get("/propostes/{$this->proposal}")->body);
    }

    public function testViatgesFetsAlimentenLaDescoberta(): void
    {
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$this->proposal}/guarda");
        // Encara no ha començat: no es pot marcar com a fet.
        $this->assertSame(404, $this->post("/propostes/{$this->proposal}/fet", ['rating' => '5'])->status);
        Db::query('UPDATE proposals SET starts_on = CURDATE() - INTERVAL 10 DAY, ends_on = CURDATE() - INTERVAL 8 DAY WHERE id = ?', [$this->proposal]);
        $this->assertStringContainsString('Heu fet aquests viatges?', $this->get('/guardats')->body);
        $this->post("/propostes/{$this->proposal}/fet", ['rating' => '9']);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM trips_done')['n']);
        $this->assertRedirect($this->post("/propostes/{$this->proposal}/fet", ['rating' => '2', 'note' => 'Massa cotxes']), '/guardats#fets');
        $trip = Db::first('SELECT * FROM trips_done');
        $this->assertSame(2, (int) $trip['rating']);
        $page = $this->get('/guardats')->body;
        $this->assertStringContainsString('Massa cotxes', $page);
        $this->assertStringNotContainsString('Heu fet aquests viatges?', $page);

        $name = (string) $trip['destination_name'];
        $history = FamilyContext::runAs($this->soler, static fn (): array => (new TripDoneRepository())->history());
        $this->assertSame([$name], array_column($history['avoid'], 'name'), 'un viatge mal valorat no es torna a proposar');

        $this->post('/viatges-fets/' . (int) $trip['id'] . '/esborra');
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM trips_done')['n']);
    }

    public function testEscapadesDelDivendres(): void
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Madrid'));
        $this->loginAs('anna@example.com');
        $this->post('/familia/preferencies', $this->prefs('Girona') + ['getaway_weekly_email' => '1']);
        $this->post('/calendari', ['starts_on' => $today->modify('+3 days')->format('Y-m-d'), 'ends_on' => $today->modify('+5 days')->format('Y-m-d'), 'kind' => 'getaway']);
        $this->logout();

        $result = (new WeeklyGetaways())->runAll($today);
        $this->assertSame(1, $result['started']);
        $this->drainQueue();
        $this->assertSame(1, $this->mailsTo('anna@example.com', 'Idees per a l\'escapada'));
        $this->assertSame(1, $this->mailsTo('marc@example.com', 'Idees per a l\'escapada'));
        $this->assertSame(0, $this->mailsTo('pere@example.com', 'Idees per a l\'escapada'), 'Vidal no ho té activat');
        $mail = array_values(array_filter(Mailer::sent(), static fn (array $m): bool => $m['to'] === 'anna@example.com'))[0];
        $this->assertSame(3, substr_count($mail['html'], 'Mira el pla'));

        // La mateixa setmana no es torna a llançar; i amb propostes ja fetes, tampoc la setmana següent.
        $this->assertSame(0, (new WeeklyGetaways())->runAll($today)['started']);
        $this->assertSame(0, (new WeeklyGetaways())->runAll($today->modify('+1 day'))['started']);
    }

    public function testAvisosDeComparticioIComentaris(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $this->drainQueue();
        $this->assertSame(1, $this->mailsTo('pere@example.com', 'us ha compartit un viatge'));
        $this->assertSame(0, $this->mailsTo('jordi@example.com', 'us ha compartit'));

        // Compartir amb totes les famílies no envia correu a ningú.
        $before = count(Mailer::sent());
        $this->shareWith('totes');
        $this->drainQueue();
        $this->assertCount($before, Mailer::sent());

        // Comenta Vidal: s'avisa qui va compartir (Anna), no Marc.
        $this->loginAs('pere@example.com');
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Ens encanta, quin hotel triaríeu?']);
        $this->logout();
        $this->drainQueue();
        $this->assertSame(1, $this->mailsTo('anna@example.com', 'Comentari nou'));
        $this->assertSame(0, $this->mailsTo('marc@example.com', 'Comentari nou'));
        $mail = array_values(array_filter(Mailer::sent(), static fn (array $m): bool => $m['to'] === 'anna@example.com' && str_contains($m['subject'], 'Comentari')))[0];
        $this->assertStringContainsString('Els Vidal', $mail['html']);
        $this->assertStringNotContainsString('Pere', $mail['html'], 'l\'altra família només veu el nom visible de la família');

        // Respon Soler: s'avisa Pere (que havia comentat) i ningú de Soler.
        $this->loginAs('marc@example.com');
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'El primer, té piscina.']);
        $this->logout();
        $this->drainQueue();
        $this->assertSame(1, $this->mailsTo('pere@example.com', 'Comentari nou'));
        $this->assertSame(1, $this->mailsTo('anna@example.com', 'Comentari nou'));
        $this->assertSame(0, $this->mailsTo('marc@example.com', 'Comentari nou'));
    }
}
