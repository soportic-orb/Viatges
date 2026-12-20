<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use DateTimeImmutable;

/**
 * Graella navegable de mesos (calendari i inici): tres mesos a partir de `?mes=AAAA-MM`, des del
 * mes actual fins a dos anys endavant, i la finestra que ocupa cada dia.
 */
final class MonthGrid
{
    public const MONTHS = 3;
    public const MAX_MONTHS = 24;

    /**
     * @return array{start: DateTimeImmutable, end: DateTimeImmutable, months: int, prev: ?DateTimeImmutable, next: ?DateTimeImmutable}
     */
    public static function range(mixed $month): array
    {
        $first = (new DateTimeImmutable('today'))->modify('first day of this month');
        $lastStart = $first->modify('+' . (self::MAX_MONTHS - self::MONTHS) . ' months');
        $start = self::monthParam($month) ?? $first;
        $start = $start < $first ? $first : ($start > $lastStart ? $lastStart : $start);
        return [
            'start' => $start,
            'end' => $start->modify('+' . self::MONTHS . ' months -1 day'),
            'months' => self::MONTHS,
            'prev' => $start > $first ? $start->modify('-' . self::MONTHS . ' months') : null,
            'next' => $start < $lastStart ? $start->modify('+' . self::MONTHS . ' months') : null,
        ];
    }

    public static function monthParam(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return null;
        }
        return new DateTimeImmutable($value . '-01');
    }

    /**
     * Finestra que ocupa cada dia de la graella, amb la posició dins la finestra (per arrodonir-ne els extrems).
     *
     * @param list<array<string, mixed>> $windows
     * @return array<string, array{id: int, kind: string, first: bool, last: bool}>
     */
    public static function windowsByDate(array $windows, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $map = [];
        foreach ($windows as $w) {
            $start = new DateTimeImmutable((string) $w['starts_on']);
            $end = new DateTimeImmutable((string) $w['ends_on']);
            for ($d = max($start, $from); $d <= min($end, $to); $d = $d->modify('+1 day')) {
                $map[$d->format('Y-m-d')] = ['id' => (int) $w['id'], 'kind' => (string) $w['kind'], 'first' => $d == $start, 'last' => $d == $end];
            }
        }
        return $map;
    }
}
