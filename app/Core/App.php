<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Middleware\CheckMaintenance;
use App\Http\Middleware\SecurityHeaders;

/**
 * Nucli HTTP: arrencada, resolució de la ruta, cadena de middleware i gestió d'errors.
 */
final class App
{
    private static ?Router $router = null;
    private static string $currentPath = '/';

    /** Middleware global, en ordre d'execució. */
    private const GLOBAL_MIDDLEWARE = [
        SecurityHeaders::class,
        CheckMaintenance::class,
    ];

    public static function boot(string $basePath, ?string $envFile = '.env'): void
    {
        Config::load($basePath, $envFile);
        date_default_timezone_set((string) Config::get('app.timezone', 'Europe/Madrid'));
        mb_internal_encoding('UTF-8');
        setlocale(LC_ALL, 'ca_ES.UTF-8', 'ca_ES', 'C.UTF-8');
        error_reporting(E_ALL);
        ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            // Les funcions obsoletes (p. ex. en una versió nova de PHP) no han d'aturar cap feina:
            // es deixa constància al registre, un cop per missatge, i es continua.
            if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
                static $seen = [];
                $key = $message . '@' . $file . ':' . $line;
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    Logger::log('notice', 'Obsolet: ' . $message, ['file' => basename($file), 'line' => $line]);
                }
                return true;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }

    public static function router(): Router
    {
        if (self::$router === null) {
            $router = new Router();
            $routes = require Config::basePath('config/routes.php');
            $routes($router);
            self::$router = $router;
        }
        return self::$router;
    }

    public static function setRouter(?Router $router): void
    {
        self::$router = $router;
    }

    /** Camí de la petició en curs (per marcar l'element actiu de la navegació). */
    public static function currentPath(): string
    {
        return self::$currentPath;
    }

    public static function handle(Request $request): Response
    {
        self::$currentPath = $request->path;
        // Idioma del visitant; StartSession el substitueix pel de l'usuari si ha entrat.
        Lang::set(Lang::detect($request));
        $core = function (Request $request): Response {
            $match = self::router()->match($request->method, $request->path);
            if ($match === null) {
                throw new HttpException(404, 'Pàgina no trobada');
            }
            $request = $request->withRouteParams($match['params']);
            $handler = fn (Request $r): Response => self::callHandler($match['handler'], $r);
            return self::pipeline($match['middleware'], $handler)($request);
        };

        try {
            return self::pipeline(self::GLOBAL_MIDDLEWARE, $core)($request);
        } catch (\Throwable $e) {
            return (new SecurityHeaders())->handle($request, fn (): Response => self::renderError($e, $request));
        }
    }

    /**
     * @param list<string> $middleware
     * @param callable(Request): Response $core
     * @return callable(Request): Response
     */
    private static function pipeline(array $middleware, callable $core): callable
    {
        $next = $core;
        foreach (array_reverse($middleware) as $class) {
            $next = static function (Request $request) use ($class, $next): Response {
                /** @var Middleware $instance */
                $instance = new $class();
                return $instance->handle($request, $next);
            };
        }
        return $next;
    }

    private static function callHandler(mixed $handler, Request $request): Response
    {
        if (is_array($handler) && count($handler) === 2 && is_string($handler[0])) {
            $handler = [new $handler[0](), $handler[1]];
        }
        if (!is_callable($handler)) {
            throw new \LogicException('Controlador no vàlid');
        }
        $result = $handler($request);
        if (!$result instanceof Response) {
            throw new \LogicException('El controlador ha de retornar una Response');
        }
        return $result;
    }

    public static function renderError(\Throwable $e, Request $request): Response
    {
        $status = $e instanceof HttpException ? $e->status : 500;
        if ($status >= 500) {
            Logger::error($e->getMessage(), [
                'exception' => $e::class,
                'file' => $e->getFile() . ':' . $e->getLine(),
                'path' => $request->path,
            ]);
        }
        $message = match ($status) {
            403 => t('No tens permís per veure aquesta pàgina.'),
            404 => t('No hem trobat aquesta pàgina.'),
            405 => t('Aquesta acció no està permesa.'),
            419 => t('La sessió ha caducat. Torna a carregar la pàgina i prova-ho de nou.'),
            default => t('Hi ha hagut un error inesperat. Ja l\'hem registrat.'),
        };
        if ($request->wantsJson()) {
            return Response::json(['error' => $message], $status);
        }
        try {
            return View::page('errors.error', [
                'status' => $status,
                'message' => $message,
                'debug' => Config::get('app.debug') && $status >= 500 ? (string) $e : null,
            ], $status);
        } catch (\Throwable) {
            return new Response(e($message), $status);
        }
    }
}
