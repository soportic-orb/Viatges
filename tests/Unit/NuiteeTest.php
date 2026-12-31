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
            'duration' => 'PT1H35M', 'carrier' => ['marketingName' => 'Vueling', 'marketingCode' => 'VY',
                'marketingLogo' => 'https://sandbox.nuitee.flights/static/images/airlines/VY.png'], 'flight' => ['marketingNumber' => '8460'],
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
        // Logotips (0.19.0): una entrada per companyia, amb l'URL de Nuitee.
        $this->assertSame([['code' => 'VY', 'name' => 'Vueling', 'logo' => 'https://sandbox.nuitee.flights/static/images/airlines/VY.png']], $o['carriers']);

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

    public function testNormalitzaLaFitxaDeLHotel(): void
    {
        $d = ['id' => 'lp123', 'name' => 'Hotel Mar', 'hotelDescription' => '<p>Hotel <b>familiar</b> &amp; tranquil.</p><br>Prop de la platja.',
            'address' => 'Rua 1', 'city' => 'Lisboa', 'starRating' => 4, 'rating' => 8.6, 'reviewCount' => 321,
            'location' => ['latitude' => 38.71, 'longitude' => -9.14],
            'hotelImages' => [['url' => 'https://static.cupid.travel/a.jpg', 'urlHd' => 'https://static.cupid.travel/a-hd.jpg', 'caption' => 'Piscina', 'order' => 2],
                ['url' => 'https://static.cupid.travel/b.jpg', 'caption' => 'Façana', 'order' => 5, 'defaultImage' => true]],
            'hotelFacilities' => ['Piscina', 'Wifi', 'piscina'], 'facilities' => [['facilityId' => 1, 'name' => 'Ascensor']],
            'checkinCheckoutTimes' => ['checkin_start' => '15:00', 'checkout' => '11:00'],
            'rooms' => [['id' => 77, 'roomName' => 'Familiar', 'roomSizeSquare' => 28.4, 'maxOccupancy' => 4,
                'bedTypes' => [['bedType' => 'Llit doble', 'quantity' => 1], ['bedType' => 'Llit individual', 'quantity' => 2]],
                'roomAmenities' => [['amenitiesId' => 2, 'name' => 'Wifi', 'sort' => 2], ['amenitiesId' => 1, 'name' => 'Aire condicionat', 'sort' => 1]],
                'photos' => [['url' => 'https://static.cupid.travel/r.jpg', 'hd_url' => 'https://static.cupid.travel/r-hd.jpg', 'imageDescription' => 'Llits']]]]];
        $h = NuiteeBookingProvider::normalizeHotelDetails($d, 'lp123');
        $this->assertSame('Hotel familiar & tranquil. Prop de la platja.', $h['description'], 'sense HTML');
        $this->assertSame('Rua 1, Lisboa', $h['address']);
        $this->assertSame([4, 4.3, 321], [$h['stars'], $h['rating'], $h['reviews']]);
        $this->assertSame([38.71, -9.14], [$h['lat'], $h['lon']]);
        $this->assertSame('https://static.cupid.travel/b.jpg', $h['images'][0]['url'], 'la foto principal primer');
        $this->assertSame('https://static.cupid.travel/a-hd.jpg', $h['images'][1]['url']);
        $this->assertSame(['Piscina', 'Wifi', 'Ascensor'], $h['facilities']);
        $this->assertSame(['15:00', '11:00'], [$h['checkin'], $h['checkout']]);
        $room = $h['rooms']['77'];
        $this->assertSame([28, 4], [$room['size_m2'], $room['max_occupancy']]);
        $this->assertSame(['Llit doble', '2 × Llit individual'], $room['beds']);
        $this->assertSame(['Aire condicionat', 'Wifi'], $room['amenities']);
        $this->assertSame('https://static.cupid.travel/r-hd.jpg', $room['photos'][0]['url']);

        // Cada tarifa s'enllaça amb la seva habitació (mappedRoomId) o, si no, pel nom.
        $offers = NuiteeBookingProvider::normalizeHotelOffers(['data' => [['hotelId' => 'lp123', 'roomTypes' => [
            ['offerId' => 'o1', 'rates' => [['name' => 'Familiar', 'mappedRoomId' => 77, 'retailRate' => ['total' => [['amount' => 300]]]]]],
            ['offerId' => 'o2', 'rates' => [['name' => 'familiar ', 'retailRate' => ['total' => [['amount' => 310]]]]]],
        ]]]], 'lp123', 'EUR')['offers'];
        $this->assertSame('77', $offers[0]['room_id']);
        $this->assertSame('77', \App\Http\Controllers\Planner\BookingsController::roomFor($offers[1], $h['rooms'])['id']);
        $this->assertNull(\App\Http\Controllers\Planner\BookingsController::roomFor(['room' => 'Suite'], $h['rooms']));
    }

    public function testNomesEsMostrenImatgesDelsServidorsPermesos(): void
    {
        $this->assertSame('https://static.cupid.travel/a.jpg', provider_image('https://static.cupid.travel/a.jpg'));
        $this->assertSame('https://sandbox.nuitee.flights/VY.png', provider_image('https://sandbox.nuitee.flights/VY.png'));
        $this->assertNull(provider_image('http://static.cupid.travel/a.jpg'), 'només https');
        $this->assertNull(provider_image('https://static.cupid.travel.evil.com/a.jpg'));
        $this->assertNull(provider_image('https://evilnuitee.flights/a.png'));
        $this->assertNull(provider_image(null));
        $csp = \App\Http\Middleware\SecurityHeaders::providerImageHosts();
        $this->assertStringContainsString('https://static.cupid.travel', $csp);
        $this->assertStringContainsString('https://*.nuitee.flights', $csp);
    }

    public function testElDocumentSEnviaAmbElTipusDeNuitee(): void
    {
        $sent = [];
        $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([
            new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], (string) json_encode(['data' => ['prebookId' => 'pb', 'transactionId' => 'tx', 'secretKey' => 'sk']])),
        ]));
        $stack->push(\GuzzleHttp\Middleware::history($sent));
        $http = new \App\Providers\Http\HttpClient(new \GuzzleHttp\Client(['handler' => $stack]));
        \App\Core\Config::set('providers.liteapi.key', 'sand_test');
        try {
            (new NuiteeBookingProvider($http))->prebookFlight('offer', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@b.c', 'phone' => '612345678', 'phone_prefix' => '34'], [
                ['type' => 'adult', 'first_name' => 'A', 'last_name' => 'B', 'birth_date' => '1985-01-01', 'gender' => 'F', 'nationality' => 'ES',
                    'doc_type' => 'id_card', 'doc_number' => '12345678Z', 'doc_country' => 'ES', 'doc_expiry' => '2031-01-01'],
                ['type' => 'child', 'first_name' => 'C', 'last_name' => 'B', 'birth_date' => '2020-01-01', 'gender' => 'M', 'nationality' => 'ES'],
            ]);
        } catch (\Throwable) {
            // Només interessa el cos enviat.
        }
        $pax = json_decode((string) $sent[0]['request']->getBody(), true)['passengers'];
        $this->assertSame('id', $pax[0]['documentType']);
        $this->assertArrayNotHasKey('documentNumber', $pax[1], 'el menor sense document no n\'envia');
    }

    public function testExtresDelVolAmbVariantsDelProveidor(): void
    {
        // Seients sense metadata.seat (el guia diu de llegir el nom), categories amb altres noms i
        // servicesAttachable dins de booking.
        $d = ['booking' => ['servicesAttachable' => ['groups' => [
            ['category' => 'SEATS', 'services' => [['serviceId' => 's14a', 'name' => 'Seat 14A', 'segmentKey' => 'k1', 'pricing' => ['display' => ['amount' => 6]]]]],
            ['category' => 'checked_bag', 'services' => [['serviceId' => 'bag', 'name' => '20kg', 'segmentKey' => 'k1']]],
            ['category' => 'extras', 'services' => [['serviceId' => 'seient-meta', 'category' => 'other', 'segmentKey' => 'k1',
                'metadata' => ['seat' => ['seatNumber' => '3F', 'seatType' => 'standard']]]]],
        ]]]];
        $x = NuiteeBookingProvider::normalizeServices($d);
        $this->assertSame(['seat', 'baggage', 'seat'], array_column($x['services'], 'category'));
        $this->assertSame([14, 'A', true], [$x['services'][0]['seat']['row'], $x['services'][0]['seat']['column'], $x['services'][0]['seat']['available']]);
        $this->assertSame([3, 'F'], [$x['services'][2]['seat']['row'], $x['services'][2]['seat']['column']]);
        $summary = NuiteeBookingProvider::servicesSummary($d, $x['services']);
        $this->assertSame(['present' => true, 'groups' => ['SEATS:1', 'checked_bag:1', 'extras:1'], 'used' => ['seat' => 2, 'baggage' => 1]], $summary);
        $this->assertSame(['present' => false, 'groups' => [], 'used' => []], NuiteeBookingProvider::servicesSummary([], []));
    }

    public function testExtresDelVol(): void
    {
        $d = ['booking' => ['journey' => ['segments' => [['segmentKey' => 'k1', 'originCode' => 'BCN', 'destinationCode' => 'LIS']]]],
            'servicesAttachable' => ['expiresAt' => '2027-01-01T10:00:00Z', 'groups' => [
                ['available' => true, 'category' => 'seat', 'label' => 'Seats', 'services' => [
                    ['serviceId' => 's-12c', 'name' => 'Seat 12C', 'segmentKey' => 'k1', 'passengerType' => 'adt', 'pricing' => ['display' => ['amount' => 9.5, 'currency' => 'EUR']],
                        'metadata' => ['seat' => ['seatRow' => 12, 'seatColumn' => 'c', 'seatNumber' => '12C', 'seatType' => 'EXIT', 'position' => 'aisle', 'available' => false]]],
                    ['serviceId' => 'sense-fila', 'segmentKey' => 'k1', 'metadata' => ['seat' => []]],
                ]],
                ['available' => true, 'category' => 'baggage', 'services' => [
                    ['serviceId' => 'b23', 'name' => '23kg', 'segmentKey' => 'k2', 'pricing' => ['display' => ['amount' => 30]],
                        'metadata' => ['baggage' => ['bagType' => 'CHECKED', 'pieces' => 1, 'weightKg' => 23, 'maxQuantity' => 9]]],
                ]],
                ['available' => false, 'category' => 'meal', 'services' => [['serviceId' => 'meal']]],
                ['available' => true, 'category' => 'priority', 'label' => 'Priority', 'services' => [['serviceId' => 'prio', 'segmentKey' => 'k1']]],
            ]]];
        $x = NuiteeBookingProvider::normalizeServices($d);
        $this->assertSame(['k1' => 'BCN → LIS', 'k2' => null], $x['segments']);
        $this->assertSame('2027-01-01 10:00:00', $x['services_expire_at']);
        $this->assertSame(['s-12c', 'b23', 'prio'], array_column($x['services'], 'id'), 'sense els seients sense fila ni els grups no disponibles');
        $this->assertSame(['row' => 12, 'column' => 'C', 'number' => '12C', 'type' => 'exit', 'position' => 'aisle', 'available' => false], $x['services'][0]['seat']);
        $this->assertSame(['ADT', 950], [$x['services'][0]['passenger_type'], $x['services'][0]['price_cents']]);
        $this->assertSame(['type' => 'checked', 'pieces' => 1, 'weight_kg' => 23.0, 'max' => 5], $x['services'][1]['bag']);
        $this->assertSame(['other', 0], [$x['services'][2]['category'], $x['services'][2]['price_cents']]);

        // Plànol: passadís entre C i D; nom dels trams a partir dels vols si la resposta no el porta.
        $map = \App\Services\Booking\FlightExtras::seatMap(array_map(static fn (string $c): array => ['seat' => ['row' => 1, 'column' => $c,
            'position' => in_array($c, ['C', 'D'], true) ? 'aisle' : 'window']], ['A', 'B', 'C', 'D', 'E', 'F']));
        $this->assertSame(['A', 'B', 'C', null, 'D', 'E', 'F'], $map['columns']);
        $segments = \App\Services\Booking\FlightExtras::segments($x, [['name' => 'Marta', 'type' => 'adult'], ['name' => 'Nadó', 'type' => 'infant']],
            [['from' => 'BCN', 'to' => 'LIS'], ['from' => 'LIS', 'to' => 'BCN']]);
        $this->assertSame(['BCN → LIS', 'LIS → BCN'], array_column($segments, 'label'));
        $this->assertNotNull($segments[0]['passengers'][0]['seat_map']);
        $this->assertNull($segments[0]['passengers'][1]['seat_map'], 'els nadons no tenen seient');
        $this->assertSame('1 maleta facturada · 23 kg', \App\Services\Booking\FlightExtras::bagLabel(['type' => 'checked', 'pieces' => 1, 'weight_kg' => 23.0]));

        // Equipatge inclòs de la cerca.
        $this->assertSame([['type' => 'cabin', 'pieces' => 1, 'weight_kg' => 8.0, 'passenger_type' => 'ADT']], NuiteeFlightProvider::baggage([
            ['bagType' => 'cabin', 'pieces' => 1, 'weightKg' => 8, 'passengerType' => 'ADT'], ['bagType' => 'cabin', 'pieces' => 1, 'weightKg' => 8, 'passengerType' => 'CHD'],
            ['bagType' => 'checked', 'pieces' => 0]]));

        // Afegir extres: el cos que espera Nuitee, i la transacció nova amb el total.
        $sent = [];
        $stack = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([
            new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], (string) json_encode(['data' => ['prebookId' => 'pb', 'transactionId' => 'tx2', 'secretKey' => 'sk2', 'price' => 512.3, 'currency' => 'EUR']])),
        ]));
        $stack->push(\GuzzleHttp\Middleware::history($sent));
        \App\Core\Config::set('providers.liteapi.key', 'sand_test');
        $r = (new NuiteeBookingProvider(new \App\Providers\Http\HttpClient(new \GuzzleHttp\Client(['handler' => $stack]))))
            ->attachFlightServices('pb/1', [['passenger_index' => 1, 'service_id' => 'b23', 'quantity' => 2]]);
        $this->assertSame(['transaction_id' => 'tx2', 'secret_key' => 'sk2', 'total_cents' => 51230, 'currency' => 'EUR'], $r);
        $this->assertStringEndsWith('/flights/prebooks/pb%2F1/services', (string) $sent[0]['request']->getUri());
        $this->assertSame(['selectedServices' => [['passengerIndex' => 1, 'serviceId' => 'b23', 'quantity' => 2]]], json_decode((string) $sent[0]['request']->getBody(), true));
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
        // Menors de 14 anys (0.19.0): el document no és obligatori; a partir de 14, sí.
        $base = ['first_name' => 'A', 'last_name' => 'B', 'birth_date' => '2015-01-01', 'gender' => 'F', 'nationality' => 'ES'];
        $this->assertSame([], TravelDocuments::missingForFlight($base, true, 13));
        $this->assertSame(['doc_type', 'doc_number', 'doc_country', 'doc_expiry'], TravelDocuments::missingForFlight($base, true, 14));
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
