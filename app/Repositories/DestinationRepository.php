<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;

/**
 * Destinacions conegudes (compartides entre famílies, sense dades privades).
 */
final class DestinationRepository
{
    /** Clau normalitzada: país + nom sense accents ni signes (p. ex. «es-cadaques»). */
    public static function key(string $name, string $country): string
    {
        // intl és opcional al servidor: si no hi és, iconv fa la transliteració.
        $ascii = function_exists('transliterator_transliterate')
            ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name)
            : strtolower((string) @iconv('UTF-8', 'ASCII//TRANSLIT', $name));
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
        return strtolower($country) . '-' . mb_substr($slug !== '' ? $slug : 'desti', 0, 110);
    }

    /** @param array{name: string, country: string, lat: ?float, lon: ?float, airport_iata: ?string, station: ?string, landmark: ?string} $d */
    public function upsert(string $key, array $d): void
    {
        Db::query(
            'INSERT INTO destinations (destination_key, name, country, lat, lon, airport_iata, station, landmark_query)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE name = VALUES(name), lat = COALESCE(VALUES(lat), lat), lon = COALESCE(VALUES(lon), lon),
                 airport_iata = COALESCE(VALUES(airport_iata), airport_iata), station = COALESCE(VALUES(station), station),
                 landmark_query = COALESCE(VALUES(landmark_query), landmark_query)',
            [$key, $d['name'], strtoupper($d['country']), $d['lat'], $d['lon'], $d['airport_iata'], $d['station'], $d['landmark']]
        );
    }

    /** @return array<string, mixed>|null */
    public function find(string $key): ?array
    {
        return Db::first('SELECT * FROM destinations WHERE destination_key = ?', [$key]);
    }
}
