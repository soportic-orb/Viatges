<?php

declare(strict_types=1);

namespace App\Providers\Fuel;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Dades obertes oficials de preus de carburant:
 *  - ES: Geoportal de carburants del Ministeri (servei REST «EstacionesTerrestres»), mediana nacional.
 *    https://sedeaplicaciones.minetur.gob.es/ServiciosRESTCarburantes/PreciosCarburantes/help
 *  - FR: «Prix des carburants en France – flux instantané v2» (Licence Ouverte 2.0), mitjana nacional
 *    calculada pel mateix servei (API Explore v2.1).
 *    https://data.economie.gouv.fr/explore/dataset/prix-des-carburants-en-france-flux-instantane-v2/
 * Consultades el 20-12-2026 (el servei espanyol retornava 503 aquell dia; vegeu PLAN.md).
 */
final class OpenDataFuelProvider implements FuelProvider
{
    private const ES_FIELDS = [
        'gasoline_95' => 'Precio Gasolina 95 E5',
        'gasoline_98' => 'Precio Gasolina 98 E5',
        'diesel' => 'Precio Gasoleo A',
        'lpg' => 'Precio Gases licuados del petróleo',
    ];

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'fuel_opendata';
    }

    public function quotaProvider(): string
    {
        return 'fuel';
    }

    public function countries(): array
    {
        return ['ES', 'FR'];
    }

    public function prices(string $country): array
    {
        return match (strtoupper($country)) {
            'ES' => self::normalizeSpain($this->http->getJson((string) Config::get('providers.fuel.es_url'), [], [], 60.0)),
            'FR' => self::normalizeFrance($this->http->getJson((string) Config::get('providers.fuel.fr_url'), [
                'select' => 'avg(gazole_prix) as diesel, avg(sp95_prix) as sp95, avg(e10_prix) as e10, avg(sp98_prix) as sp98, avg(gplc_prix) as lpg',
                'limit' => 1,
            ], [], 30.0)),
            default => throw new ProviderException("País sense font de carburant: {$country}"),
        };
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, int>
     */
    public static function normalizeSpain(array $data): array
    {
        $stations = (array) ($data['ListaEESSPrecio'] ?? []);
        if ($stations === []) {
            throw new ProviderException('Geoportal: resposta sense estacions');
        }
        $out = [];
        foreach (self::ES_FIELDS as $fuel => $field) {
            $values = [];
            foreach ($stations as $s) {
                $raw = str_replace(',', '.', trim((string) ($s[$field] ?? '')));
                if ($raw !== '' && is_numeric($raw) && (float) $raw > 0.3) {
                    $values[] = (float) $raw;
                }
            }
            if ($values !== []) {
                $out[$fuel] = (int) round(self::median($values) * 1000);
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, int>
     */
    public static function normalizeFrance(array $data): array
    {
        $row = $data['results'][0] ?? null;
        if (!is_array($row)) {
            throw new ProviderException('Carburants FR: resposta sense dades');
        }
        $map = [
            'gasoline_95' => $row['sp95'] ?? $row['e10'] ?? null,
            'gasoline_98' => $row['sp98'] ?? null,
            'diesel' => $row['diesel'] ?? null,
            'lpg' => $row['lpg'] ?? null,
        ];
        $out = [];
        foreach ($map as $fuel => $value) {
            if (is_numeric($value) && (float) $value > 0.3) {
                $out[$fuel] = (int) round((float) $value * 1000);
            }
        }
        return $out;
    }

    /** @param list<float> $values */
    private static function median(array $values): float
    {
        sort($values);
        $n = count($values);
        return $n % 2 === 1 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
    }
}
