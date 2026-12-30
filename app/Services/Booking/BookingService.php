<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Core\Auth;
use App\Core\Config;
use App\Core\FamilyContext;
use App\Core\Logger;
use App\Core\Mailer;
use App\Providers\Booking\BookingException;
use App\Providers\Booking\BookingProvider;
use App\Repositories\Family\BookingRepository;
use App\Services\AuditLog;
use App\Services\Providers\Providers;
use App\Services\Quota\UsageRecorder;
use App\Services\Settings\SecretBox;

/**
 * Reserves d'hotels i vols (0.18.0). Flux: tarifes actuals → prebook (Nuitee prepara el pagament) → reserva
 * desada com a `pending_payment` → formulari de pagament de Nuitee → confirmació (book) → historial.
 * La plataforma no toca targetes: només desa el resultat. Les dades personals del titular i dels passatgers
 * només viatgen a Nuitee; a la reserva desada només hi queden noms.
 */
final class BookingService
{
    public const PURPOSE = 'booking';
    private const SECRET_PURPOSE = 'payment';

    public function __construct(
        private readonly BookingRepository $bookings = new BookingRepository(),
        private readonly ?BookingProvider $provider = null,
    ) {
    }

    public function provider(): BookingProvider
    {
        return $this->provider ?? Providers::booking();
    }

    /**
     * Habitacions disponibles ara mateix en un hotel per a la família.
     *
     * @param list<int> $childAges
     * @return array<string, mixed>
     */
    public function hotelOffers(string $hotelId, string $checkIn, string $checkOut, int $adults, array $childAges): array
    {
        return $this->track('hotel.rates', fn (): array => $this->provider()->hotelOffers($hotelId, $checkIn, $checkOut, $adults, $childAges, 'EUR'));
    }

    /**
     * Prepara la reserva d'una habitació i la desa pendent de pagament.
     *
     * @param array<string, mixed> $proposal
     * @param array<string, mixed> $hotel {name, address, photo}
     * @param array<string, mixed> $offer Oferta de hotelOffers()
     * @param array<string, string> $holder Titular (nom, cognom, correu, telèfon)
     * @param array{adults: int, ages: list<int>} $guests
     */
    public function startHotel(array $proposal, array $hotel, array $offer, array $holder, array $guests): int
    {
        $pre = $this->track('hotel.prebook', fn (): array => $this->provider()->prebookHotel((string) $offer['offer_id']));
        $amount = $pre['total_cents'] > 0 ? $pre['total_cents'] : (int) $offer['total_cents'];
        $nights = max(1, (int) (new \DateTimeImmutable((string) $proposal['starts_on']))->diff(new \DateTimeImmutable((string) $proposal['ends_on']))->days);
        $id = $this->bookings->insert([
            'proposal_id' => (int) $proposal['id'],
            'kind' => 'hotel',
            'status' => 'pending_payment',
            'title' => mb_substr((string) $hotel['name'], 0, 190),
            'starts_on' => (string) $proposal['starts_on'],
            'ends_on' => (string) $proposal['ends_on'],
            'provider' => $this->providerName(),
            'sandbox' => $this->provider()->paymentMode() !== 'live',
            'prebook_id' => $pre['prebook_id'],
            'transaction_id' => $pre['transaction_id'],
            'payment_secret' => SecretBox::seal($pre['secret_key'], self::SECRET_PURPOSE),
            'amount_cents' => $amount,
            'currency' => $pre['currency'] !== '' ? $pre['currency'] : (string) $offer['currency'],
            'free_cancel_until' => $pre['free_cancel_until'] ?? $offer['free_cancel_until'] ?? null,
            'details' => [
                'destination' => (string) ($proposal['destination_name'] ?? ''),
                'address' => $hotel['address'] ?? null,
                'photo' => $hotel['photo'] ?? null,
                'room' => (string) $offer['room'],
                'board' => (string) $offer['board'],
                'refundable' => (bool) ($pre['refundable'] || $offer['refundable']),
                'policies' => $pre['policies'],
                'price_changed' => $pre['price_changed'],
                'nights' => $nights,
                'adults' => $guests['adults'],
                'children_ages' => $guests['ages'],
                // Noms (àlies) de qui hi va, com a les reserves de vols; mai documents ni dates de naixement.
                'travelers' => array_values(array_map('strval', (array) ($guests['names'] ?? []))),
                'holder' => trim($holder['first_name'] . ' ' . $holder['last_name']),
                // El titular s'envia a Nuitee en confirmar (book); fins llavors es guarda xifrat.
                'holder_sealed' => SecretBox::seal((string) json_encode($holder, JSON_UNESCAPED_UNICODE), self::SECRET_PURPOSE),
            ],
            'created_by' => Auth::id(),
        ]);
        AuditLog::record('booking.started', 'booking', $id, ['kind' => 'hotel', 'proposal_id' => (int) $proposal['id']]);
        return $id;
    }

