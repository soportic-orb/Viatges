<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Family\Age;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AgeTest extends TestCase
{
    /** @return iterable<string, array{int, int, string, int}> */
    public static function cases(): iterable
    {
        yield 'abans del mes de naixement' => [6, 2018, '2026-05-31', 7];
        yield 'el mes de naixement ja compta' => [6, 2018, '2026-06-01', 8];
        yield 'després del mes de naixement' => [6, 2018, '2026-12-20', 8];
        yield 'nascut al gener' => [1, 2020, '2027-01-15', 7];
        yield 'nascut al desembre' => [12, 2020, '2027-11-30', 6];
        yield 'nadó' => [11, 2026, '2026-12-20', 0];
        yield 'data anterior al naixement' => [11, 2026, '2026-01-01', 0];
    }

    #[DataProvider('cases')]
    public function testEdatALaData(int $month, int $year, string $date, int $expected): void
    {
        self::assertSame($expected, Age::at($month, $year, new DateTimeImmutable($date)));
    }

    public function testMesNoValid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Age::at(13, 2020, new DateTimeImmutable('2026-01-01'));
    }

    public function testNoEsPotAfegirUnInfantNoNascut(): void
    {
        $today = new DateTimeImmutable('2026-12-20');
        self::assertTrue(Age::isBorn(12, 2026, $today));
        self::assertFalse(Age::isBorn(1, 2027, $today));
    }
}
