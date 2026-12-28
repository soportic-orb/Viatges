<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\TransportProfileRepository;
use App\Repositories\Family\TravelerRepository;
use App\Services\Family\Age;
use DateTimeImmutable;

/**
 * Perfil d'una execució a partir de la finestra i la configuració de la família activa.
 *
 * - `ai`: l'única part que pot arribar a Claude. Només edats a la data del viatge, nombre de
 *   viatgers i preferències. Mai noms, correus, mesos o anys de naixement, ni la població de sortida
 *   (en lloc d'això, coordenades arrodonides a ~10 km i els aeroports).
 * - `trip`: dades de càlcul que es queden al servidor (coordenades d'origen, perfils de vehicle…).
 */
final class EngineProfile
{
    /**
     * Viatgers anonimitzats: nombre d'adults (mínim 1) i edats dels infants a la data indicada.
     *
     * @return array{adults: int, children_ages: list<int>, total: int}
     */
    public static function travellers(DateTimeImmutable $at): array
    {
        $adults = 0;
        $ages = [];
        foreach ((new TravelerRepository())->all() as $t) {
            if ($t['kind'] === 'child') {
                $ages[] = Age::at((int) $t['birth_month'], (int) $t['birth_year'], $at);
            } else {
                $adults++;
            }
        }
        sort($ages);
        $adults = max(1, $adults);
        return ['adults' => $adults, 'children_ages' => $ages, 'total' => $adults + count($ages)];
    }

    /**
     * @param array<string, mixed> $window Fila d'availability_windows
     * @return array{ai: array<string, mixed>, trip: array<string, mixed>}
     */
    public static function build(array $window): array
    {
        $prefs = (new PreferencesRepository())->current();
        $start = new DateTimeImmutable((string) $window['starts_on']);
        $end = new DateTimeImmutable((string) $window['ends_on']);
        $kind = (string) $window['kind'];

        ['adults' => $adults, 'children_ages' => $ages] = self::travellers($start);

        $vehicles = [];
        foreach ((new TransportProfileRepository())->all() as $p) {
            $vehicles[$p['kind']] ??= [
                'kind' => (string) $p['kind'],
                'consumption_l_100km' => (float) $p['consumption_l_100km'],
                'fuel_type' => (string) $p['fuel_type'],
                'max_km_day' => $p['max_km_day'] !== null ? (int) $p['max_km_day'] : null,
                'height_m' => $p['height_m'] !== null ? (float) $p['height_m'] : null,
                'avoid_tolls' => (bool) $p['avoid_tolls'],
            ];
        }

        $windowModes = json_list($window['transport_modes'] ?? null);
        $modes = $windowModes !== [] ? $windowModes : (array) $prefs['transport_modes'];
        // Cotxe i autocaravana només si la família té el vehicle configurat.
        $modes = array_values(array_filter($modes, static fn (string $m): bool => !in_array($m, ['car', 'campervan'], true) || isset($vehicles[$m])));

        $tripTypes = !empty($window['trip_type']) ? [(string) $window['trip_type']] : (array) $prefs['trip_types'];
        $maxMinutes = (int) ($kind === 'getaway' ? ($prefs['getaway_max_travel_minutes'] ?? 180) : ($prefs['trip_max_travel_minutes'] ?? 480));
        $history = (new ProposalRepository())->history();
        $committed = (new ProposalRepository())->committedKeys();
        $committedNames = (new ProposalRepository())->namesFor($committed);
        $elsewhere = (new ProposalRepository())->activeElsewhere((int) $window['id'], (new DateTimeImmutable('today'))->format('Y-m-d'));
        // Els viatges fets i valorats (F7) també orienten la descoberta.
        $done = (new \App\Repositories\Family\TripDoneRepository())->history();
        $history['saved'] = self::uniqueByKey(array_merge($done['liked'], $history['saved']));
        $history['discarded'] = self::uniqueByKey(array_merge($done['avoid'], $history['discarded']));
        $nights = max(1, (int) $start->diff($end)->days);

        $lat = isset($prefs['origin_lat']) ? (float) $prefs['origin_lat'] : null;
        $lon = isset($prefs['origin_lon']) ? (float) $prefs['origin_lon'] : null;

        $scope = $kind === 'getaway' ? array_values((array) ($prefs['getaway_scope'] ?? [])) : [];
        $ai = [
            'kind' => $kind,
            'starts_on' => $start->format('Y-m-d'),
            'ends_on' => $end->format('Y-m-d'),
            'nights' => $nights,
            'month' => (int) $start->format('n'),
            // Estació de l'any a la sortida: les destinacions i el pla s'hi han d'adaptar.
            'season' => Season::name($start),
            'travellers' => ['adults' => $adults, 'children_ages' => $ages, 'total' => $adults + count($ages)],
            'trip_types' => array_values($tripTypes),
            'transport_modes' => $modes,
            'max_travel_minutes' => $maxMinutes,
            'budget_per_night_cents' => $prefs['budget_per_night_cents'] !== null ? (int) $prefs['budget_per_night_cents'] : null,
            'getaway_max_cents' => $kind === 'getaway' && $prefs['getaway_max_cents'] !== null ? (int) $prefs['getaway_max_cents'] : null,
            'lodging_types' => array_values((array) $prefs['lodging_types']),
            'child_interests' => array_values((array) $prefs['child_interests']),
            'child_effort_level' => $prefs['child_effort_level'] ?? null,
            'child_effort_max_minutes' => $prefs['child_effort_max_minutes'] !== null ? (int) $prefs['child_effort_max_minutes'] : null,
            'getaway_scope' => $scope,
            'europe' => self::europe($kind, $modes, $scope, (array) $prefs['origin_airports']),
            'origin' => [
                'approx_lat' => $lat !== null ? round($lat, 1) : null,
                'approx_lon' => $lon !== null ? round($lon, 1) : null,
                'airports' => array_values((array) $prefs['origin_airports']),
            ],
            'history' => [
                'liked' => array_column($history['saved'], 'name'),
                'avoid' => array_column($history['discarded'], 'name'),
            ],
            // Destinacions que ja faran o ja han fet: mai més (ni amb un altre tema).
            'never_again' => $committedNames,
            // Destinacions ja proposades en altres períodes: no es repeteixen si no és amb un tema diferent.
            'already_proposed' => array_values(array_map(
                static fn (array $d): array => ['name' => $d['name'], 'themes' => array_values(array_filter($d['themes'], static fn (string $t): bool => $t !== ''))],
                $elsewhere
            )),
            // Valoracions (estrelles, nota netejada i «m'agrada») de propostes anteriors.
            'feedback' => (new FamilyFeedback())->forAi(),
        ];

        $trip = [
            'window_id' => (int) $window['id'],
            'origin_lat' => $lat,
            'origin_lon' => $lon,
            'origin_country' => 'ES',
            'origin_airports' => array_values((array) $prefs['origin_airports']),
            'vehicles' => $vehicles,
            // També les descartades «per més endavant» en aquest mateix període (en d'altres sí que poden sortir).
            'discarded_keys' => array_values(array_unique(array_merge(array_column($history['discarded'], 'key'),
                (new ProposalRepository())->laterKeysForWindow((int) $window['id'])))),
            'elsewhere' => array_map(static fn (array $d): array => $d['themes'], $elsewhere),
            'committed_keys' => $committed,
            'saved_keys' => array_column($history['saved'], 'key'),
            'score_weights' => is_array($w = json_decode((string) ($prefs['score_weights'] ?? ''), true)) ? $w : [],
        ];
        return ['ai' => $ai, 'trip' => $trip];
    }

