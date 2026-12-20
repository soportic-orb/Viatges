<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\Auth\InvitationService;
use App\Services\Auth\PasswordPolicy;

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
            return $this->view('auth.link-invalid', ['title' => 'Invitació no vàlida'], 410);
        }
        return $this->view('auth.invitation', ['title' => 'Invitació', 'token' => $token, 'invitation' => $inv]);
    }

    public function accept(Request $request): Response
    {
        $token = (string) $request->param('token');
        $service = new InvitationService();
        $inv = $service->findValid($token);
        if ($inv === null) {
            return $this->view('auth.link-invalid', ['title' => 'Invitació no vàlida'], 410);
        }
        $back = '/invitacio/' . rawurlencode($token);
        $v = Validator::make($request->all(), ['name' => 'required|max:120', 'password' => 'required|confirmed'], ['name' => 'Nom', 'password' => 'Contrasenya']);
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
        return $this->redirect((int) $user['is_superadmin'] === 1 && $inv['family_id'] === null ? '/admin' : '/', 'Benvingut/da a Viatges!');
    }
}
