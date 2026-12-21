<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Services\Family\OriginLocator;
use App\Services\Geo\SpainRegions;
use PHPUnit\Framework\TestCase;

final class SpainRegionsTest extends TestCase
{
    public function testConfiguracioCoherent(): void
    {
        $zones = SpainRegions::zones();
        $this->assertCount(19, SpainRegions::communities());
        $keys = [];
        foreach (SpainRegions::communities() as $code => $c) {
            $this->assertNotSame($code, SpainRegions::name($code), "nom de {$code}");
            $this->assertNotContains($c['key'], $keys, 'claus de comunitat úniques');
            $this->assertNotSame('origen', $c['key']);
            $keys[] = $c['key'];
            foreach ($c['zones'] as $zone) {
                $this->assertArrayHasKey($zone, $zones, "zona {$zone}");
                [$s, $w, $n, $e] = $zones[$zone];
                $this->assertTrue($s < $n && $w < $e, "caixa de {$zone}");
                $this->assertNotSame('', SpainRegions::zoneName($zone));
            }
        }
        foreach ((array) Config::get('regions.provinces') as $key => [$code]) {
            $this->assertTrue(SpainRegions::isCode($code), "província {$key}");
        }
    }

    public function testComunitatPerCoordenades(): void
    {
        $cases = [
            'CT' => [[41.3874, 2.1686], [41.9794, 2.8214], [41.6176, 0.62], [42.5, 1.6]],
            'MD' => [[40.4168, -3.7038], [40.4818, -3.3643]],
            'AN' => [[37.3891, -5.9845], [36.7213, -4.4214]],
            'VC' => [[39.4699, -0.3763], [38.3452, -0.481]],
            'PV' => [[43.263, -2.935], [43.3183, -1.9812]],
            'GA' => [[42.8782, -8.5448], [43.3623, -8.4115]],
            'CL' => [[41.6523, -4.7245]],
            'AR' => [[41.6488, -0.8891]],
            'IB' => [[39.5696, 2.6502]],
            'CN' => [[28.4636, -16.2518]],
        ];
        foreach ($cases as $code => $points) {
            foreach ($points as [$lat, $lon]) {
                $this->assertSame($code, SpainRegions::detect($lat, $lon), "{$lat}, {$lon}");
            }
        }
        $this->assertNull(SpainRegions::detect(48.85, 2.35), 'París no és a cap comunitat');
    }

    public function testComunitatPelNomDelGeocodificador(): void
    {
        $this->assertSame('CT', SpainRegions::codeFromName('Cataluña'));
        $this->assertSame('CT', SpainRegions::codeFromName('Catalunya'));
        $this->assertSame('PV', SpainRegions::codeFromName('Euskadi'));
        $this->assertSame('NC', SpainRegions::codeFromName('Navarra / Nafarroa'));
        $this->assertSame('VC', SpainRegions::codeFromName('Alacant / Alicante'));
        $this->assertSame('MD', SpainRegions::codeFromName('Comunidad de Madrid'));
        $this->assertSame('CL', SpainRegions::codeFromName('Provincia de León'));
        $this->assertNull(SpainRegions::codeFromName('Île-de-France'));
        // El nom del geocodificador mana sobre la caixa (punt a prop d'un límit).
        $this->assertSame('AR', SpainRegions::detect(41.4, 0.35, ['Aragón']));
    }

    public function testComunitatDeLaFamilia(): void
    {
        $this->assertSame('MD', OriginLocator::regionOf(['origin_region' => 'MD', 'origin_lat' => 41.39, 'origin_lon' => 2.17]));
        $this->assertSame('AN', OriginLocator::regionOf(['origin_region' => null, 'origin_lat' => 37.39, 'origin_lon' => -5.98]));
        $this->assertSame('MD', OriginLocator::regionOf(['origin_place' => 'Madrid', 'origin_lat' => null, 'origin_lon' => null]));
        $this->assertSame('CT', OriginLocator::regionOf([]), 'sense població, la comunitat per defecte');
        $this->assertSame('CT', OriginLocator::regionOf(['origin_region' => 'XX']));
    }

    public function testUnioDeLaComunitat(): void
    {
        $this->assertSame(SpainRegions::zones()['madrid'], SpainRegions::union('MD'));
        [$s, $w, $n, $e] = SpainRegions::union('CT');
        $this->assertEqualsWithDelta(40.52, $s, 0.01);
        $this->assertEqualsWithDelta(3.33, $e, 0.01);
    }
}
