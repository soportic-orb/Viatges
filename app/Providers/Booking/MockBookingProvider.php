<?php

declare(strict_types=1);

namespace App\Providers\Booking;

use App\Providers\Mock;

/**
 * Reserves simulades i deterministes: permeten provar tot el flux (tarifes, prebook, pagament simulat,
 * confirmació i cancel·lació) sense claus. Els tests poden forçar un error amb $failOn.
 */
final class MockBookingProvider implements BookingProvider
{
    /** @var array<string, string> Operació => kind de BookingException a llançar (tests) */
    public static array $failOn = [];
    /** @var list<array{0: string, 1: array<mixed>}> Crides rebudes (tests) */
    public static array $log = [];
    /** Mode de pagament que anuncia (tests: «sandbox» per provar la pàgina del formulari de Nuitee). */
    public static string $mode = 'mock';

    public static function reset(): void
    {
        self::$failOn = [];
        self::$log = [];
        self::$mode = 'mock';
    }

    public function paymentMode(): string
    {
        return self::$mode;
    }

    public function hotelOffers(string $hotelId, string $checkIn, string $checkOut, int $adults, array $childAges, string $currency): array
    {
        $this->call('hotelOffers', func_get_args());
        $seed = Mock::seed([$hotelId, $checkIn, $checkOut, $adults, $childAges]);
        $nights = max(1, (int) (new \DateTimeImmutable($checkIn))->diff(new \DateTimeImmutable($checkOut))->days);
        $perNight = (60 + $seed % 90 + max(0, $adults + count($childAges) - 2) * 15) * 100;
        $rooms = [['Habitació familiar', 'Només allotjament'], ['Habitació familiar', 'Esmorzar inclòs'], ['Suite familiar', 'Mitja pensió']];
        $offers = [];
        foreach ($rooms as $i => [$room, $board]) {
            $refundable = $i !== 0;
            $offers[] = [
                'offer_id' => 'mock-offer-' . substr(hash('sha256', $hotelId . $checkIn . $i), 0, 12),
                'room_id' => $i === 2 ? '2' : '1',
                'room' => $room,
                'board' => $board,
                'total_cents' => (int) (($perNight + $i * 2200) * $nights),
                'currency' => $currency,
                'refundable' => $refundable,
                'free_cancel_until' => $refundable ? (new \DateTimeImmutable($checkIn))->modify('-3 days')->format('Y-m-d') . ' 23:59:00' : null,
            ];
        }
        return ['hotel' => ['name' => 'Hotel simulat ' . strtoupper(substr($hotelId, -4)), 'address' => null, 'photo' => null], 'offers' => $offers];
    }

    /**
     * Fitxa simulada amb dades realistes. Sense fotos: la plataforma només mostra fotos reals (al mode real
     * vénen de Nuitee).
     */
    public function hotelDetails(string $hotelId): array
    {
        $this->call('hotelDetails', func_get_args());
        $seed = Mock::seed([$hotelId]);
        return [
            'hotel_id' => $hotelId,
            'name' => 'Hotel simulat ' . strtoupper(substr($hotelId, -4)),
            'description' => 'Hotel familiar a cinc minuts a peu del centre històric, amb habitacions àmplies, piscina exterior oberta a l\'estiu i esmorzar de bufet. A la recepció us poden recomanar activitats per a infants.',
            'important' => 'Cal presentar un document d\'identitat en arribar. Les cunes s\'han de demanar abans.',
            'address' => 'Carrer Major, ' . (1 + $seed % 80),
            'stars' => 3 + $seed % 2,
            'rating' => round(3.8 + ($seed % 10) / 10, 1),
            'reviews' => 120 + $seed % 900,
            'lat' => null,
            'lon' => null,
            'images' => [],
            'facilities' => ['Wifi gratuït', 'Piscina exterior', 'Aire condicionat', 'Ascensor', 'Bressols disponibles', 'Recepció 24 hores', 'Aparcament (amb cost)', 'Esmorzar de bufet', 'Habitacions familiars', 'Terrassa'],
            'checkin' => '15:00',
            'checkout' => '11:00',
            'rooms' => [
                '1' => ['id' => '1', 'name' => 'Habitació familiar', 'description' => 'Habitació amb un llit doble i dos llits individuals, ideal per a famílies amb dos infants.',
                    'size_m2' => 28, 'max_occupancy' => 4, 'beds' => ['1 llit doble', '2 llits individuals'],
                    'amenities' => ['Aire condicionat', 'Wifi gratuït', 'Televisor de pantalla plana', 'Bany privat', 'Assecador de cabells', 'Minibar', 'Caixa forta', 'Tovalloles'], 'photos' => []],
                '2' => ['id' => '2', 'name' => 'Suite familiar', 'description' => 'Suite amb dormitori i sala d\'estar amb sofà llit, i balcó.',
                    'size_m2' => 42, 'max_occupancy' => 5, 'beds' => ['1 llit doble', '1 sofà llit'],
                    'amenities' => ['Aire condicionat', 'Wifi gratuït', 'Balcó', 'Cafetera', 'Banyera', 'Televisor de pantalla plana', 'Caixa forta'], 'photos' => []],
            ],
        ];
    }

