<?php

declare(strict_types=1);

namespace App\Providers\Ai;

/**
 * Respostes simulades realistes per a les tasques del motor (mode PROVIDER_AI=mock), perquè tot
 * el flux funcioni sense clau. Són deterministes i fan servir només dades de l'entrada.
 */
final class MockResponses
{
    /** [nom, país, lat, lon, aeroport, estació, element emblemàtic, tipus] */
    private const DESTINATIONS = [
        ['Cadaqués', 'ES', 42.2888, 3.2779, 'GRO', 'Figueres Vilafant', 'badia de Cadaqués', ['beach', 'culture']],
        ['Vall de Boí', 'ES', 42.5216, 0.8355, null, null, 'església de Sant Climent de Taüll', ['mountain', 'culture', 'nature']],
        ['Delta de l\'Ebre', 'ES', 40.7065, 0.7300, 'REU', 'L\'Aldea-Amposta-Tortosa', 'llacunes del Delta de l\'Ebre', ['nature', 'beach']],
        ['Olot', 'ES', 42.1817, 2.4890, 'GRO', null, 'volcà de Santa Margarida', ['nature', 'rural']],
        ['Salou', 'ES', 41.0763, 1.1416, 'REU', 'Salou', 'platja de Llevant de Salou', ['beach', 'theme_park']],
        ['Andorra la Vella', 'AD', 42.5063, 1.5218, null, null, 'vall d\'Andorra', ['mountain', 'snow', 'nature']],
        ['Carcassona', 'FR', 43.2130, 2.3491, 'CCF', 'Carcassonne', 'ciutat medieval de Carcassona', ['culture', 'city']],
        ['Perpinyà', 'FR', 42.6887, 2.8948, 'PGF', 'Perpignan', 'Castellet de Perpinyà', ['city', 'culture']],
        ['Peníscola', 'ES', 40.3596, 0.4069, 'CDT', 'Benicarló-Peníscola', 'castell de Peníscola', ['beach', 'culture']],
        ['València', 'ES', 39.4699, -0.3763, 'VLC', 'València Joaquín Sorolla', 'Ciutat de les Arts i les Ciències', ['city', 'beach', 'culture']],
        ['Tolosa', 'FR', 43.6047, 1.4442, 'TLS', 'Toulouse Matabiau', 'Capitole de Tolosa', ['city', 'culture']],
        ['Ciutadella de Menorca', 'ES', 40.0012, 3.8410, 'MAH', null, 'cala Macarelleta', ['beach', 'nature']],
        ['Lisboa', 'PT', 38.7223, -9.1393, 'LIS', null, 'torre de Belém', ['city', 'culture']],
        ['Annecy', 'FR', 45.8992, 6.1294, 'GVA', 'Annecy', 'llac d\'Annecy', ['mountain', 'nature']],
        ['Roma', 'IT', 41.9028, 12.4964, 'FCO', 'Roma Termini', 'Colosseu de Roma', ['city', 'culture']],
        ['Albarrasí', 'ES', 40.4077, -1.4440, null, null, 'muralles d\'Albarrasí', ['culture', 'rural']],
    ];

    /** Frase de temporada del mock (Claude la redacta per a cada destinació). */
    private const WHY_NOW = [
        'winter' => ['A l\'hivern hi ha menys gent i ambient de festes; cal roba d\'abric.', 'En invierno hay menos gente y ambiente de fiestas; hace falta ropa de abrigo.'],
        'spring' => ['A la primavera el temps és suau i la natura és en plena floració.', 'En primavera el tiempo es suave y la naturaleza está en plena floración.'],
        'summer' => ['A l\'estiu els dies són llargs i hi ha activitats a l\'aire lliure per als infants.', 'En verano los días son largos y hay actividades al aire libre para los niños.'],
        'autumn' => ['A la tardor el clima és agradable i els boscos canvien de color.', 'En otoño el clima es agradable y los bosques cambian de color.'],
    ];

    /** @return array<string, mixed>|null */
    public static function for(AiRequest $request): ?array
    {
        return match ($request->task) {
            'discover_destinations' => self::discover($request->input),
            'compose_plan' => self::compose($request->input),
            'photo_pick' => self::photoPick($request->input),
            'activity_guide' => self::activityGuide($request->input),
            'season_check' => self::seasonCheck($request->input),
            default => null,
        };
    }

