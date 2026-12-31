<?php

declare(strict_types=1);

namespace App\Providers\Booking;

use App\Core\Config;
use App\Providers\Flights\NuiteeFlightProvider;
use App\Providers\Http\HttpClient;
use App\Providers\ProviderException;

/**
 * Reserves reals amb Nuitee (LiteAPI v3.0). Pagament sempre amb el formulari de Nuitee (`usePaymentSdk`) i
 * reserva amb `payment.method = TRANSACTION_ID`: la plataforma no veu mai cap targeta.
 * Les crides no es reintenten soles (HttpClient::sendOnce) per no duplicar reserves.
 * Documentació consultada el 29-12-2026: vegeu PLAN.md (secció de 0.18.0).
 */
final class NuiteeBookingProvider implements BookingProvider
{
    /** Codis d'error de Nuitee → tipus d'error per a la interfície. */
    private const ERRORS = [
        408 => 'expired', 4002 => 'expired', 42004 => 'expired', 43004 => 'expired', 43015 => 'expired',
        43017 => 'expired', 43019 => 'expired', 40042 => 'expired',
        52020 => 'price_changed', 52021 => 'price_changed',
        2014 => 'payment',
        40901 => 'rejected', 40906 => 'rejected', 45035 => 'rejected', 59099 => 'unavailable',
        // Extres del vol (reference/post_flights-prebooks-prebookid-services, consultada el 30-12-2026).
        44012 => 'seat_taken', 54003 => 'seat_taken', 44013 => 'expired', 44006 => 'expired',
        44008 => 'extras', 44016 => 'extras', 44019 => 'extras', 54001 => 'extras', 54016 => 'extras',
    ];

    public function __construct(private readonly HttpClient $http = new HttpClient())
    {
    }

    public function paymentMode(): string
    {
        return str_starts_with($this->key(), 'sand') ? 'sandbox' : 'live';
    }

    public function hotelOffers(string $hotelId, string $checkIn, string $checkOut, int $adults, array $childAges, string $currency): array
    {
        $r = $this->call('POST', $this->api('/hotels/rates'), [
            'hotelIds' => [$hotelId],
            'occupancies' => [['adults' => $adults, 'children' => array_values($childAges)]],
            'currency' => $currency,
            'guestNationality' => (string) Config::get('providers.liteapi.guest_nationality', 'ES'),
            'checkin' => $checkIn,
            'checkout' => $checkOut,
            'timeout' => 12,
            'maxRatesPerHotel' => 10,
            'includeHotelData' => true,
            // Enllaça cada tarifa amb l'habitació de la fitxa de l'hotel (mappedRoomId), per mostrar-ne fotos i serveis.
            'roomMapping' => true,
        ], [2001 => 'none']);
        return self::normalizeHotelOffers($r, $hotelId, $currency);
    }

    public function hotelDetails(string $hotelId): array
    {
        $url = $this->api('/data/hotel') . '?' . http_build_query(['hotelId' => $hotelId, 'language' => 'es', 'timeout' => 8]);
        return self::normalizeHotelDetails(self::data($this->call('GET', $url, null)), $hotelId);
    }

