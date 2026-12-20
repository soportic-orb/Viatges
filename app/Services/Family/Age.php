<?php

declare(strict_types=1);

namespace App\Services\Family;

use DateTimeImmutable;

/**
 * Edat d'un infant a una data a partir del mes i l'any de naixement (RGPD: no desem el dia).
 * Com que no sabem el dia, es considera que fa anys el dia 1 del mes de naixement.
 */
final class Age
{
    public static function at(int $birthMonth, int $birthYear, DateTimeImmutable $date): int
    {
        if ($birthMonth < 1 || $birthMonth > 12) {
            throw new \InvalidArgumentException('Mes de naixement no vàlid.');
        }
        $age = (int) $date->format('Y') - $birthYear;
        if ((int) $date->format('n') < $birthMonth) {
            $age--;
        }
        return max(0, $age);
    }

    /** Cert si la data de naixement no és posterior al mes indicat (no es poden afegir infants no nascuts). */
    public static function isBorn(int $birthMonth, int $birthYear, DateTimeImmutable $today): bool
    {
        return $birthYear * 100 + $birthMonth <= (int) $today->format('Y') * 100 + (int) $today->format('n');
    }
}
