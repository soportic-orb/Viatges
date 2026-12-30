<?php

declare(strict_types=1);

namespace App\Providers\Flights;

use App\Core\Config;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Vols de Nuitee (LiteAPI, POST /flights/rates). Substitueix SerpApi des de 0.18.0 perquè les ofertes es
 * poden reservar des de la plataforma (offer_id). Una cerca per aeroport d'origen (les cames només admeten
 * un origen), d'anada i tornada. Només composició del grup: adults (12 anys o més), infants (2-11) i nadons.
 * Documentació: https://docs.nuitee.com/reference/post_flights-rates (consultada el 29-12-2026).
 */
final class NuiteeFlightProvider implements FlightProvider
{
    private const MAX_OFFERS = 15;

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function source(): string
    {
        return 'nuitee_flights';
    }

    public function quotaProvider(): string
    {
        return 'liteapi';
    }

    public function search(FlightQuery $query): array
    {
        $key = (string) Config::get('providers.liteapi.key', '');
        if ($key === '') {
            throw new ProviderException('Falta LITEAPI_KEY');
        }
        $to = strtoupper((string) ($query->destinations[0] ?? ''));
        $offers = [];
        foreach (array_slice($query->origins, 0, 3) as $from) {
            $from = strtoupper($from);
            $response = $this->http->postJson(
                rtrim((string) Config::get('providers.liteapi.base_url'), '/') . '/flights/rates',
                self::body($query, $from, $to),
                ['X-API-Key' => $key],
                35.0
            );
            $found = self::normalize($response, $query->currency, $to);
            if ($found === []) {
                // Diagnòstic sense dades personals: ruta, dates i quants viatges ha tornat Nuitee.
                $journeys = 0;
                foreach (self::groups($response) as $g) {
                    $journeys += count((array) ($g['journeys'] ?? []));
                }
                \App\Core\Logger::log('info', "Nuitee: cap vol {$from}-{$to} {$query->outboundDate}/{$query->returnDate} ({$journeys} viatges a la resposta)", [], 'providers');
            }
            $offers = array_merge($offers, $found);
        }
        usort($offers, static fn (array $a, array $b): int => $a['price_cents'] <=> $b['price_cents']);
        $offers = array_slice($offers, 0, self::MAX_OFFERS);
        foreach ($offers as $i => $o) {
            $offers[$i]['category'] = $i < 2 ? 'best' : 'other';
        }
        return ['offers' => $offers, 'price_level' => null, 'typical_range_cents' => null, 'search_url' => $query->searchUrl()];
    }

    /** @return array<string, mixed> Cos de /flights/rates */
    public static function body(FlightQuery $query, string $from, string $to): array
    {
        [$adults, $children, $infants] = self::split($query->adults, $query->childAges);
        // Anada i tornada: la tornada s'ha de marcar INBOUND (si no, el proveïdor la tracta com una segona anada).
        $legs = [['origin' => $from, 'destination' => $to, 'date' => $query->outboundDate, 'direction' => 'OUTBOUND']];
        if ($query->returnDate !== null) {
            $legs[] = ['origin' => $to, 'destination' => $from, 'date' => $query->returnDate, 'direction' => 'INBOUND'];
        }
        $body = ['legs' => $legs, 'adults' => $adults, 'currency' => $query->currency, 'country' => 'ES',
            'cabinClass' => 'ECONOMY', 'sort' => ['sortBy' => 'price', 'sortOrder' => 'asc']];
        if ($children !== []) {
            $body += ['children' => count($children), 'childrenAges' => $children];
        }
        if ($infants !== []) {
            $body += ['infants' => count($infants), 'infantAges' => $infants];
        }
        return $body;
    }

    /**
     * Adults (12 anys o més, també els infants d'aquesta edat), infants (2-11) i nadons (0-1).
     *
     * @param list<int> $ages
     * @return array{0: int, 1: list<int>, 2: list<int>}
     */
    public static function split(int $adults, array $ages): array
    {
        $children = $infants = [];
        foreach ($ages as $age) {
            if ($age >= 12) {
                $adults++;
            } elseif ($age >= 2) {
                $children[] = $age;
            } else {
                $infants[] = max(0, $age);
            }
        }
        return [max(1, $adults), $children, $infants];
    }