    /**
     * Fitxa de l'hotel de GET /data/hotel (reference/get_data-hotel, consultada el 30-12-2026). Només el que es
     * mostra: textos sense HTML, fotos (url i peu), serveis, horaris d'entrada i sortida i habitacions.
     *
     * @param array<string, mixed> $d
     * @return array<string, mixed>
     */
    public static function normalizeHotelDetails(array $d, string $hotelId): array
    {
        $text = static fn (mixed $v, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(
            str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], ' ', (string) (is_scalar($v) ? $v : ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''), 0, $max);
        $images = [];
        $hotelImages = array_values(array_filter((array) ($d['hotelImages'] ?? []), 'is_array'));
        usort($hotelImages, static fn (array $a, array $b): int => [empty($a['defaultImage']), (int) ($a['order'] ?? 0)] <=> [empty($b['defaultImage']), (int) ($b['order'] ?? 0)]);
        foreach ($hotelImages as $img) {
            $url = (string) ($img['urlHd'] ?? $img['url'] ?? '');
            if ($url !== '' && !isset($images[$url])) {
                $images[$url] = ['url' => $url, 'thumb' => (string) ($img['url'] ?? $url), 'caption' => $text($img['caption'] ?? '', 120)];
            }
        }
        if ($images === [] && !empty($d['main_photo'])) {
            $images[(string) $d['main_photo']] = ['url' => (string) $d['main_photo'], 'thumb' => (string) ($d['thumbnail'] ?? $d['main_photo']), 'caption' => ''];
        }
        $facilities = [];
        foreach ((array) ($d['hotelFacilities'] ?? []) as $f) {
            if (is_string($f) && trim($f) !== '') {
                $facilities[mb_strtolower(trim($f))] ??= trim($f);
            }
        }
        foreach ((array) ($d['facilities'] ?? []) as $f) {
            $name = is_array($f) ? (string) ($f['name'] ?? '') : '';
            if (trim($name) !== '') {
                $facilities[mb_strtolower(trim($name))] ??= trim($name);
            }
        }
        $rooms = [];
        foreach ((array) ($d['rooms'] ?? []) as $room) {
            if (!is_array($room) || !isset($room['id'])) {
                continue;
            }
            $amenities = [];
            $list = array_values(array_filter((array) ($room['roomAmenities'] ?? []), 'is_array'));
            usort($list, static fn (array $a, array $b): int => (int) ($a['sort'] ?? 0) <=> (int) ($b['sort'] ?? 0));
            foreach ($list as $a) {
                if (trim((string) ($a['name'] ?? '')) !== '') {
                    $amenities[] = trim((string) $a['name']);
                }
            }
            $photos = [];
            foreach ((array) ($room['photos'] ?? []) as $ph) {
                $url = is_array($ph) ? (string) ($ph['hd_url'] ?? $ph['url'] ?? '') : '';
                if ($url !== '') {
                    $photos[] = ['url' => $url, 'thumb' => (string) ($ph['url'] ?? $url), 'caption' => $text($ph['imageDescription'] ?? '', 120)];
                }
            }
            $beds = [];
            foreach ((array) ($room['bedTypes'] ?? []) as $bed) {
                if (is_array($bed) && !empty($bed['bedType'])) {
                    $beds[] = trim(((int) ($bed['quantity'] ?? 1) > 1 ? (int) $bed['quantity'] . ' × ' : '') . (string) $bed['bedType']);
                }
            }
            $rooms[(string) $room['id']] = [
                'id' => (string) $room['id'],
                'name' => $text($room['roomName'] ?? '', 120),
                'description' => $text($room['description'] ?? '', 600),
                'size_m2' => is_numeric($room['roomSizeSquare'] ?? null) && (float) $room['roomSizeSquare'] > 0 ? (int) round((float) $room['roomSizeSquare']) : null,
                'max_occupancy' => is_numeric($room['maxOccupancy'] ?? null) ? (int) $room['maxOccupancy'] : null,
                'beds' => array_slice($beds, 0, 4),
                'amenities' => array_values(array_unique(array_slice($amenities, 0, 40))),
                'photos' => array_slice($photos, 0, 12),
            ];
        }
        $times = (array) ($d['checkinCheckoutTimes'] ?? []);
        $lat = $d['location']['latitude'] ?? $d['latitude'] ?? null;
        $lon = $d['location']['longitude'] ?? $d['longitude'] ?? null;
        $rating = is_numeric($d['rating'] ?? null) ? (float) $d['rating'] : null;
        return [
            'hotel_id' => $hotelId,
            'name' => $text($d['name'] ?? '', 190),
            'description' => $text($d['hotelDescription'] ?? $d['markdownDescription'] ?? '', 4000),
            'important' => $text($d['hotelImportantInformation'] ?? '', 1500),
            'address' => $text(trim((string) ($d['address'] ?? '') . (!empty($d['city']) ? ', ' . $d['city'] : ''), ', '), 255),
            'stars' => is_numeric($d['starRating'] ?? null) && (int) $d['starRating'] > 0 ? (int) $d['starRating'] : null,
            'rating' => $rating !== null && $rating > 0 ? round($rating > 5 ? $rating / 2 : $rating, 1) : null,
            'reviews' => is_numeric($d['reviewCount'] ?? null) ? (int) $d['reviewCount'] : null,
            'lat' => is_numeric($lat) ? (float) $lat : null,
            'lon' => is_numeric($lon) ? (float) $lon : null,
            'images' => array_slice(array_values($images), 0, 30),
            'facilities' => array_slice(array_values($facilities), 0, 60),
            'checkin' => $text($times['checkin_start'] ?? $d['policyAttributes']['checkIn']['from'] ?? '', 10),
            'checkout' => $text($times['checkout'] ?? $d['policyAttributes']['checkOut']['until'] ?? '', 10),
            'rooms' => $rooms,
        ];
    }