    public function prebookHotel(string $offerId): array
    {
        $this->call('prebookHotel', func_get_args());
        $seed = Mock::seed([$offerId]);
        return [
            'prebook_id' => 'mock-pb-' . substr(hash('sha256', $offerId . microtime()), 0, 12),
            'transaction_id' => 'mock-tx-' . bin2hex(random_bytes(8)),
            'secret_key' => 'mock-secret-' . bin2hex(random_bytes(8)),
            'total_cents' => 0, // 0: el servei fa servir el preu de l'oferta
            'currency' => 'EUR',
            'price_changed' => false,
            'refundable' => !str_ends_with($offerId, '0') && $seed % 2 === 0,
            'free_cancel_until' => null,
            'policies' => [],
        ];
    }

    public function bookHotel(string $prebookId, string $transactionId, array $holder, string $reference): array
    {
        $this->call('bookHotel', [$prebookId, $transactionId, array_keys($holder), $reference]);
        if (!str_starts_with($transactionId, 'mock-tx-')) {
            throw new BookingException('payment', 'Pagament simulat no vàlid');
        }
        return ['booking_id' => 'MOCKH' . strtoupper(bin2hex(random_bytes(4))), 'status' => 'confirmed',
            'confirmation_code' => 'HC' . random_int(100000, 999999), 'total_cents' => null];
    }

    public function cancelHotel(string $bookingId): array
    {
        $this->call('cancelHotel', func_get_args());
        return ['status' => 'cancelled', 'refund_cents' => null, 'fee_cents' => 0];
    }

    public function verifyFlight(string $offerId): array
    {
        $this->call('verifyFlight', func_get_args());
        return ['total_cents' => 0, 'currency' => 'EUR', 'document_required' => true, 'document_types' => ['passport', 'id_card'], 'price_changed' => false];
    }

    public function prebookFlight(string $offerId, array $contact, array $passengers): array
    {
        $this->call('prebookFlight', [$offerId, array_keys($contact), array_map(static fn (array $p): string => $p['type'], $passengers)]);
        return [
            'prebook_id' => 'mock-fpb-' . bin2hex(random_bytes(6)),
            'transaction_id' => 'mock-tx-' . bin2hex(random_bytes(8)),
            'secret_key' => 'mock-secret-' . bin2hex(random_bytes(8)),
            'total_cents' => 0,
            'currency' => 'EUR',
        ] + NuiteeBookingProvider::normalizeServices(self::servicesAttachable());
    }

    public function attachFlightServices(string $prebookId, array $selected): array
    {
        $this->call('attachFlightServices', [$prebookId, array_map(static fn (array $s): string => $s['service_id'], $selected)]);
        return ['transaction_id' => 'mock-tx-' . bin2hex(random_bytes(8)), 'secret_key' => 'mock-secret-' . bin2hex(random_bytes(8)),
            'total_cents' => 0, 'currency' => 'EUR'];
    }

