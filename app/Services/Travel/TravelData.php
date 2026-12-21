<?php

declare(strict_types=1);

namespace App\Services\Travel;

use App\Core\Config;
use App\Providers\Availability\AvailabilityQuery;
use App\Providers\Flights\FlightQuery;
use App\Providers\Hotels\HotelQuery;
use App\Providers\Places\PlacesQuery;
use App\Providers\Routes\RouteQuery;
use App\Services\Providers\CallContext;
use App\Services\Providers\ProviderGateway;
use App\Services\Providers\ProviderResult;
use App\Services\Providers\Providers;

/**
 * Façana per al motor: cada consulta passa pel ProviderGateway (memòria cau compartida,
 * quotes, registre i mode estimat). Cap mètode llança excepcions per culpa d'un proveïdor.
 */
final class TravelData
{
    public function __construct(private readonly ProviderGateway $gateway = new ProviderGateway())
    {
    }

    private static function ttl(string $key): int
    {
        return (int) Config::get("providers.ttl.{$key}", 86400);
    }

    public function flights(FlightQuery $query, CallContext $ctx): ProviderResult
    {
        $p = Providers::flights();
        return $this->gateway->fetch('flights', $p->source(), $p->quotaProvider(), $query->toArray(), self::ttl('flights'),
            fn (): array => $p->search($query), $ctx,
            fn (array $d): ?int => isset($d['offers'][0]['price_cents']) ? (int) $d['offers'][0]['price_cents'] : null);
    }

    public function hotels(HotelQuery $query, CallContext $ctx): ProviderResult
    {
        $p = Providers::hotels();
        return $this->gateway->fetch('hotels', $p->source(), $p->quotaProvider(), $query->toArray(), self::ttl('hotels'),
            fn (): array => $p->search($query), $ctx,
            fn (array $d): ?int => isset($d['hotels'][0]['total_cents']) ? (int) $d['hotels'][0]['total_cents'] : null);
    }

    /** Disponibilitat real: només en guardar una proposta o amb «Verificar disponibilitat». */
    public function availability(AvailabilityQuery $query, CallContext $ctx): ProviderResult
    {
        $p = Providers::availability();
        return $this->gateway->fetch('hotels', $p->source(), $p->quotaProvider(), $query->toArray(), self::ttl('availability'),
            fn (): array => $p->rates($query), $ctx,
            fn (array $d): ?int => isset($d['hotels'][0]['cheapest_cents']) ? (int) $d['hotels'][0]['cheapest_cents'] : null);
    }

    public function route(RouteQuery $query, CallContext $ctx): ProviderResult
    {
        $p = Providers::routes();
        return $this->gateway->fetch('routes', $p->source(), $p->quotaProvider(), $query->toArray(), self::ttl('routes'),
            fn (): array => $p->route($query), $ctx);
    }

    /** Geocodificació (només poblacions o adreces de sortida; mai dades de persones). */
    public function geocode(string $text, CallContext $ctx, ?string $country = null): ProviderResult
    {
        $p = Providers::routes();
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        $query = ['text' => mb_strtolower($text)] + ($country !== null ? ['country' => strtoupper($country)] : []);
        return $this->gateway->fetch('places', $p->geocodeSource(), $p->geocodeQuotaProvider(), $query,
            self::ttl('geocode'), fn (): array => ['results' => $p->geocode($text, $country)], $ctx,
            cacheable: static fn (array $data): bool => ($data['results'] ?? []) !== []);
    }

    public function places(PlacesQuery $query, CallContext $ctx): ProviderResult
    {
        $p = Providers::places();
        return $this->gateway->fetch('places', $p->source(), $p->quotaProvider(), $query->toArray(), self::ttl('places'),
            fn (): array => $p->around($query), $ctx);
    }

    /** Resum de Wikivoyage: castellà i, si no hi ha article, anglès. */
    public function destinationSummary(string $title, CallContext $ctx): ProviderResult
    {
        $p = Providers::wiki();
        $last = new ProviderResult(null, false, true, null, 'missing');
        foreach ((array) Config::get('providers.wikivoyage.languages', ['es', 'en']) as $lang) {
            $result = $this->gateway->fetch('places', $p->source(), $p->quotaProvider(), ['title' => mb_strtolower($title), 'lang' => $lang],
                self::ttl('wiki'), fn (): array => $p->summary($title, (string) $lang), $ctx);
            if ($result->hasData() && empty($result->data['missing'])) {
                return $result;
            }
            $last = $result;
        }
        return $last;
    }
}
