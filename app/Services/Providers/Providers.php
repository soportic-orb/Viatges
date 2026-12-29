<?php

declare(strict_types=1);

namespace App\Services\Providers;

use App\Core\Config;
use App\Providers as P;

/**
 * Tria la implementació de cada àmbit segons .env (`PROVIDER_X=mock|real`).
 * Els tests poden substituir-ne qualsevol amb fake().
 */
final class Providers
{
    private const MAP = [
        // 0.18.0: el mode real de vols i hotels és Nuitee (es poden reservar); SerpApi queda amb el mode «serpapi».
        'flights' => ['mock' => P\Flights\MockFlightProvider::class, 'real' => P\Flights\NuiteeFlightProvider::class,
            'serpapi' => P\Flights\SerpApiFlightProvider::class],
        'hotels' => ['mock' => P\Hotels\MockHotelProvider::class, 'real' => P\Hotels\LiteApiHotelProvider::class,
            'serpapi' => P\Hotels\SerpApiHotelProvider::class],
        'booking' => ['mock' => P\Booking\MockBookingProvider::class, 'real' => P\Booking\NuiteeBookingProvider::class],
        'availability' => ['mock' => P\Availability\MockAvailabilityProvider::class, 'real' => P\Availability\LiteApiAvailabilityProvider::class],
        'routes' => ['mock' => P\Routes\MockRouteProvider::class, 'real' => P\Routes\OrsRouteProvider::class],
        'fuel' => ['mock' => P\Fuel\MockFuelProvider::class, 'real' => P\Fuel\OpenDataFuelProvider::class],
        'places' => ['mock' => P\Places\MockPlacesProvider::class, 'real' => P\Places\OverpassPlacesProvider::class],
        'wiki' => ['mock' => P\Wiki\MockWikiProvider::class, 'real' => P\Wiki\WikivoyageProvider::class],
        'wikimedia' => ['mock' => P\Wiki\MockWikimediaProvider::class, 'real' => P\Wiki\WikimediaApiProvider::class],
        'geocoder' => ['mock' => P\Geocoding\MockReverseGeocoder::class, 'real' => P\Geocoding\NominatimReverseGeocoder::class],
    ];

    private const PHOTOS = [
        'unsplash' => P\Photos\UnsplashPhotoProvider::class,
        'openverse' => P\Photos\OpenversePhotoProvider::class,
        'commons' => P\Photos\CommonsPhotoProvider::class,
    ];

    /** @var array<string, object|array<object>> */
    private static array $fakes = [];

    /** @param object|list<object>|null $instance Per a «photos», la llista ordenada de proveïdors. */
    public static function fake(string $area, object|array|null $instance): void
    {
        if ($instance === null) {
            unset(self::$fakes[$area]);
        } else {
            self::$fakes[$area] = $instance;
        }
    }

    public static function reset(): void
    {
        self::$fakes = [];
    }

    /** Àmbits que, si no tenen mode propi, segueixen el dels llocs. */
    private const FOLLOW_PLACES = ['wikimedia', 'geocoder'];

    public static function isReal(string $area): bool
    {
        $mode = (string) Config::get("providers.drivers.{$area}", 'mock');
        if ($mode === '' && in_array($area, self::FOLLOW_PLACES, true)) {
            $mode = (string) Config::get('providers.drivers.places', 'mock');
        }
        return in_array($mode, ['real', 'serpapi', 'liteapi', 'ors', 'overpass', 'wikivoyage', 'wikimedia', 'nominatim'], true);
    }

    private static function make(string $area): object
    {
        if (isset(self::$fakes[$area])) {
            return self::$fakes[$area];
        }
        $mode = (string) Config::get("providers.drivers.{$area}", 'mock');
        $class = self::MAP[$area][isset(self::MAP[$area][$mode]) && $mode !== 'real' ? $mode : (self::isReal($area) ? 'real' : 'mock')];
        return new $class();
    }

    public static function flights(): P\Flights\FlightProvider
    {
        return self::make('flights');
    }

    public static function booking(): P\Booking\BookingProvider
    {
        return self::make('booking');
    }

    public static function hotels(): P\Hotels\HotelProvider
    {
        return self::make('hotels');
    }

    public static function availability(): P\Availability\AvailabilityProvider
    {
        return self::make('availability');
    }

    public static function routes(): P\Routes\RouteProvider
    {
        return self::make('routes');
    }

    public static function fuel(): P\Fuel\FuelProvider
    {
        return self::make('fuel');
    }

    public static function places(): P\Places\PlacesProvider
    {
        return self::make('places');
    }

    public static function wiki(): P\Wiki\WikiProvider
    {
        return self::make('wiki');
    }

    public static function wikimedia(): P\Wiki\WikimediaProvider
    {
        return self::make('wikimedia');
    }

    public static function geocoder(): P\Geocoding\ReverseGeocoder
    {
        return self::make('geocoder');
    }

    /** @return list<P\Photos\PhotoProvider> En l'ordre de preferència. */
    public static function photos(): array
    {
        if (isset(self::$fakes['photos'])) {
            return (array) self::$fakes['photos'];
        }
        if (!self::isReal('photos')) {
            return [new P\Photos\MockPhotoProvider()];
        }
        $list = [];
        foreach ((array) Config::get('providers.photos.order', array_keys(self::PHOTOS)) as $name) {
            if (isset(self::PHOTOS[$name]) && ($name !== 'unsplash' || Config::get('providers.unsplash.key', '') !== '')) {
                $class = self::PHOTOS[$name];
                $list[] = new $class();
            }
        }
        return $list;
    }
}
