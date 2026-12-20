<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

/**
 * Utilitats comunes dels controladors.
 */
abstract class Controller
{
    /** @param array<string, mixed> $data */
    protected function view(string $name, array $data = [], int $status = 200): Response
    {
        return View::page($name, $data, $status);
    }

    protected function redirect(string $url, ?string $status = null): Response
    {
        if ($status !== null) {
            Session::flash('status', $status);
        }
        return Response::redirect($url);
    }

    /**
     * Torna al formulari amb errors i els valors enviats.
     *
     * @param array<string, string> $errors
     * @param array<string, mixed> $old
     */
    protected function invalid(string $url, array $errors, array $old = []): Response
    {
        Session::flashInput($errors, $old);
        return Response::redirect($url);
    }

    protected function notFound(): never
    {
        throw new HttpException(404);
    }

    /** Converteix un paràmetre de ruta en enter positiu o 404. */
    protected function intParam(?string $value): int
    {
        if ($value === null || !ctype_digit($value) || (int) $value < 1) {
            $this->notFound();
        }
        return (int) $value;
    }

    /**
     * Filtra una llista enviada des d'un grup de caselles amb les claus permeses
     * (es manté l'ordre del catàleg i es descarten valors desconeguts).
     *
     * @param array<string, string> $allowed clau => etiqueta
     * @return list<string>
     */
    protected function pickList(mixed $input, array $allowed): array
    {
        $values = is_array($input) ? array_map('strval', array_filter($input, 'is_scalar')) : [];
        return array_values(array_filter(array_keys($allowed), static fn ($k): bool => in_array((string) $k, $values, true)));
    }

    /** @return array<string, string> Catàleg de config/catalog.php */
    protected function catalog(string $key): array
    {
        return (array) \App\Core\Config::get('catalog.' . $key, []);
    }
}