    /**
     * @param array<string, mixed> $response
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $response, string $currency, string $destination): array
    {
        if (isset($response['error'])) {
            throw new ProviderException('Nuitee: ' . mb_substr((string) ($response['error']['message'] ?? 'error'), 0, 120));
        }
        $out = [];
        foreach (self::groups($response) as $group) {
            foreach ((array) ($group['journeys'] ?? []) as $journey) {
                $offer = self::cheapest($journey);
                if ($offer === null) {
                    continue;
                }
                $price = self::amount($offer['pricing']['display']['total'] ?? $offer['pricing']['total'] ?? null);
                if ($price === null || $price <= 0) {
                    continue;
                }
                [$outbound, $inbound] = self::legs((array) ($journey['segments'] ?? []), $destination);
                if ($outbound === []) {
                    continue;
                }
                $airlines = array_values(array_unique(array_map(static fn (array $l): string => $l['airline'], $outbound)));
                $out[] = [
                    'offer_id' => (string) ($offer['offerId'] ?? ''),
                    'expires_at' => isset($offer['expiration']) ? (string) $offer['expiration'] : null,
                    'price_cents' => (int) round($price * 100),
                    'currency' => (string) ($offer['pricing']['display']['currency'] ?? $currency),
                    'airline' => implode(' · ', $airlines),
                    'carriers' => self::carriers(array_merge($outbound, $inbound)),
                    'stops' => count($outbound) - 1,
                    'duration_min' => self::span($outbound),
                    'category' => 'other',
                    'legs' => $outbound,
                    'return_legs' => $inbound,
                    'refundable' => isset($offer['terms']['refundable']) ? (bool) $offer['terms']['refundable'] : null,
                    'checked_bag' => isset($offer['baggage']['hasCheckedBag']) ? (bool) $offer['baggage']['hasCheckedBag'] : null,
                    'baggage' => self::baggage((array) ($offer['baggage']['included'] ?? [])),
                    'fare' => isset($offer['fare']['family']) ? mb_substr((string) $offer['fare']['family'], 0, 40) : null,
                ];
            }
        }
        return array_values(array_filter($out, static fn (array $o): bool => $o['offer_id'] !== ''));
    }

    /**
     * Grups de resultats: `data` és una llista de grups amb `journeys` (o directament un grup).
     *
     * @return list<array<string, mixed>>
     */
    private static function groups(array $response): array
    {
        $data = $response['data'] ?? [];
        if (is_array($data) && isset($data['journeys'])) {
            return [$data];
        }
        return array_values(array_filter((array) $data, 'is_array'));
    }

    /** @param array<string, mixed> $journey */
    private static function cheapest(array $journey): ?array
    {
        $offers = array_values(array_filter((array) ($journey['offers'] ?? []), 'is_array'));
        if (isset($journey['cheapestOffer']) && is_array($journey['cheapestOffer'])) {
            array_unshift($offers, $journey['cheapestOffer']);
        }
        $best = null;
        foreach ($offers as $o) {
            $p = self::amount($o['pricing']['display']['total'] ?? $o['pricing']['total'] ?? null);
            if ($p !== null && ($best === null || $p < $best[0])) {
                $best = [$p, $o];
            }
        }
        return $best[1] ?? null;
    }