    /**
     * Prepara la reserva d'un vol (verificació i prebook amb els passatgers) i la desa pendent de pagament.
     *
     * @param array<string, mixed> $proposal
     * @param array<string, mixed> $offer Oferta de la llista de vols de la proposta
     * @param array<string, string> $contact
     * @param list<array<string, string>> $passengers Amb `type`, `name` (nom a mostrar) i els camps de TravelDocuments
     */
    public function startFlight(array $proposal, array $offer, array $contact, array $passengers, int $verifiedCents): int
    {
        $pre = $this->track('flight.prebook', fn (): array => $this->provider()->prebookFlight((string) $offer['offer_id'], $contact, $passengers));
        $amount = $pre['total_cents'] > 0 ? $pre['total_cents'] : ($verifiedCents > 0 ? $verifiedCents : (int) $offer['price_cents']);
        $legs = (array) ($offer['legs'] ?? []);
        $title = ($legs[0]['from'] ?? '') . ' → ' . ($legs[count($legs) - 1]['to'] ?? '') . ' · ' . (string) ($offer['airline'] ?? '');
        $id = $this->bookings->insert([
            'proposal_id' => (int) $proposal['id'],
            'kind' => 'flight',
            'status' => 'pending_payment',
            'title' => mb_substr($title, 0, 190),
            'starts_on' => (string) $proposal['starts_on'],
            'ends_on' => (string) $proposal['ends_on'],
            'provider' => $this->providerName(),
            'sandbox' => $this->provider()->paymentMode() !== 'live',
            'prebook_id' => $pre['prebook_id'],
            'transaction_id' => $pre['transaction_id'],
            'payment_secret' => SecretBox::seal($pre['secret_key'], self::SECRET_PURPOSE),
            'amount_cents' => $amount,
            'currency' => $pre['currency'] !== '' ? $pre['currency'] : (string) ($offer['currency'] ?? 'EUR'),
            'details' => [
                'destination' => (string) ($proposal['destination_name'] ?? ''),
                'airline' => (string) ($offer['airline'] ?? ''),
                'legs' => $legs,
                'return_legs' => (array) ($offer['return_legs'] ?? []),
                'carriers' => array_values((array) ($offer['carriers'] ?? [])),
                'stops' => (int) ($offer['stops'] ?? 0),
                'refundable' => $offer['refundable'] ?? null,
                'checked_bag' => $offer['checked_bag'] ?? null,
                'fare' => $offer['fare'] ?? null,
                'passengers' => array_map(static fn (array $p): array => ['name' => trim($p['first_name'] . ' ' . $p['last_name']), 'type' => $p['type']], $passengers),
                'holder' => trim($contact['first_name'] . ' ' . $contact['last_name']),
                'baggage' => array_values((array) ($offer['baggage'] ?? [])),
                // Extres que es poden afegir (seients, maletes…) fins que es paga; després només queda el que s'ha triat.
                'extras' => ($pre['services'] ?? []) !== [] ? [
                    'services' => array_values($pre['services']),
                    'segments' => (array) ($pre['segments'] ?? []),
                    'expires_at' => $pre['services_expire_at'] ?? null,
                    'base_cents' => $amount,
                    'lines' => [],
                    'choice' => [],
                ] : null,
            ],
            'created_by' => Auth::id(),
        ]);
        AuditLog::record('booking.started', 'booking', $id, ['kind' => 'flight', 'proposal_id' => (int) $proposal['id']]);
        return $id;
    }

