<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planner;

use App\Core\Auth;
use App\Core\Config;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Http\Controllers\Controller;
use App\Providers\Booking\BookingException;
use App\Providers\Flights\NuiteeFlightProvider;
use App\Providers\Hotels\HotelQuery;
use App\Repositories\Family\BookingRepository;
use App\Repositories\Family\ProposalRepository;
use App\Repositories\Family\TravelerRepository;
use App\Services\AuditLog;
use App\Services\Booking\BookingService;
use App\Services\Booking\FlightExtras;
use App\Services\Booking\TravelDocuments;
use App\Services\Follow\PriceWatchService;
use App\Services\Providers\CallContext;
use App\Services\Travel\ProposalTravelers;
use App\Services\Travel\TravelData;

/**
 * Reserves d'hotels i vols amb Nuitee (0.18.0): qualsevol membre de la família pot reservar i cancel·lar
 * (decisió de l'usuari). Tot va filtrat per la família activa (BookingRepository, ProposalRepository).
 */
final class BookingsController extends Controller
{
    public function __construct(
        private readonly BookingRepository $bookings = new BookingRepository(),
        private readonly ProposalRepository $proposals = new ProposalRepository(),
        private readonly TravelerRepository $travelers = new TravelerRepository(),
        private readonly BookingService $service = new BookingService(),
    ) {
    }

    /** Historial de reserves de la família. */
    public function index(Request $request): Response
    {
        return $this->view('bookings.index', ['title' => t('Reserves')] + $this->bookings->history());
    }

    public function show(Request $request): Response
    {
        $b = $this->booking($request);
        return $this->view('bookings.show', [
            'title' => (string) $b['title'],
            'b' => $b,
            'details' => json_decode((string) ($b['details'] ?? '{}'), true) ?: [],
            'proposal' => $b['proposal_id'] !== null ? $this->proposals->find((int) $b['proposal_id']) : null,
        ]);
    }

    // ---- Hotels ----