    /**
     * Separa els trams d'anada i de tornada (per `direction` o, si no n'hi ha, en arribar a la destinació).
     *
     * @param list<array<string, mixed>> $segments
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function legs(array $segments, string $destination): array
    {
        $outbound = $inbound = [];
        $back = false;
        foreach ($segments as $s) {
            if (!is_array($s)) {
                continue;
            }
            $leg = [
                'from' => (string) ($s['originCode'] ?? $s['origin'] ?? ''),
                'to' => (string) ($s['destinationCode'] ?? $s['destination'] ?? ''),
                'departs_at' => self::time($s['departureTime'] ?? null),
                'arrives_at' => self::time($s['arrivalTime'] ?? null),
                'airline' => (string) ($s['carrier']['marketingName'] ?? $s['carrier']['name'] ?? $s['carrier']['marketingCode'] ?? ''),
                'airline_code' => strtoupper((string) ($s['carrier']['marketingCode'] ?? '')),
                // Logotip de la companyia que ven el bitllet (URL de Nuitee, 0.19.0).
                'logo' => isset($s['carrier']['marketingLogo']) && is_string($s['carrier']['marketingLogo']) ? $s['carrier']['marketingLogo'] : null,
                'flight_number' => trim((string) ($s['carrier']['marketingCode'] ?? '') . ' ' . (string) ($s['flight']['marketingNumber'] ?? '')),
                'duration_min' => self::minutes($s['duration'] ?? null, $s['departureTime'] ?? null, $s['arrivalTime'] ?? null),
            ];
            $direction = strtoupper((string) ($s['direction'] ?? ''));
            if ($direction === 'INBOUND' || ($direction === '' && $back)) {
                $inbound[] = $leg;
            } else {
                $outbound[] = $leg;
                if ($direction === '' && $leg['to'] === $destination) {
                    $back = true;
                }
            }
        }
        return [$outbound, $inbound];
    }

    /**
     * Companyies diferents d'una oferta amb el seu logotip, per mostrar-les a la targeta.
     *
     * @param list<array<string, mixed>> $legs
     * @return list<array{code: string, name: string, logo: ?string}>
     */
    public static function carriers(array $legs): array
    {
        $out = [];
        foreach ($legs as $l) {
            $key = $l['airline_code'] !== '' ? $l['airline_code'] : $l['airline'];
            if ($key === '' || isset($out[$key])) {
                continue;
            }
            $out[$key] = ['code' => (string) $l['airline_code'], 'name' => (string) $l['airline'], 'logo' => $l['logo'] ?? null];
        }
        return array_values($out);
    }

    /** @param list<array<string, mixed>> $legs */
    private static function span(array $legs): ?int
    {
        $first = $legs[0]['departs_at'] ?? null;
        $last = $legs[count($legs) - 1]['arrives_at'] ?? null;
        if ($first === null || $last === null) {
            return null;
        }
        $sum = array_sum(array_map(static fn (array $l): int => (int) ($l['duration_min'] ?? 0), $legs));
        $diff = (int) round(((new \DateTimeImmutable($last))->getTimestamp() - (new \DateTimeImmutable($first))->getTimestamp()) / 60);
        // Les hores són locals de cada aeroport: si hi ha canvi d'horari, la suma dels trams és més fiable.
        return count($legs) === 1 && $sum > 0 ? $sum : max($sum, $diff);
    }

    private static function time(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable(substr($value, 0, 19)))->format('Y-m-d H:i');
        } catch (\Exception) {
            return null;
        }
    }

    private static function minutes(mixed $duration, mixed $from, mixed $to): ?int
    {
        if (is_int($duration) || (is_string($duration) && ctype_digit($duration))) {
            return (int) $duration;
        }
        if (is_string($duration) && preg_match('/^PT(?:(\d+)H)?(?:(\d+)M)?$/', $duration, $m) === 1) {
            return (int) ($m[1] ?? 0) * 60 + (int) ($m[2] ?? 0);
        }
        $a = self::time($from);
        $b = self::time($to);
        return $a !== null && $b !== null
            ? (int) round(((new \DateTimeImmutable($b))->getTimestamp() - (new \DateTimeImmutable($a))->getTimestamp()) / 60)
            : null;
    }

    /** Import d'un preu: número, text o objecte {amount}. */
    /**
     * Equipatge inclòs a la tarifa (`baggage.included[]`), un cop per tipus i mida.
     *
     * @return list<array{type: string, pieces: ?int, weight_kg: ?float, passenger_type: ?string}>
     */
    public static function baggage(array $included): array
    {
        $out = [];
        foreach ($included as $b) {
            if (!is_array($b)) {
                continue;
            }
            $item = [
                'type' => in_array($t = strtolower((string) ($b['bagType'] ?? '')), ['cabin', 'checked', 'equipment'], true) ? $t : 'checked',
                'pieces' => isset($b['pieces']) ? (int) $b['pieces'] : null,
                'weight_kg' => isset($b['weightKg']) ? (float) $b['weightKg'] : null,
                'passenger_type' => isset($b['passengerType']) ? strtoupper((string) $b['passengerType']) : null,
            ];
            if ($item['pieces'] === 0) {
                continue;
            }
            $out[$item['type'] . '|' . $item['pieces'] . '|' . $item['weight_kg']] ??= $item;
        }
        return array_values($out);
    }

    public static function amount(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['amount'] ?? $value['total'] ?? $value[0]['amount'] ?? null;
        }
        return is_numeric($value) ? (float) $value : null;
    }
}
