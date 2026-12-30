<?php

declare(strict_types=1);

namespace App\Providers\Booking;

/**
 * Reserves d'hotels i vols (Nuitee / LiteAPI). Cap crida passa per la memòria cau ni es reintenta sola.
 * Imports sempre en cèntims. Les dades personals (titular, passatgers) només es fan servir per a la crida.
 */
interface BookingProvider
{
    /** 'mock', 'sandbox' o 'live': valor de `publicKey` del formulari de pagament de Nuitee. */
    public function paymentMode(): string;

    /**
     * Tarifes actuals d'un hotel per a la família.
     *
     * @param list<int> $childAges
     * @return array{hotel: array{name: string, address: ?string, photo: ?string},
     *   offers: list<array{offer_id: string, room: string, board: string, total_cents: int, currency: string,
     *   refundable: bool, free_cancel_until: ?string}>}
     */
    public function hotelOffers(string $hotelId, string $checkIn, string $checkOut, int $adults, array $childAges, string $currency): array;

    /**
     * Fitxa de l'hotel (0.19.0): descripció, fotos, ubicació, serveis i habitacions amb fotos i serveis.
     * Normalitzada per NuiteeBookingProvider::normalizeHotelDetails(). Es desa a la memòria cau compartida.
     *
     * @return array<string, mixed>
     */
    public function hotelDetails(string $hotelId): array;

    /**
     * @return array{prebook_id: string, transaction_id: string, secret_key: string, total_cents: int, currency: string,
     *   price_changed: bool, refundable: bool, free_cancel_until: ?string, policies: list<array{from: string, amount_cents: int}>}
     */
    public function prebookHotel(string $offerId): array;

    /**
     * @param array{first_name: string, last_name: string, email: string, phone: string} $holder
     * @return array{booking_id: string, status: string, confirmation_code: ?string, total_cents: ?int}
     */
    public function bookHotel(string $prebookId, string $transactionId, array $holder, string $reference): array;

    /** @return array{status: string, refund_cents: ?int, fee_cents: ?int} */
    public function cancelHotel(string $bookingId): array;

    /** @return array{total_cents: int, currency: string, document_required: bool, document_types: list<string>, price_changed: bool} */
    public function verifyFlight(string $offerId): array;

    /**
     * @param array{first_name: string, last_name: string, email: string, phone_prefix: string, phone: string} $contact
     * @param list<array<string, string>> $passengers Amb `type` (adult|child|infant) i els camps de TravelDocuments
     * @return array{prebook_id: string, transaction_id: string, secret_key: string, total_cents: int, currency: string,
     *     services: list<array<string, mixed>>, segments: array<string, string|null>, services_expire_at: ?string}
     *     Extres que es poden afegir (0.19.0): vegeu NuiteeBookingProvider::normalizeServices()
     */
    public function prebookFlight(string $offerId, array $contact, array $passengers): array;

    /**
     * Afegeix al prebook els extres triats (seients, maletes…). Substitueix tota la selecció anterior; amb una
     * llista buida la treu. El pagament es fa amb la transacció nova que torna.
     *
     * @param list<array{passenger_index: int, service_id: string, quantity?: int}> $selected
     * @return array{transaction_id: string, secret_key: string, total_cents: int, currency: string}
     * @throws BookingException
     */
    public function attachFlightServices(string $prebookId, array $selected): array;

    /** @return array{booking_id: string, status: string, confirmation_code: ?string, total_cents: ?int} */
    public function bookFlight(string $prebookId, string $transactionId, string $reference): array;

    /** @return array{refundable: bool, refund_cents: ?int, fee_cents: ?int} */
    public function flightCancelQuote(string $bookingId): array;

    /** @return array{status: string, refund_cents: ?int, fee_cents: ?int} */
    public function cancelFlight(string $bookingId): array;
}
