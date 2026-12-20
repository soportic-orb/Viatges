<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Services\Auth\InvitationService;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\RateLimiter;

/**
 * Acceptació d'una invitació: la persona tria el seu nom i la seva contrasenya.
 */
final class InvitationController extends Controller
{
    public function show(Request $request): Response
    {
        $token = (string) $request->param('token');
        $inv = (new InvitationService())->findValid($token);
        if ($inv === null) {
            return $this->view('auth.link-invalid', ['title' => t('Invitació no vàlida')], 410);
        }
        return $this->view('auth.invitation', [
            'title' => t('Invitació'),
            'token' => $token,
            'invitation' => $inv,
            'existing' => (new UserRepository())->findByEmail((string) $inv['email']) !== null,
        ]);
    }

    public function accept(Request $request): Response
    {
        $token = (string) $request->param('token');
        $service = new InvitationService();
        $inv = $service->findValid($token);
        if ($inv === null) {
            return $this->view('auth.link-invalid', ['title' => t('Invitació no vàlida')], 410);
        }
        $back = '/invitacio/' . rawurlencode($token);
        if ((new UserRepository())->findByEmail((string) $inv['email']) !== null) {
            return $this->acceptWithExistingAccount($request, $service, $inv, $token, $back);
        }
        $v = Validator::make($request->all(), ['name' => 'required|max:120', 'password' => 'required|confirmed'], ['name' => t('Nom'), 'password' => t('Contrasenya')]);
        $errors = $v->errors();
        if (!isset($errors['password']) && ($policy = PasswordPolicy::check((string) $request->input('password'), (string) $inv['email'])) !== null) {
            $errors['password'] = $policy;
        }
        if ($errors !== []) {
            return $this->invalid($back, $errors, $request->all());
        }
        try {
            $user = $service->accept($token, (string) $v->validated()['name'], (string) $request->input('password'));
        } catch (\RuntimeException $e) {
            return $this->invalid($back, ['name' => $e->getMessage()], $request->all());
        }
        Auth::logout();
        \App\Core\Session::start($request);
        Auth::login($user);
        return $this->redirect((int) $user['is_superadmin'] === 1 && $inv['family_id'] === null ? '/admin' : '/', t('Benvingut/da a Viatges!'));
    }

    /**
     * El correu ja té compte: la persona confirma amb la seva contrasenya que vol unir-se a la família.
     *
     * @param array<string, mixed> $inv
     */
    private function acceptWithExistingAccount(Request $request, InvitationService $service, array $inv, string $token, string $back): Response
    {
        $email = (string) $inv['email'];
        $limiter = new RateLimiter();
        if ($limiter->tooManyAttempts('login', $email, $request->ip())) {
            return $this->invalid($back, ['password' => t('Massa intents. Espera :minutes minuts i torna-ho a provar.', ['minutes' => RateLimiter::WINDOW_MINUTES])]);
        }
        $user = Auth::verify($email, (string) $request->input('password', ''));
        $limiter->hit('login', $email, $request->ip(), $user !== null);
        if ($user === null) {
            return $this->invalid($back, ['password' => t('La contrasenya no és correcta.')]);
        }
        try {
            $user = $service->acceptExisting($token, (int) $user['id']);
        } catch (\RuntimeException $e) {
            return $this->invalid($back, ['password' => $e->getMessage()]);
        }
        Auth::logout();
        \App\Core\Session::start($request);
        Auth::login($user);
        if ($inv['family_id'] !== null) {
            \App\Core\Session::put('active_family_id', (int) $inv['family_id']);
            (new UserRepository())->setLastFamily((int) $user['id'], (int) $inv['family_id']);
        }
        return $this->redirect('/', t('T\'has unit a la família.'));
    }
}
