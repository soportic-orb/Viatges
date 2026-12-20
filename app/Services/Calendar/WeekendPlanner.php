<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use DateTimeImmutable;

/**
 * Proposa els caps de setmana lliures d'un període per a l'acció «marca tots els caps de setmana lliures».
 *
 * - Cada cap de setmana és dissabte–diumenge; s'allarga cap enrere i cap endavant amb els
 *   festius consecutius (p. ex. divendres festiu o dilluns de Pasqua).
 * - Només es tenen en compte els caps de setmana amb el dissabte dins del període.
 * - Es descarten els que se solapen amb alguna finestra existent.
 */
final class WeekendPlanner
{
    /**
     * @param array<string, string> $holidays Data Y-m-d => nom del festiu
     * @param list<array{starts_on: string, ends_on: string}> $existing Finestres ja creades
     * @return list<array{starts_on: string, ends_on: string, holidays: list<string>}>
     */
    public static function freeWeekends(DateTimeImmutable $from, DateTimeImmutable $to, array $holidays, array $existing): array
    {
        $result = [];
        $saturday = $from->modify('saturday this week');
        if ($saturday < $from) {
            $saturday = $saturday->modify('+7 days');
        }
        for (; $saturday <= $to; $saturday = $saturday->modify('+7 days')) {
            $start = $saturday;
            $end = $saturday->modify('+1 day');
            $names = [];
            while (isset($holidays[$start->modify('-1 day')->format('Y-m-d')])) {
                $start = $start->modify('-1 day');
                $names[] = $holidays[$start->format('Y-m-d')];
            }
            while (isset($holidays[$end->modify('+1 day')->format('Y-m-d')])) {
                $end = $end->modify('+1 day');
                $names[] = $holidays[$end->format('Y-m-d')];
            }
            $s = $start->format('Y-m-d');
            $e = $end->format('Y-m-d');
            foreach ($existing as $w) {
                if ($w['starts_on'] <= $e && $w['ends_on'] >= $s) {
                    continue 2;
                }
            }
            $result[] = ['starts_on' => $s, 'ends_on' => $e, 'holidays' => $names];
        }
        return $result;
    }
}
