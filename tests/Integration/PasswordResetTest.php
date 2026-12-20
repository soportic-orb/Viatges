<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Mailer;
use App\Core\Session;
use App\Services\Queue\Queue;
use Tests\HttpTestCase;

final class PasswordResetTest extends HttpTestCase
{
    /** El correu s'envia des de la cua: processa les feines pendents. */
    private function drainQueue(): void
    {
        $handlers = Config::get('jobs', []);
        while (($job = Queue::reserve('test')) !== null) {
            Queue::complete((int) $job['id'], (new $handlers[$job['type']]())->handle((int) $job['id'], $job['payload']));
        }
    }

    public function testRecuperacioCompleta(): void
    {
        $this->addMember($this->createFamily('Vila'), $this->createUser('jordi@example.com', 'Jordi'));

        $this->assertRedirect($this->post('/contrasenya/oblidada', ['email' => 'jordi@example.com']), '/entrar');
        self::assertSame([], Mailer::sent(), 'La petició web no envia res: ho fa la cua');
        self::assertStringNotContainsString('jordi', (string) \App\Core\Db::first('SELECT payload FROM jobs')['payload']);
        $this->drainQueue();
        $token = $this->tokenFromLastMail('/contrasenya/restablir/');
        self::assertSame(200, $this->get('/contrasenya/restablir/' . $token)->status);

        $nova = 'una altra frase ben llarga';
        $this->assertRedirect($this->post('/contrasenya/restablir/' . $token, ['password' => $nova, 'password_confirmation' => 'diferent']), '/contrasenya/restablir/' . $token);
        $this->assertRedirect($this->post('/contrasenya/restablir/' . $token, ['password' => $nova, 'password_confirmation' => $nova]), '/entrar');

        // El token ja no serveix i la contrasenya antiga tampoc.
        self::assertSame(410, $this->get('/contrasenya/restablir/' . $token)->status);
        $this->post('/entrar', ['email' => 'jordi@example.com', 'password' => self::PASSWORD]);
        self::assertNull(Session::get('user_id'));
        $this->post('/entrar', ['email' => 'jordi@example.com', 'password' => $nova]);
        self::assertIsInt(Session::get('user_id'));
    }

    public function testCorreuDesconegutNoEnviaResIRespostaIdentica(): void
    {
        $this->createUser('existeix@example.com');
        $a = $this->post('/contrasenya/oblidada', ['email' => 'no-existeix@example.com']);
        $flashA = $this->get('/entrar')->body;
        $this->drainQueue();
        self::assertSame([], Mailer::sent());
        $b = $this->post('/contrasenya/oblidada', ['email' => 'existeix@example.com']);
        $flashB = $this->get('/entrar')->body;
        $this->drainQueue();
        self::assertCount(1, Mailer::sent());
        self::assertSame($a->headers['Location'], $b->headers['Location']);
        self::assertStringContainsString('Si el correu és d&apos;un compte actiu', $flashA);
        self::assertStringContainsString('Si el correu és d&apos;un compte actiu', $flashB);
    }

    public function testTokenCaducat(): void
    {
        $this->createUser('x@example.com');
        $this->post('/contrasenya/oblidada', ['email' => 'x@example.com']);
        $this->drainQueue();
        $token = $this->tokenFromLastMail('/contrasenya/restablir/');
        \App\Core\Db::query('UPDATE password_resets SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND');
        self::assertSame(410, $this->get('/contrasenya/restablir/' . $token)->status);
    }
}
