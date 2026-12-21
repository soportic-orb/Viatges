<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Rutes de 0.10.0 («Genial, ho farem!», moure, «m'agrada» i valoració): cap família no pot tocar les
 * propostes d'una altra ni moure-hi una proposta pròpia als períodes d'una altra.
 */
final class ProposalFeedbackIsolationTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
    }

    public function testUnaAltraFamiliaNoPotTocarLaProposta(): void
    {
        $before = Db::first('SELECT * FROM proposals WHERE id = ?', [$this->proposal]);
        $this->loginAs('pere@example.com');
        foreach (['ho-farem' => [], 'moure' => ['window_id' => (string) $this->vidalWindow], 'vota' => ['value' => '1'], 'fet' => ['rating' => '5']] as $action => $data) {
            $this->assertSame(404, $this->post("/propostes/{$this->proposal}/{$action}", $data)->status, $action);
        }
        Db::query('UPDATE proposals SET starts_on = CURDATE() - INTERVAL 3 DAY, ends_on = CURDATE() - INTERVAL 1 DAY WHERE id = ?', [$this->proposal]);
        $this->assertSame(404, $this->post("/propostes/{$this->proposal}/fet", ['rating' => '1'])->status);

        $after = Db::first('SELECT status, planned_at, proposal_run_id FROM proposals WHERE id = ?', [$this->proposal]);
        $this->assertSame([$before['status'], null, $before['proposal_run_id']], [$after['status'], $after['planned_at'], $after['proposal_run_id']]);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM votes')['n']);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM trips_done')['n']);
    }

    public function testNoEsPotMoureAUnPeriodeDUnaAltraFamilia(): void
    {
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$this->proposal}/moure", ['window_id' => (string) $this->vidalWindow]);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM proposal_runs WHERE availability_window_id = ? AND family_id = ?', [$this->vidalWindow, $this->soler])['n']);
        // Anna no té cap altre període propi: no se li ofereix moure-la (els d'una altra família no hi surten).
        $this->assertStringNotContainsString('id="moure-periode"', $this->get("/propostes/{$this->proposal}")->body);
    }
}
