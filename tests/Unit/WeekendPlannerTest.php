<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Calendar\WeekendPlanner;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WeekendPlannerTest extends TestCase
{
    private function plan(string $from, string $to, array $holidays = [], array $existing = []): array
    {
        return WeekendPlanner::freeWeekends(new DateTimeImmutable($from), new DateTimeImmutable($to), $holidays, $existing);
    }

    public function testCapsDeSetmanaNormals(): void
    {
        // Dimarts 2 de febrer de 2027 – dilluns 15 de febrer de 2027.
        $result = $this->plan('2027-02-02', '2027-02-15');
        self::assertSame([
            ['starts_on' => '2027-02-06', 'ends_on' => '2027-02-07', 'holidays' => []],
            ['starts_on' => '2027-02-13', 'ends_on' => '2027-02-14', 'holidays' => []],
        ], $result);
    }

    public function testElPeriodeComencaEnDissabteODiumenge(): void
    {
        self::assertSame('2027-02-06', $this->plan('2027-02-06', '2027-02-08')[0]['starts_on']);
        // Si comença en diumenge, el dissabte anterior queda fora.
        self::assertSame('2027-02-13', $this->plan('2027-02-07', '2027-02-14')[0]['starts_on']);
    }

    public function testSetmanaSantaAllargaElCapDeSetmana(): void
    {
        $holidays = ['2027-03-26' => 'Divendres Sant', '2027-03-29' => 'Dilluns de Pasqua'];
        $result = $this->plan('2027-03-22', '2027-03-31', $holidays);
        self::assertSame([['starts_on' => '2027-03-26', 'ends_on' => '2027-03-29', 'holidays' => ['Divendres Sant', 'Dilluns de Pasqua']]], $result);
    }

    public function testFestiusConsecutiusEsSumen(): void
    {
        // Dijous i divendres festius: el cap de setmana comença el dijous.
        $holidays = ['2027-06-24' => 'Sant Joan', '2027-06-25' => 'Festa local'];
        $result = $this->plan('2027-06-21', '2027-06-28', $holidays);
        self::assertSame('2027-06-24', $result[0]['starts_on']);
        self::assertSame('2027-06-27', $result[0]['ends_on']);
    }

    public function testEsDescartenElsQueSeSolapenAmbFinestresExistents(): void
    {
        $existing = [['starts_on' => '2027-02-01', 'ends_on' => '2027-02-06']];
        $result = $this->plan('2027-02-01', '2027-02-15', [], $existing);
        self::assertSame(['2027-02-13'], array_column($result, 'starts_on'));
    }

    public function testPeriodeSenseCapDeSetmana(): void
    {
        self::assertSame([], $this->plan('2027-02-08', '2027-02-12'));
    }
}
