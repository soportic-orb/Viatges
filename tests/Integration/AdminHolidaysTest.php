<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use Tests\HttpTestCase;

final class AdminHolidaysTest extends HttpTestCase
{
    public function testElSuperadminGestionaElsFestiusGenerals(): void
    {
        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('root@example.com');
        $page = $this->get('/admin/festius', ['any' => '2027']);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Divendres Sant', $page->body);

        $this->assertRedirect($this->post('/admin/festius', ['date' => '2028-01-01', 'name' => 'Cap d\'Any']), '/admin/festius?comunitat=CT&any=2028');
        $this->post('/admin/festius', ['date' => '2028-01-01', 'name' => 'Duplicat']);
        self::assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM holidays WHERE date = '2028-01-01'")['n']);

        // Cada comunitat té els seus (BOE): la mateixa data es pot afegir a una altra comunitat.
        $madrid = $this->get('/admin/festius', ['comunitat' => 'MD', 'any' => '2026'])->body;
        self::assertStringContainsString('Fiesta de la Comunidad de Madrid', $madrid);
        self::assertStringNotContainsString('Sant Esteve', $madrid);
        $this->assertRedirect($this->post('/admin/festius', ['region' => 'MD', 'date' => '2028-01-01', 'name' => 'Año Nuevo']), '/admin/festius?comunitat=MD&any=2028');
        self::assertSame(2, (int) Db::first("SELECT COUNT(*) AS n FROM holidays WHERE date = '2028-01-01'")['n']);
        self::assertSame(19, (int) Db::first("SELECT COUNT(DISTINCT region) AS n FROM holidays WHERE YEAR(date) = 2027")['n']);

        $id = (int) Db::first("SELECT id FROM holidays WHERE date = '2028-01-01'")['id'];
        $this->post("/admin/festius/{$id}/esborra");
        self::assertNull(Db::first('SELECT id FROM holidays WHERE id = ?', [$id]));
        $actions = array_column(Db::all('SELECT action FROM audit_log'), 'action');
        self::assertContains('holiday.created', $actions);
        self::assertContains('holiday.deleted', $actions);
    }

    public function testUnMembreNoHiTeAcces(): void
    {
        $f = $this->createFamily('Soler');
        $this->addMember($f, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->loginAs('anna@example.com');
        self::assertSame(403, $this->get('/admin/festius')->status);
        self::assertSame(403, $this->post('/admin/festius', ['date' => '2028-01-01', 'name' => 'X'])->status);
    }
}
