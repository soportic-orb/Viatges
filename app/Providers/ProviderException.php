<?php

declare(strict_types=1);

namespace App\Providers;

/**
 * Error d'un proveïdor extern (xarxa, resposta inesperada, clau incorrecta…).
 * El ProviderGateway el captura i passa al mode estimat; mai arriba a l'usuari.
 */
final class ProviderException extends \RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
