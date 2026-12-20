<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Accés a la sessió. Cookies HttpOnly, Secure (si HTTPS) i SameSite=Lax.
 */
final class Session
{
    public static function start(Request $request): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            // Tests i scripts: sessió en memòria (sense cookies ni BD).
            $_SESSION ??= [];
            self::ageFlash();
            return;
        }
        $lifetime = (int) Config::get('app.session.lifetime', 1209600);
        session_set_save_handler(new DatabaseSessionHandler($lifetime), true);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        session_name((string) Config::get('app.session.name', 'viatges_sid'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        self::ageFlash();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Regenera l'ID de sessió (en iniciar sessió o canviar de família). */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        // El token CSRF es renova amb la sessió.
        unset($_SESSION['_csrf']);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /** Missatge que només es mostra a la petició següent. */
    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash']['new'][$key] = $value;
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        return $_SESSION['_flash']['old'][$key] ?? $default;
    }

    /** Errors de validació i valors antics per tornar a mostrar un formulari. */
    public static function flashInput(array $errors, array $old): void
    {
        unset($old['password'], $old['password_confirmation'], $old['current_password'], $old['_token']);
        self::flash('_errors', $errors);
        self::flash('_old', $old);
    }

    private static function ageFlash(): void
    {
        $_SESSION['_flash'] = ['old' => $_SESSION['_flash']['new'] ?? [], 'new' => []];
    }
}
