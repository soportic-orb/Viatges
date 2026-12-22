<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Engine\MealPicker;
use PHPUnit\Framework\TestCase;

/** On dinar i on sopar: punts de referència de cada dia i tria dels restaurants. */
final class MealPickerTest extends TestCase
{
    public function testDinarAlMatiISoparALUltimaParada(): void
    {
        $stop = static fn (float $lat, float $lon): array => ['place' => ['lat' => $lat, 'lon' => $lon]];
        $day = ['slots' => [
            ['part' => 'morning', 'stops' => [$stop(41.0, 2.0), $stop(41.2, 2.2)]],
            ['part' => 'afternoon', 'stops' => [$stop(42.0, 3.0)]],
        ]];
        $anchors = MealPicker::anchors($day, ['lat' => 40.0, 'lon' => 1.0]);
        $this->assertEqualsWithDelta(41.1, $anchors['lunch']['lat'], 0.0001);
        $this->assertEqualsWithDelta(2.1, $anchors['lunch']['lon'], 0.0001);
        $this->assertSame(['lat' => 42.0, 'lon' => 3.0], $anchors['dinner']);

        // Sense parades: el centre de la destinació.
        $this->assertSame(['lat' => 40.0, 'lon' => 1.0], MealPicker::anchors(['slots' => []], ['lat' => 40.0, 'lon' => 1.0])['dinner']);
    }

    public function testRestaurantsPrimerSenseRepetir(): void
    {
        $c = static fn (string $name, string $type, int $m): array => ['name' => $name, 'type' => $type, 'distance_m' => $m];
        $candidates = [$c('Cafè', 'cafe', 50), $c('Can Pere', 'restaurant', 300), $c('La Fonda', 'restaurant', 120), $c('can pere', 'restaurant', 310)];
        $this->assertSame(['La Fonda', 'Can Pere'], array_column(MealPicker::pick($candidates, []), 'name'));
        // Per sopar no es repeteixen els del dinar: si no hi ha més restaurants, una cafeteria.
        $this->assertSame(['Cafè'], array_column(MealPicker::pick($candidates, ['La Fonda', 'Can Pere']), 'name'));
    }

    public function testNomesEsMarcaCercatSiElProveidorHaRespost(): void
    {
        $meals = ['lunch' => [], 'dinner' => [], 'anchors' => ['lunch' => ['lat' => 1.0, 'lon' => 2.0], 'dinner' => ['lat' => 1.0, 'lon' => 2.0]]];
        $this->assertArrayHasKey('meals_checked_on', MealPicker::withMeals([], $meals + ['fetched' => true]));
        $this->assertArrayNotHasKey('meals_checked_on', MealPicker::withMeals(['meals_checked_on' => '2026-01-01'], $meals + ['fetched' => false]));
        $this->assertTrue(MealPicker::missing([['data' => MealPicker::withMeals([], $meals + ['fetched' => false])]]));
        $this->assertFalse(MealPicker::missing([['data' => MealPicker::withMeals([], $meals + ['fetched' => true])]]));
    }
}