    /**
     * Destinacions europees (fora d'Espanya i d'Andorra) que ha d'incloure la descoberta.
     * Viatges: si hi ha avió o tren, com a mínim un terç de les candidates. Escapades: només amb l'àmbit
     * «Europa amb vol directe», avió permès i aeroport de sortida; s'hi compta només el temps de vol.
     *
     * @param list<string> $modes @param list<string> $scope @param list<string> $airports
     * @return array{wanted: bool, min_candidates: int, flight_max_minutes: ?int}
     */
    public static function europe(string $kind, array $modes, array $scope, array $airports): array
    {
        $count = (int) Config::get('engine.discover_count', 12);
        if ($kind === 'getaway') {
            $ok = in_array('europe_flights', $scope, true) && in_array('plane', $modes, true) && $airports !== [];
            return ['wanted' => $ok, 'min_candidates' => $ok ? (int) ceil($count / 3) : 0,
                'flight_max_minutes' => $ok ? (int) Config::get('engine.europe.getaway_flight_max_minutes', 150) : null];
        }
        $ok = array_intersect($modes, ['plane', 'train']) !== [];
        return ['wanted' => $ok, 'min_candidates' => $ok ? (int) ceil($count / 3) : 0, 'flight_max_minutes' => null];
    }

    /**
     * @param list<array{key: string, name: string}> $rows
     * @return list<array{key: string, name: string}>
     */
    private static function uniqueByKey(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[$r['key']] ??= $r;
        }
        return array_values($out);
    }
}
