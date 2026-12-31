<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Providers\Flights\FlightQuery;
use App\Providers\Flights\FlightProvider;
use App\Providers\Flights\MockFlightProvider;
use App\Providers\Mock;
use App\Providers\ProviderException;
use App\Services\Providers\CallContext;
use App\Services\Providers\Providers;
use App\Services\Quota\QuotaService;
use App\Services\Travel\TravelData;
use Tests\DatabaseTestCase;

/**
 * ProviderGateway: memòria cau compartida, quotes i mode estimat.
 */
final class ProviderGatewayTest extends DatabaseTestCase
{
    /** Aquest mes però fora de l'hora en curs (no compta per al límit horari). */
    private const EARLIER = "GREATEST(UTC_TIMESTAMP() - INTERVAL 2 HOUR, DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01'))";

    private int $familyA;
    private int $familyB;

    protected function setUp(): void
    {
        parent::setUp();
        Providers::reset();
        Mock::resetCounters();
        Db::query("INSERT INTO families (name) VALUES ('Família A'), ('Família B')");
        $this->familyA = (int) Db::first("SELECT id FROM families WHERE name = 'Família A'")['id'];
        $this->familyB = (int) Db::first("SELECT id FROM families WHERE name = 'Família B'")['id'];
    }

    protected function tearDown(): void
    {
        Providers::reset();
        parent::tearDown();
    }

    private function query(): FlightQuery
    {
        return new FlightQuery(['BCN'], ['LIS'], '2027-03-26', '2027-03-30', 2, [8, 5]);
    }

    /** Afegeix crides reals fictícies al registre per simular consum. */
    private function consume(string $provider, int $n, ?int $familyId = null, string $when = 'UTC_TIMESTAMP()'): void
    {
        for ($i = 0; $i < $n; $i++) {
            Db::query("INSERT INTO api_usage (provider, endpoint, family_id, cache_hit, status, created_at) VALUES (?, 'x', ?, 0, 'ok', {$when})",
                [$provider, $familyId]);
        }
    }

    public function testMockIsDeterministic(): void
    {
        $mock = new MockFlightProvider();
        $this->assertSame($mock->search($this->query()), $mock->search($this->query()));
        $other = new FlightQuery(['BCN'], ['LIS'], '2027-03-27', '2027-03-30', 2, [8, 5]);
        $this->assertNotSame($mock->search($this->query()), $mock->search($other));
    }

    public function testCacheIsSharedBetweenFamiliesWithASingleCall(): void
    {
        $data = new TravelData();
        $a = $data->flights($this->query(), new CallContext($this->familyA));
        // La mateixa cerca amb els infants en un altre ordre és la mateixa clau.
        $b = $data->flights(new FlightQuery(['bcn'], ['LIS'], '2027-03-26', '2027-03-30', 2, [5, 8]), new CallContext($this->familyB));

        $this->assertSame(1, MockFlightProvider::$calls, 'Una sola crida real per a les dues famílies');
        $this->assertFalse($a->fromCache);
        $this->assertTrue($b->fromCache);
        $this->assertFalse($b->isEstimate);
        $this->assertEquals($a->data, $b->data, 'Mateixes dades (MySQL pot reordenar les claus del JSON)');

        $row = Db::first('SELECT query, min_price_cents FROM cache_flights');
        $this->assertStringNotContainsString('family', (string) $row['query']);
        $this->assertSame($a->data['offers'][0]['price_cents'], (int) $row['min_price_cents']);

        $usage = Db::all('SELECT family_id, cache_hit, status FROM api_usage ORDER BY id');
        $this->assertSame([
            ['family_id' => $this->familyA, 'cache_hit' => 0, 'status' => 'ok'],
            ['family_id' => $this->familyB, 'cache_hit' => 1, 'status' => 'ok'],
        ], $usage);
        $this->assertSame(1, (new QuotaService())->used('serpapi', 'month'), 'Els encerts de memòria cau no compten');
    }

