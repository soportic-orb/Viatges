<?php

declare(strict_types=1);

namespace App\Providers;

/**
 * Utilitats per als proveïdors simulats: llavor determinista a partir de la consulta.
 */
final class Mock
{
    /** @param array<mixed> $query */
    public static function seed(array $query): int
    {
        return (int) hexdec(substr(hash('sha256', (string) json_encode($query)), 0, 7));
    }

    /** Reinicia els comptadors de crides dels mocks (tests). */
    public static function resetCounters(): void
    {
        foreach (get_declared_classes() as $class) {
            if (preg_match('/^App\\\\Providers\\\\\\w+\\\\Mock\\w+$/', $class) === 1 && property_exists($class, 'calls')) {
                $class::$calls = 0;
            }
        }
    }
}