    /** @param array<string, mixed> $r */
    public static function normalizeHotelOffers(array $r, string $hotelId, string $currency): array
    {
        $hotel = ['name' => '', 'address' => null, 'photo' => null];
        foreach (array_merge((array) ($r['hotels'] ?? []), (array) ($r['data'] ?? [])) as $h) {
            $info = is_array($h['hotel'] ?? null) ? $h['hotel'] : $h;
            if ((string) ($info['id'] ?? $h['hotelId'] ?? '') === $hotelId && !empty($info['name'])) {
                $hotel = ['name' => (string) $info['name'], 'address' => isset($info['address']) ? (string) $info['address'] : null,
                    'photo' => isset($info['main_photo']) ? (string) $info['main_photo'] : (isset($info['mainPhoto']) ? (string) $info['mainPhoto'] : null)];
            }
        }
        $offers = [];
        foreach ((array) ($r['data'] ?? []) as $entry) {
            if ((string) ($entry['hotelId'] ?? '') !== $hotelId) {
                continue;
            }
            foreach ((array) ($entry['roomTypes'] ?? []) as $roomType) {
                $offerId = (string) ($roomType['offerId'] ?? '');
                $rates = array_values(array_filter((array) ($roomType['rates'] ?? []), 'is_array'));
                if ($offerId === '' || $rates === []) {
                    continue;
                }
                $total = 0.0;
                foreach ($rates as $rate) {
                    $total += (float) (NuiteeFlightProvider::amount($rate['retailRate']['total'] ?? null) ?? 0);
                }
                $offerTotal = NuiteeFlightProvider::amount($roomType['offerRetailRate'] ?? null);
                $total = $offerTotal ?? $total;
                if ($total <= 0) {
                    continue;
                }
                $policy = (array) ($rates[0]['cancellationPolicies'] ?? []);
                $mapped = $rates[0]['mappedRoomId'] ?? $roomType['mappedRoomId'] ?? null;
                $offers[] = [
                    'offer_id' => $offerId,
                    'room_id' => is_scalar($mapped) && (string) $mapped !== '' ? (string) $mapped : null,
                    'room' => mb_substr((string) ($rates[0]['name'] ?? ''), 0, 120),
                    'board' => mb_substr((string) ($rates[0]['boardName'] ?? ''), 0, 60),
                    'total_cents' => (int) round($total * 100),
                    'currency' => $currency,
                    'refundable' => ($policy['refundableTag'] ?? '') === 'RFN',
                    'free_cancel_until' => self::freeUntil($policy),
                ];
            }
        }
        usort($offers, static fn (array $a, array $b): int => $a['total_cents'] <=> $b['total_cents']);
        return ['hotel' => $hotel, 'offers' => $offers];
    }

