<?php

declare(strict_types=1);

namespace App\Services\Booking;

/**
 * Extres del vol (0.19.0): seients, maletes i altres serveis que la companyia ofereix després del prebook
 * (`servicesAttachable` de Nuitee). Prepara la pantalla per trams i passatgers i valida el que es tria.
 *
 * Al formulari, cada extra s'identifica per la seva posició a la llista desada (`services`), mai per
 * l'identificador de Nuitee: seat[tram][passatger] = n, bag[tram][passatger][n] = quantitat,
 * other[tram][passatger][] = n.
 */
final class FlightExtras
{
    private const TYPES = ['adult' => 'ADT', 'child' => 'CHD', 'infant' => 'INF'];

    /**
     * Trams amb el que es pot triar a cadascun, per a la vista.
     *
     * @param array<string, mixed> $extras details.extras de la reserva
     * @param list<array<string, mixed>> $passengers details.passengers (name, type), en l'ordre del prebook
     * @param array<string, mixed> $legs Trams de l'oferta (legs i return_legs), per posar nom als trams
     * @return list<array<string, mixed>>
     */
    public static function segments(array $extras, array $passengers, array $legs = []): array
    {
        $services = array_values((array) ($extras['services'] ?? []));
        $keys = array_keys((array) ($extras['segments'] ?? []));
        if ($keys === []) {
            $keys = array_values(array_unique(array_map(static fn (array $s): string => (string) ($s['segment'] ?? ''), $services)));
        }
        $out = [];
        foreach ($keys as $i => $key) {
            $key = (string) $key;
            $leg = $legs[$i] ?? null;
            $label = ($extras['segments'][$key] ?? null)
                ?: (is_array($leg) && !empty($leg['from']) ? $leg['from'] . ' → ' . $leg['to'] : t('Tram :n', ['n' => $i + 1]));
            $segment = ['index' => $i, 'key' => $key, 'label' => (string) $label, 'passengers' => []];
            foreach ($passengers as $p => $pax) {
                $type = self::TYPES[$pax['type'] ?? 'adult'] ?? 'ADT';
                $mine = array_filter($services, static fn (array $s): bool => (string) ($s['segment'] ?? '') === $key
                    && (($s['passenger_type'] ?? null) === null || $s['passenger_type'] === $type));
                $seats = $type === 'INF' ? [] : array_filter($mine, static fn (array $s): bool => $s['category'] === 'seat');
                $segment['passengers'][] = [
                    'index' => $p,
                    'name' => (string) ($pax['name'] ?? ''),
                    'type' => (string) ($pax['type'] ?? 'adult'),
                    'seat_map' => $seats !== [] ? self::seatMap($seats) : null,
                    'bags' => array_filter($mine, static fn (array $s): bool => $s['category'] === 'baggage'),
                    'other' => array_filter($mine, static fn (array $s): bool => $s['category'] === 'other'),
                ];
            }
            $out[] = $segment;
        }
        return $out;
    }

    /**
     * Plànol de seients: files i columnes, amb un passadís entre dues columnes de passadís.
     *
     * @param array<int, array<string, mixed>> $seats Serveis de seient (clau = posició a la llista)
     * @return array{columns: list<string|null>, rows: array<int, array<string, int>>, services: array<int, array<string, mixed>>}
     */
    public static function seatMap(array $seats): array
    {
        $rows = [];
        $positions = [];
        foreach ($seats as $n => $s) {
            $rows[(int) $s['seat']['row']][(string) $s['seat']['column']] = $n;
            $positions[(string) $s['seat']['column']] = (string) ($s['seat']['position'] ?? '');
        }
        ksort($rows);
        ksort($positions);
        $columns = [];
        $prev = null;
        foreach ($positions as $column => $position) {
            if ($prev !== null && $position === 'aisle' && $positions[$prev] === 'aisle') {
                $columns[] = null;
            }
            $columns[] = (string) $column;
            $prev = $column;
        }
        if (!in_array(null, $columns, true) && count($columns) >= 4) {
            // Sense posicions: passadís al mig (A B C | D E F).
            array_splice($columns, intdiv(count($columns), 2), 0, [null]);
        }
        return ['columns' => $columns, 'rows' => $rows, 'services' => $seats];
    }

