<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use Tests\HttpTestCase;

final class AdminTest extends HttpTestCase
{
    private int $rootId;
    private int $familyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rootId = $this->createUser('root@example.com', 'Root', true);
        $this->familyId = $this->createFamily('Soler');
        $this->addMember($this->familyId, $this->createUser('admin@example.com', 'Adm'), 'family_admin');
    }

    public function testNomesElSuperadminEntraAlPanell(): void
    {
        $this->loginAs('admin@example.com');
        foreach (['/admin', '/admin/families', '/admin/usuaris', '/admin/invitacions', '/admin/actualitzacions', '/admin/registre'] as $path) {
            self::assertSame(403, $this->get($path)->status, $path);
        }
        self::assertSame(403, $this->post('/admin/families', ['name' => 'Intrusa'])->status);
        self::assertSame(0, (int) Db::first("SELECT COUNT(*) AS n FROM families WHERE name = 'Intrusa'")['n']);

        $this->logout();
        $this->assertRedirect($this->get('/admin'), '/entrar');
    }

    public function testLesPaginesDelPanellCarreguen(): void
    {
        $this->loginAs('root@example.com');
        foreach (['/admin', '/admin/families', '/admin/families/nova', '/admin/families/' . $this->familyId, '/admin/families/' . $this->familyId . '/edita',
                  '/admin/usuaris', '/admin/usuaris/' . $this->rootId, '/admin/invitacions', '/admin/actualitzacions', '/admin/registre'] as $path) {
            self::assertSame(200, $this->get($path)->status, $path);
        }
        self::assertSame(404, $this->get('/admin/families/999999')->status);
    }

    public function testCrearEditarIDesactivarFamilia(): void
    {
        $this->loginAs('root@example.com');
        $res = $this->post('/admin/families', ['name' => 'Família Nova', 'share_display_name' => '', 'is_active' => '1']);
        $id = (int) Db::first("SELECT id FROM families WHERE name = 'Família Nova'")['id'];
        $this->assertRedirect($res, '/admin/families/' . $id);

        // Desactivar la família Soler: el seu administrador perd l'accés.
        $this->post('/admin/families/' . $this->familyId, ['name' => 'Soler', 'is_active' => '0']);
        $this->logout();
        $this->loginAs('admin@example.com');
        $this->assertRedirect($this->get('/'), '/sense-familia');

        $actions = array_column(Db::all('SELECT action FROM audit_log'), 'action');
        self::assertContains('family.created', $actions);
        self::assertContains('family.deactivated', $actions);
    }

    public function testCanviDeRolIBaixaDeMembre(): void
    {
        $this->loginAs('root@example.com');
        $userId = (int) Db::first("SELECT id FROM users WHERE email = 'admin@example.com'")['id'];
        $this->post("/admin/families/{$this->familyId}/membres/{$userId}", ['action' => 'member']);
        self::assertSame('member', Db::first('SELECT role FROM family_user WHERE user_id = ?', [$userId])['role']);
        $this->post("/admin/families/{$this->familyId}/membres/{$userId}", ['action' => 'remove']);
        self::assertNull(Db::first('SELECT role FROM family_user WHERE user_id = ?', [$userId]));
    }

    public function testProteccionsDelsSuperadmins(): void
    {
        $this->loginAs('root@example.com');
        // No es pot treure el rol a si mateix.
        $this->post('/admin/usuaris/' . $this->rootId, ['name' => 'Root', 'is_active' => '1', 'is_superadmin' => '0']);
        self::assertSame(1, (int) Db::first('SELECT is_superadmin FROM users WHERE id = ?', [$this->rootId])['is_superadmin']);

        // Desactivar un usuari tanca les seves sessions.
        $userId = (int) Db::first("SELECT id FROM users WHERE email = 'admin@example.com'")['id'];
        Db::query("INSERT INTO sessions (id, user_id, payload, last_activity) VALUES ('s1', ?, '', ?)", [$userId, time()]);
        $this->post('/admin/usuaris/' . $userId, ['name' => 'Adm', 'is_active' => '0', 'is_superadmin' => '0']);
        self::assertSame(0, (int) Db::first('SELECT is_active FROM users WHERE id = ?', [$userId])['is_active']);
        self::assertNull(Db::first("SELECT id FROM sessions WHERE id = 's1'"));
    }

    public function testElSuperadminNoVeuLesDadesPrivadesDeLesFamilies(): void
    {
        $this->loginAs('root@example.com');
        // No és membre de Soler: no la pot activar ni veure la seva àrea.
        self::assertSame(404, $this->post('/familia/activa', ['family_id' => (string) $this->familyId])->status);
        $this->assertRedirect($this->get('/familia'), '/admin');
    }

    public function testElSuperadminNoEsPotAfegirAUnaFamiliaAmbMembres(): void
    {
        $this->loginAs('root@example.com');
        $this->assertRedirect($this->post('/admin/invitacions', ['email' => 'ROOT@example.com', 'family_id' => (string) $this->familyId, 'role' => 'family_admin']), '/admin/invitacions');
        self::assertNull(Db::first('SELECT 1 FROM family_user m JOIN users u ON u.id = m.user_id WHERE u.email = ? AND m.family_id = ?', ['root@example.com', $this->familyId]));
        self::assertNull(Db::first('SELECT id FROM invitations WHERE email = ?', ['root@example.com']));
        // A una família nova i buida sí que es pot afegir (per posar-la en marxa).
        $empty = $this->createFamily('Família buida');
        $this->post('/admin/invitacions', ['email' => 'root@example.com', 'family_id' => (string) $empty, 'role' => 'family_admin']);
        self::assertNotNull(Db::first('SELECT 1 FROM family_user m JOIN users u ON u.id = m.user_id WHERE u.email = ? AND m.family_id = ?', ['root@example.com', $empty]));
    }

    public function testLlancarActualitzacioDemanaContrasenyaICreaUnaFeina(): void
    {
        $this->loginAs('root@example.com');
        $this->post('/admin/actualitzacions', ['ref' => 'v9.9.9', 'password' => 'incorrecta']);
        self::assertSame(0, (int) Db::first("SELECT COUNT(*) AS n FROM jobs WHERE type = 'ota.update'")['n']);

        $this->post('/admin/actualitzacions', ['ref' => 'no-es-un-tag', 'password' => self::PASSWORD]);
        self::assertSame(0, (int) Db::first("SELECT COUNT(*) AS n FROM jobs WHERE type = 'ota.update'")['n']);

        $this->assertRedirect($this->post('/admin/actualitzacions', ['ref' => 'v9.9.9', 'password' => self::PASSWORD]), '/admin/actualitzacions');
        $job = Db::first("SELECT payload, max_attempts FROM jobs WHERE type = 'ota.update'");
        self::assertSame(['ref' => 'v9.9.9', 'user_id' => $this->rootId], json_decode((string) $job['payload'], true));
        self::assertSame(1, (int) $job['max_attempts']);

        // No se'n pot programar una segona mentre n'hi ha una de pendent.
        $this->post('/admin/actualitzacions', ['ref' => 'v9.9.9', 'password' => self::PASSWORD]);
        self::assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM jobs WHERE type = 'ota.update'")['n']);
        self::assertContains('ota.requested', array_column(Db::all('SELECT action FROM audit_log'), 'action'));
    }
}