    public function prebookHotel(string $offerId): array
    {
        $d = self::data($this->call('POST', $this->book('/rates/prebook'), ['offerId' => $offerId, 'usePaymentSdk' => true]));
        $policy = (array) ($d['roomTypes'][0]['rates'][0]['cancellationPolicies'] ?? $d['cancellationPolicies'] ?? []);
        $policies = [];
        foreach ((array) ($policy['cancelPolicyInfos'] ?? []) as $p) {
            if (isset($p['cancelTime'])) {
                $policies[] = ['from' => self::dateTime((string) $p['cancelTime']) ?? (string) $p['cancelTime'],
                    'amount_cents' => (int) round((float) ($p['amount'] ?? 0) * 100)];
            }
        }
        return [
            'prebook_id' => self::required($d, 'prebookId'),
            'transaction_id' => self::required($d, 'transactionId'),
            'secret_key' => self::required($d, 'secretKey'),
            'total_cents' => (int) round((float) (NuiteeFlightProvider::amount($d['price'] ?? null) ?? 0) * 100),
            'currency' => (string) ($d['currency'] ?? 'EUR'),
            'price_changed' => abs((float) ($d['priceDifferencePercent'] ?? 0)) > 0.0 || !empty($d['cancellationChanged']) || !empty($d['boardChanged']),
            'refundable' => ($policy['refundableTag'] ?? '') === 'RFN',
            'free_cancel_until' => self::freeUntil($policy),
            'policies' => $policies,
        ];
    }

    public function bookHotel(string $prebookId, string $transactionId, array $holder, string $reference): array
    {
        $person = ['firstName' => $holder['first_name'], 'lastName' => $holder['last_name'], 'email' => $holder['email']];
        $d = self::data($this->call('POST', $this->book('/rates/book'), [
            'prebookId' => $prebookId,
            'clientReference' => $reference,
            'holder' => $person + ['phone' => $holder['phone']],
            'payment' => ['method' => 'TRANSACTION_ID', 'transactionId' => $transactionId],
            'guests' => [['occupancyNumber' => 1] + $person],
        ]));
        return [
            'booking_id' => self::required($d, 'bookingId'),
            'status' => self::status((string) ($d['status'] ?? '')),
            'confirmation_code' => isset($d['hotelConfirmationCode']) && $d['hotelConfirmationCode'] !== '' ? (string) $d['hotelConfirmationCode'] : null,
            'total_cents' => ($p = NuiteeFlightProvider::amount($d['price'] ?? null)) !== null ? (int) round($p * 100) : null,
        ];
    }

    public function cancelHotel(string $bookingId): array
    {
        $d = self::data($this->call('PUT', $this->book('/bookings/' . rawurlencode($bookingId)), null));
        return [
            'status' => self::status((string) ($d['status'] ?? 'CANCELLED')),
            'refund_cents' => isset($d['refund_amount']) ? (int) round((float) $d['refund_amount'] * 100) : null,
            'fee_cents' => isset($d['cancellation_fee']) ? (int) round((float) $d['cancellation_fee'] * 100) : null,
        ];
    }

    public function verifyFlight(string $offerId): array
    {
        $d = self::data($this->call('POST', $this->api('/flights/verify'), ['offerId' => $offerId]));
        $journey = (array) ($d['journey'] ?? []);
        $req = (array) ($journey['bookingRequirements'] ?? []);
        $types = [];
        foreach ((array) ($req['documentTypes'] ?? []) as $t) {
            $types[] = str_contains(strtoupper((string) $t), 'PASS') ? 'passport' : 'id_card';
        }
        return [
            'total_cents' => (int) round((float) (NuiteeFlightProvider::amount($journey['pricing']['display']['total'] ?? null) ?? 0) * 100),
            'currency' => (string) ($journey['pricing']['display']['currency'] ?? 'EUR'),
            // «unknown» es tracta com a obligatori: millor demanar-lo que perdre la reserva.
            'document_required' => ($req['document'] ?? 'unknown') !== 'optional',
            'document_types' => array_values(array_unique($types)) ?: ['passport', 'id_card'],
            'price_changed' => !empty($d['changes']['fareChanged']) || !empty($d['changes']['pricing']),
        ];
    }

