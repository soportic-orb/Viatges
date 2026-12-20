<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\PasswordResetService;
use App\Services\Auth\RateLimiter;

/**
 * Recuperació de contrasenya.
 */
final class PasswordController extends Controller
{
    public function showForgot(Request $request): Response
    {
        return $this->view('auth.forgot', ['title' => t('Has oblidat la contrasenya?')]);
    }

    public function forgot(Request $request): Response
    {
        $v = Validator::make($request->all(), ['email' => 'required|email|max:190'], ['email' => t('Correu')]);
        if ($v->fails()) {
            return $this->invalid('/contrasenya/oblidada', $v->errors(), $request->all());
        }
        $email = (string) $v->validated()['email'];
        $limiter = new RateLimiter();
        if (!$limiter->tooManyAttempts('reset', $email, $request->ip())) {
            $limiter->hit('reset', $email, $request->ip(), false);
            (new PasswordResetService())->request($email);
        }
        // Mateixa resposta sempre, per no revelar quins correus existeixen.
        return $this->redirect('/entrar', t('Si el correu és d\'un compte actiu, rebràs un enllaç per restablir la contrasenya. Caduca en una hora.'));
    }

    public function showReset(Request $request): Response
    {
        $token = (string) $request->param('token');
        if (!(new PasswordResetService())->isValid($token)) {
            return $this->view('auth.link-invalid', ['title' => t('Enllaç no vàlid')], 410);
        }
        return $this->view('auth.reset', ['title' => t('Nova contrasenya'), 'token' => $token]);
    }

    public function reset(Request $request): Response
    {
        $token = (string) $request->param('token');
        $back = '/contrasenya/restablir/' . rawurlencode($token);
        $v = Validator::make($request->all(), ['password' => 'required|confirmed'], ['password' => t('Contrasenya')]);
        $errors = $v->errors();
        if (!$v->fails() && ($policy = PasswordPolicy::check((string) $request->input('password'))) !== null) {
            $errors['password'] = $policy;
        }
        if ($errors !== []) {
            return $this->invalid($back, $errors);
        }
        try {
            (new PasswordResetService())->reset($token, (string) $request->input('password'));
        } catch (\RuntimeException $e) {
            return $this->view('auth.link-invalid', ['title' => t('Enllaç no vàlid')], 410);
        }
        return $this->redirect('/entrar', t('Contrasenya canviada. Ja pots entrar.'));
    }
}
