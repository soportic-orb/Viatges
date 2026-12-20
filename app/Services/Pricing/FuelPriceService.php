<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Core\Config;
use App\Core\Db;
use App\Services\Providers\CallContext;
use App\Services\Providers\ProviderGateway;
use App\Services\Providers\Providers;

/**
 * Preus de carburant per país (taula fuel_prices). S'actualitzen un cop al dia amb la feina
 * fuel.refresh; si un país no té dades pròpies es fa servir el país de referència (ES).
 */
final class FuelPriceService
{
    /** Dies a partir dels quals un preu es considera estimat. */
    private const STALE_DAYS = 3;

    public function __construct(private readonly ProviderGateway $gateway = new ProviderGateway())
    {
    }

    /** @return array<string, int> Preus desats per país (país => nombre de carburants) */
    public function refreshAll(): array
    {
        $provider = Providers::fuel();
        $saved = [];
        foreach ($provider->countries() as $country) {
            $prices = $this->gateway->call($provider->quotaProvider(), $provider->source() . ':' . $country,
                fn (): array => $provider->prices($country), CallContext::system());
            if ($prices === null || $prices === []) {
                continue;
            }
            foreach ($prices as $fuel => $milli) {
                Db::query(
                    'INSERT INTO fuel_prices (country, fuel_type, price_milli, date, source) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE price_milli = VALUES(price_milli), source = VALUES(source)',
                    [$country, $fuel, $milli, gmdate('Y-m-d'), $provider->source()]
                );
            }
            $saved[$country] = count($prices);
        }
        return $saved;
    }

    /**
     * Últim preu conegut.
     * @return array{price_milli: int, date: string, country: string, source: string, is_estimate: bool}|null
     */
    public function price(string $country, string $fuelType): ?array
    {
        foreach (array_unique([strtoupper($country), (string) Config::get('providers.fuel.fallback_country', 'ES')]) as $c) {
            $row = Db::first(
                'SELECT price_milli, date, source FROM fuel_prices WHERE country = ? AND fuel_type = ? ORDER BY date DESC LIMIT 1',
                [$c, $fuelType]
            );
            if ($row !== null) {
                $age = (int) (new \DateTimeImmutable((string) $row['date']))->diff(new \DateTimeImmutable('today'))->days;
                return [
                    'price_milli' => (int) $row['price_milli'],
                    'date' => (string) $row['date'],
                    'country' => $c,
                    'source' => (string) $row['source'],
                    'is_estimate' => $c !== strtoupper($country) || $row['source'] === 'reference' || $age > self::STALE_DAYS,
                ];
            }
        }
        return null;
    }
}