    /** 0.19.3: una llista desada amb ofertes caducades (Nuitee) no es dona com a fresca: «Torna a buscar» crida el proveïdor. */
    public function testExpiredOffersInCacheAreFetchedAgain(): void
    {
        $data = new TravelData();
        $data->flights($this->query(), new CallContext($this->familyA));
        $row = Db::first('SELECT id, response FROM cache_flights');
        $response = json_decode((string) $row['response'], true);
        $response['offers'][0]['expires_at'] = gmdate('Y-m-d\\TH:i:s\\Z', time() - 600);
        Db::query('UPDATE cache_flights SET response = ? WHERE id = ?', [json_encode($response), $row['id']]);

        $again = $data->flights($this->query(), new CallContext($this->familyA));
        $this->assertFalse($again->fromCache);
        $this->assertSame(2, MockFlightProvider::$calls);

        // Una que caduca d'aquí a una hora encara serveix.
        $response['offers'][0]['expires_at'] = gmdate('Y-m-d\\TH:i:s\\Z', time() + 3600);
        Db::query('UPDATE cache_flights SET response = ? WHERE id = ?', [json_encode($response), $row['id']]);
        $this->assertTrue($data->flights($this->query(), new CallContext($this->familyA))->fromCache);
        $this->assertSame(2, MockFlightProvider::$calls);

        $this->assertTrue(TravelData::offersExpired([['expires_at' => gmdate('c', time() + 120)]]), 'a punt de caducar');
        $this->assertFalse(TravelData::offersExpired([['expires_at' => gmdate('c', time() + 120)]], 0));
        $this->assertFalse(TravelData::offersExpired([['expires_at' => null], []]));
    }

    public function testExhaustedQuotaReturnsEstimateFromStaleCache(): void
    {
        $data = new TravelData();
        $fresh = $data->flights($this->query(), new CallContext($this->familyA));
        Db::query('UPDATE cache_flights SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR, fetched_at = UTC_TIMESTAMP() - INTERVAL 2 DAY');
        $this->consume('serpapi', 200, null, self::EARLIER); // 250 - 50 de reserva = 200: esgotada per a propostes

        $result = $data->flights($this->query(), new CallContext($this->familyB));
        $this->assertTrue($result->isEstimate);
        $this->assertSame('quota_month_reserved', $result->reason);
        $this->assertEquals($fresh->data, $result->data, 'Es fa servir l\'última dada coneguda');
        $this->assertLessThan(new \DateTimeImmutable('-1 day'), $result->fetchedAt);
        $this->assertSame(1, MockFlightProvider::$calls);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE status = 'quota'")['n']);
    }

    public function testExhaustedQuotaWithoutCacheReturnsEmptyEstimate(): void
    {
        $this->consume('serpapi', 50, null, "UTC_TIMESTAMP() - INTERVAL 1 MINUTE");
        $result = (new TravelData())->flights($this->query(), new CallContext($this->familyA));
        $this->assertTrue($result->isEstimate);
        $this->assertNull($result->data);
        $this->assertSame('quota_hour', $result->reason);
        $this->assertSame(0, MockFlightProvider::$calls);
    }

    public function testAlertReserveIsOnlyForAlerts(): void
    {
        $this->consume('serpapi', 200, null, self::EARLIER);
        $quotas = new QuotaService();
        $this->assertSame('quota_month_reserved', $quotas->denialReason('serpapi', new CallContext($this->familyA)));
        $this->assertNull($quotas->denialReason('serpapi', new CallContext($this->familyA, CallContext::PURPOSE_ALERT)));

        $this->consume('serpapi', 50, null, self::EARLIER);
        $this->assertSame('quota_month', $quotas->denialReason('serpapi', new CallContext($this->familyA, CallContext::PURPOSE_ALERT)));
    }

    public function testFamilyLimitAndOverride(): void
    {
        $this->consume('serpapi', 40, $this->familyA, self::EARLIER);
        $quotas = new QuotaService();
        $this->assertSame('quota_family', $quotas->denialReason('serpapi', new CallContext($this->familyA)));
        $this->assertNull($quotas->denialReason('serpapi', new CallContext($this->familyB)), 'L\'altra família no en surt afectada');

        Db::query("INSERT INTO api_quota_overrides (provider, family_id, monthly_limit) VALUES ('serpapi', ?, 60)", [$this->familyA]);
        $this->assertNull($quotas->denialReason('serpapi', new CallContext($this->familyA)));
    }

