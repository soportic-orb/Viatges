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
            fn (array $d): ?int => isset($d['offers'][0]['price_cents']) ? (int) $d['offers'][0]['price_cents'] : null,
            // Una cerca sense vols no es desa: «Torna a provar» ha de tornar a preguntar al proveïdor. Tampoc
            // compta com a fresca una llista amb ofertes caducades o a punt de caducar (0.19.3): les de Nuitee
            // duren menys que la memòria cau, i «Torna a buscar» ha de portar preus que es puguin reservar.
            fn (array $d): bool => ($d['offers'] ?? []) !== [] && !self::offersExpired((array) $d['offers']));
    }

    /**
     * Alguna oferta ja ha caducat o caduca d'aquí a menys de 5 minuts (el temps d'omplir les dades dels passatgers).
     *
     * @param array<mixed> $offers
     */
    public static function offersExpired(array $offers, int $marginSeconds = 300): bool
    {
        foreach ($offers as $o) {
            $at = is_array($o) && !empty($o['expires_at']) ? strtotime((string) $o['expires_at']) : false;
            if ($at !== false && $at <= time() + $marginSeconds) {
                return true;
            }
        }
        return false;
    }

    public function hotels(HotelQuery $query, CallContext $ctx): ProviderResult
    {
        $p = Providers::hotels();
        return $this->gateway->fetch('hotels', $p->source(), $p->quotaProvider(), $query->toArray(), self::ttl('hotels'),
            fn (): array => $p->search($query), $ctx,
            fn (array $d): ?int => isset($d['hotels'][0]['total_cents']) ? (int) $d['hotels'][0]['total_cents'] : null,
            fn (array $d): bool => ($d['hotels'] ?? []) !== []);
    }

    /**
     * Fitxa d'un hotel per reservar (0.19.0): del mateix proveïdor que les reserves, amb memòria cau compartida
     * i quota. Si falla, sense dades (la pàgina de l'hotel es mostra igualment amb les habitacions).
     */
    public function hotelDetails(string $hotelId, CallContext $ctx): ProviderResult
    {
        $p = Providers::booking();
        $real = Providers::isReal('booking');
        return $this->gateway->fetch('hotels', $real ? 'liteapi_hotel_details' : 'mock_hotel_details', $real ? 'liteapi' : 'mock_booking',
            ['hotel_id' => $hotelId, 'language' => 'es'], self::ttl('hotel_details'),
            static function () use ($p, $hotelId): array {
                try {
                    return $p->hotelDetails($hotelId);
                } catch (\App\Providers\Booking\BookingException $e) {
                    throw new \App\Providers\ProviderException('Fitxa de l\'hotel: ' . $e->getMessage());
                }
            }, $ctx, null,
            // Una fitxa sense nom (hotel desconegut) no es desa.
            static fn (array $d): bool => ($d['name'] ?? '') !== '');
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
    /**
     * Entitats de Wikidata (etiquetes, descripcions, imatge, municipi i articles), com a màxim 50.
     *
     * @param list<string> $ids
     * @param list<string> $langs
     */
    public function wikidataEntities(array $ids, array $langs, CallContext $ctx): ProviderResult
    {
        $p = Providers::wikimedia();
        $ids = array_values(array_unique($ids));
        sort($ids);
        return $this->gateway->fetch('places', $p->source(), $p->quotaProvider(), ['op' => 'entities', 'ids' => $ids, 'langs' => $langs],
            self::ttl('wikimedia'), fn (): array => $p->entities($ids, $langs), $ctx);
    }

    /**
     * Introducció d'articles de la Viquipèdia o la Wikipedia (com a màxim 20).
     *
     * @param list<string> $titles
     */
    public function wikipediaExtracts(array $titles, string $lang, CallContext $ctx): ProviderResult
    {
        $p = Providers::wikimedia();
        $titles = array_values(array_unique($titles));
        sort($titles);
        return $this->gateway->fetch('places', $p->source(), $p->quotaProvider(), ['op' => 'extracts', 'titles' => $titles, 'lang' => $lang],
            self::ttl('wikimedia'), fn (): array => $p->extracts($titles, $lang), $ctx);
    }

    /**
     * Miniatura i atribució de fitxers de Wikimedia Commons (com a màxim 50).
     *
     * @param list<string> $files
     */
    public function commonsFiles(array $files, CallContext $ctx): ProviderResult
    {
        $p = Providers::wikimedia();
        $files = array_values(array_unique($files));
        sort($files);
        return $this->gateway->fetch('places', $p->source(), $p->quotaProvider(), ['op' => 'files', 'files' => $files],
            self::ttl('wikimedia'), fn (): array => $p->files($files), $ctx);
    }

    /** Població d'unes coordenades (Nominatim). Només coordenades de llocs públics, mai de persones. */
    public function locality(float $lat, float $lon, string $lang, CallContext $ctx): ProviderResult
    {
        $p = Providers::geocoder();
        return $this->gateway->fetch('places', $p->source(), $p->quotaProvider(),
            ['op' => 'reverse', 'lat' => round($lat, 4), 'lon' => round($lon, 4), 'lang' => $lang],
            self::ttl('reverse'), fn (): array => $p->locality($lat, $lon, $lang), $ctx);
    }
}
