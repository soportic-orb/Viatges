<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Providers\Booking\NuiteeBookingProvider;
use App\Providers\Flights\FlightQuery;
use App\Providers\Flights\NuiteeFlightProvider;
use App\Providers\ProviderException;
use App\Services\Booking\TravelDocuments;
use App\Services\Settings\SecretBox;
use PHPUnit\Framework\TestCase;

/**
 * Connectors de Nuitee (0.18.0): cos de la cerca de vols, tipus de passatger, normalització de vols i
 * habitacions, estats de reserva, dades de viatge i xifratge per finalitat.
 */
final class NuiteeTest extends TestCase
{
    public function testTipusDePassatgerPerEdat(): void
    {
        $this->assertSame([3, [7, 2], [1, 0]], NuiteeFlightProvider::split(2, [7, 13, 1, 2, 0]));
        $this->assertSame([1, [], []], NuiteeFlightProvider::split(0, []));
    }

    public function testCosDeLaCercaDeVols(): void
    {
        $q = new FlightQuery(['BCN'], ['LIS'], '2027-01-28', '2027-01-30', 2, [6, 1]);
        $body = NuiteeFlightProvider::body($q, 'BCN', 'LIS');
        $this->assertSame([['origin' => 'BCN', 'destination' => 'LIS', 'date' => '2027-01-28', 'direction' => 'OUTBOUND'],
            ['origin' => 'LIS', 'destination' => 'BCN', 'date' => '2027-01-30', 'direction' => 'INBOUND']], $body['legs']);
        $this->assertSame('ES', $body['country']);
        $this->assertSame(2, $body['adults']);
        $this->assertSame([6], $body['childrenAges']);
        $this->assertSame([1], $body['infantAges']);
        $this->assertArrayNotHasKey('children', NuiteeFlightProvider::body(new FlightQuery(['BCN'], ['LIS'], '2027-01-28', null, 1), 'BCN', 'LIS'));
    }

    public function testNormalitzaLaRespostaDeVols(): void
    {
        $segment = static fn (string $from, string $to, string $dep, string $arr, string $dir): array => [
            'originCode' => $from, 'destinationCode' => $to, 'departureTime' => $dep, 'arrivalTime' => $arr, 'direction' => $dir,
            'duration' => 'PT1H35M', 'carrier' => ['marketingName' => 'Vueling', 'marketingCode' => 'VY'], 'flight' => ['marketingNumber' => '8460'],
        ];
        $response = ['data' => [['journeys' => [[
            'segments' => [$segment('BCN', 'LIS', '2027-01-28T08:00:00', '2027-01-28T09:35:00', 'OUTBOUND'),
                $segment('LIS', 'BCN', '2027-01-30T18:00:00', '2027-01-30T21:15:00', 'INBOUND')],
            'offers' => [
                ['offerId' => 'car', 'pricing' => ['display' => ['total' => '520.40', 'currency' => 'EUR']]],
                ['offerId' => 'barat', 'expiration' => '2027-01-01T10:00:00Z', 'pricing' => ['display' => ['total' => ['amount' => 412.5], 'currency' => 'EUR']],
                    'terms' => ['refundable' => false], 'baggage' => ['hasCheckedBag' => true], 'fare' => ['family' => 'Basic']],
            ],
        ]]]]];
        $offers = NuiteeFlightProvider::normalize($response, 'EUR', 'LIS');
        $this->assertCount(1, $offers);
        $o = $offers[0];
        $this->assertSame('barat', $o['offer_id'], 'es queda l\'oferta més barata de cada viatge');
        $this->assertSame(41250, $o['price_cents']);
        $this->assertSame(0, $o['stops']);
        $this->assertSame(95, $o['duration_min']);
        $this->assertSame('2027-01-28 08:00', $o['legs'][0]['departs_at']);
        $this->assertSame('VY 8460', $o['legs'][0]['flight_number']);
        $this->assertCount(1, $o['return_legs']);
        $this->assertFalse($o['refundable']);
        $this->assertTrue($o['checked_bag']);

        $this->expectException(ProviderException::class);
        NuiteeFlightProvider::normalize(['error' => ['message' => 'invalid key']], 'EUR', 'LIS');
    }