    /**
     * Valida el que s'ha triat al formulari.
     *
     * @param array<string, mixed> $input seat, bag i other del formulari
     * @return array{selected: list<array{passenger_index: int, service_id: string, quantity: int}>, lines: list<array<string, mixed>>,
     *     extras_cents: int, choice: array<string, mixed>, errors: array<string, string>}
     */
    public static function select(array $extras, array $passengers, array $input, array $legs = []): array
    {
        $services = array_values((array) ($extras['services'] ?? []));
        $selected = $lines = $errors = [];
        $choice = ['seat' => [], 'bag' => [], 'other' => []];
        $cents = 0;
        $taken = [];
        $add = static function (array $s, int $p, int $qty, array $segment) use (&$selected, &$lines, &$cents, $passengers): void {
            $selected[] = ['passenger_index' => $p, 'service_id' => (string) $s['id'], 'quantity' => $qty];
            // Seients i maletes amb el text de la plataforma (en l'idioma de qui reserva); la resta, el de la companyia.
            $label = match ($s['category']) {
                'seat' => t('Seient :n', ['n' => $s['seat']['number']]),
                'baggage' => self::bagKind($s['bag']),
                default => (string) $s['label'],
            };
            $lines[] = ['label' => ($qty > 1 ? $qty . ' × ' : '') . $label, 'passenger' => (string) ($passengers[$p]['name'] ?? ''),
                'segment' => $segment['label'], 'price_cents' => (int) $s['price_cents'] * $qty, 'category' => (string) $s['category']];
            $cents += (int) $s['price_cents'] * $qty;
        };
        foreach (self::segments($extras, $passengers, $legs) as $segment) {
            $i = $segment['index'];
            foreach ($segment['passengers'] as $pax) {
                $p = $pax['index'];
                $field = "seat.{$i}.{$p}";
                $raw = $input['seat'][$i][$p] ?? '';
                $raw = is_scalar($raw) ? (string) $raw : 'x';
                if ($raw !== '') {
                    $n = (int) $raw;
                    $s = $pax['seat_map']['services'][$n] ?? null;
                    if ($s === null || !ctype_digit($raw)) {
                        $errors[$field] = t('Aquest seient no es pot triar.');
                    } elseif (empty($s['seat']['available'])) {
                        $errors[$field] = t('Aquest seient ja està ocupat.');
                    } elseif (isset($taken[$i][$s['seat']['number']])) {
                        $errors[$field] = t('Aquest seient ja l\'heu triat per a un altre passatger.');
                    } else {
                        $taken[$i][$s['seat']['number']] = true;
                        $choice['seat'][$i][$p] = $n;
                        $add($s, $p, 1, $segment);
                    }
                }
                foreach ((array) ($input['bag'][$i][$p] ?? []) as $n => $qty) {
                    $qty = is_scalar($qty) ? (int) $qty : 0;
                    $s = $pax['bags'][(int) $n] ?? null;
                    if ($qty <= 0) {
                        continue;
                    }
                    if ($s === null || $qty > (int) $s['bag']['max']) {
                        $errors["bag.{$i}.{$p}"] = t('Aquesta quantitat de maletes no es pot triar.');
                        continue;
                    }
                    $choice['bag'][$i][$p][(int) $n] = $qty;
                    $add($s, $p, $qty, $segment);
                }
                foreach (array_unique(array_map(static fn (mixed $v): int => is_scalar($v) ? (int) $v : -1, (array) ($input['other'][$i][$p] ?? []))) as $n) {
                    $s = $pax['other'][$n] ?? null;
                    if ($s === null) {
                        $errors["other.{$i}.{$p}"] = t('Aquest servei no es pot triar.');
                        continue;
                    }
                    $choice['other'][$i][$p][] = $n;
                    $add($s, $p, 1, $segment);
                }
            }
        }
        return ['selected' => $selected, 'lines' => $lines, 'extras_cents' => $cents, 'choice' => $choice, 'errors' => $errors];
    }

    /** Tipus i pes d'una maleta: «Maleta facturada · 23 kg». */
    public static function bagKind(array $bag): string
    {
        $label = self::bagLabel(['pieces' => 1] + $bag);
        $label = (string) preg_replace('/^1 /', '', $label);
        return mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1);
    }

    /** Descripció d'una maleta: «1 maleta facturada · 23 kg». */
    public static function bagLabel(array $bag): string
    {
        $kind = match ($bag['type'] ?? '') {
            'cabin' => t('maleta de cabina'),
            'equipment' => t('equipament esportiu'),
            default => t('maleta facturada'),
        };
        $weight = !empty($bag['weight_kg']) ? ' · ' . t(':n kg', ['n' => rtrim(rtrim(number_format((float) $bag['weight_kg'], 1, ',', ''), '0'), ',')]) : '';
        return (string) ($bag['pieces'] ?? 1) . ' ' . $kind . $weight;
    }
}