    public function prebookFlight(string $offerId, array $contact, array $passengers): array
    {
        $list = [];
        foreach ($passengers as $p) {
            $item = [
                'passengerType' => ['adult' => 0, 'child' => 1, 'infant' => 2][$p['type']] ?? 0,
                'firstName' => $p['first_name'],
                'lastName' => $p['last_name'],
                'birthday' => $p['birth_date'],
                'gender' => $p['gender'],
                'nationality' => $p['nationality'],
            ];
            if (($p['doc_number'] ?? '') !== '') {
                $item += [
                    // Enum de Nuitee: «passport» o «id» (reference/post_flights-prebooks, consultada el 30-12-2026).
                    'documentType' => ($p['doc_type'] ?? '') === 'id_card' ? 'id' : 'passport',
                    'documentNumber' => $p['doc_number'],
                    'documentIssueCountry' => $p['doc_country'],
                    'documentExpiry' => $p['doc_expiry'],
                ];
            }
            $list[] = $item;
        }
        $d = self::data($this->call('POST', $this->api('/flights/prebooks'), [
            'offerId' => $offerId,
            'usePaymentSdk' => true,
            'travelPurpose' => 'LEISURE',
            'contact' => [
                'firstName' => $contact['first_name'], 'lastName' => $contact['last_name'], 'email' => $contact['email'],
                'phoneCountryCode' => $contact['phone_prefix'], 'phoneNumber' => $contact['phone'],
            ],
            'passengers' => $list,
        ]));
        $services = self::normalizeServices($d);
        \App\Core\Logger::log('info', 'Nuitee: extres del prebook', self::servicesSummary($d, $services['services']), 'providers');
        return [
            'prebook_id' => self::required($d, 'prebookId'),
            'transaction_id' => self::required($d, 'transactionId'),
            'secret_key' => self::required($d, 'secretKey'),
            'total_cents' => (int) round((float) (NuiteeFlightProvider::amount($d['price'] ?? null) ?? 0) * 100),
            'currency' => (string) ($d['currency'] ?? 'EUR'),
        ] + $services;
    }

    public function attachFlightServices(string $prebookId, array $selected): array
    {
        $d = self::data($this->call('POST', $this->api('/flights/prebooks/' . rawurlencode($prebookId) . '/services'), [
            // Cada crida substitueix tota la selecció; una llista buida la treu.
            'selectedServices' => array_map(static fn (array $s): array => [
                'passengerIndex' => (int) $s['passenger_index'],
                'serviceId' => (string) $s['service_id'],
                'quantity' => max(1, (int) ($s['quantity'] ?? 1)),
            ], $selected),
        ]));
        return [
            'transaction_id' => self::required($d, 'transactionId'),
            'secret_key' => self::required($d, 'secretKey'),
            'total_cents' => (int) round((float) (NuiteeFlightProvider::amount($d['price'] ?? null) ?? 0) * 100),
            'currency' => (string) ($d['currency'] ?? 'EUR'),
        ];
    }

    /**
     * Extres que es poden afegir al vol (`servicesAttachable` del prebook): seients amb el plànol, maletes i
     * altres serveis (embarcament prioritari, àpats…), segons la companyia.
     *
     * @return array{services: list<array<string, mixed>>, segments: array<string, string|null>, services_expire_at: ?string}
     */
    /**
     * Categoria d'un servei: «seat», «baggage» o «other». Nuitee fa servir «seat» i «baggage», però hi ha
     * proveïdors amb variants (plurals, «checked_bag»…) i serveis que només ho indiquen a les metadades.
     *
     * @param array<string, mixed> $sv
     * @param array<string, mixed> $group
     */
    private static function serviceCategory(array $sv, array $group): string
    {
        if (isset($sv['metadata']['seat'])) {
            return 'seat';
        }
        if (isset($sv['metadata']['baggage'])) {
            return 'baggage';
        }
        foreach ([$sv['category'] ?? null, $group['category'] ?? null] as $c) {
            $c = is_string($c) ? strtolower(trim($c)) : '';
            if (preg_match('/seat/', $c)) {
                return 'seat';
            }
            if (preg_match('/bag|luggage|baggage/', $c)) {
                return 'baggage';
            }
        }
        return 'other';
    }