    /** Hotels que es poden reservar per a la proposta (cerca a Nuitee amb memòria cau compartida). */
    public function hotels(Request $request): Response
    {
        $p = $this->bookableProposal($request);
        $params = (new PriceWatchService())->params($p);
        $result = (new TravelData())->hotels(new HotelQuery((string) $p['destination_name'], (string) $p['starts_on'], (string) $p['ends_on'],
            $params['adults'], $params['ages'], false, 'EUR', $p['lat'] !== null ? (float) $p['lat'] : null, $p['lon'] !== null ? (float) $p['lon'] : null),
            new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_PROPOSAL));
        $hotels = array_values(array_filter((array) ($result->data['hotels'] ?? []), static fn (array $h): bool => !empty($h['hotel_id'])));
        return $this->view('bookings.hotels', [
            'title' => t('Hotels per reservar'),
            'p' => $p,
            'hotels' => $result->isEstimate ? [] : array_slice($hotels, 0, 20),
            'unavailable' => $result->isEstimate,
        ]);
    }

    /** Habitacions d'un hotel amb el preu d'ara i dades del titular. */
    public function hotel(Request $request): Response
    {
        $p = $this->bookableProposal($request);
        $hotelId = (string) $request->param('hotel');
        $params = (new PriceWatchService())->params($p);
        try {
            $rates = $this->service->hotelOffers($hotelId, (string) $p['starts_on'], (string) $p['ends_on'], $params['adults'], $params['ages']);
        } catch (BookingException $e) {
            return $this->redirect('/propostes/' . (int) $p['id'] . '#on-dormir', self::message($e));
        }
        // Fitxa de l'hotel (0.19.0): fotos, ubicació, serveis i habitacions. Si no es pot llegir, només les tarifes.
        $details = (new TravelData())->hotelDetails($hotelId, new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_PROPOSAL));
        $info = !$details->isEstimate && is_array($details->data) ? $details->data : [];
        if ($rates['hotel']['name'] === '') {
            $rates['hotel']['name'] = (string) ($info['name'] ?? '') ?: ($this->lodgingName((int) $p['id'], $hotelId) ?? t('Hotel'));
        }
        $rates['hotel']['address'] ??= ($info['address'] ?? '') !== '' ? (string) $info['address'] : null;
        $rates['hotel']['photo'] ??= $info['images'][0]['url'] ?? null;
        if (($info['lat'] ?? null) === null) {
            [$info['lat'], $info['lon']] = $this->lodgingPoint((int) $p['id'], $hotelId);
        }
        $rooms = (array) ($info['rooms'] ?? []);
        // L'oferta triada es recupera de la sessió en enviar el formulari (no es refia del navegador).
        Session::put(self::hotelKey((int) $p['id'], $hotelId), $rates);
        return $this->view('bookings.hotel', [
            'title' => t('Reserva: :name', ['name' => $rates['hotel']['name']]),
            'p' => $p,
            'hotelId' => $hotelId,
            'hotel' => $rates['hotel'],
            'offers' => array_map(static fn (array $o): array => $o + ['room_info' => self::roomFor($o, $rooms)], $rates['offers']),
            'info' => $info,
            'guests' => $params,
            'holder' => $this->holderDefaults(),
            'paymentMode' => $this->paymentMode(),
        ]);
    }

    public function startHotel(Request $request): Response
    {
        $p = $this->bookableProposal($request);
        $hotelId = (string) $request->param('hotel');
        $back = '/propostes/' . (int) $p['id'] . '/hotels/' . rawurlencode($hotelId);
        $rates = Session::get(self::hotelKey((int) $p['id'], $hotelId));
        $offer = null;
        foreach ((array) ($rates['offers'] ?? []) as $o) {
            if ($o['offer_id'] === (string) $request->input('offer_id')) {
                $offer = $o;
            }
        }
        if ($offer === null) {
            return $this->redirect($back, t('Trieu una de les habitacions.'));
        }
        [$holder, $errors] = $this->holder((array) $request->input('holder', []), false);
        if ($errors !== []) {
            return $this->invalid($back, $errors, $request->all());
        }
        $params = (new PriceWatchService())->params($p);
        try {
            $bookHolder = ['first_name' => $holder['first_name'], 'last_name' => $holder['last_name'], 'email' => $holder['email'],
                'phone' => '+' . $holder['phone_prefix'] . $holder['phone']];
            $names = array_map(static fn (array $t): string => (string) $t['display_name'], ProposalTravelers::travelers($p));
            $id = $this->service->startHotel($p, (array) $rates['hotel'], $offer, $bookHolder, ['adults' => $params['adults'], 'ages' => $params['ages'], 'names' => $names]);
        } catch (BookingException $e) {
            return $this->redirect($back, self::message($e));
        }
        Session::forget(self::hotelKey((int) $p['id'], $hotelId));
        $this->rememberHolder($holder);
        return $this->redirect('/reserves/' . $id . '/pagament');
    }

    // ---- Vols ----

    public function flight(Request $request): Response
    {
        $p = $this->bookableProposal($request);
        $n = $this->intParam($request->param('n'));
        $offer = $this->flightOffer($p, $n);
        $back = '/propostes/' . (int) $p['id'] . '#vols';
        if ($offer === null) {
            return $this->redirect($back, t('Aquesta oferta ja no està disponible. Torneu a buscar vols per veure el preu d\'ara.'));
        }
        try {
            $verified = $this->service->verifyFlight((string) $offer['offer_id']);
        } catch (BookingException $e) {
            return $this->redirect($back, self::message($e));
        }
        Session::put(self::flightKey((int) $p['id'], $n), ['offer_id' => (string) $offer['offer_id']] + $verified);
        return $this->view('bookings.flight', [
            'title' => t('Reserva del vol'),
            'p' => $p,
            'n' => $n,
            'offer' => $offer,
            'verified' => $verified,
            'travelers' => $this->travelersWithDocs($p),
            'contact' => $this->holderDefaults(),
            'paymentMode' => $this->paymentMode(),
        ]);
    }

    public function startFlight(Request $request): Response
    {
        $p = $this->bookableProposal($request);
        $n = $this->intParam($request->param('n'));
        $back = '/propostes/' . (int) $p['id'] . '/vols/' . $n . '/reserva';
        $offer = $this->flightOffer($p, $n);
        $verified = Session::get(self::flightKey((int) $p['id'], $n));
        if ($offer === null || !is_array($verified) || ($verified['offer_id'] ?? null) !== $offer['offer_id']) {
            return $this->redirect('/propostes/' . (int) $p['id'] . '#vols', t('Aquesta oferta ja no està disponible. Torneu a buscar vols per veure el preu d\'ara.'));
        }
        [$contact, $errors] = $this->holder((array) $request->input('contact', []), true);
        $input = (array) $request->input('pax', []);
        $passengers = [];
        $docs = [];
        // Només els viatgers que van a aquesta proposta («Qui hi va», 0.19.0).
        foreach (ProposalTravelers::travelers($p) as $t) {
            $tid = (int) $t['id'];
            [$doc, $docErrors] = TravelDocuments::clean((array) ($input[$tid] ?? []), $t);
            foreach ($docErrors as $field => $msg) {
                $errors["pax.{$tid}.{$field}"] = $msg;
            }
            // Els menors de 14 anys que viatgen amb adults a la mateixa reserva no necessiten document.
            $age = TravelDocuments::ageAt($doc, (string) $p['starts_on']);
            foreach (TravelDocuments::missingForFlight($doc, (bool) $verified['document_required'], $age) as $field) {
                $errors["pax.{$tid}.{$field}"] ??= t('Cal per reservar el vol.');
            }
            $docs[$tid] = [$t, $doc];
        }
        if ($errors === []) {
            // Tipus de passatger per l'edat el dia de sortida; ha de coincidir amb el grup de la cerca.
            $counts = ['adult' => 0, 'child' => 0, 'infant' => 0];
            foreach ($docs as [$t, $doc]) {
                $age = (int) TravelDocuments::ageAt($doc, (string) $p['starts_on']);
                $type = $age >= 12 ? 'adult' : ($age >= 2 ? 'child' : 'infant');
                $counts[$type]++;
                $passengers[] = ['type' => $type] + $doc;
            }
            $params = (new PriceWatchService())->params($p);
            [$adults, $children, $infants] = NuiteeFlightProvider::split($params['adults'], $params['ages']);
            if ($counts !== ['adult' => $adults, 'child' => count($children), 'infant' => count($infants)]) {
                $errors['pax'] = t('Els viatgers de la família no coincideixen amb el grup de la cerca de vols. Torneu a buscar vols des de la proposta.');
            }
        }
        if ($errors !== []) {
            // El número de document no es torna a la sessió (es desa en clar): es mostra el desat, si n'hi ha.
            $old = $request->all();
            foreach ((array) ($old['pax'] ?? []) as $tid => $_) {
                unset($old['pax'][$tid]['doc_number']);
            }
            return $this->invalid($back, $errors, $old);
        }
        // Les dades de viatge es desen xifrades a la fitxa de cada viatger (decisió de l'usuari).
        foreach ($docs as [$t, $doc]) {
            $this->travelers->update((int) $t['id'], ['travel_doc' => TravelDocuments::seal($doc)]);
        }
        AuditLog::record('traveler.travel_doc_saved', 'proposal', (int) $p['id'], ['travelers' => count($docs)]);
        try {
            $id = $this->service->startFlight($p, $offer, $contact, $passengers, (int) ($verified['total_cents'] ?? 0));
        } catch (BookingException $e) {
            return $this->redirect($back, self::message($e));
        }
        Session::forget(self::flightKey((int) $p['id'], $n));
        $this->rememberHolder($contact);
        // Si la companyia ofereix seients, maletes o altres extres, es trien abans de pagar (0.19.0).
        $b = $this->bookings->find($id);
        $hasExtras = $b !== null && !empty((json_decode((string) $b['details'], true) ?: [])['extras']['services']);
        return $this->redirect('/reserves/' . $id . ($hasExtras ? '/extres' : '/pagament'));
    }

    // ---- Extres del vol: seients, maletes i altres serveis (0.19.0) ----

    public function extras(Request $request): Response
    {
        [$b, $details] = $this->extrasBooking($request);
        if ($b === null) {
            return $this->redirect('/reserves/' . $this->intParam($request->param('id')) . '/pagament');
        }
        $extras = (array) $details['extras'];
        return $this->view('bookings.extras', [
            'title' => t('Seients, maletes i extres'),
            'b' => $b,
            'details' => $details,
            'segments' => FlightExtras::segments($extras, (array) ($details['passengers'] ?? []), self::allLegs($details)),
            'choice' => (array) (old('choice') ?: ($extras['choice'] ?? [])),
            'baseCents' => (int) ($extras['base_cents'] ?? $b['amount_cents']),
        ]);
    }

    public function saveExtras(Request $request): Response
    {
        [$b, $details] = $this->extrasBooking($request);
        $id = $this->intParam($request->param('id'));
        if ($b === null) {
            return $this->redirect('/reserves/' . $id . '/pagament');
        }
        $extras = (array) $details['extras'];
        $selection = FlightExtras::select($extras, (array) ($details['passengers'] ?? []),
            ['seat' => (array) $request->input('seat', []), 'bag' => (array) $request->input('bag', []), 'other' => (array) $request->input('other', [])],
            self::allLegs($details));
        if ($selection['errors'] !== []) {
            return $this->invalid('/reserves/' . $id . '/extres', $selection['errors'], ['choice' => $selection['choice']]);
        }
        // Res de nou: no cal tornar a preguntar a Nuitee. (== i no ===: MySQL reordena les claus del JSON.)
        if ($selection['choice'] == ($extras['choice'] ?? []) || ($selection['selected'] === [] && ($extras['lines'] ?? []) === [])) {
            return $this->redirect('/reserves/' . $id . '/pagament');
        }
        try {
            $this->service->attachExtras($b, $selection);
        } catch (BookingException $e) {
            return $e->kind === 'expired'
                ? $this->redirect('/reserves/' . $id, t('El temps per triar els extres s\'ha acabat. Torneu a començar la reserva des de la proposta.'))
                : $this->redirect('/reserves/' . $id . '/extres', self::message($e));
        }
        return $this->redirect('/reserves/' . $id . '/pagament');
    }

    /** @return array{0: ?array<string, mixed>, 1: array<string, mixed>} Reserva de vol pendent de pagar amb extres per triar */
    private function extrasBooking(Request $request): array
    {
        $b = $this->booking($request);
        $details = json_decode((string) ($b['details'] ?? '{}'), true) ?: [];
        $ok = $b['kind'] === 'flight' && $b['status'] === 'pending_payment' && !empty($details['extras']['services'])
            && (empty($details['extras']['expires_at']) || strtotime((string) $details['extras']['expires_at'] . ' UTC') > time());
        return [$ok ? $b : null, $details];
    }

    /** @return list<array<string, mixed>> Trams d'anada i tornada, en ordre */
    private static function allLegs(array $details): array
    {
        return array_values(array_merge((array) ($details['legs'] ?? []), (array) ($details['return_legs'] ?? [])));
    }

    // ---- Pagament, confirmació i cancel·lació ----

    /** Formulari de pagament de Nuitee (o el pagament simulat). CSP pròpia només en aquesta pàgina. */
    public function payment(Request $request): Response
    {
        $b = $this->booking($request);
        if ($b['status'] !== 'pending_payment') {
            return $this->redirect('/reserves/' . (int) $b['id']);
        }
        $secret = $this->service->paymentSecret($b);
        if ($secret === null) {
            return $this->redirect('/reserves/' . (int) $b['id'], t('Aquesta reserva ja no es pot pagar. Torneu a començar-la des de la proposta.'));
        }
        $mode = $this->paymentMode();
        $response = $this->view('bookings.payment', [
            'title' => t('Pagament'),
            'b' => $b,
            'details' => json_decode((string) ($b['details'] ?? '{}'), true) ?: [],
            'mode' => $mode,
            'secret' => $mode === 'mock' ? null : $secret,
            'sdkUrl' => (string) Config::get('providers.liteapi.payment_sdk_url'),
            'returnUrl' => rtrim((string) Config::get('app.url'), '/') . '/reserves/' . (int) $b['id'] . '/confirma',
            'canChangeExtras' => $this->extrasBooking($request)[0] !== null,
        ]);
        if ($mode !== 'mock') {
            $response->headers = self::paymentHeaders() + $response->headers;
        }
        return $response;
    }

    /** Tornada del pagament (GET des de Nuitee/Stripe o POST del pagament simulat): fa la reserva. */
    public function confirm(Request $request): Response
    {
        $b = $this->booking($request);
        $url = '/reserves/' . (int) $b['id'];
        if ($b['status'] !== 'pending_payment') {
            return $this->redirect($url);
        }
        // Simulat: només el botó (POST). Real: només la tornada de Nuitee (GET), mai un POST.
        if (($request->method === 'GET') === ($this->paymentMode() === 'mock')) {
            return $this->redirect($url . '/pagament');
        }
        // Stripe torna redirect_status=failed si el pagament no s'ha completat.
        if (in_array((string) $request->query('redirect_status'), ['failed', 'canceled'], true)) {
            return $this->redirect($url . '/pagament', t('El pagament no s\'ha completat. Podeu tornar-ho a provar.'));
        }
        try {
            $b = $this->service->confirm($b);
        } catch (BookingException $e) {
            return $this->redirect($e->kind === 'payment' ? $url . '/pagament' : $url, self::message($e));
        }
        return $this->redirect($url, match ($b['status']) {
            'confirmed' => t('Reserva confirmada. Us hem enviat la confirmació per correu.'),
            'failed' => t('Nuitee no ha pogut fer la reserva. Si el banc havia retingut l\'import, l\'allibera en uns dies.'),
            default => null,
        });
    }

    /** Pàgina de confirmació de la cancel·lació, amb les condicions. */
    public function cancelForm(Request $request): Response
    {
        $b = $this->cancellable($request);
        $quote = null;
        if ($b['kind'] === 'flight') {
            try {
                $quote = $this->service->flightCancelQuote($b);
            } catch (BookingException $e) {
                return $this->redirect('/reserves/' . (int) $b['id'], self::message($e));
            }
        }
        return $this->view('bookings.cancel', [
            'title' => t('Cancel·la la reserva'),
            'b' => $b,
            'details' => json_decode((string) ($b['details'] ?? '{}'), true) ?: [],
            'quote' => $quote,
        ]);
    }

    public function cancel(Request $request): Response
    {
        $b = $this->cancellable($request);
        try {
            $b = $this->service->cancel($b);
        } catch (BookingException $e) {
            return $this->redirect('/reserves/' . (int) $b['id'], self::message($e));
        }
        return $this->redirect('/reserves/' . (int) $b['id'], t('S\'ha cancel·lat la reserva.'));
    }

    /** Anul·la una reserva que no s'ha arribat a pagar. */
    public function abandon(Request $request): Response
    {
        $b = $this->booking($request);
        $this->service->abandon($b);
        return $this->redirect($b['proposal_id'] !== null ? '/propostes/' . (int) $b['proposal_id'] : '/reserves', t('S\'ha anul·lat la reserva sense pagar.'));
    }

    // ---- Ajudes ----

    /** Missatge per a la persona segons el tipus d'error (sense detalls tècnics). */
    public static function message(BookingException $e): string
    {
        return match ($e->kind) {
            'expired' => t('Aquesta oferta ja no està disponible. Torneu a buscar per veure el preu d\'ara.'),
            'price_changed' => t('El preu o les condicions han canviat. Torneu a buscar per veure el preu d\'ara.'),
            'payment' => t('El pagament no s\'ha completat. Podeu tornar-ho a provar.'),
            'unavailable' => t('El servei de reserves no respon ara mateix. Torneu-ho a provar d\'aquí a una estona.'),
            'seat_taken' => t('Algun dels seients que heu triat ja no està lliure. Trieu-ne un altre.'),
            'extras' => t('La companyia no ha acceptat algun dels extres triats. Reviseu la selecció.'),
            default => t('Nuitee no ha pogut fer la reserva. Si el banc havia retingut l\'import, l\'allibera en uns dies.'),
        };
    }

    /**
     * Capçaleres de la pàgina de pagament: la CSP general més el formulari de Nuitee i Stripe (scripts, marcs
     * i connexions) i el permís de pagament per a Apple Pay i Google Pay.
     *
     * @return array<string, string>
     */
    public static function paymentHeaders(): array
    {
        $nuitee = 'https://payment-wrapper.liteapi.travel';
        $stripe = 'https://js.stripe.com https://*.js.stripe.com';
        return [
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' {$nuitee} {$stripe}; style-src 'self' 'unsafe-inline'; "
                . "img-src 'self' data: https://*.stripe.com; font-src 'self' data:; "
                . "connect-src 'self' {$nuitee} https://api.stripe.com https://*.stripe.com; "
                . "frame-src {$stripe} https://hooks.stripe.com https://*.stripe.com https://pay.google.com; "
                . "manifest-src 'self'; worker-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'",
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(self "https://js.stripe.com")',
        ];
    }

    private function paymentMode(): string
    {
        try {
            return $this->service->provider()->paymentMode();
        } catch (BookingException) {
            return 'unavailable';
        }
    }

    /** @return array<string, mixed> Reserva de la família activa (404 si no hi és) */
    private function booking(Request $request): array
    {
        return $this->bookings->find($this->intParam($request->param('id'))) ?? $this->notFound();
    }

    /** @return array<string, mixed> Reserva confirmada que es pot cancel·lar */
    private function cancellable(Request $request): array
    {
        $b = $this->booking($request);
        if ($b['status'] !== 'confirmed' || (string) $b['starts_on'] < date('Y-m-d') || (string) $b['provider_booking_id'] === '') {
            $this->notFound();
        }
        return $b;
    }

    /** @return array<string, mixed> Proposta de la família que encara no ha començat */
    private function bookableProposal(Request $request): array
    {
        $p = $this->proposals->find($this->intParam($request->param('id'))) ?? $this->notFound();
        if ((string) $p['starts_on'] < date('Y-m-d')) {
            $this->notFound();
        }
        return $p;
    }

    /** @return array<string, mixed>|null Oferta n (comptant des d'1) de la llista de vols desada a la proposta */
    private function flightOffer(array $p, int $n): ?array
    {
        $flights = json_decode((string) ($p['flights'] ?? 'null'), true);
        $offer = $flights['offers'][$n - 1] ?? null;
        if (!is_array($offer) || empty($offer['offer_id'])) {
            return null;
        }
        if (!empty($offer['expires_at']) && strtotime((string) $offer['expires_at']) !== false && strtotime((string) $offer['expires_at']) < time()) {
            return null;
        }
        return $offer;
    }

    /**
     * Habitació de la fitxa que correspon a una tarifa: per l'identificador enllaçat (mappedRoomId) o, si no, pel nom.
     *
     * @param array<string, mixed> $offer
     * @param array<string, array<string, mixed>> $rooms
     * @return array<string, mixed>|null
     */
    public static function roomFor(array $offer, array $rooms): ?array
    {
        if (!empty($offer['room_id']) && isset($rooms[(string) $offer['room_id']])) {
            return $rooms[(string) $offer['room_id']];
        }
        $name = mb_strtolower(trim((string) ($offer['room'] ?? '')));
        foreach ($rooms as $room) {
            if ($name !== '' && mb_strtolower(trim((string) $room['name'])) === $name) {
                return $room;
            }
        }
        return null;
    }

    /** @return array{0: ?float, 1: ?float} Coordenades de l'allotjament de la proposta, si n'hi ha. */
    private function lodgingPoint(int $proposalId, string $hotelId): array
    {
        foreach ((new \App\Repositories\Family\ProposalItemRepository())->forProposal($proposalId) as $item) {
            $d = (array) ($item['data'] ?? []);
            if ($item['kind'] === 'lodging' && (string) ($d['hotel_id'] ?? '') === $hotelId && is_numeric($d['lat'] ?? null) && is_numeric($d['lon'] ?? null)) {
                return [(float) $d['lat'], (float) $d['lon']];
            }
        }
        return [null, null];
    }

    private function lodgingName(int $proposalId, string $hotelId): ?string
    {
        foreach ((new \App\Repositories\Family\ProposalItemRepository())->forProposal($proposalId) as $item) {
            if ($item['kind'] === 'lodging' && (string) ($item['data']['hotel_id'] ?? '') === $hotelId) {
                return (string) $item['title'];
            }
        }
        return null;
    }

    /**
     * Viatgers que van a la proposta, amb les dades de viatge desxifrades (`doc`) i si el document és opcional
     * (`doc_optional`: menors de 14 anys el dia de sortida, segons el mes i l'any de naixement).
     *
     * @return list<array<string, mixed>>
     */
    private function travelersWithDocs(array $p): array
    {
        $at = new \DateTimeImmutable((string) $p['starts_on']);
        return array_map(static fn (array $t): array => $t + [
            'doc' => TravelDocuments::open($t['travel_doc'] ?? null),
            'doc_optional' => $t['kind'] === 'child'
                && \App\Services\Family\Age::at((int) $t['birth_month'], (int) $t['birth_year'], $at) < TravelDocuments::DOCUMENT_AGE,
        ], ProposalTravelers::travelers($p));
    }

    /** @return array<string, string> Titular per defecte: la fitxa de viatger de qui reserva, o el seu compte. */
    private function holderDefaults(): array
    {
        $user = Auth::user() ?? [];
        $doc = [];
        foreach ($this->travelers->findBy(['user_id' => (int) ($user['id'] ?? 0)]) as $t) {
            $doc = TravelDocuments::open($t['travel_doc'] ?? null);
        }
        $parts = explode(' ', trim((string) ($user['name'] ?? '')), 2);
        return [
            'first_name' => $doc['first_name'] ?? $parts[0],
            'last_name' => $doc['last_name'] ?? ($parts[1] ?? ''),
            'email' => $doc['email'] ?? (string) ($user['email'] ?? ''),
            'phone_prefix' => $doc['phone_prefix'] ?? '34',
            'phone' => $doc['phone'] ?? '',
        ];
    }

    /** Desa el correu i el telèfon del titular a la seva fitxa de viatger, si en té. */
    private function rememberHolder(array $holder): void
    {
        foreach ($this->travelers->findBy(['user_id' => (int) Auth::id()]) as $t) {
            $doc = TravelDocuments::open($t['travel_doc'] ?? null);
            foreach (['first_name', 'last_name', 'email', 'phone_prefix', 'phone'] as $f) {
                if (($holder[$f] ?? '') !== '' && ($doc[$f] ?? '') === '') {
                    $doc[$f] = $holder[$f];
                }
            }
            $this->travelers->update((int) $t['id'], ['travel_doc' => TravelDocuments::seal($doc)]);
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function holder(array $input, bool $isContact): array
    {
        [$d, $errors] = TravelDocuments::clean($input);
        $prefix = $isContact ? 'contact' : 'holder';
        $out = [];
        foreach ($errors as $f => $m) {
            if (in_array($f, ['first_name', 'last_name', 'email', 'phone', 'phone_prefix'], true)) {
                $out["{$prefix}.{$f}"] = $m;
            }
        }
        foreach (['first_name', 'last_name', 'email', 'phone'] as $f) {
            if ($d[$f] === '') {
                $out["{$prefix}.{$f}"] ??= t('Camp obligatori.');
            }
        }
        if ($d['phone_prefix'] === '') {
            $d['phone_prefix'] = '34';
        }
        $holder = ['first_name' => $d['first_name'], 'last_name' => $d['last_name'], 'email' => $d['email'],
            'phone_prefix' => $d['phone_prefix'], 'phone' => $d['phone']];
        return [$holder, $out];
    }

    private static function hotelKey(int $proposalId, string $hotelId): string
    {
        return 'booking.hotel.' . $proposalId . '.' . $hotelId;
    }

    private static function flightKey(int $proposalId, int $n): string
    {
        return 'booking.flight.' . $proposalId . '.' . $n;
    }
}
