<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\Mailer;
use Tests\HttpTestCase;

final class FamilyMembersTest extends HttpTestCase
{
    private int $familyId;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->familyId = $this->createFamily('Soler');
        $this->adminId = $this->createUser('anna@example.com', 'Anna');
        $this->addMember($this->familyId, $this->adminId, 'family_admin');
        $this->loginAs('anna@example.com');
    }

    public function testConvidarUnAdultNou(): void
    {
        $res = $this->post('/familia/membres', ['email' => 'Nou@Example.com', 'role' => 'member']);
        $this->assertRedirect($res, '/familia#membres');
        $inv = Db::first('SELECT * FROM invitations');
        self::assertSame('nou@example.com', $inv['email']);
        self::assertSame($this->familyId, (int) $inv['family_id']);
        self::assertSame(0, (int) $inv['is_superadmin']);
        self::assertCount(1, Mailer::sent());
        self::assertStringContainsString('nou@example.com', $this->get('/familia')->body);
    }

    public function testUnCompteExistentHaDAcceptarAmbLaSevaContrasenya(): void
    {
        $existing = $this->createUser('marta@example.com', 'Marta');
        $this->post('/familia/membres', ['email' => 'marta@example.com', 'role' => 'family_admin']);
        // No s'afegeix directament: cal acceptar la invitació.
        self::assertNull(Db::first('SELECT role FROM family_user WHERE user_id = ?', [$existing]));
        $token = $this->tokenFromLastMail('/invitacio/');

        $this->logout();
        $page = $this->get('/invitacio/' . $token);
        self::assertStringContainsString('Ja tens un compte', $page->body);
        $this->post('/invitacio/' . $token, ['password' => 'incorrecta']);
        self::assertNull(Db::first('SELECT role FROM family_user WHERE user_id = ?', [$existing]));

        $this->assertRedirect($this->post('/invitacio/' . $token, ['password' => self::PASSWORD]), '/');
        self::assertSame('family_admin', Db::first('SELECT role FROM family_user WHERE user_id = ?', [$existing])['role']);
        self::assertSame($this->familyId, $_SESSION['active_family_id']);
        // L'enllaç és d'un sol ús.
        self::assertSame(410, $this->get('/invitacio/' . $token)->status);
    }

    public function testConvidarUnMembreActualNoFaRes(): void
    {
        $this->post('/familia/membres', ['email' => 'anna@example.com', 'role' => 'member']);
        self::assertNull(Db::first('SELECT id FROM invitations'));
        self::assertSame('family_admin', Db::first('SELECT role FROM family_user WHERE user_id = ?', [$this->adminId])['role']);
    }

    public function testCanviDeRolIBaixaAmbProteccioDelDarrerAdministrador(): void
    {
        $this->post("/familia/membres/{$this->adminId}/rol", ['role' => 'member']);
        self::assertSame('family_admin', Db::first('SELECT role FROM family_user WHERE user_id = ?', [$this->adminId])['role']);
        $this->post("/familia/membres/{$this->adminId}/baixa");
        self::assertNotNull(Db::first('SELECT role FROM family_user WHERE user_id = ?', [$this->adminId]));

        $pau = $this->createUser('pau@example.com', 'Pau');
        $this->addMember($this->familyId, $pau, 'member');
        $this->post('/familia/viatgers', ['kind' => 'adult', 'display_name' => 'Pau', 'user_id' => (string) $pau]);
        $this->post("/familia/membres/{$pau}/rol", ['role' => 'family_admin']);
        self::assertSame('family_admin', Db::first('SELECT role FROM family_user WHERE user_id = ?', [$pau])['role']);
        $this->post("/familia/membres/{$pau}/baixa");
        self::assertNull(Db::first('SELECT role FROM family_user WHERE user_id = ?', [$pau]));
        $traveler = Db::first('SELECT user_id, display_name FROM travelers');
        self::assertSame('Pau', $traveler['display_name'], 'El viatger es manté');
        self::assertNull($traveler['user_id'], 'però sense compte');
        self::assertContains('membership.removed', array_column(Db::all('SELECT action FROM audit_log'), 'action'));
    }

    public function testRevocarInvitacio(): void
    {
        $this->post('/familia/membres', ['email' => 'nou@example.com', 'role' => 'member']);
        $id = (int) Db::first('SELECT id FROM invitations')['id'];
        $this->post("/familia/invitacions/{$id}/revoca");
        self::assertNotNull(Db::first('SELECT revoked_at FROM invitations')['revoked_at']);
    }
}
