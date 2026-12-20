<?php

declare(strict_types=1);

namespace App\Providers\Flights;

/**
 * Cerca de vols normalitzada. Només composició del grup (adults i edats dels infants), mai noms.
 */
final class FlightQuery
{
    /**
     * @param list<string> $origins Codis IATA
     * @param list<string> $destinations Codis IATA
     * @param list<int> $childAges Edats a la data del viatge
     */
    public function __construct(
        public readonly array $origins,
        public readonly array $destinations,
        public readonly string $outboundDate,
        public readonly ?string $returnDate,
        public readonly int $adults,
        public readonly array $childAges = [],
        public readonly string $currency = 'EUR',
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $ages = $this->childAges;
        sort($ages);
        $origins = array_map('strtoupper', $this->origins);
        $destinations = array_map('strtoupper', $this->destinations);
        sort($origins);
        sort($destinations);
        return [
            'origins' => $origins,
            'destinations' => $destinations,
            'outbound_date' => $this->outboundDate,
            'return_date' => $this->returnDate,
            'adults' => $this->adults,
            'child_ages' => $ages,
            'currency' => $this->currency,
        ];
    }

    /** Enllaç de cerca a Google Flights (no reservem: l'usuari hi completa la cerca). */
    public function searchUrl(): string
    {
        $q = sprintf('Flights from %s to %s on %s', implode(',', $this->origins), implode(',', $this->destinations), $this->outboundDate);
        if ($this->returnDate !== null) {
            $q .= ' through ' . $this->returnDate;
        }
        return 'https://www.google.com/travel/flights?hl=ca&curr=' . rawurlencode($this->currency) . '&q=' . rawurlencode($q);
    }
}
