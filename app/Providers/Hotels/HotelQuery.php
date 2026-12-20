<?php

declare(strict_types=1);

namespace App\Providers\Hotels;

/**
 * Cerca d'allotjament normalitzada (sense dades personals).
 */
final class HotelQuery
{
    /** @param list<int> $childAges */
    public function __construct(
        public readonly string $destination,
        public readonly string $checkIn,
        public readonly string $checkOut,
        public readonly int $adults,
        public readonly array $childAges = [],
        public readonly bool $vacationRentals = false,
        public readonly string $currency = 'EUR',
        public readonly ?float $lat = null,
        public readonly ?float $lon = null,
    ) {
    }

    public function nights(): int
    {
        return max(1, (int) (new \DateTimeImmutable($this->checkIn))->diff(new \DateTimeImmutable($this->checkOut))->days);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $ages = $this->childAges;
        sort($ages);
        return [
            'destination' => mb_strtolower(trim($this->destination)),
            'check_in' => $this->checkIn,
            'check_out' => $this->checkOut,
            'adults' => $this->adults,
            'child_ages' => $ages,
            'vacation_rentals' => $this->vacationRentals,
            'currency' => $this->currency,
            'lat' => $this->lat !== null ? round($this->lat, 3) : null,
            'lon' => $this->lon !== null ? round($this->lon, 3) : null,
        ];
    }

    public function searchUrl(): string
    {
        return 'https://www.google.com/travel/hotels/' . rawurlencode($this->destination)
            . '?hl=ca&curr=' . rawurlencode($this->currency) . '&dates=' . $this->checkIn . ',' . $this->checkOut;
    }
}
