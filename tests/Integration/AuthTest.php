<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Core\Session;
use Tests\HttpTestCase;

final class AuthTest extends HttpTestCase
{
    private int $familyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->familyId = $this->createFamily('Garcia');
        $this->addMember($this->familyId, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
    }

    public function testVisitantEsRedirigeixAEntrarIDespresTornaOnVolia(): void
    {
        $this->assertRedirect($this->get('/familia'), '/entrar');
        $this->assertRedirect($this->loginAs('anna@example.com'), '/familia');
        $page = $this->get('/familia');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Garcia', $page->body);
    }

    public function testIniciDeSessioCorrecteRegeneraLaSessioIFixaLaFamilia(): void
    {
        $_SESSION['_csrf'] = 'token-antic';
        $this->assertRedirect($this->loginAs('ANNA@example.com'), '/');
        self::assertIsInt(Session::get('user_id'));
        self::assertSame($this->familyId, Session::get('active_family_id'));
        self::assertNotSame('token-antic', $_SESSION['_csrf'] ?? null, 'El token CSRF es renova en iniciar sessió');
        self::assertStringContainsString('Hola, <em>Anna</em>', $this->get('/')->body);
    }

    public function testCredencialsIncorrectesDonenElMateixMissatge(): void
    {
        $this->assertRedirect($this->post('/entrar', ['email' => 'anna@example.com', 'password' => 'incorrecta!!']), '/entrar');
        $msg1 = $this->get('/entrar')->body;
        $this->assertRedirect($this->post('/entrar', ['email' => 'ningu@example.com', 'password' => 'incorrecta!!']), '/entrar');
        $msg2 = $this->get('/entrar')->body;
        self::assertStringContainsString('El correu o la contrasenya no són correctes.', $msg1);
        self::assertStringContainsString('El correu o la contrasenya no són correctes.', $msg2);
        self::assertNull(Session::get('user_id'));
    }

    public function testLimitDIntents(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/entrar', ['email' => 'anna@example.com', 'password' => 'incorrecta!!']);
        }
        // Ara ni amb la contrasenya bona.
        $this->assertRedirect($this->post('/entrar', ['email' => 'anna@example.com', 'password' => self::PASSWORD]), '/entrar');
        self::assertNull(Session::get('user_id'));
        self::assertStringContainsString('Massa intents', $this->get('/entrar')->body);
    }

    public function testIntentsDesDUnaAltraIpNoBloquegenElCompte(): void
    {
        // Algú altre prova contrasenyes des de fora: el compte no queda bloquejat per a la seva titular.
        for ($i = 0; $i < 5; $i++) {
            Db::query("INSERT INTO login_attempts (scope, email, ip, success, attempted_at) VALUES ('login', 'anna@example.com', '203.0.113.9', 0, UTC_TIMESTAMP())");
        }
        $this->post('/entrar', ['email' => 'anna@example.com', 'password' => self::PASSWORD]);
        self::assertNotNull(Session::get('user_id'));
    }

    public function testUsuariDesactivatNoPotEntrarINiMantenirLaSessio(): void
    {
        $this->loginAs('anna@example.com');
        self::assertSame(200, $this->get('/')->status);
        Db::query("UPDATE users SET is_active = 0 WHERE email = 'anna@example.com'");
        $this->assertRedirect($this->get('/'), '/entrar');
        $this->logout();
        $this->assertRedirect($this->post('/entrar', ['email' => 'anna@example.com', 'password' => self::PASSWORD]), '/entrar');
        self::assertNull(Session::get('user_id'));
    }

    public function testTancarSessio(): void
    {
        $this->loginAs('anna@example.com');
        $this->assertRedirect($this->post('/sortir'), '/entrar');
        $this->assertRedirect($this->get('/'), '/entrar');
    }

    public function testSortirSenseTokenCsrfNoFunciona(): void
    {
        $this->loginAs('anna@example.com');
        self::assertSame(419, $this->post('/sortir', [], false)->status);
    }

    public function testUsuariSenseFamiliaISuperadminSenseFamilia(): void
    {
        $this->createUser('sola@example.com', 'Sola');
        $this->loginAs('sola@example.com');
        $this->assertRedirect($this->get('/'), '/sense-familia');
        self::assertSame(200, $this->get('/sense-familia')->status);

        $this->logout();
        $this->createUser('root@example.com', 'Root', true);
        $this->assertRedirect($this->loginAs('root@example.com'), '/admin');
        $this->assertRedirect($this->get('/'), '/admin');
    }

    public function testLesContrasenyesEsDesenAmbArgon2id(): void
    {
        $hash = (string) Db::first("SELECT password_hash FROM users WHERE email = 'anna@example.com'")['password_hash'];
        self::assertStringStartsWith('$argon2id$', $hash);
    }
}
