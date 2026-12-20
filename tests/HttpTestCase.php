<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\FamilyRepository;
use App\Repositories\UserRepository;

/**
 * Base per als tests HTTP: executa peticions contra el nucli conservant la sessió
 * entre peticions (com faria un navegador) i afegeix el token CSRF als POST.
 */
abstract class HttpTestCase extends DatabaseTestCase
{
    protected const PASSWORD = 'una frase prou llarga';

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        Auth::reset();
        App::setRouter(null);
        Mailer::fake();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Auth::reset();
        parent::tearDown();
    }

    /** @param array<string, mixed> $query */
    protected function get(string $path, array $query = []): Response
    {
        return $this->request(new Request('GET', $path, $query, [], [], ['REMOTE_ADDR' => '10.0.0.1']));
    }

    /** @param array<string, mixed> $data */
    protected function post(string $path, array $data = [], bool $withCsrf = true): Response
    {
        if ($withCsrf) {
            $data['_token'] = Csrf::token();
        }
        return $this->request(new Request('POST', $path, [], $data, [], ['REMOTE_ADDR' => '10.0.0.1']));
    }

    private function request(Request $request): Response
    {
        Auth::reset();
        FamilyContext::set(null);
        // Simula el pas a la petició següent: els missatges flash envelleixen a Session::start().
        return App::handle($request);
    }

    protected function createUser(string $email, string $name = 'Usuari', bool $superadmin = false, bool $active = true): int
    {
        $id = (new UserRepository())->create($email, $name, self::PASSWORD, $superadmin);
        if (!$active) {
            Db::query('UPDATE users SET is_active = 0 WHERE id = ?', [$id]);
        }
        return $id;
    }

    protected function createFamily(string $name): int
    {
        return (new FamilyRepository())->create($name, null);
    }

    protected function addMember(int $familyId, int $userId, string $role = 'member'): void
    {
        (new FamilyRepository())->addMember($familyId, $userId, $role);
    }

    protected function loginAs(string $email): Response
    {
        $res = $this->post('/entrar', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(302, $res->status, 'L\'inici de sessió hauria de redirigir');
        return $res;
    }

    protected function logout(): void
    {
        $_SESSION = [];
        Auth::reset();
    }

    protected function assertRedirect(Response $res, string $to): void
    {
        self::assertSame(302, $res->status, 'S\'esperava una redirecció. Cos: ' . mb_substr(strip_tags($res->body), 0, 300));
        self::assertSame($to, $res->headers['Location'] ?? null);
    }

    /** Extreu el token d'un enllaç del darrer correu enviat. */
    protected function tokenFromLastMail(string $pathPrefix): string
    {
        $mails = Mailer::sent();
        self::assertNotEmpty($mails, 'No s\'ha enviat cap correu');
        $last = end($mails);
        self::assertSame(1, preg_match('#' . preg_quote($pathPrefix, '#') . '([A-Za-z0-9_-]+)#', $last['html'], $m), 'El correu no conté l\'enllaç');
        return $m[1];
    }
}