    /**
     * Resum, sense cap dada personal, del que Nuitee ofereix com a extres en un prebook: quants grups i serveis
     * de cada categoria arriben i quants se'n fan servir. Va al registre de proveïdors per poder veure per què
     * una companyia no mostra el plànol de seients.
     *
     * @param array<string, mixed> $d
     * @param list<array<string, mixed>> $services
     * @return array<string, mixed>
     */
    public static function servicesSummary(array $d, array $services): array
    {
        $attachable = $d['servicesAttachable'] ?? $d['booking']['servicesAttachable'] ?? null;
        $groups = [];
        foreach ((array) (is_array($attachable) ? ($attachable['groups'] ?? []) : []) as $g) {
            if (is_array($g)) {
                $groups[] = (string) ($g['category'] ?? '?') . ':' . count((array) ($g['services'] ?? []))
                    . (isset($g['available']) && !$g['available'] ? ':no' : '');
            }
        }
        $used = array_count_values(array_map(static fn (array $s): string => (string) $s['category'], $services));
        return ['present' => is_array($attachable), 'groups' => $groups, 'used' => $used];
    }

    public static function normalizeServices(array $d): array
    {
        $attachable = (array) ($d['servicesAttachable'] ?? $d['booking']['servicesAttachable'] ?? []);
        // Etiquetes dels trams del viatge reservat, si la resposta les porta.
        $segments = [];
        foreach ((array) ($d['booking']['journey']['segments'] ?? []) as $seg) {
            if (!is_array($seg)) {
                continue;
            }
            $key = (string) ($seg['segmentKey'] ?? $seg['key'] ?? '');
            $from = (string) ($seg['originCode'] ?? $seg['origin']['code'] ?? $seg['origin'] ?? '');
            $to = (string) ($seg['destinationCode'] ?? $seg['destination']['code'] ?? $seg['destination'] ?? '');
            if ($key !== '' && is_string($from) && is_string($to) && $from !== '' && $to !== '') {
                $segments[$key] = $from . ' → ' . $to;
            }
        }
        $services = [];
        foreach ((array) ($attachable['groups'] ?? []) as $group) {
            if (!is_array($group) || (isset($group['available']) && !$group['available'])) {
                continue;
            }
            foreach ((array) ($group['services'] ?? []) as $sv) {
                $id = is_array($sv) ? (string) ($sv['serviceId'] ?? $sv['id'] ?? '') : '';
                if ($id === '') {
                    continue;
                }
                $category = self::serviceCategory($sv, $group);
                $segment = (string) ($sv['segmentKey'] ?? '');
                if ($segment !== '' && !array_key_exists($segment, $segments)) {
                    $segments[$segment] = null;
                }
                $price = NuiteeFlightProvider::amount($sv['pricing']['display'] ?? $sv['pricing'] ?? null);
                $item = [
                    'id' => mb_substr($id, 0, 200),
                    'category' => $category,
                    'label' => mb_substr(trim((string) ($sv['name'] ?? $sv['label'] ?? $group['label'] ?? '')), 0, 120),
                    'group' => mb_substr(trim((string) ($group['label'] ?? '')), 0, 80),
                    'segment' => $segment,
                    'passenger_type' => isset($sv['passengerType']) ? strtoupper((string) $sv['passengerType']) : null,
                    'price_cents' => $price !== null ? (int) round($price * 100) : 0,
                ];
                if ($category === 'seat') {
                    $seat = (array) ($sv['metadata']['seat'] ?? []);
                    $row = (int) ($seat['seatRow'] ?? 0);
                    $column = strtoupper((string) ($seat['seatColumn'] ?? ''));
                    // Sense metadata.seat, el guia de Nuitee diu de llegir la fila i la lletra del nom («Seat 12C»).
                    $code = (string) ($seat['seatNumber'] ?? $sv['name'] ?? '');
                    if (($row < 1 || !preg_match('/^[A-Z]$/', $column)) && preg_match('/\b(\d{1,2})\s?([A-Za-z])\b/', $code, $m)) {
                        $row = (int) $m[1];
                        $column = strtoupper($m[2]);
                    }
                    if ($row < 1 || !preg_match('/^[A-Z]$/', $column)) {
                        continue;
                    }
                    $item['seat'] = [
                        'row' => $row, 'column' => $column,
                        'number' => (string) ($seat['seatNumber'] ?? ($row . $column)),
                        'type' => strtolower((string) ($seat['seatType'] ?? 'standard')),
                        'position' => strtolower((string) ($seat['position'] ?? '')),
                        'available' => (bool) ($seat['available'] ?? $sv['available'] ?? true),
                    ];
                } elseif ($category === 'baggage') {
                    $bag = (array) ($sv['metadata']['baggage'] ?? []);
                    $item['bag'] = [
                        'type' => strtolower((string) ($bag['bagType'] ?? 'checked')),
                        'pieces' => isset($bag['pieces']) ? (int) $bag['pieces'] : null,
                        'weight_kg' => isset($bag['weightKg']) ? (float) $bag['weightKg'] : null,
                        'max' => max(1, min(5, (int) ($bag['maxQuantity'] ?? 1))),
                    ];
                }
                $services[] = $item;
            }
        }
        return [
            'services' => $services,
            'segments' => $segments,
            'services_expire_at' => isset($attachable['expiresAt']) ? self::dateTime((string) $attachable['expiresAt']) : null,
        ];
    }

