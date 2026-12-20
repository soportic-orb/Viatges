<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Repositories\FamilyTables;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * RGPD (F8): exportació de les dades de la família i esborrat definitiu.
 */
final class GdprTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
    }

    /** @return array<string, string> nom del fitxer => contingut */
    private function unzip(string $content): array
    {
        $file = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($file, $content);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file) === true, 'ZIP vàlid');
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $out[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($file);
        return $out;
    }

    public function testExportaTotesLesDadesDeLaFamiliaAmbContrasenya(): void
    {
        $this->loginAs('anna@example.com');
        $this->assertSame(200, $this->get('/familia/dades')->status);

        $res = $this->post('/familia/dades/exporta', ['export_password' => 'no és aquesta']);
        $this->assertRedirect($res, '/familia/dades');
        $this->assertNull(Db::first("SELECT id FROM audit_log WHERE action = 'family.exported'"));

        $res = $this->post('/familia/dades/exporta', ['export_password' => self::PASSWORD]);
        $this->assertSame(200, $res->status);
        $this->assertSame('application/zip', $res->headers['Content-Type']);
        $this->assertStringContainsString('attachment; filename="viatges-familia-soler-', $res->headers['Content-Disposition']);
        $this->assertSame('no-store', $res->headers['Cache-Control']);

        $files = $this->unzip($res->body);
        $this->assertArrayHasKey('LLEGEIX-ME.txt', $files);
        foreach (FamilyTables::ALL as $table) {
            $this->assertArrayHasKey("dades/{$table}.json", $files);
        }
        $all = implode("\n", $files);
        $this->assertStringContainsString('Nena Ulrica', $files['dades/travelers.json']);
        $this->assertStringContainsString('Nota privada Soler', $files['dades/availability_windows.json']);
        $this->assertNotSame('[]', $files['dades/proposals.json']);
        $family = json_decode($files['familia.json'], true);
        $this->assertSame('Família Soler', $family['family']['name']);
        $this->assertEqualsCanonicalizing(['anna@example.com', 'marc@example.com'], array_column($family['members'], 'email'));
        // Res d'altres famílies ni secrets.
        $this->assertStringNotContainsString('Nen Vidal', $all);
        $this->assertStringNotContainsString('pere@example.com', $all);
        $this->assertStringNotContainsString('password', $all);
        $this->assertStringNotContainsString('$argon2', $all);
        $this->assertNotNull(Db::first("SELECT id FROM audit_log WHERE action = 'family.exported' AND family_id = ?", [$this->soler]));
    }

    public function testNomesLAdministradorPotExportarOEsborrar(): void
    {
        $this->loginAs('marc@example.com');
        $this->assertSame(403, $this->get('/familia/dades')->status);
        $this->assertSame(403, $this->post('/familia/dades/exporta', ['export_password' => self::PASSWORD])->status);
        $this->assertSame(403, $this->post('/familia/dades/esborra', ['delete_password' => self::PASSWORD, 'confirm_name' => 'Família Soler'])->status);
        $this->assertNotNull(Db::first('SELECT id FROM families WHERE id = ?', [$this->soler]));
    }

    public function testEsborraLaFamiliaIElsComptesQueEsQuedenSenseFamilia(): void
    {
        // Vidal clona una proposta de Soler; Marc també és de la família Puig.
        $shareId = $this->shareWith((string) $this->vidal);
        $this->loginAs('pere@example.com');
        $this->post("/compartits/{$shareId}/clona", ['window_id' => (string) $this->vidalWindow]);
        $this->drainQueue();
        $this->post("/comparticions/{$shareId}/comentaris", ['body' => 'Comentari de Vidal']);
        $this->logout();
        $clone = Db::first('SELECT id FROM proposals WHERE family_id = ?', [$this->vidal]);
        $this->assertNotNull($clone);
        $marc = (int) Db::first('SELECT id FROM users WHERE email = ?', ['marc@example.com'])['id'];
        $anna = (int) Db::first('SELECT id FROM users WHERE email = ?', ['anna@example.com'])['id'];
        $this->addMember($this->puig, $marc, 'member');
        Db::query('UPDATE users SET last_family_id = ? WHERE id = ?', [$this->soler, $marc]);

        $this->loginAs('anna@example.com');
        $page = $this->get('/familia/dades')->body;
        $this->assertStringContainsString('Anna Soler', $page, 'avisa quins comptes s\'esborraran');
        $this->assertStringNotContainsString('Marc Soler', $page);

        // Sense el nom exacte o sense la contrasenya, no s'esborra res.
        $this->assertRedirect($this->post('/familia/dades/esborra', ['delete_password' => self::PASSWORD, 'confirm_name' => 'Soler']), '/familia/dades');
        $this->assertRedirect($this->post('/familia/dades/esborra', ['delete_password' => 'no', 'confirm_name' => 'Família Soler']), '/familia/dades');
        $this->assertNotNull(Db::first('SELECT id FROM families WHERE id = ?', [$this->soler]));

        $res = $this->post('/familia/dades/esborra', ['delete_password' => self::PASSWORD, 'confirm_name' => 'Família Soler']);
        $this->assertRedirect($res, '/entrar?compte=esborrat');
        $this->assertStringContainsString('han esborrat', $this->get('/entrar', ['compte' => 'esborrat'])->body);

        $this->assertNull(Db::first('SELECT id FROM families WHERE id = ?', [$this->soler]));
        foreach (FamilyTables::ALL as $table) {
            $this->assertSame(0, (int) Db::first("SELECT COUNT(*) AS n FROM `{$table}` WHERE family_id = ?", [$this->soler])['n'], $table);
        }
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM comments WHERE share_id = ?', [$shareId])['n'], 'el fil desapareix amb la compartició');
        // Anna només era de Soler: compte esborrat. Marc és de Puig: es queda, sense família anterior.
        $this->assertNull(Db::first('SELECT id FROM users WHERE id = ?', [$anna]));
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM sessions WHERE user_id = ?', [$anna])['n']);
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM login_attempts WHERE email = ?', ['anna@example.com'])['n']);
        $marcRow = Db::first('SELECT last_family_id FROM users WHERE id = ?', [$marc]);
        $this->assertNotNull($marcRow);
        $this->assertNull($marcRow['last_family_id']);
        // El clon de Vidal es queda, sense enllaç amb l'origen.
        $cloneRow = Db::first('SELECT origin_family_id, source_proposal_id FROM proposals WHERE id = ?', [$clone['id']]);
        $this->assertNull($cloneRow['origin_family_id']);
        $this->assertNull($cloneRow['source_proposal_id']);
        // Registre anonimitzat.
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM audit_log WHERE user_id = ? OR (family_id = ? AND (meta IS NOT NULL OR ip IS NOT NULL))', [$anna, $this->soler])['n']);
        $deleted = Db::first("SELECT user_id, family_id, target_id FROM audit_log WHERE action = 'family.deleted'");
        $this->assertSame($this->soler, (int) $deleted['target_id']);
        $this->assertNull($deleted['user_id']);

        // Marc pot entrar i treballar amb la família Puig.
        $this->loginAs('marc@example.com');
        $this->assertSame(200, $this->get('/')->status);
    }

    public function testQuiEsQuedaAmbAltraFamiliaSegueixConnectat(): void
    {
        $anna = (int) Db::first('SELECT id FROM users WHERE email = ?', ['anna@example.com'])['id'];
        $this->addMember($this->puig, $anna, 'member');
        $this->loginAs('anna@example.com');
        $this->post('/familia/activa', ['family_id' => (string) $this->soler]);
        $res = $this->post('/familia/dades/esborra', ['delete_password' => self::PASSWORD, 'confirm_name' => 'Família Soler']);
        $this->assertRedirect($res, '/');
        $this->assertNotNull(Db::first('SELECT id FROM users WHERE id = ?', [$anna]));
        // Marc no era de cap altra família: el seu compte s'ha esborrat.
        $this->assertNull(Db::first('SELECT id FROM users WHERE email = ?', ['marc@example.com']));
        $this->assertSame(200, $this->get('/')->status);
    }
}
