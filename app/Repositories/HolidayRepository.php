<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/** Festius generals (Catalunya). Dades de referència, sense family_id. */
final class HolidayRepository
{
    public const REGION = 'CT';

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first('SELECT * FROM holidays WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function between(string $from, string $to): array
    {
        return Db::all('SELECT * FROM holidays WHERE region = ? AND date BETWEEN ? AND ? ORDER BY date', [self::REGION, $from, $to]);
    }

    /** @return list<int> Anys amb festius carregats. */
    public function years(): array
    {
        return array_map('intval', array_column(Db::all('SELECT DISTINCT YEAR(date) AS y FROM holidays WHERE region = ? ORDER BY y', [self::REGION]), 'y'));
    }

    public function exists(string $date): bool
    {
        return Db::first('SELECT id FROM holidays WHERE region = ? AND date = ?', [self::REGION, $date]) !== null;
    }

    public function create(string $date, string $name): int
    {
        Db::query('INSERT INTO holidays (region, date, name) VALUES (?, ?, ?)', [self::REGION, $date, $name]);
        return (int) Db::connection()->lastInsertId();
    }

    public function delete(int $id): void
    {
        Db::query('DELETE FROM holidays WHERE id = ?', [$id]);
    }
}
