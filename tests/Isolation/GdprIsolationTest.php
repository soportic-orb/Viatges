<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use Tests\HttpTestCase;
use Tests\Support\SharingScenario;

/**
 * Aïllament de l'exportació i l'esborrat RGPD (F8): sempre actuen sobre la família activa de la sessió.
 * Cap paràmetre del formulari no permet triar una altra família.
 */
final class GdprIsolationTest extends HttpTestCase
{
    use SharingScenario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSharing();
    }

    public function testLExportacioNomesConteLaFamiliaActiva(): void
    {
        $this->loginAs('pere@example.com');
        $res = $this->post('/familia/dades/exporta', ['export_password' => self::PASSWORD, 'family_id' => (string) $this->soler]);
        $this->assertSame(200, $res->status);
        $file = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($file, $res->body);
        $zip = new \ZipArchive();
        $zip->open($file);
        $all = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $all .= (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($file);
        $this->assertStringContainsString('Nen Vidal', $all);
        foreach (['Nena Ulrica', 'Nota privada Soler', 'anna@example.com', 'Família Soler'] as $private) {
            $this->assertStringNotContainsString($private, $all);
        }
    }

    public function testLEsborratNomesAfectaLaFamiliaActiva(): void
    {
        $sizes = static fn (int $f): int => (int) Db::first('SELECT COUNT(*) AS n FROM proposals WHERE family_id = ?', [$f])['n']
            + (int) Db::first('SELECT COUNT(*) AS n FROM travelers WHERE family_id = ?', [$f])['n'];
        $soler = $sizes($this->soler);
        $this->assertGreaterThan(0, $soler);

        $this->loginAs('pere@example.com');
        // Ni amb el nom d'una altra família ni amb el seu id.
        $this->post('/familia/dades/esborra', ['delete_password' => self::PASSWORD, 'confirm_name' => 'Família Soler', 'family_id' => (string) $this->soler]);
        $this->assertNotNull(Db::first('SELECT id FROM families WHERE id = ?', [$this->vidal]));
        $this->assertSame($soler, $sizes($this->soler));

        $this->post('/familia/dades/esborra', ['delete_password' => self::PASSWORD, 'confirm_name' => 'Família Vidal', 'family_id' => (string) $this->soler]);
        $this->assertNull(Db::first('SELECT id FROM families WHERE id = ?', [$this->vidal]));
        $this->assertNotNull(Db::first('SELECT id FROM families WHERE id = ?', [$this->soler]));
        $this->assertSame($soler, $sizes($this->soler));
        $this->assertNotNull(Db::first('SELECT id FROM users WHERE email = ?', ['anna@example.com']));
    }

    public function testElSuperadminNoPotEsborrarUnaFamiliaDeLaQualNoEsMembre(): void
    {
        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('root@example.com');
        $this->assertNotSame(200, $this->post('/familia/dades/exporta', ['export_password' => self::PASSWORD])->status);
        $this->post('/familia/dades/esborra', ['delete_password' => self::PASSWORD, 'confirm_name' => 'Família Soler']);
        $this->assertNotNull(Db::first('SELECT id FROM families WHERE id = ?', [$this->soler]));
    }
}