    public function testNormalitzaLesHabitacions(): void
    {
        $r = ['data' => [['hotelId' => 'lp123', 'roomTypes' => [
            ['offerId' => 'o-car', 'offerRetailRate' => ['amount' => 480.0], 'rates' => [['name' => 'Suite', 'boardName' => 'Esmorzar',
                'retailRate' => ['total' => [['amount' => 480.0]]], 'cancellationPolicies' => ['refundableTag' => 'NRFN']]]],
            ['offerId' => 'o-barat', 'rates' => [['name' => 'Doble', 'boardName' => 'Només allotjament', 'retailRate' => ['total' => [['amount' => 300.25]]],
                'cancellationPolicies' => ['refundableTag' => 'RFN', 'cancelPolicyInfos' => [['cancelTime' => '2027-01-25 12:00:00', 'amount' => 50]]]]]],
            ['offerId' => '', 'rates' => []],
        ]], ['hotelId' => 'un-altre', 'roomTypes' => [['offerId' => 'x', 'rates' => [['retailRate' => ['total' => [['amount' => 1]]]]]]]]],
            'hotels' => [['id' => 'lp123', 'name' => 'Hotel Mar', 'address' => 'Rua 1']]];
        $out = NuiteeBookingProvider::normalizeHotelOffers($r, 'lp123', 'EUR');
        $this->assertSame('Hotel Mar', $out['hotel']['name']);
        $this->assertSame(['o-barat', 'o-car'], array_column($out['offers'], 'offer_id'));
        $this->assertSame(30025, $out['offers'][0]['total_cents']);
        $this->assertTrue($out['offers'][0]['refundable']);
        $this->assertNotNull($out['offers'][0]['free_cancel_until']);
        $this->assertFalse($out['offers'][1]['refundable']);
    }

    public function testEstatsDeLaReserva(): void
    {
        $this->assertSame('confirmed', NuiteeBookingProvider::status('CONFIRMED'));
        $this->assertSame('cancelled', NuiteeBookingProvider::status('CANCELLED'));
        $this->assertSame('cancelled', NuiteeBookingProvider::status('canceled'));
        $this->assertSame('cancelled_with_charges', NuiteeBookingProvider::status('CANCELLED_WITH_CHARGES'));
        $this->assertSame('failed', NuiteeBookingProvider::status('FAILED'));
    }

    public function testDadesDeViatge(): void
    {
        [$d, $errors] = TravelDocuments::clean(['first_name' => ' Laia ', 'nationality' => 'es', 'doc_number' => 'pab 123 456',
            'phone' => '612 34 56 78', 'birth_date' => '2020-04-15'], ['kind' => 'child', 'birth_month' => 4, 'birth_year' => 2020]);
        $this->assertSame([], $errors);
        $this->assertSame('Laia', $d['first_name']);
        $this->assertSame('ES', $d['nationality']);
        $this->assertSame('PAB123456', $d['doc_number']);
        $this->assertSame('612345678', $d['phone']);

        [, $errors] = TravelDocuments::clean(['birth_date' => '2019-04-15', 'gender' => 'X', 'nationality' => 'ESP', 'doc_expiry' => '2030-02-31',
            'email' => 'no', 'doc_number' => '1'], ['kind' => 'child', 'birth_month' => 4, 'birth_year' => 2020]);
        $this->assertEqualsCanonicalizing(['birth_date', 'gender', 'nationality', 'doc_expiry', 'email', 'doc_number'], array_keys($errors));

        $this->assertSame(['gender', 'nationality', 'doc_type', 'doc_number', 'doc_country', 'doc_expiry'],
            TravelDocuments::missingForFlight(['first_name' => 'A', 'last_name' => 'B', 'birth_date' => '1985-01-01'], true));
        $this->assertSame(['gender', 'nationality'], TravelDocuments::missingForFlight(['first_name' => 'A', 'last_name' => 'B', 'birth_date' => '1985-01-01'], false));
        $this->assertSame(6, TravelDocuments::ageAt(['birth_date' => '2020-04-15'], '2027-01-28'));
        $this->assertNull(TravelDocuments::ageAt([], '2027-01-28'));
    }

    public function testElXifratgeDependDeLaFinalitat(): void
    {
        if (!SecretBox::available()) {
            $this->markTestSkipped('Cal APP_KEY');
        }
        $sealed = SecretBox::seal('document', 'travel-doc');
        $this->assertSame('document', SecretBox::open($sealed, 'travel-doc'));
        $this->assertNull(SecretBox::open($sealed, 'settings'), 'una clau d\'una altra finalitat no el pot obrir');
        $this->assertSame('clau', SecretBox::open(SecretBox::seal('clau'), 'settings'), 'la configuració continua com abans');
        $doc = TravelDocuments::seal(['doc_number' => 'X1', 'first_name' => '', 'injectat' => 'no']);
        $this->assertSame(['doc_number' => 'X1'], TravelDocuments::open($doc));
    }
}
