<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Festius generals de cada comunitat autònoma (nacionals i propis), per codi ISO sense «ES-».
 * Dades de referència, sense family_id.
 */
final class HolidayRepository
{
    public const REGION = 'CT';

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first('SELECT * FROM holidays WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function between(string $from, string $to, string $region = self::REGION): array
    {
        return Db::all('SELECT * FROM holidays WHERE region = ? AND date BETWEEN ? AND ? ORDER BY date', [$region, $from, $to]);
    }

    /** @return list<int> Anys amb festius carregats. */
    public function years(string $region = self::REGION): array
    {
        return array_map('intval', array_column(Db::all('SELECT DISTINCT YEAR(date) AS y FROM holidays WHERE region = ? ORDER BY y', [$region]), 'y'));
    }

    public function exists(string $date, string $region = self::REGION): bool
    {
        return Db::first('SELECT id FROM holidays WHERE region = ? AND date = ?', [$region, $date]) !== null;
    }

    public function create(string $date, string $name, string $region = self::REGION): int
    {
        Db::query('INSERT INTO holidays (region, date, name) VALUES (?, ?, ?)', [$region, $date, $name]);
        return (int) Db::connection()->lastInsertId();
    }

    public function delete(int $id): void
    {
        Db::query('DELETE FROM holidays WHERE id = ?', [$id]);
    }
}
