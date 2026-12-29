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
        ];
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
