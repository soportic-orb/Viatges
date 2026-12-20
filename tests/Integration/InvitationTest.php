<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\Mailer;
use App\Core\Session;
use Tests\HttpTestCase;

final class InvitationTest extends HttpTestCase
{
    private int $familyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->familyId = $this->createFamily('Puig');
        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('root@example.com');
    }

    public function testCicleCompletDInvitacio(): void
    {
        $this->assertRedirect($this->post('/admin/invitacions', ['email' => 'Marta@Example.com', 'family_id' => (string) $this->familyId, 'role' => 'family_admin']), '/admin/invitacions');
        $mails = Mailer::sent();
        self::assertCount(1, $mails);
        self::assertSame('marta@example.com', $mails[0]['to']);
        self::assertStringContainsString('Puig', $mails[0]['html']);
        $token = $this->tokenFromLastMail('/invitacio/');

        // Al token només es desa el hash.
        self::assertNull(Db::first('SELECT id FROM invitations WHERE token_hash = ?', [$token]));

        $this->logout();
        self::assertSame(200, $this->get('/invitacio/' . $token)->status);

        // Contrasenya feble → error i sense compte.
        $this->assertRedirect($this->post('/invitacio/' . $token, ['name' => 'Marta', 'password' => 'curta', 'password_confirmation' => 'curta']), '/invitacio/' . $token);
        self::assertNull(Db::first("SELECT id FROM users WHERE email = 'marta@example.com'"));

        $this->assertRedirect($this->post('/invitacio/' . $token, ['name' => 'Marta', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]), '/');
        $user = Db::first("SELECT id, is_superadmin FROM users WHERE email = 'marta@example.com'");
        self::assertNotNull($user);
        self::assertSame(0, (int) $user['is_superadmin']);
        self::assertSame('family_admin', Db::first('SELECT role FROM family_user WHERE user_id = ?', [$user['id']])['role']);
        self::assertSame((int) $user['id'], Session::get('user_id'));
        self::assertSame($this->familyId, Session::get('active_family_id'));

        // L'enllaç és d'un sol ús.
        $this->logout();
        self::assertSame(410, $this->get('/invitacio/' . $token)->status);
        self::assertSame(410, $this->post('/invitacio/' . $token, ['name' => 'X', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->status);
    }

    public function testInvitacioCaducadaORevocada(): void
    {
        $this->post('/admin/invitacions', ['email' => 'a@example.com', 'family_id' => (string) $this->familyId, 'role' => 'member']);
        $caducat = $this->tokenFromLastMail('/invitacio/');
        Db::query("UPDATE invitations SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE email = 'a@example.com'");

        $this->post('/admin/invitacions', ['email' => 'b@example.com', 'family_id' => (string) $this->familyId, 'role' => 'member']);
        $revocat = $this->tokenFromLastMail('/invitacio/');
        $id = (int) Db::first("SELECT id FROM invitations WHERE email = 'b@example.com'")['id'];
        $this->post("/admin/invitacions/{$id}/revoca");

        $this->logout();
        self::assertSame(410, $this->get('/invitacio/' . $caducat)->status);
        self::assertSame(410, $this->get('/invitacio/' . $revocat)->status);
        self::assertSame(404, $this->get('/invitacio/token-amb-car@cters')->status);
    }

    public function testReenviarInvalidaElTokenAnterior(): void
    {
        $this->post('/admin/invitacions', ['email' => 'c@example.com', 'family_id' => (string) $this->familyId, 'role' => 'member']);
        $old = $this->tokenFromLastMail('/invitacio/');
        $id = (int) Db::first("SELECT id FROM invitations WHERE email = 'c@example.com'")['id'];
        $this->post("/admin/invitacions/{$id}/reenvia");
        $new = $this->tokenFromLastMail('/invitacio/');
        self::assertNotSame($old, $new);
        $this->logout();
        self::assertSame(410, $this->get('/invitacio/' . $old)->status);
        self::assertSame(200, $this->get('/invitacio/' . $new)->status);
    }

    public function testCorreuExistentSAfegeixDirectament(): void
    {
        $id = $this->createUser('pere@example.com', 'Pere');
        $this->post('/admin/invitacions', ['email' => 'pere@example.com', 'family_id' => (string) $this->familyId, 'role' => 'member']);
        self::assertSame('member', Db::first('SELECT role FROM family_user WHERE user_id = ? AND family_id = ?', [$id, $this->familyId])['role']);
        self::assertSame(0, (int) Db::first("SELECT COUNT(*) AS n FROM invitations WHERE email = 'pere@example.com'")['n']);
        self::assertStringContainsString('T\'han afegit', Mailer::sent()[0]['subject']);
    }

    public function testCalFamiliaOSuperadmin(): void
    {
        $this->assertRedirect($this->post('/admin/invitacions', ['email' => 'd@example.com', 'family_id' => '']), '/admin/invitacions');
        self::assertSame([], Mailer::sent());
        self::assertStringContainsString('Tria una família', $this->get('/admin/invitacions')->body);
    }

    public function testInvitacioDeSuperadminSenseFamilia(): void
    {
        $this->post('/admin/invitacions', ['email' => 'nou-root@example.com', 'family_id' => '', 'is_superadmin' => '1']);
        $token = $this->tokenFromLastMail('/invitacio/');
        $this->logout();
        $this->assertRedirect($this->post('/invitacio/' . $token, ['name' => 'Nou', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]), '/admin');
        self::assertSame(1, (int) Db::first("SELECT is_superadmin FROM users WHERE email = 'nou-root@example.com'")['is_superadmin']);
    }
}
