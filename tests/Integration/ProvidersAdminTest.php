<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Db;
use App\Services\Providers\Providers;
use Tests\HttpTestCase;

final class ProvidersAdminTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Providers::reset();
    }

    public function testSuperadminSeesAndEditsQuotas(): void
    {
        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('root@example.com');
        Db::query("INSERT INTO api_usage (provider, endpoint, model, input_tokens, output_tokens, cost_micro_usd, status, created_at)
                   VALUES ('claude', 'photo_pick', 'claude-haiku-5-5', 1000, 100, 150, 'ok', UTC_TIMESTAMP())");
        $page = $this->get('/admin/consum');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('SerpApi (vols i hotels)', $page->body);
        self::assertStringContainsString('claude-haiku-5-5', $page->body);
        self::assertStringContainsString('0,0002 $', $page->body);
        self::assertStringContainsString('Referència</td>', $page->body);

        $this->assertRedirect($this->post('/admin/consum/serpapi', [
            'monthly_limit' => '1000', 'daily_limit' => '', 'hourly_limit' => '100', 'alert_reserve' => '100', 'default_family_limit' => '150',
        ]), '/admin/consum');
        $row = Db::first("SELECT * FROM api_quotas WHERE provider = 'serpapi'");
        self::assertSame([1000, null, 100, 100, 150], [(int) $row['monthly_limit'], $row['daily_limit'], (int) $row['hourly_limit'],
            (int) $row['alert_reserve'], (int) $row['default_family_limit']]);
        self::assertSame('quota.updated', Db::first('SELECT action FROM audit_log ORDER BY id DESC LIMIT 1')['action']);

        // La reserva no pot superar el límit mensual.
        $this->post('/admin/consum/serpapi', ['monthly_limit' => '10', 'alert_reserve' => '50']);
        self::assertSame(1000, (int) Db::first("SELECT monthly_limit FROM api_quotas WHERE provider = 'serpapi'")['monthly_limit']);
        self::assertSame(404, $this->post('/admin/consum/inexistent', ['alert_reserve' => '0'])->status);

        $this->assertRedirect($this->post('/admin/consum/peatges', ['country' => 'it', 'vehicle_class' => 'campervan', 'cents_per_km' => '12,5']), '/admin/consum');
        self::assertSame('12.50', (string) Db::first("SELECT cents_per_km FROM toll_rates WHERE country = 'IT' AND vehicle_class = 'campervan'")['cents_per_km']);
        $this->post('/admin/consum/peatges', ['country' => 'Itàlia', 'vehicle_class' => 'tren', 'cents_per_km' => '-1']);
        self::assertNull(Db::first("SELECT country FROM toll_rates WHERE vehicle_class NOT IN ('car', 'campervan')"));
    }

    public function testDashboardBreaksDownByFamilyProviderAndMonth(): void
    {
        $this->createUser('root@example.com', 'Root', true);
        $soler = $this->createFamily('Família Soler');
        $this->loginAs('root@example.com');
        Db::query("INSERT INTO api_usage (provider, endpoint, family_id, model, cost_micro_usd, status, cache_hit, created_at) VALUES
            ('claude', 'compose', ?, 'claude-sonnet-5-5', 120000, 'ok', 0, UTC_TIMESTAMP()),
            ('claude', 'photo_pick', NULL, 'claude-haiku-5-5', 3000, 'ok', 0, UTC_TIMESTAMP()),
            ('serpapi', 'flights', ?, NULL, 0, 'ok', 1, UTC_TIMESTAMP()),
            ('serpapi', 'flights', ?, NULL, 0, 'estimate', 0, UTC_TIMESTAMP()),
            ('serpapi', 'flights', ?, NULL, 0, 'ok', 0, UTC_TIMESTAMP() - INTERVAL 2 MONTH)", [$soler, $soler, $soler, $soler]);
        $page = $this->get('/admin/consum');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Claude per família aquest mes', $page->body);
        self::assertStringContainsString('Família Soler', $page->body);
        self::assertStringContainsString('Sistema o famílies esborrades', $page->body);
        self::assertStringContainsString('Proveïdors aquest mes', $page->body);
        self::assertStringContainsString('Últims 6 mesos', $page->body);
        self::assertStringContainsString((new \DateTimeImmutable('first day of -2 month', new \DateTimeZone('UTC')))->format('Y-m'), $page->body);
        // La CSP no permet estils en línia: les barres són <progress>.
        self::assertStringNotContainsString('style=', $page->body);
    }

    public function testFamilyAdminCannotSeeQuotas(): void
    {
        $f = $this->createFamily('Soler');
        $this->addMember($f, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->loginAs('anna@example.com');
        self::assertSame(403, $this->get('/admin/consum')->status);
        self::assertSame(403, $this->post('/admin/consum/serpapi', ['monthly_limit' => '99999'])->status);
    }

    public function testPreferencesGeocodeOriginPlaceOnce(): void
    {
        $f = $this->createFamily('Soler');
        $this->addMember($f, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->loginAs('anna@example.com');
        $form = [
            'origin_place' => 'Girona', 'budget_per_night' => '120', 'getaway_max' => '250', 'trip_max_travel_hours' => '6',
            'getaway_max_travel_hours' => '2', 'transport_modes' => ['car'], 'child_effort_level' => 'low', 'child_effort_max_minutes' => '90',
        ];
        $this->post('/familia/preferencies', $form);
        $row = Db::first('SELECT origin_lat, origin_lon FROM preferences');
        self::assertEqualsWithDelta(41.9794, (float) $row['origin_lat'], 0.0001);
        self::assertEqualsWithDelta(2.8214, (float) $row['origin_lon'], 0.0001);

        // Desar sense canviar la població no torna a geocodificar.
        $this->post('/familia/preferencies', $form);
        self::assertSame(1, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE provider = 'ors_geocode'")['n']);
        $usage = Db::first("SELECT family_id, purpose FROM api_usage WHERE provider = 'ors_geocode'");
        self::assertSame([$f, 'config'], [(int) $usage['family_id'], $usage['purpose']]);
        $cache = (string) Db::first('SELECT query FROM cache_places')['query'];
        self::assertSame('{"text": "girona", "country": "ES"}', $cache, 'A la memòria cau només hi va el text de la població i el país');

        $this->post('/familia/preferencies', ['origin_place' => 'Poble Inventat'] + $form);
        self::assertNull(Db::first('SELECT origin_lat FROM preferences')['origin_lat']);
        self::assertStringContainsString('No s&apos;ha trobat la població', $this->get('/familia/preferencies')->body);
    }

    public function testLocalPhotoRouteRequiresLoginAndValidFile(): void
    {
        Db::query("INSERT INTO destination_photos (destination_key, provider, provider_photo_id, local_path, width, height, alt, fetched_at, expires_at)
                   VALUES ('x', 'commons', '1', '../../.env', 10, 10, 'x', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
        $id = (int) Db::connection()->lastInsertId();
        self::assertSame(302, $this->get("/media/fotos/{$id}")->status, 'Cal sessió');

        $this->createUser('root@example.com', 'Root', true);
        $this->loginAs('root@example.com');
        self::assertSame(404, $this->get("/media/fotos/{$id}")->status, 'Un camí no generat per nosaltres no se serveix');

        $name = hash('sha256', 'test-photo') . '.webp';
        $dir = Config::basePath('storage/photos');
        @mkdir($dir, 0775, true);
        $img = imagecreatetruecolor(20, 10);
        imagewebp($img, $dir . '/' . $name);
        Db::query('UPDATE destination_photos SET local_path = ? WHERE id = ?', [$name, $id]);
        $res = $this->get("/media/fotos/{$id}");
        self::assertSame(200, $res->status);
        self::assertSame('image/webp', $res->headers['Content-Type']);
        self::assertStringContainsString('immutable', $res->headers['Cache-Control']);
        @unlink($dir . '/' . $name);
    }
}
