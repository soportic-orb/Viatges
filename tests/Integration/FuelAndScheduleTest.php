<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Jobs\CleanupCacheJob;
use App\Jobs\RefreshFuelPricesJob;
use App\Services\Pricing\DrivingCost;
use App\Services\Pricing\FuelPriceService;
use App\Services\Pricing\TollEstimator;
use App\Services\Providers\Providers;
use App\Services\Schedule\Scheduler;
use Tests\DatabaseTestCase;

final class FuelAndScheduleTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Providers::reset();
    }

    public function testReferencePricesAreEstimatesUntilRefreshed(): void
    {
        $service = new FuelPriceService();
        $ref = $service->price('ES', 'diesel');
        self::assertSame(1500, $ref['price_milli']);
        self::assertTrue($ref['is_estimate']);

        $result = (new RefreshFuelPricesJob())->handle(1, []);
        self::assertSame(['ES' => 4, 'FR' => 4], $result['saved']);
        $fresh = $service->price('ES', 'diesel');
        self::assertSame(1479, $fresh['price_milli']);
        self::assertFalse($fresh['is_estimate']);
        self::assertSame(2, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE provider = 'fuel' AND status = 'ok'")['n']);

        // País sense dades: el de referència, marcat com a estimat.
        $pt = $service->price('PT', 'diesel');
        self::assertSame('ES', $pt['country']);
        self::assertTrue($pt['is_estimate']);
    }

    public function testDrivingCost(): void
    {
        (new FuelPriceService())->refreshAll();
        $car = ['kind' => 'car', 'consumption_l_100km' => '6.0', 'fuel_type' => 'gasoline_95', 'avoid_tolls' => 0];
        $cost = (new DrivingCost())->estimate(200_000, $car, 'FR');
        // 200 km × 6 l/100 km = 12 l × 1,962 €/l = 23,54 €; peatges FR 9,50 c/km × 200 = 19 €.
        self::assertSame(2354, $cost['fuel_cents']);
        self::assertSame(1900, $cost['toll_cents']);
        self::assertSame(4254, $cost['total_cents']);
        self::assertFalse($cost['fuel_is_estimate']);

        $campervan = ['kind' => 'campervan', 'consumption_l_100km' => '11.5', 'fuel_type' => 'diesel', 'avoid_tolls' => 1];
        self::assertSame(0, (new DrivingCost())->estimate(100_000, $campervan)['toll_cents'], 'Evita peatges');
        self::assertSame(350, (new TollEstimator())->cents('ES', 'campervan', 100_000));
    }

    public function testSchedulerQueuesDailyTasksOnce(): void
    {
        $tz = new \DateTimeZone('Europe/Madrid');
        $scheduler = new Scheduler();
        self::assertSame(['proposals-refresh', 'db-backup', 'cache-cleanup'], $scheduler->tick(new \DateTimeImmutable('2027-01-10 03:20', $tz)));
        self::assertSame([], $scheduler->tick(new \DateTimeImmutable('2027-01-10 05:00', $tz)));
        self::assertSame(['fuel-prices'], $scheduler->tick(new \DateTimeImmutable('2027-01-10 06:31', $tz)));
        self::assertSame(['price-watch', 'auto-proposals'], $scheduler->tick(new \DateTimeImmutable('2027-01-10 23:59', $tz)));
        self::assertSame([], $scheduler->tick(new \DateTimeImmutable('2027-01-10 23:59', $tz)));
        self::assertSame(['proposals-refresh', 'db-backup', 'cache-cleanup', 'fuel-prices'], $scheduler->tick(new \DateTimeImmutable('2027-01-11 07:00', $tz)));
        // Les escapades del divendres només es llancen en divendres (2027-01-15).
        self::assertSame(['price-watch'], $scheduler->tick(new \DateTimeImmutable('2027-01-11 08:30', $tz)));
        self::assertSame(['auto-proposals'], $scheduler->tick(new \DateTimeImmutable('2027-01-11 09:30', $tz)));
        self::assertSame(['proposals-refresh', 'db-backup', 'cache-cleanup', 'fuel-prices', 'price-watch', 'weekly-getaways'],
            $scheduler->tick(new \DateTimeImmutable('2027-01-15 08:06', $tz)));
        self::assertSame(['proposals.refresh', 'backup.db', 'cache.cleanup', 'fuel.refresh', 'prices.watch', 'proposals.auto',
            'proposals.refresh', 'backup.db', 'cache.cleanup', 'fuel.refresh', 'prices.watch', 'proposals.auto',
            'proposals.refresh', 'backup.db', 'cache.cleanup', 'fuel.refresh', 'prices.watch', 'getaways.weekly'],
            array_column(Db::all('SELECT type FROM jobs ORDER BY id'), 'type'));
    }

    public function testCleanupJob(): void
    {
        Db::query("INSERT INTO cache_routes (source, query_hash, query, response, fetched_at, expires_at)
                   VALUES ('mock_routes', REPEAT('a', 64), '{}', '{}', UTC_TIMESTAMP() - INTERVAL 200 DAY, UTC_TIMESTAMP() - INTERVAL 170 DAY)");
        $tile = \App\Core\Config::basePath('storage/cache/tiles/0/0/0.png');
        @mkdir(dirname($tile), 0775, true);
        file_put_contents($tile, 'png');
        touch($tile, time() - 31 * 86400);
        $result = (new CleanupCacheJob())->handle(1, []);
        self::assertSame(['cache_rows' => 1, 'jobs' => 0, 'photo_retries' => 0], array_diff_key($result, ['tiles' => true]));
        self::assertGreaterThanOrEqual(1, $result['tiles']);
        self::assertFileDoesNotExist($tile);
    }
}