    /**
     * Resposta simulada de `servicesAttachable` amb la forma de Nuitee: plànol de seients d'un A320 (files 1-25,
     * A-F; algunes ocupades), maletes i embarcament prioritari, per a l'anada (S1) i la tornada (S2).
     *
     * @return array<string, mixed>
     */
    public static function servicesAttachable(): array
    {
        $seats = $bags = $other = [];
        foreach (['S1', 'S2'] as $seg) {
            for ($row = 1; $row <= 25; $row++) {
                foreach (str_split('ABCDEF') as $c => $col) {
                    $position = in_array($col, ['A', 'F'], true) ? 'window' : (in_array($col, ['C', 'D'], true) ? 'aisle' : 'middle');
                    $type = $row <= 3 ? 'extra_legroom' : ($row === 12 ? 'exit' : 'standard');
                    $price = match ($type) { 'extra_legroom' => 18.0, 'exit' => 15.0, default => $position === 'middle' ? 5.0 : 7.5 };
                    $seats[] = ['serviceId' => "{$seg}-SEAT-{$row}{$col}", 'name' => "Seient {$row}{$col}", 'segmentKey' => $seg,
                        'pricing' => ['display' => ['amount' => $price, 'currency' => 'EUR']],
                        'metadata' => ['seat' => ['seatRow' => $row, 'seatColumn' => $col, 'seatNumber' => "{$row}{$col}", 'seatType' => $type,
                            'position' => $position, 'available' => ($row * 7 + $c * 3) % 5 !== 0]]];
                }
            }
            $bags[] = ['serviceId' => "{$seg}-BAG-23", 'name' => 'Maleta facturada 23 kg', 'segmentKey' => $seg,
                'pricing' => ['display' => ['amount' => 32.0, 'currency' => 'EUR']],
                'metadata' => ['baggage' => ['bagType' => 'checked', 'pieces' => 1, 'weightKg' => 23, 'maxQuantity' => 2]]];
            $bags[] = ['serviceId' => "{$seg}-BAG-CABIN", 'name' => 'Maleta de cabina 10 kg', 'segmentKey' => $seg,
                'pricing' => ['display' => ['amount' => 14.0, 'currency' => 'EUR']],
                'metadata' => ['baggage' => ['bagType' => 'cabin', 'pieces' => 1, 'weightKg' => 10, 'maxQuantity' => 1]]];
            $other[] = ['serviceId' => "{$seg}-PRIO", 'name' => 'Embarcament prioritari', 'segmentKey' => $seg,
                'pricing' => ['display' => ['amount' => 6.0, 'currency' => 'EUR']]];
        }
        return ['servicesAttachable' => ['expiresAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 1800), 'groups' => [
            ['available' => true, 'category' => 'seat', 'label' => 'Seients', 'services' => $seats],
            ['available' => true, 'category' => 'baggage', 'label' => 'Maletes', 'services' => $bags],
            ['available' => true, 'category' => 'priority', 'label' => 'Prioritat', 'services' => $other],
        ]]];
    }

    public function bookFlight(string $prebookId, string $transactionId, string $reference): array
    {
        $this->call('bookFlight', func_get_args());
        if (!str_starts_with($transactionId, 'mock-tx-')) {
            throw new BookingException('payment', 'Pagament simulat no vàlid');
        }
        return ['booking_id' => 'MOCKF' . strtoupper(bin2hex(random_bytes(4))), 'status' => 'confirmed',
            'confirmation_code' => strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)), 'total_cents' => null];
    }

    public function flightCancelQuote(string $bookingId): array
    {
        $this->call('flightCancelQuote', func_get_args());
        return ['refundable' => false, 'refund_cents' => 0, 'fee_cents' => null];
    }

    public function cancelFlight(string $bookingId): array
    {
        $this->call('cancelFlight', func_get_args());
        return ['status' => 'cancelled_with_charges', 'refund_cents' => 0, 'fee_cents' => null];
    }

    /** @param array<mixed> $args */
    private function call(string $op, array $args): void
    {
        self::$log[] = [$op, $args];
        if (isset(self::$failOn[$op])) {
            throw new BookingException(self::$failOn[$op], 'Error simulat a ' . $op);
        }
    }
}
