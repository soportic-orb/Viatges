<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Providers\Hotels\HotelProvider;
use App\Providers\Hotels\HotelQuery;
use App\Providers\ProviderException;

/**
 * Proveïdor d'allotjament per als tests de la vigilància de preus: retorna els allotjaments indicats
 * (nom => total en cèntims) o falla. Cada instància té una font pròpia per no topar amb la memòria cau.
 */
final class FakeHotelProvider implements HotelProvider
{
    private static int $n = 0;
    private string $source;

    /** @param array<string, int>|null $hotels null = el proveïdor falla */
    public function __construct(private readonly ?array $hotels)
    {
        $this->source = 'fake_hotels_' . (++self::$n) . '_' . bin2hex(random_bytes(3));
    }

    public function source(): string
    {
        return $this->source;
    }

    public function quotaProvider(): string
    {
        return 'serpapi';
    }

    public function search(HotelQuery $query): array
    {
        if ($this->hotels === null) {
            throw new ProviderException('Proveïdor caigut (test)');
        }
        $out = [];
        foreach ($this->hotels as $name => $total) {
            $out[] = ['name' => $name, 'kind' => 'hotel', 'total_cents' => $total, 'link' => $query->searchUrl()];
        }
        return ['hotels' => $out, 'search_url' => $query->searchUrl()];
    }
}