    /**
     * Com Claude, amb una regla senzilla: la platja (pel nom, el tema o una destinació de platja coneguda)
     * és fora de temporada de novembre a març; la resta, de temporada.
     *
     * @param array<string, mixed> $in
     */
    private static function seasonCheck(array $in): array
    {
        $text = mb_strtolower(($in['destination'] ?? '') . ' ' . ($in['theme'] ?? ''));
        $beach = (bool) preg_match('/platj|salou|cadaqu|menorca|pen[ií]scola|costa/u', $text);
        $cold = in_array((int) ($in['month'] ?? 6), [11, 12, 1, 2, 3], true);
        return $beach && $cold
            ? ['in_season' => false, 'reason' => 'La platja és el principal atractiu i en aquesta època no és temporada de banys.']
            : ['in_season' => true, 'reason' => 'Es pot gaudir en aquesta època de l\'any.'];
    }

    /**
     * Fitxa simulada d'una activitat, feta només amb el nom, el tipus i la població que rep.
     *
     * @param array<string, mixed> $in
     */
    private static function activityGuide(array $in): array
    {
        $name = (string) ($in['name'] ?? '');
        $place = (string) ($in['place'] ?? '');
        $where = $place !== '' ? " ({$place})" : '';
        $hasHours = ($in['opening_hours'] ?? null) !== null;
        return [
            'ca' => [
                'what' => "A {$name}{$where} podeu recórrer el recinte i descobrir-ne la història amb calma.",
                'why' => 'És una visita curta i variada, fàcil de combinar amb un passeig pels voltants.',
                'tip' => $hasHours ? '' : 'Abans d\'anar-hi, reviseu l\'horari al web.',
            ],
            'es' => [
                'what' => "En {$name}{$where} podéis recorrer el recinto y descubrir su historia con calma.",
                'why' => 'Es una visita corta y variada, fácil de combinar con un paseo por los alrededores.',
                'tip' => $hasHours ? '' : 'Antes de ir, revisad el horario en la web.',
            ],
        ];
    }