    public function testPreviousMonthDoesNotCount(): void
    {
        $this->consume('serpapi', 250, null, "UTC_TIMESTAMP() - INTERVAL 40 DAY");
        $this->assertNull((new QuotaService())->denialReason('serpapi', new CallContext($this->familyA)));
    }

    public function testUnaCercaSenseVolsNoEsDesaALaMemoriaCau(): void
    {
        $empty = new class () implements FlightProvider {
            public int $calls = 0;

            public function source(): string
            {
                return 'mock_flights';
            }

            public function quotaProvider(): string
            {
                return 'serpapi';
            }

            public function search(FlightQuery $query): array
            {
                $this->calls++;
                return ['offers' => [], 'price_level' => null, 'typical_range_cents' => null, 'search_url' => null];
            }
        };
        Providers::fake('flights', $empty);
        $data = new TravelData();
        $this->assertSame([], $data->flights($this->query(), new CallContext($this->familyA))->data['offers']);
        $this->assertSame([], $data->flights($this->query(), new CallContext($this->familyA))->data['offers']);
        $this->assertSame(2, $empty->calls, '«Torna a provar» torna a preguntar al proveïdor');
        $this->assertSame(0, (int) Db::first('SELECT COUNT(*) AS n FROM cache_flights')['n']);

        // Una llista buida desada abans (0.18.0) tampoc no compta com a fresca.
        Providers::reset();
        $data->flights($this->query(), new CallContext($this->familyA));
        Db::query("UPDATE cache_flights SET response = JSON_SET(response, '$.offers', JSON_ARRAY())");
        Providers::fake('flights', $empty);
        $data->flights($this->query(), new CallContext($this->familyA));
        $this->assertSame(3, $empty->calls);
    }

    public function testProviderFailureFallsBackToEstimateAndNeverThrows(): void
    {
        $failing = new class () implements FlightProvider {
            public function source(): string
            {
                return 'mock_flights';
            }

            public function quotaProvider(): string
            {
                return 'serpapi';
            }

            public function search(FlightQuery $query): array
            {
                throw new ProviderException('HTTP 503 de serpapi.com', 503);
            }
        };
        $data = new TravelData();
        $data->flights($this->query(), new CallContext($this->familyA));
        Db::query('UPDATE cache_flights SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR');

        Providers::fake('flights', $failing);
        $result = $data->flights($this->query(), new CallContext($this->familyA));
        $this->assertTrue($result->isEstimate);
        $this->assertSame('provider_error', $result->reason);
        $this->assertNotNull($result->data);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE status = 'error'")['n']);

        $other = $data->flights(new FlightQuery(['GRO'], ['LIS'], '2027-03-26', null, 1), new CallContext($this->familyA));
        $this->assertTrue($other->isEstimate);
        $this->assertNull($other->data);
    }

    public function testWikiFallsBackToEnglish(): void
    {
        $result = (new TravelData())->destinationSummary('Lisboa', new CallContext($this->familyA));
        $this->assertSame('es', $result->data['lang']);
        $this->assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM cache_places WHERE source = 'mock_wiki'")['n']);
    }

    public function testCachePurgeKeepsRecentEntries(): void
    {
        (new TravelData())->flights($this->query(), new CallContext($this->familyA));
        (new TravelData())->flights(new FlightQuery(['GRO'], ['LIS'], '2027-03-26', null, 1), new CallContext($this->familyA));
        Db::query("UPDATE cache_flights SET fetched_at = UTC_TIMESTAMP() - INTERVAL 200 DAY WHERE JSON_CONTAINS(query->'$.origins', '\"GRO\"')");
        $this->assertSame(1, (new \App\Services\Cache\SharedCache())->purgeOlderThan(180));
        $this->assertSame(1, (int) Db::first('SELECT COUNT(*) AS n FROM cache_flights')['n']);
    }
}