    public function bookFlight(string $prebookId, string $transactionId, string $reference): array
    {
        $d = self::data($this->call('POST', $this->api('/flights/bookings'), [
            'prebookId' => $prebookId,
            'clientReference' => $reference,
            'payment' => ['method' => 'TRANSACTION_ID', 'transactionId' => $transactionId],
        ]));
        $b = (array) ($d['booking'] ?? $d);
        return [
            'booking_id' => (string) ($b['bookingId'] ?? $b['id'] ?? self::required($b, 'bookingId')),
            'status' => self::status((string) ($b['status'] ?? '')),
            'confirmation_code' => isset($b['pnr']) ? (string) $b['pnr'] : (isset($b['bookingReference']) ? (string) $b['bookingReference'] : null),
            'total_cents' => ($p = NuiteeFlightProvider::amount($b['price'] ?? $b['pricing']['display']['total'] ?? null)) !== null ? (int) round($p * 100) : null,
        ];
    }

    public function flightCancelQuote(string $bookingId): array
    {
        $d = self::data($this->call('GET', $this->api('/flights/bookings/' . rawurlencode($bookingId) . '/cancellations'), null));
        return [
            'refundable' => (bool) ($d['isRefundable'] ?? false) || (bool) ($d['isVoidable'] ?? false),
            'refund_cents' => ($r = NuiteeFlightProvider::amount($d['refund']['display'] ?? $d['refund'] ?? null)) !== null ? (int) round($r * 100) : null,
            'fee_cents' => ($f = NuiteeFlightProvider::amount($d['penalty']['display'] ?? $d['penalty'] ?? null)) !== null ? (int) round($f * 100) : null,
        ];
    }

    public function cancelFlight(string $bookingId): array
    {
        $d = self::data($this->call('POST', $this->api('/flights/bookings/' . rawurlencode($bookingId) . '/cancellations'), []));
        return [
            'status' => self::status((string) ($d['status'] ?? 'CANCELLED')),
            'refund_cents' => isset($d['refund_amount']) ? (int) round((float) $d['refund_amount'] * 100) : null,
            'fee_cents' => isset($d['cancellation_fee']) ? (int) round((float) $d['cancellation_fee'] * 100) : null,
        ];
    }

