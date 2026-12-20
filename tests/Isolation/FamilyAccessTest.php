<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use Tests\HttpTestCase;

/** Aïllament a nivell HTTP: ids manipulats a l'URL i al formulari. */
final class FamilyAccessTest extends HttpTestCase
{
    private int $soler;
    private int $vidal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->soler = $this->createFamily('Soler');
        $this->vidal = $this->createFamily('Vidal');
        $this->addMember($this->soler, $this->createUser('anna@example.com', 'Anna Soler'), 'family_admin');
        $this->addMember($this->vidal, $this->createUser('pere@example.com', 'Pere Vidal'), 'family_admin');
    }

    public function testNoEsPotActivarUnaFamiliaAliena(): void
    {
        $this->loginAs('anna@example.com');
        $before = $_SESSION['active_family_id'] ?? null;
        self::assertSame(404, $this->post('/familia/activa', ['family_id' => (string) $this->vidal])->status);
        self::assertSame($before, $_SESSION['active_family_id'] ?? null);

        // Una sessió manipulada amb una família aliena es corregeix a la següent petició.
        $_SESSION['active_family_id'] = $this->vidal;
        $body = $this->get('/familia')->body;
        self::assertStringContainsString('Anna Soler', $body);
        self::assertStringNotContainsString('Pere Vidal', $body);
        self::assertSame($this->soler, $_SESSION['active_family_id']);
    }

    public function testUsuariDeDuesFamiliesPotCanviarDeFamilia(): void
    {
        $id = (int) Db::first("SELECT id FROM users WHERE email = 'anna@example.com'")['id'];
        $this->addMember($this->vidal, $id, 'member');
        $this->loginAs('anna@example.com');
        $this->assertRedirect($this->post('/familia/activa', ['family_id' => (string) $this->vidal]), '/');
        $body = $this->get('/familia')->body;
        self::assertStringContainsString('Pere Vidal', $body);
        self::assertSame($this->vidal, (int) Db::first('SELECT last_family_id FROM users WHERE id = ?', [$id])['last_family_id']);
    }

    public function testUnMembreDonatDeBaixaPerdLAcces(): void
    {
        $this->loginAs('anna@example.com');
        self::assertSame(200, $this->get('/familia')->status);
        Db::query("DELETE FROM family_user WHERE family_id = ?", [$this->soler]);
        $this->assertRedirect($this->get('/familia'), '/sense-familia');
    }

    public function testUnMembreNoEntraALesPaginesDAdministracioDeFamilies(): void
    {
        $this->loginAs('pere@example.com');
        self::assertSame(403, $this->get('/admin/families/' . $this->soler)->status);
        self::assertSame(403, $this->post('/admin/families/' . $this->soler, ['name' => 'X', 'is_active' => '0'])->status);
        self::assertSame(1, (int) Db::first('SELECT is_active FROM families WHERE id = ?', [$this->soler])['is_active']);
    }

    public function testElSuperadminNoMembreNoVeuLesDadesDeLaFamilia(): void
    {
        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('root@example.com');
        self::assertSame(404, $this->post('/familia/activa', ['family_id' => (string) $this->soler])->status);
        $this->assertRedirect($this->get('/'), '/admin');
        $this->assertRedirect($this->get('/familia'), '/admin');
    }
}
