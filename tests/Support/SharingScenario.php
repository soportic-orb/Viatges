<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Config;
use App\Core\Db;
use App\Providers\Ai\MockAiClient;
use App\Providers\Mock;
use App\Services\Ai\AiService;
use App\Services\Providers\Providers;
use App\Services\Queue\Queue;

/**
 * Tres famílies per provar la compartició: Soler (propietària, amb una proposta), Vidal (destinatària)
 * i Puig (tercera, sense accés). Per a classes que estenen Tests\HttpTestCase.
 */
trait SharingScenario
{
    protected int $soler;
    protected int $vidal;
    protected int $puig;
    protected int $proposal;
    protected int $vidalWindow;

    protected function setUpSharing(): void
    {
        MockAiClient::reset();
        AiService::fake(null);
        Providers::reset();
        Mock::resetCounters();

        $this->soler = $this->createFamily('Família Soler');
        $this->vidal = $this->createFamily('Família Vidal');
        $this->puig = $this->createFamily('Família Puig');
        Db::query("UPDATE families SET share_display_name = 'Els Vidal' WHERE id = ?", [$this->vidal]);
        $this->addMember($this->soler, $this->createUser('anna@example.com', 'Anna Soler'), 'family_admin');
        $this->addMember($this->soler, $this->createUser('marc@example.com', 'Marc Soler'), 'member');
        $this->addMember($this->vidal, $this->createUser('pere@example.com', 'Pere Vidal'), 'family_admin');
        $this->addMember($this->puig, $this->createUser('jordi@example.com', 'Jordi Puig'), 'family_admin');

        // Soler: dades privades que mai han d'arribar a una altra família.
        $this->loginAs('anna@example.com');
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nena Ulrica', 'birth_month' => '4', 'birth_year' => (string) ((int) date('Y') - 6)]);
        $this->post('/familia/preferencies', $this->prefs('Girona'));
        $start = (new \DateTimeImmutable('+40 days'))->format('Y-m-d');
        $this->post('/calendari', ['starts_on' => $start, 'ends_on' => (new \DateTimeImmutable('+42 days'))->format('Y-m-d'), 'kind' => 'getaway',
            'note' => 'Nota privada Soler']);
        $window = (int) Db::first('SELECT id FROM availability_windows WHERE family_id = ?', [$this->soler])['id'];
        $this->post("/calendari/{$window}/propostes");
        $this->drainQueue();
        $this->proposal = (int) Db::first('SELECT id FROM proposals WHERE family_id = ? ORDER BY score DESC LIMIT 1', [$this->soler])['id'];
        $this->get("/propostes/{$this->proposal}"); // encua la composició del pla
        $this->drainQueue();
        $this->logout();

        // Vidal: dates pròpies per clonar.
        $this->loginAs('pere@example.com');
        $this->post('/familia/viatgers', ['kind' => 'child', 'display_name' => 'Nen Vidal', 'birth_month' => '9', 'birth_year' => (string) ((int) date('Y') - 9)]);
        $this->post('/familia/preferencies', $this->prefs('Girona'));
        $this->post('/calendari', ['starts_on' => (new \DateTimeImmutable('+60 days'))->format('Y-m-d'),
            'ends_on' => (new \DateTimeImmutable('+62 days'))->format('Y-m-d'), 'kind' => 'getaway']);
        $this->vidalWindow = (int) Db::first('SELECT id FROM availability_windows WHERE family_id = ?', [$this->vidal])['id'];
        $this->logout();
    }

    /** @return array<string, mixed> */
    private function prefs(string $place): array
    {
        return ['origin_place' => $place, 'budget_per_night' => '150', 'getaway_max' => '400', 'trip_max_travel_hours' => '8',
            'getaway_max_travel_hours' => '3', 'transport_modes' => ['train', 'car'], 'trip_types' => ['beach'],
            'child_effort_level' => 'medium', 'child_effort_max_minutes' => '90'];
    }

    protected function drainQueue(): void
    {
        $handlers = Config::get('jobs', []);
        while (($job = Queue::reserve('test')) !== null) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
    }

    /** Anna (admin de Soler) comparteix la proposta i torna l'id de la compartició. */
    protected function shareWith(string $target, bool $clone = true, bool $comment = true): int
    {
        $this->loginAs('anna@example.com');
        $data = ['target' => $target];
        if ($clone) {
            $data['can_clone'] = '1';
        }
        if ($comment) {
            $data['can_comment'] = '1';
        }
        $this->assertRedirect($this->post("/propostes/{$this->proposal}/comparteix", $data), "/propostes/{$this->proposal}#compartir");
        $this->logout();
        return (int) Db::first('SELECT id FROM shares ORDER BY id DESC LIMIT 1')['id'];
    }
}
