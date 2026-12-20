<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Excepció que es tradueix en una resposta d'error HTTP (403, 404, 419…).
 */
final class HttpException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message, $status);
    }
}
