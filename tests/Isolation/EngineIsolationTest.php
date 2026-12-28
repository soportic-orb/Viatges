<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Config;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Providers\Ai\MockAiClient;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\ProposalRunRepository;
use App\Services\Engine\ComposeService;
use App\Services\Queue\Queue;
use Tests\HttpTestCase;

/**
 * Rutes del motor amb ids d'una altra família: 404, sense crear feines ni tocar dades.
 * Les feines del worker també queden limitades a la família de l'execució.
 */
final class EngineIsolationTest extends HttpTestCase
{
    private int $soler;
    private int $vidal;
    private int $run;
    private int $proposal;
    private int $window;

    protected function setUp(): void
    {
        parent::setUp();
        MockAiClient::reset();
        $this->soler = $this->createFamily('Soler');
        $this->vidal = $this->createFamily('Vidal');
        $this->addMember($this->soler, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->addMember($this->vidal, $this->createUser('pere@example.com', 'Pere'), 'family_admin');

        $this->loginAs('pere@example.com');
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nena Vidal', 'birth_month' => '5', 'birth_year' => (string) ((int) date('Y') - 6)]);
        $this->post('/familia/preferencies', ['origin_place' => 'Girona', 'budget_per_night' => '100', 'getaway_max' => '300',
            'trip_max_travel_hours' => '6', 'getaway_max_travel_hours' => '3', 'transport_modes' => ['train'], 'child_effort_level' => 'low',
            'child_effort_max_minutes' => '60']);
        $start = (new \DateTimeImmutable('+20 days'))->format('Y-m-d');
        $this->post('/calendari', ['starts_on' => $start, 'ends_on' => (new \DateTimeImmutable('+22 days'))->format('Y-m-d'), 'kind' => 'getaway']);
        $this->window = (int) Db::first('SELECT id FROM availability_windows')['id'];
        $this->post("/calendari/{$this->window}/propostes");
        $handlers = Config::get('jobs', []);
        while (($job = Queue::reserve('test')) !== null) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
        $this->logout();
        $this->run = (int) Db::first('SELECT id FROM proposal_runs')['id'];
        $this->proposal = (int) Db::first('SELECT id FROM proposals ORDER BY id LIMIT 1')['id'];
        $this->loginAs('anna@example.com');
    }

    private function snapshot(): string
    {
        return json_encode([Db::all('SELECT * FROM proposal_runs'), Db::all('SELECT * FROM proposals'), Db::all('SELECT * FROM proposal_items'),
            Db::all('SELECT id FROM jobs')], JSON_THROW_ON_ERROR);
    }

    public function testRutesDelMotorAmbIdsAliens(): void
    {
        $before = $this->snapshot();
        foreach ([
            "/propostes/execucions/{$this->run}", "/propostes/execucions/{$this->run}/estat",
            "/propostes/{$this->proposal}", "/propostes/{$this->proposal}/estat",
        ] as $path) {
            $this->assertSame(404, $this->get($path)->status, $path);
        }
        foreach (["/calendari/{$this->window}/propostes", "/propostes/{$this->proposal}/composa", "/propostes/{$this->proposal}/guarda",
            "/propostes/{$this->proposal}/descarta", "/propostes/{$this->proposal}/restaura", "/propostes/{$this->proposal}/vols"] as $path) {
            $this->assertSame(404, $this->post($path)->status, $path);
        }
        $this->assertSame($before, $this->snapshot());
        foreach ([['/', []], ['/escapades', []], ['/escapades', ['descartades' => '1']], ['/activitats', []]] as [$path, $query]) {
            $body = $this->get($path, $query)->body;
            $this->assertStringNotContainsString('/propostes/' . $this->proposal, $body, $path);
            $this->assertStringNotContainsString('Vidal', $body, $path);
        }
        $this->assertStringNotContainsString("/propostes/execucions/{$this->run}", $this->get('/calendari')->body);
    }

    public function testUnaFeinaNoPotTocarUnaAltraFamilia(): void
    {
        // Una feina amb la família equivocada no troba l'execució ni la proposta.
        $engineJob = new \App\Jobs\EngineJob();
        $this->assertSame(['run_id' => $this->run, 'next' => null],
            $engineJob->handle(0, ['run_id' => $this->run, 'family_id' => $this->soler, 'phase' => 'discover']));
        $this->assertFalse(FamilyContext::runAs($this->soler, fn (): bool => (new ComposeService())->compose($this->proposal)));
        $this->assertSame([], FamilyContext::runAs($this->soler, fn (): array => (new ProposalRepository())->all()));
        $this->assertNull(FamilyContext::runAs($this->soler, fn (): ?array => (new ProposalRunRepository())->find($this->run)));
        $this->assertSame('done', Db::first('SELECT status FROM proposal_runs WHERE id = ?', [$this->run])['status']);
    }
}
