<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ota\Dependencies;
use PHPUnit\Framework\TestCase;

/** Detecció de paquets de composer.lock que no són a vendor/. */
final class DependenciesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/viatges-deps-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/vendor/composer', 0777, true);
        file_put_contents($this->dir . '/composer.lock', json_encode([
            'packages' => [['name' => 'acme/a', 'version' => 'v1.0.0'], ['name' => 'acme/b', 'version' => '2.1.0']],
            'packages-dev' => [['name' => 'acme/dev', 'version' => '1.0.0']],
        ]));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function install(array $packages): void
    {
        foreach ($packages as $p) {
            @mkdir($this->dir . '/vendor/' . $p['name'], 0777, true);
        }
        file_put_contents($this->dir . '/vendor/composer/installed.json', json_encode(['packages' => $packages]));
    }

    public function testDetectaPaquetsQueFaltenOAmbUnaAltraVersio(): void
    {
        $this->install([['name' => 'acme/b', 'version' => '2.0.0']]);
        self::assertSame(['acme/a v1.0.0', 'acme/b 2.1.0'], Dependencies::missing($this->dir));
    }

    public function testTotInstallatIgnoraElsPaquetsDeDesenvolupament(): void
    {
        $this->install([['name' => 'acme/a', 'version' => 'v1.0.0'], ['name' => 'acme/b', 'version' => '2.1.0']]);
        self::assertSame([], Dependencies::missing($this->dir));
    }

    public function testSenseVendorFaltenTots(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir . '/vendor'));
        self::assertCount(2, Dependencies::missing($this->dir));
    }
}
