<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Engine\Engine;
use App\Services\Engine\EngineProfile;
use App\Services\Engine\Season;
use App\Services\Engine\TravelEstimator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Època de l'any (estació i hores de llum) i reserva de places per a destinacions europees (0.15.0). */
final class SeasonEuropeTest extends TestCase
{
    public function testEstacioSegonsElMes(): void
    {
        $this->assertSame('winter', Season::name(new DateTimeImmutable('2027-01-15')));
        $this->assertSame('spring', Season::name(new DateTimeImmutable('2027-04-10')));
        $this->assertSame('summer', Season::name(new DateTimeImmutable('2027-08-01')));
        $this->assertSame('autumn', Season::name(new DateTimeImmutable('2027-10-20')));
        $this->assertSame('winter', Season::name(new DateTimeImmutable('2027-12-05')));
        $this->assertSame('summer', Season::name(new DateTimeImmutable('2027-01-15'), -34.6), 'hemisferi sud');
    }

    public function testHoresDeLlumCalculadesAlServidor(): void
    {
        $winter = Season::daylight(new DateTimeImmutable('2027-12-21'), 48.86, 2.35); // París
        $summer = Season::daylight(new DateTimeImmutable('2027-06-21'), 48.86, 2.35);
        $this->assertNotNull($winter);
        $this->assertNotNull($summer);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}$/', $winter['sunrise']);
        $this->assertLessThan(9.0, $winter['hours']);
        $this->assertGreaterThan(15.5, $summer['hours']);
        $this->assertNull(Season::daylight(new DateTimeImmutable('2027-06-21'), null, null));
    }

    public function testEuropaSegonsTipusIAmbit(): void
    {
        $this->assertTrue(EngineProfile::europe('trip', ['car', 'plane'], [], ['BCN'])['wanted']);
        $this->assertFalse(EngineProfile::europe('trip', ['car'], [], ['BCN'])['wanted'], 'només cotxe: no es força Europa');
        $getaway = EngineProfile::europe('getaway', ['plane', 'car'], ['catalonia', 'europe_flights'], ['BCN']);
        $this->assertTrue($getaway['wanted']);
        $this->assertSame(150, $getaway['flight_max_minutes']);
        $this->assertFalse(EngineProfile::europe('getaway', ['plane'], ['catalonia'], ['BCN'])['wanted'], 'sense l\'àmbit');
        $this->assertFalse(EngineProfile::europe('getaway', ['car'], ['europe_flights'], ['BCN'])['wanted'], 'sense avió');
        $this->assertFalse(EngineProfile::europe('getaway', ['plane'], ['europe_flights'], [])['wanted'], 'sense aeroport');
    }

    public function testNomesTempsDeVolEnEscapades(): void
    {
        // Barcelona–Lisboa ≈ 1.000 km: uns 115 min de vol, però més de 4 h porta a porta.
        $this->assertLessThanOrEqual(150, TravelEstimator::flightMinutes(1_000_000));
        $this->assertGreaterThan(180, TravelEstimator::minutes('plane', 1_000_000));
    }

    public function testReservaPlacesPerADestinacionsEuropees(): void
    {
        $c = static fn (string $key, string $country, float $score): array => ['key' => $key, 'country' => $country, 'prescore' => $score];
        $kept = [$c('a', 'ES', 0.9), $c('b', 'ES', 0.8), $c('c', 'AD', 0.7), $c('d', 'ES', 0.6), $c('e', 'ES', 0.5),
            $c('f', 'FR', 0.4), $c('g', 'IT', 0.3), $c('h', 'PT', 0.2)];

        $plain = Engine::pickPriced($kept, 5, false);
        $this->assertSame(['a', 'b', 'c', 'd', 'e'], array_column($plain, 'key'));

        $europe = Engine::pickPriced($kept, 5, true);
        $this->assertCount(5, $europe);
        $this->assertSame(['a', 'b', 'c', 'f', 'g'], array_column($europe, 'key'), 'surten les dues últimes de casa');

        $few = Engine::pickPriced([$c('a', 'ES', 0.9), $c('b', 'ES', 0.8)], 5, true);
        $this->assertSame(['a', 'b'], array_column($few, 'key'), 'si no n\'hi ha de fora, no es força res');
    }
}
