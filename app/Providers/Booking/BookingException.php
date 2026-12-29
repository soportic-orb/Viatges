<?php

declare(strict_types=1);

namespace App\Providers\Booking;

/**
 * Error en una operació de reserva. `kind` diu a la interfície quin missatge mostrar:
 *  expired (l'oferta ha caducat: cal tornar a buscar), price_changed (el preu o la tarifa han canviat),
 *  payment (el pagament no s'ha completat o no es pot verificar), rejected (el proveïdor la rebutja),
 *  unavailable (el servei no respon o no està configurat).
 * El missatge tècnic (sense dades personals) va al registre; mai a l'usuari.
 */
final class BookingException extends \RuntimeException
{
    public function __construct(public readonly string $kind, string $message, public readonly ?int $providerCode = null)
    {
        parent::__construct($message);
    }
}
