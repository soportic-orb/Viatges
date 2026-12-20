<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use App\Core\FamilyContext;
use App\Repositories\Family\PriceHistoryRepository;
use App\Repositories\Family\PriceWatchRepository;
use App\Repositories\Family\VoteRepository;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Aïllament del seguiment (F7): una família no pot vigilar, votar, marcar com a feta ni veure el
 * seguiment d'una proposta d'una altra família, encara que la tingui compartida.
 */
final class FollowIsolationTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
    }

    public function testUnaAltraFamiliaNoPotTocarElSeguiment(): void
    {
        $this->shareWith((string) $this->vidal); // compartida i guardada: tot i així, el seguiment és privat
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => '10']);
        $this->post("/propostes/{$this->proposal}/vota", ['value' => '1']);
        Db::query('UPDATE proposals SET starts_on = CURDATE() - INTERVAL 5 DAY, ends_on = CURDATE() - INTERVAL 3 DAY WHERE id = ?', [$this->proposal]);
        $this->post("/propostes/{$this->proposal}/fet", ['rating' => '4', 'note' => 'Nota privada del viatge']);
        $tripId = (int) Db::first('SELECT id FROM trips_done')['id'];
        Db::query('UPDATE proposals SET starts_on = CURDATE() + INTERVAL 40 DAY, ends_on = CURDATE() + INTERVAL 42 DAY WHERE id = ?', [$this->proposal]);
        $this->logout();

        foreach (['pere@example.com', 'jordi@example.com'] as $email) {
            $this->loginAs($email);
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => '10'])->status);
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/deixa-de-vigilar")->status);
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/vota", ['value' => '-1'])->status);
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/fet", ['rating' => '1'])->status);
            $this->assertSame(404, $this->post("/viatges-fets/{$tripId}/esborra")->status);
            $page = $this->get('/guardats');
            $this->assertSame(200, $page->status);
            $this->assertStringNotContainsString("/propostes/{$this->proposal}", $page->body);
            $this->assertStringNotContainsString('Nota privada del viatge', $page->body);
            $this->logout();
        }
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM price_watches WHERE is_active = 1')['n']);
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM votes')['n']);
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM trips_done')['n']);

        // La vista compartida no mostra ni vots ni vigilància de la família propietària.
        $this->loginAs('pere@example.com');
        $shared = $this->get('/compartits/' . (int) Db::first('SELECT id FROM shares')['id'])->body;
        $this->assertStringNotContainsString('/vota', $shared);
        $this->assertStringNotContainsString('/vigila', $shared);
    }

    public function testElsRepositorisNomesVeuenLaFamiliaActiva(): void
    {
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$this->proposal}/guarda");
        $this->post("/propostes/{$this->proposal}/vigila", ['threshold_pct' => '10']);
        $this->post("/propostes/{$this->proposal}/vota", ['value' => '1']);
        $this->logout();
        $anna = (int) Db::first("SELECT id FROM users WHERE email = 'anna@example.com'")['id'];

        FamilyContext::runAs($this->vidal, function () use ($anna): void {
            $this->assertNull((new PriceWatchRepository())->forUser($this->proposal, $anna));
            $this->assertSame([], (new PriceWatchRepository())->proposalsToCheck('2000-01-01'));
            $this->assertSame([], (new PriceHistoryRepository())->totals($this->proposal));
            $this->assertSame(['up' => 0, 'down' => 0, 'mine' => 0], (new VoteRepository())->summary([$this->proposal], $anna)[$this->proposal]);
        });
        FamilyContext::runAs($this->soler, function () use ($anna): void {
            $this->assertNotNull((new PriceWatchRepository())->forUser($this->proposal, $anna));
            $this->assertSame(1, (new VoteRepository())->summary([$this->proposal], $anna)[$this->proposal]['up']);
        });
    }
}
