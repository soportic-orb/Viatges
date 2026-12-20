<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Services\Auth\RateLimiter;

/**
 * Inici i tancament de sessió.
 */
final class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        return $this->view('auth.login', ['title' => t('Entrar'), 'accountDeleted' => $request->query('compte') === 'esborrat']);
    }

    public function login(Request $request): Response
    {
        $v = Validator::make($request->all(), ['email' => 'required|email|max:190', 'password' => 'required|max:200'], ['email' => t('Correu'), 'password' => t('Contrasenya')]);
        if ($v->fails()) {
            return $this->invalid('/entrar', $v->errors(), $request->all());
        }
        $email = (string) $v->validated()['email'];
        $limiter = new RateLimiter();
        if ($limiter->tooManyAttempts('login', $email, $request->ip())) {
            return $this->invalid('/entrar', ['email' => t('Massa intents. Espera :minutes minuts i torna-ho a provar.', ['minutes' => RateLimiter::WINDOW_MINUTES])], ['email' => $email]);
        }
        $user = Auth::verify($email, (string) $request->input('password'));
        $limiter->hit('login', $email, $request->ip(), $user !== null);
        if ($user === null) {
            return $this->invalid('/entrar', ['email' => t('El correu o la contrasenya no són correctes.')], ['email' => $email]);
        }

        Auth::login($user);
        $intended = Session::get('intended');
        Session::forget('intended');
        // Només camins interns: res de «//», «/\» ni esquemes que el navegador podria llegir com un altre domini.
        $target = is_string($intended) && preg_match('#^/(?![/\\\\])[A-Za-z0-9/_\-?=&%.]*$#', $intended) ? $intended : '/';
        if (Session::get('active_family_id') === null && (int) $user['is_superadmin'] === 1 && $target === '/') {
            $target = '/admin';
        }
        return Response::redirect($target);
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        return Response::redirect('/entrar');
    }

    public function noFamily(Request $request): Response
    {
        return $this->view('auth.no-family', ['title' => t('Sense família')]);
    }
}
