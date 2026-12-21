<?php

declare(strict_types=1);

namespace Tests\Isolation;

use App\Core\Db;
use Tests\HttpTestCase;

/**
 * El mapa només mostra les propostes i les activitats pròpies de la família activa, i no hi surten
 * les activitats que la família ha amagat.
 */
final class MapIsolationTest extends HttpTestCase
{
    private function proposal(int $family, string $kind, string $name, float $lat, float $lon): int
    {
        Db::query(
            "INSERT INTO proposals (family_id, kind, destination_key, destination_name, country, lat, lon, starts_on, ends_on, transport_mode, total_cents)
             VALUES (?, ?, ?, ?, 'ES', ?, ?, CURDATE() + INTERVAL 20 DAY, CURDATE() + INTERVAL 22 DAY, 'car', 25000)",
            [$family, $kind, strtolower($name), $name, $lat, $lon]
        );
        return (int) Db::connection()->lastInsertId();
    }

    public function testElMapaNomesMostraDadesDeLaFamilia(): void
    {
        $soler = $this->createFamily('Soler');
        $vidal = $this->createFamily('Vidal');
        $this->addMember($soler, $this->createUser('anna@example.com', 'Anna'), 'family_admin');
        $this->addMember($vidal, $this->createUser('pere@example.com', 'Pere'), 'family_admin');
        $own = $this->proposal($soler, 'getaway', 'Besalu', 42.2, 2.7);
        $other = $this->proposal($vidal, 'trip', 'Secretvila', 41.1, 1.2);
        Db::query("INSERT INTO activities_custom (family_id, name, kind, lat, lon, zone_label) VALUES (?, 'Racó secret Vidal', 'sport', 41.5, 2.0, 'Zona')", [$vidal]);

        $this->loginAs('anna@example.com');
        $body = $this->get('/mapa')->body;
        $this->assertStringContainsString("\\/propostes\\/{$own}", $body);
        $this->assertStringContainsString('Besalu', $body);
        $this->assertStringNotContainsString('Secretvila', $body);
        $this->assertStringNotContainsString("\\/propostes\\/{$other}", $body);
        $this->assertStringNotContainsString('Racó secret Vidal', $body);
        $this->assertStringNotContainsString('Rac\\u00f3 secret Vidal', $body);
    }
}
