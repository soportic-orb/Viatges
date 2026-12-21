<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Compartir entre famílies (F6): compartir, safata, comentaris per fil, revocar i clonar i recalcular.
 */
final class SharingTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        // Aquestes proves comproven compartir i clonar: sense les propostes automàtiques de les finestres.
        \App\Core\Config::set('engine.auto.enabled', false);
        $this->setUpSharing();
    }

    protected function tearDown(): void
    {
        \App\Core\Config::set('engine.auto.enabled', true);
        parent::tearDown();
    }

    public function testCompartirGuardaLaPropostaIApareixALaSafata(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $share = Db::first('SELECT * FROM shares WHERE id = ?', [$shareId]);
        $this->assertSame($this->soler, (int) $share['family_id']);
        $this->assertSame($this->vidal, (int) $share['target_family_id']);
        $this->assertSame('saved', Db::first('SELECT status FROM proposals WHERE id = ?', [$this->proposal])['status']);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM audit_log WHERE action = 'share.created' AND target_id = ?", [$shareId])['n']);

        // Tornar a compartir amb la mateixa família només actualitza els permisos.
        $this->loginAs('anna@example.com');
        $this->post("/propostes/{$this->proposal}/comparteix", ['target' => (string) $this->vidal]);
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM shares')['n']);
        $this->assertSame(0, (int) Db::first('SELECT can_clone FROM shares WHERE id = ?', [$shareId])['can_clone']);
        $detail = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString('Els Vidal', $detail);
        $this->assertStringContainsString("/comparticions/{$shareId}/revoca", $detail);
        $this->logout();

        $this->loginAs('pere@example.com');
        $inbox = $this->get('/compartits')->body;
        $this->assertStringContainsString("/compartits/{$shareId}", $inbox);
        $this->assertStringContainsString('De Família Soler', $inbox);
        $page = $this->get("/compartits/{$shareId}");
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('Preu de referència de Família Soler', $page->body);
        $this->assertStringNotContainsString('/clona', $page->body, 'sense permís de clonar no surt el formulari');
    }

    public function testValidacioIPermisosDeCompartir(): void
    {
        $this->loginAs('anna@example.com');
        // Ni la pròpia família ni una d'inexistent.
        foreach ([(string) $this->soler, '999999', ''] as $target) {
            $this->post("/propostes/{$this->proposal}/comparteix", ['target' => $target]);
        }
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM shares')['n']);
        // Una família desactivada no és destinatària.
        Db::query('UPDATE families SET is_active = 0 WHERE id = ?', [$this->puig]);
        $this->post("/propostes/{$this->proposal}/comparteix", ['target' => (string) $this->puig]);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM shares')['n']);
        $this->logout();

        // Un membre que no és family_admin no pot compartir ni revocar.
        $this->loginAs('marc@example.com');
        $this->assertSame(403, $this->post("/propostes/{$this->proposal}/comparteix", ['target' => (string) $this->vidal])->status);
        $this->logout();
        $shareId = $this->shareWith((string) $this->vidal);
        $this->loginAs('marc@example.com');
        $this->assertSame(403, $this->post("/comparticions/{$shareId}/revoca")->status);
        $this->assertStringNotContainsString('<dialog', $this->get("/propostes/{$this->proposal}")->body);
    }

    public function testCompartirAmbTotesLesFamilies(): void
    {
        $shareId = $this->shareWith('totes');
        $this->assertNull(Db::first('SELECT target_family_id FROM shares WHERE id = ?', [$shareId])['target_family_id']);
        foreach (['pere@example.com', 'jordi@example.com'] as $email) {
            $this->loginAs($email);
            $this->assertSame(200, $this->get("/compartits/{$shareId}")->status, $email);
            $this->logout();
        }
        // La família propietària no la veu a la safata d'entrada.
        $this->loginAs('anna@example.com');
        $this->assertSame(404, $this->get("/compartits/{$shareId}")->status);
    }

    public function testComentarisPerFilSenseNomsDeLAltraFamilia(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $this->loginAs('pere@example.com');
        $this->assertRedirect($this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Hi aneu amb cotxe?']), "/compartits/{$shareId}#comentaris");
        $this->logout();

        $this->loginAs('anna@example.com');
        $detail = $this->get("/propostes/{$this->proposal}")->body;
        $this->assertStringContainsString('Hi aneu amb cotxe?', $detail);
        $this->assertStringContainsString('Els Vidal', $detail);
        $this->assertStringNotContainsString('Pere', $detail, 'de l\'altra família només surt el nom visible de la família');
        $this->assertRedirect($this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Sí, i el tren també va bé.']), "/propostes/{$this->proposal}#fil-{$shareId}");
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => '']);
        $this->assertSame(2, (int) Db::first('SELECT COUNT(*) n FROM comments')['n']);
        $this->logout();

        $this->loginAs('pere@example.com');
        $page = $this->get("/compartits/{$shareId}")->body;
        $this->assertStringContainsString('Sí, i el tren també va bé.', $page);
        $this->assertStringNotContainsString('Anna', $page);
        // Només l'autor esborra el seu comentari.
        $annaComment = (int) Db::first('SELECT id FROM comments WHERE family_id = ?', [$this->soler])['id'];
        $pereComment = (int) Db::first('SELECT id FROM comments WHERE family_id = ?', [$this->vidal])['id'];
        $this->assertSame(404, $this->post("/comentaris/{$annaComment}/esborra")->status);
        $this->post("/comentaris/{$pereComment}/esborra", ['back' => "/compartits/{$shareId}"]);
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) n FROM comments')['n']);
    }

    public function testSensePermisDeComentarNiDeClonar(): void
    {
        $shareId = $this->shareWith((string) $this->vidal, false, false);
        $this->loginAs('pere@example.com');
        $page = $this->get("/compartits/{$shareId}")->body;
        $this->assertStringNotContainsString("/comparticions/{$shareId}/comentaris", $page);
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Hola'])->status);
        $this->assertSame(404, $this->post("/compartits/{$shareId}/clona", ['window_id' => (string) $this->vidalWindow])->status);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM comments')['n']);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) n FROM proposals WHERE family_id = ?', [$this->vidal])['n']);
    }

    public function testRevocarTallaLAccesDeSeguida(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $this->loginAs('anna@example.com');
        $this->assertRedirect($this->post("/comparticions/{$shareId}/revoca", ['back' => '/compartits']), '/compartits');
        $this->assertNotNull(Db::first('SELECT revoked_at FROM shares WHERE id = ?', [$shareId])['revoked_at']);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM audit_log WHERE action = 'share.revoked'")['n']);
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/revoca")->status, 'no es revoca dues vegades');
        $this->logout();

        $this->loginAs('pere@example.com');
        $this->assertStringNotContainsString("/compartits/{$shareId}", $this->get('/compartits')->body);
        $this->assertSame(404, $this->get("/compartits/{$shareId}")->status);
        $this->assertSame(404, $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Hola'])->status);
        $this->assertSame(404, $this->post("/compartits/{$shareId}/clona", ['window_id' => (string) $this->vidalWindow])->status);
    }

    public function testClonarRecalculaAmbLesDadesDeLaFamiliaQueClona(): void
    {
        $shareId = $this->shareWith((string) $this->vidal);
        $source = Db::first('SELECT * FROM proposals WHERE id = ?', [$this->proposal]);
        $sourceItems = Db::all('SELECT * FROM proposal_items WHERE proposal_id = ? ORDER BY id', [$this->proposal]);
        $claudeCalls = (int) Db::first("SELECT COUNT(*) n FROM api_usage WHERE provider = 'claude'")['n'];

        $this->loginAs('pere@example.com');
        // Una finestra d'una altra família no serveix.
        $sorerWindow = (int) Db::first('SELECT id FROM availability_windows WHERE family_id = ?', [$this->soler])['id'];
        $runsBefore = (int) Db::first('SELECT COUNT(*) n FROM proposal_runs WHERE family_id = ?', [$this->vidal])['n'];
        $this->post("/compartits/{$shareId}/clona", ['window_id' => (string) $sorerWindow]);
        $this->assertSame($runsBefore, (int) Db::first('SELECT COUNT(*) n FROM proposal_runs WHERE family_id = ?', [$this->vidal])['n']);

        $res = $this->post("/compartits/{$shareId}/clona", ['window_id' => (string) $this->vidalWindow]);
        $this->assertSame(302, $res->status);
        $runId = (int) basename((string) $res->headers['Location']);
        $this->drainQueue();

        $run = Db::first('SELECT * FROM proposal_runs WHERE id = ?', [$runId]);
        $this->assertSame($this->vidal, (int) $run['family_id']);
        $this->assertSame('done', $run['status'], (string) $run['error']);
        $clone = Db::first('SELECT * FROM proposals WHERE family_id = ?', [$this->vidal]);
        $this->assertNotNull($clone);
        $this->assertSame($source['destination_key'], $clone['destination_key']);
        $this->assertSame($this->proposal, (int) $clone['source_proposal_id']);
        $this->assertSame($this->soler, (int) $clone['origin_family_id']);
        $this->assertSame('saved', $clone['status']);
        $window = Db::first('SELECT * FROM availability_windows WHERE id = ?', [$this->vidalWindow]);
        $this->assertSame($window['starts_on'], $clone['starts_on'], 'amb les dates de la família que clona');
        $this->assertSame('none', $clone['compose_status'], 'el pla es redacta en obrir-la, per a les edats pròpies');
        $this->assertSame($claudeCalls, (int) Db::first("SELECT COUNT(*) n FROM api_usage WHERE provider = 'claude'")['n'], 'clonar no fa servir la descoberta');

        // La proposta original i les seves línies no canvien.
        $this->assertEquals($source, Db::first('SELECT * FROM proposals WHERE id = ?', [$this->proposal]));
        $this->assertEquals($sourceItems, Db::all('SELECT * FROM proposal_items WHERE proposal_id = ? ORDER BY id', [$this->proposal]));
        $this->assertGreaterThan(0, (int) Db::first('SELECT COUNT(*) n FROM proposal_items WHERE proposal_id = ? AND family_id = ?', [$clone['id'], $this->vidal])['n']);

        $detail = $this->get('/propostes/' . $clone['id'])->body;
        $this->assertStringContainsString('compartida per Família Soler', $detail);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) n FROM audit_log WHERE action = 'share.cloned'")['n']);
    }
}