    /**
     * Afegeix al vol els extres triats (o els treu tots si no n'hi ha cap). Nuitee torna una transacció nova
     * amb el preu total; el pagament es fa amb aquesta.
     *
     * @param array<string, mixed> $selection Resultat de FlightExtras::select()
     * @return array<string, mixed> Reserva actualitzada
     * @throws BookingException
     */
    public function attachExtras(array $booking, array $selection): array
    {
        $id = (int) $booking['id'];
        $details = json_decode((string) ($booking['details'] ?? '{}'), true) ?: [];
        $extras = (array) ($details['extras'] ?? []);
        $result = $this->track('flight.services', fn (): array => $this->provider()->attachFlightServices((string) $booking['prebook_id'], $selection['selected']));
        $base = (int) ($extras['base_cents'] ?? $booking['amount_cents']);
        $details['extras'] = ['lines' => $selection['lines'], 'choice' => $selection['choice'], 'extras_cents' => $selection['extras_cents']] + $extras;
        $this->bookings->update($id, [
            'transaction_id' => $result['transaction_id'],
            'payment_secret' => SecretBox::seal($result['secret_key'], self::SECRET_PURPOSE),
            // El total de Nuitee inclou els extres i les seves comissions; si no el dona, el sumem.
            'amount_cents' => $result['total_cents'] > 0 ? $result['total_cents'] : $base + (int) $selection['extras_cents'],
            'details' => $details,
        ]);
        AuditLog::record('booking.extras', 'booking', $id, ['services' => count($selection['selected'])]);
        return $this->bookings->find($id) ?? $booking;
    }

    /** Treu de details el que ja no cal un cop la reserva no es pot pagar (titular xifrat, catàleg d'extres). */
    private static function settled(array $details): array
    {
        unset($details['holder_sealed']);
        if (is_array($details['extras'] ?? null)) {
            $details['extras'] = ['lines' => (array) ($details['extras']['lines'] ?? [])];
        }
        return $details;
    }

    /** secretKey del pagament d'una reserva pendent (per al formulari de Nuitee), o null. */
    public function paymentSecret(array $booking): ?string
    {
        $sealed = (string) ($booking['payment_secret'] ?? '');
        return $sealed !== '' ? SecretBox::open($sealed, self::SECRET_PURPOSE) : null;
    }

    /**
     * Confirma la reserva un cop pagada (book amb TRANSACTION_ID). Només una petició alhora pot confirmar-la.
     *
     * @return array<string, mixed> Reserva actualitzada
     * @throws BookingException
     */
    public function confirm(array $booking): array
    {
        $id = (int) $booking['id'];
        if (!$this->bookings->claimForPayment($id)) {
            return $this->bookings->find($id) ?? $booking;
        }
        $details = json_decode((string) ($booking['details'] ?? '{}'), true) ?: [];
        $reference = 'viatges-' . $id;
        try {
            if ($booking['kind'] === 'hotel') {
                $holder = json_decode((string) SecretBox::open((string) ($details['holder_sealed'] ?? ''), self::SECRET_PURPOSE), true);
                if (!is_array($holder)) {
                    throw new BookingException('rejected', 'No es poden llegir les dades del titular');
                }
                $result = $this->track('hotel.book', fn (): array => $this->provider()->bookHotel((string) $booking['prebook_id'], (string) $booking['transaction_id'], $holder, $reference));
            } else {
                $result = $this->track('flight.book', fn (): array => $this->provider()->bookFlight((string) $booking['prebook_id'], (string) $booking['transaction_id'], $reference));
            }
        } catch (BookingException $e) {
            // Pagament no completat: la reserva continua pendent i es pot tornar a pagar. Altres errors: fallida.
            $retry = $e->kind === 'payment';
            $this->bookings->update($id, ['status' => $retry ? 'pending_payment' : 'failed', 'error' => mb_substr($e->getMessage(), 0, 255)]
                + ($retry ? [] : ['payment_secret' => null, 'details' => self::settled($details)]));
            AuditLog::record('booking.failed', 'booking', $id, ['kind' => $booking['kind'], 'reason' => $e->kind]);
            throw $e;
        }
        $details = self::settled($details);
        $status = $result['status'] === 'failed' ? 'failed' : $result['status'];
        $this->bookings->update($id, [
            'status' => $status,
            'provider_booking_id' => $result['booking_id'],
            'confirmation_code' => $result['confirmation_code'],
            'amount_cents' => $result['total_cents'] ?? (int) $booking['amount_cents'],
            'payment_secret' => null,
            'details' => $details,
            'confirmed_at' => $status === 'confirmed' ? gmdate('Y-m-d H:i:s') : null,
            'error' => $status === 'failed' ? 'Estat de Nuitee no reconegut' : null,
        ]);
        AuditLog::record('booking.confirmed', 'booking', $id, ['kind' => $booking['kind'], 'status' => $status]);
        $fresh = $this->bookings->find($id) ?? $booking;
        if ($status === 'confirmed') {
            $this->mail($fresh);
        }
        return $fresh;
    }