    /**
     * @param array<mixed>|null $body
     * @param array<int, string> $okCodes Codis d'error que són una resposta vàlida (p. ex. 2001: sense tarifes)
     * @return array<mixed>
     */
    private function call(string $method, string $url, ?array $body, array $okCodes = []): array
    {
        try {
            $r = $this->http->sendOnce($method, $url, $body, ['X-API-Key' => $this->key()], 45.0);
        } catch (ProviderException $e) {
            throw new BookingException('unavailable', $e->getMessage());
        }
        $status = (int) ($r['_http_status'] ?? 200);
        $code = $r['error']['code'] ?? $r['code'] ?? null;
        $code = is_numeric($code) ? (int) $code : null;
        if ($code !== null && isset($okCodes[$code])) {
            return ['data' => []];
        }
        if ($status >= 400 || isset($r['error'])) {
            $kind = $code !== null && isset(self::ERRORS[$code]) ? self::ERRORS[$code] : ($status === 408 ? 'expired' : 'rejected');
            if ($status === 401 || $status === 403) {
                $kind = 'unavailable';
            }
            // Només el codi: el missatge pot repetir dades de la petició.
            throw new BookingException($kind, sprintf('Nuitee HTTP %d%s', $status, $code !== null ? " (codi {$code})" : ''), $code);
        }
        return $r;
    }

    /** @return array<string, mixed> `data` de la resposta (objecte, o el primer element si és una llista) */
    private static function data(array $r): array
    {
        $d = $r['data'] ?? $r;
        if (is_array($d) && array_is_list($d)) {
            $d = $d[0] ?? [];
        }
        return is_array($d) ? $d : [];
    }

    private static function required(array $d, string $key): string
    {
        $value = $d[$key] ?? null;
        if (!is_scalar($value) || (string) $value === '') {
            throw new BookingException('unavailable', "Nuitee: falta {$key} a la resposta");
        }
        return (string) $value;
    }

    /** Estat de Nuitee → estat intern (CANCELED i CANCELLED, totes dues grafies). */
    public static function status(string $status): string
    {
        $s = strtoupper($status);
        return match (true) {
            str_starts_with($s, 'CANCEL') && str_contains($s, 'CHARGE') => 'cancelled_with_charges',
            str_starts_with($s, 'CANCEL') => 'cancelled',
            in_array($s, ['CONFIRMED', 'CREATED', 'PENDING_CONFIRMATION', 'PENDING', 'BOOKED'], true) => 'confirmed',
            default => 'failed',
        };
    }

    /** @param array<string, mixed> $policy Fi de la cancel·lació gratuïta (primera penalització), si n'hi ha. */
    private static function freeUntil(array $policy): ?string
    {
        if (($policy['refundableTag'] ?? '') !== 'RFN') {
            return null;
        }
        $first = null;
        foreach ((array) ($policy['cancelPolicyInfos'] ?? []) as $p) {
            $t = isset($p['cancelTime']) ? self::dateTime((string) $p['cancelTime']) : null;
            if ($t !== null && ($first === null || $t < $first)) {
                $first = $t;
            }
        }
        return $first;
    }

    private static function dateTime(string $value): ?string
    {
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }

    private function key(): string
    {
        $key = (string) Config::get('providers.liteapi.key', '');
        if ($key === '') {
            throw new BookingException('unavailable', 'Falta LITEAPI_KEY');
        }
        return $key;
    }

    private function api(string $path): string
    {
        return rtrim((string) Config::get('providers.liteapi.base_url'), '/') . $path;
    }

    private function book(string $path): string
    {
        return rtrim((string) Config::get('providers.liteapi.book_url', 'https://book.liteapi.travel/v3.0'), '/') . $path;
    }
}