    /** @param array<string, mixed> $in */
    private static function discover(array $in): array
    {
        $wanted = (array) ($in['trip_types'] ?? []);
        // Com Claude: res de `history.avoid` ni de `never_again`; les de `already_proposed`, al final i amb un tema
        // diferencial (el motor només les accepta si el tema és nou).
        $avoid = array_map('mb_strtolower', array_merge((array) ($in['history']['avoid'] ?? []), (array) ($in['never_again'] ?? [])));
        $proposed = array_map('mb_strtolower', array_column((array) ($in['already_proposed'] ?? []), 'name'));
        $list = array_values(array_filter(self::DESTINATIONS, static fn (array $d): bool => !in_array(mb_strtolower($d[0]), $avoid, true)));
        // Primer les noves i, d'aquestes, les que encaixen amb els tipus demanats (ordre estable).
        $rank = static fn (array $d): array => [in_array(mb_strtolower($d[0]), $proposed, true) ? 1 : 0, array_intersect($d[7], $wanted) !== [] ? 0 : 1];
        usort($list, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));
        $out = [];
        foreach (array_slice($list, 0, 15) as $d) {
            $out[] = [
                'name' => $d[0], 'country' => $d[1], 'lat' => $d[2], 'lon' => $d[3], 'airport_iata' => $d[4],
                'station' => $d[5], 'landmark' => $d[6], 'trip_types' => $d[7],
                'reason' => 'Bona opció per a aquestes dates: ' . mb_strtolower(implode(' i ', array_map(
                    static fn (string $t): string => (string) (\App\Core\Config::get('catalog.trip_types', [])[$t] ?? $t), array_slice($d[7], 0, 2)
                ))) . ', amb activitats per a totes les edats.',
                'reason_es' => 'Buena opción para estas fechas, con actividades para todas las edades.',
                'why_now' => (self::WHY_NOW[(string) ($in['season'] ?? '')] ?? self::WHY_NOW['spring'])[0],
                'why_now_es' => (self::WHY_NOW[(string) ($in['season'] ?? '')] ?? self::WHY_NOW['spring'])[1],
                'theme' => in_array(mb_strtolower($d[0]), $proposed, true) ? 'Ruta alternativa' : '',
                'theme_es' => in_array(mb_strtolower($d[0]), $proposed, true) ? 'Ruta alternativa' : '',
            ];
        }
        return ['candidates' => $out];
    }

    /**
     * Tria la primera candidata que no sembli un retrat.
     *
     * @param array<string, mixed> $in
     */
    private static function photoPick(array $in): array
    {
        foreach ((array) ($in['candidates'] ?? []) as $c) {
            if (array_intersect((array) ($c['tags'] ?? []), ['portrait', 'person', 'people']) === []) {
                return ['index' => (int) $c['index'], 'alt' => mb_substr('Vista de ' . ($in['destination'] ?? 'la destinació'), 0, 160)];
            }
        }
        return ['index' => -1, 'alt' => ''];
    }

    /** @param array<string, mixed> $in */
    private static function compose(array $in): array
    {
        $days = max(1, (int) ($in['days_count'] ?? 1));
        $acts = array_column((array) ($in['activities'] ?? []), 'id');
        $sights = array_column((array) ($in['sights'] ?? []), 'id');
        $food = array_column((array) ($in['restaurants'] ?? []), 'id');
        $stops = array_merge($acts, $sights);
        $plan = [];
        for ($d = 1; $d <= $days; $d++) {
            $first = $d === 1;
            $last = $d === $days && $days > 1;
            $slots = [];
            foreach (['morning' => '10:00', 'afternoon' => '16:30', 'evening' => '19:00'] as $part => $time) {
                if ($stops === [] || (($first || $last) && $part !== 'afternoon')) {
                    continue;
                }
                $id = $stops[($d * 3 + count($slots)) % count($stops)];
                $slots[] = ['part' => $part, 'stops' => [[
                    'place_id' => $id, 'time' => $time, 'duration_min' => 90,
                    'why' => 'Encaixa amb les edats dels infants i queda a prop del centre.',
                    'why_es' => 'Encaja con la edad de los niños y queda cerca del centro.',
                ]]];
            }
            if ($slots === [] && $stops !== []) {
                $slots[] = ['part' => 'afternoon', 'stops' => [['place_id' => $stops[0], 'time' => '17:00', 'duration_min' => 60,
                    'why' => 'Una primera visita tranquil·la.', 'why_es' => 'Una primera visita tranquila.']]];
            }
            if ($slots === []) {
                $slots[] = ['part' => 'afternoon', 'stops' => []];
            }
            $plan[] = [
                'day_number' => $d,
                'title' => $first ? 'Arribada i primer tomb' : ($last ? 'Últim matí i tornada' : 'Dia ' . $d . ' a ' . ($in['destination']['name'] ?? 'la destinació')),
                'title_es' => $first ? 'Llegada y primer paseo' : ($last ? 'Última mañana y vuelta' : 'Día ' . $d . ' en ' . ($in['destination']['name'] ?? 'el destino')),
                'summary' => $first ? 'Viatge, instal·lació a l\'allotjament i passeig tranquil per situar-vos.'
                    : ($last ? 'Matí lleuger abans de tornar, sense presses.' : 'Activitat principal al matí, dinar sense pressa i tarda tranquil·la.'),
                'summary_es' => $first ? 'Viaje, instalación en el alojamiento y paseo tranquilo para situaros.'
                    : ($last ? 'Mañana ligera antes de volver, sin prisas.' : 'Actividad principal por la mañana, comida sin prisa y tarde tranquila.'),
                'pace' => ($first || $last) ? 'calm' : 'balanced',
                'slots' => $slots,
                'lunch_ids' => $first ? [] : array_slice($food, 0, 2),
                'dinner_ids' => $last ? [] : (array_slice($food, 2, 2) ?: array_slice($food, 0, 1)),
            ];
        }
        $lodging = $in['lodgings'][0]['id'] ?? null;
        return [
            'why' => 'Encaixa amb el que busqueu: ' . ($in['destination']['name'] ?? 'la destinació') . ' té activitats adequades per a les edats dels infants i un trajecte assumible.',
            'why_es' => 'Encaja con lo que buscáis: ' . ($in['destination']['name'] ?? 'el destino') . ' tiene actividades adecuadas para la edad de los niños y un trayecto asumible.',
            'days' => $plan,
            'walk' => ['title' => 'Passeig pel nucli antic', 'title_es' => 'Paseo por el casco antiguo',
                'intro' => 'Un recorregut curt i pla pels llocs més interessants del centre, amb parades per descansar.',
                'intro_es' => 'Un recorrido corto y llano por los lugares más interesantes del centro, con paradas para descansar.',
                'point_ids' => array_slice($sights, 0, 5)],
            'lodging' => ['lodging_id' => $lodging, 'reason' => $lodging !== null ? 'Bona relació entre preu i valoració per a famílies.' : 'No hi ha opcions consultades.',
                'reason_es' => $lodging !== null ? 'Buena relación entre precio y valoración para familias.' : 'No hay opciones consultadas.'],
            'tips' => ['Reserveu les activitats amb places limitades amb antelació.'],
            'tips_es' => ['Reservad con antelación las actividades con plazas limitadas.'],
        ];
    }
}