    /**
     * Preu i requisits d'un vol abans de demanar les dades dels passatgers.
     *
     * @return array{total_cents: int, currency: string, document_required: bool, document_types: list<string>, price_changed: bool}
     */
    public function verifyFlight(string $offerId): array
    {
        return $this->track('flight.verify', fn (): array => $this->provider()->verifyFlight($offerId));
    }

    /**
     * Condicions de cancel·lació d'un vol (consulta a Nuitee).
     *
     * @return array{refundable: bool, refund_cents: ?int, fee_cents: ?int}
     */
    public function flightCancelQuote(array $booking): array
    {
        return $this->track('flight.cancel_quote', fn (): array => $this->provider()->flightCancelQuote((string) $booking['provider_booking_id']));
    }

    /** @return array<string, mixed> Reserva actualitzada @throws BookingException */
    public function cancel(array $booking): array
    {
        $id = (int) $booking['id'];
        $result = $booking['kind'] === 'hotel'
            ? $this->track('hotel.cancel', fn (): array => $this->provider()->cancelHotel((string) $booking['provider_booking_id']))
            : $this->track('flight.cancel', fn (): array => $this->provider()->cancelFlight((string) $booking['provider_booking_id']));
        $status = in_array($result['status'], ['cancelled', 'cancelled_with_charges'], true) ? $result['status'] : 'cancelled';
        $this->bookings->update($id, [
            'status' => $status,
            'refund_cents' => $result['refund_cents'],
            'cancel_fee_cents' => $result['fee_cents'],
            'cancelled_at' => gmdate('Y-m-d H:i:s'),
        ]);
        AuditLog::record('booking.cancelled', 'booking', $id, ['kind' => $booking['kind'], 'status' => $status]);
        return $this->bookings->find($id) ?? $booking;
    }

    /** Anul·la una reserva que no s'ha pagat (no cal avisar Nuitee: el prebook caduca sol). */
    public function abandon(array $booking): void
    {
        if ($booking['status'] !== 'pending_payment') {
            return;
        }
        $details = self::settled(json_decode((string) ($booking['details'] ?? '{}'), true) ?: []);
        $this->bookings->update((int) $booking['id'], ['status' => 'abandoned', 'payment_secret' => null, 'details' => $details]);
        AuditLog::record('booking.abandoned', 'booking', (int) $booking['id'], ['kind' => $booking['kind']]);
    }

    /**
     * Executa una crida al proveïdor i la registra a api_usage (sense dades personals).
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function track(string $endpoint, callable $fn): mixed
    {
        $start = microtime(true);
        $familyId = FamilyContext::current()?->familyId;
        try {
            $result = $fn();
            UsageRecorder::record($this->providerName(), $endpoint, $familyId, self::PURPOSE, false, 'ok', (int) ((microtime(true) - $start) * 1000));
            return $result;
        } catch (BookingException $e) {
            UsageRecorder::record($this->providerName(), $endpoint, $familyId, self::PURPOSE, false, 'error', (int) ((microtime(true) - $start) * 1000), $e->getMessage());
            Logger::log('warning', 'Reserva: error del proveïdor', ['endpoint' => $endpoint, 'kind' => $e->kind, 'error' => $e->getMessage()], 'providers');
            throw $e;
        }
    }

    private function providerName(): string
    {
        return Providers::isReal('booking') ? 'liteapi' : 'mock_booking';
    }

    /** Confirmació per correu a qui ha fet la reserva (Nuitee demana que l'enviem nosaltres). */
    private function mail(array $booking): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }
        $details = json_decode((string) ($booking['details'] ?? '{}'), true) ?: [];
        Mailer::send((string) $user['email'], 'Reserva confirmada: :title', 'booking-confirmed', [
            'name' => (string) $user['name'],
            'booking' => $booking,
            'details' => $details,
            'url' => Config::get('app.url') . '/reserves/' . (int) $booking['id'],
        ], (string) ($user['locale'] ?? 'ca'), ['title' => (string) $booking['title']]);
    }
}
