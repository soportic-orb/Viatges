<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Providers\Availability\AvailabilityQuery;
use App\Providers\Availability\LiteApiAvailabilityProvider;
use App\Providers\Flights\FlightQuery;
use App\Providers\Flights\SerpApiFlightProvider;
use App\Providers\Fuel\OpenDataFuelProvider;
use App\Providers\Hotels\HotelQuery;
use App\Providers\Hotels\SerpApiHotelProvider;
use App\Providers\Http\HttpClient;
use App\Providers\Photos\CommonsPhotoProvider;
use App\Providers\Photos\OpenversePhotoProvider;
use App\Providers\Photos\UnsplashPhotoProvider;
use App\Providers\Places\OverpassPlacesProvider;
use App\Providers\Places\PlacesQuery;
use App\Providers\ProviderException;
use App\Providers\Routes\OrsRouteProvider;
use App\Providers\Routes\RouteQuery;
use App\Providers\Wiki\WikivoyageProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Contractes de normalització: cada connector real rep una resposta desada (tests/Fixtures/providers)
 * a través d'un client HTTP simulat. Es comprova la petició (domini, capçaleres, paràmetres, cap dada
 * personal) i la forma de la resposta normalitzada.
 */
final class ProviderContractTest extends TestCase
{
    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    protected function setUp(): void
    {
        Config::set('providers.serpapi.key', 'serp-test');
        Config::set('providers.liteapi.key', 'sand_test');
        Config::set('providers.ors.key', 'ors-test');
        Config::set('providers.unsplash.key', 'unsplash-test');
        Config::set('providers.http.user_agent', 'Viatges/test (+https://viatges.example)');
    }

    private function http(string ...$fixtures): HttpClient
    {
        $responses = array_map(fn (string $f): Response => new Response(200, ['Content-Type' => 'application/json'],
            (string) file_get_contents(dirname(__DIR__) . '/Fixtures/providers/' . $f)), $fixtures);
        $stack = HandlerStack::create(new MockHandler($responses));
        $this->history = [];
        $stack->push(Middleware::history($this->history));
        return new HttpClient(new Client(['handler' => $stack]));
    }

    private function request(int $i = 0): RequestInterface
    {
        return $this->history[$i]['request'];
    }

    /** @return array<string, string> */
    private function query(int $i = 0): array
    {
        parse_str($this->request($i)->getUri()->getQuery(), $q);
        return $q;
    }

    public function testSerpApiFlights(): void
    {
        $query = new FlightQuery(['BCN'], ['LIS'], '2027-03-26', '2027-03-30', 2, [8, 1]);
        $data = (new SerpApiFlightProvider($this->http('serpapi_flights.json')))->search($query);

        $q = $this->query();
        $this->assertSame('serpapi.com', $this->request()->getUri()->getHost());
        $this->assertSame('google_flights', $q['engine']);
        $this->assertSame('1', $q['type']);
        $this->assertSame('1', $q['children']);
        $this->assertSame('1', $q['infants_on_lap']);
        $this->assertSame('Viatges/test (+https://viatges.example)', $this->request()->getHeaderLine('User-Agent'));

        $this->assertCount(3, $data['offers'], 'Les ofertes sense trams o sense preu es descarten');
        $this->assertSame(39800, $data['offers'][0]['price_cents']);
        $this->assertSame(1, $data['offers'][0]['stops']);
        $this->assertSame('Iberia', $data['offers'][0]['airline']);
        $this->assertSame(['BCN', 'MAD'], [$data['offers'][0]['legs'][0]['from'], $data['offers'][0]['legs'][0]['to']]);
        $this->assertSame(41200, $data['offers'][1]['price_cents']);
        $this->assertSame('typical', $data['price_level']);
        $this->assertSame([38000, 62000], $data['typical_range_cents']);
        $this->assertStringStartsWith('https://www.google.com/travel/flights', $data['search_url']);
    }

    public function testSerpApiEmptyResultIsNotAnError(): void
    {
        $data = SerpApiFlightProvider::normalize(['error' => "Google Flights hasn't returned any results for this query."],
            new FlightQuery(['BCN'], ['XXX'], '2027-01-01', null, 1));
        $this->assertSame([], $data['offers']);

        $this->expectException(ProviderException::class);
        SerpApiFlightProvider::normalize(['error' => 'Invalid API key.'], new FlightQuery(['BCN'], ['LIS'], '2027-01-01', null, 1));
    }

    public function testSerpApiHotels(): void
    {
        $query = new HotelQuery('Lisboa', '2027-03-26', '2027-03-30', 2, [5, 8]);
        $data = (new SerpApiHotelProvider($this->http('serpapi_hotels.json')))->search($query);

        $q = $this->query();
        $this->assertSame('google_hotels', $q['engine']);
        $this->assertSame('5,8', $q['children_ages']);
        $this->assertSame('3', $q['sort_by']);

        $this->assertCount(2, $data['hotels'], 'Sense preu no es proposa');
        $first = $data['hotels'][0];
        $this->assertSame('Apartamento familiar Alfama', $first['name']);
        $this->assertSame('vacation_rental', $first['kind']);
        $this->assertSame(9800, $first['price_per_night_cents']);
        $this->assertSame(39200, $first['total_cents']);
        $this->assertSame(4, $data['hotels'][1]['stars']);
        $this->assertTrue($data['hotels'][1]['free_cancellation']);
        $this->assertSame('Booking.com', $data['hotels'][1]['offer_source']);
    }

    public function testLiteApiRates(): void
    {
        $query = new AvailabilityQuery(38.7139, -9.1394, '2027-03-26', '2027-03-30', 2, [5, 8]);
        $data = (new LiteApiAvailabilityProvider($this->http('liteapi_hotels.json', 'liteapi_rates.json')))->rates($query);

        $this->assertSame('api.liteapi.travel', $this->request(0)->getUri()->getHost());
        $this->assertSame('sand_test', $this->request(0)->getHeaderLine('X-API-Key'));
        $body = json_decode((string) $this->request(1)->getBody(), true);
        $this->assertSame(['lp1897', 'lp2201'], $body['hotelIds']);
        $this->assertSame([['adults' => 2, 'children' => [5, 8]]], $body['occupancies']);

        $this->assertCount(2, $data['hotels']);
        $this->assertSame('Lisboa Family Suites', $data['hotels'][0]['name']);
        $this->assertSame(49890, $data['hotels'][0]['cheapest_cents']);
        $this->assertTrue($data['hotels'][1]['rates'][0]['refundable']);
        $this->assertFalse($data['hotels'][1]['rates'][1]['refundable']);
        $this->assertSame([], LiteApiAvailabilityProvider::normalize([], ['error' => ['code' => 2001, 'message' => 'no availability']], 'EUR')['hotels']);
    }

    public function testOrsDirectionsUsesNewDomainAndRestrictions(): void
    {
        $query = new RouteQuery([[41.3874, 2.1686], [41.9794, 2.8214]], 'campervan', true, 3.1);
        $data = (new OrsRouteProvider($this->http('ors_directions.json')))->route($query);

        $this->assertSame('api.heigit.org', $this->request()->getUri()->getHost());
        $this->assertStringEndsWith('/openrouteservice/v2/directions/driving-hgv', $this->request()->getUri()->getPath());
        $this->assertSame('ors-test', $this->request()->getHeaderLine('Authorization'));
        $body = json_decode((string) $this->request()->getBody(), true);
        $this->assertSame([[2.1686, 41.3874], [2.8214, 41.9794]], $body['coordinates'], 'ORS espera [lon, lat]');
        $this->assertSame(['tollways'], $body['options']['avoid_features']);
        $this->assertEquals(3.1, $body['options']['profile_params']['restrictions']['height']);
        $this->assertSame([-1, -1], $body['radiuses'], 'Busca carretera sense el límit de 350 m');

        $this->assertSame(['distance_m' => 128734, 'duration_s' => 5632, 'profile' => 'driving-hgv'], $data);
    }

    public function testOrsGeocode(): void
    {
        $data = (new OrsRouteProvider($this->http('ors_geocode.json')))->geocode('Girona');
        $this->assertSame('/pelias/v1/search', $this->request()->getUri()->getPath());
        $this->assertSame('Girona', $this->query()['text']);
        $this->assertSame(['label' => 'Girona, GI, Spain', 'lat' => 41.979401, 'lon' => 2.821426, 'country' => 'ES',
            'macroregion' => null, 'region' => 'Girona'], $data[0]);
        $this->assertSame('CT', \App\Services\Geo\SpainRegions::detect(null, null, [$data[0]['macroregion'], $data[0]['region']]));
        // parse_str() canvia el punt del nom del paràmetre per un guió baix.
        $this->assertArrayNotHasKey('boundary_country', $this->query());

        // La població de sortida es busca només dins del país.
        (new OrsRouteProvider($this->http('ors_geocode.json')))->geocode('La Granada', 'es');
        $this->assertSame('ES', $this->query()['boundary_country']);
    }

    public function testFuelSpainMedian(): void
    {
        $data = (new OpenDataFuelProvider($this->http('fuel_es.json')))->prices('ES');
        $this->assertSame(['gasoline_95' => 1539, 'gasoline_98' => 1699, 'diesel' => 1469, 'lpg' => 949], $data);
    }

    public function testFuelFranceRealResponse(): void
    {
        $data = (new OpenDataFuelProvider($this->http('fuel_fr.json')))->prices('FR');
        $this->assertSame('data.economie.gouv.fr', $this->request()->getUri()->getHost());
        $this->assertStringContainsString('avg(gazole_prix)', $this->query()['select']);
        $this->assertSame(['gasoline_95', 'gasoline_98', 'diesel', 'lpg'], array_keys($data));
        foreach ($data as $milli) {
            $this->assertGreaterThan(800, $milli);
            $this->assertLessThan(3000, $milli);
        }
    }

    public function testOverpassProvaElServidorAlternatiuSiElPrincipalRebutja(): void
    {
        Config::set('providers.overpass.url', 'https://principal.example/api/interpreter');
        Config::set('providers.overpass.fallback_urls', 'https://alternatiu.example/api/interpreter, https://principal.example/api/interpreter');
        // El servidor integrat de recanvi va sempre al final, encara que el .env no el tingui.
        $this->assertSame(['https://principal.example/api/interpreter', 'https://alternatiu.example/api/interpreter',
            ...OverpassPlacesProvider::BUILTIN_FALLBACKS], OverpassPlacesProvider::urls());

        $stack = HandlerStack::create(new MockHandler([
            new Response(406),
            new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents(dirname(__DIR__) . '/Fixtures/providers/overpass.json')),
        ]));
        $this->history = [];
        $stack->push(Middleware::history($this->history));
        $data = (new OverpassPlacesProvider(new HttpClient(new Client(['handler' => $stack]))))->around(new PlacesQuery(41.98, 2.82, 2000, ['museum']));
        $this->assertSame('alternatiu.example', $this->request(1)->getUri()->getHost());
        $this->assertNotSame([], $data['places']);
    }

    public function testOverpassSaltaUnServidorAmbErrorIntern(): void
    {
        Config::set('providers.overpass.url', 'https://principal.example/api/interpreter');
        Config::set('providers.overpass.fallback_urls', 'https://alternatiu.example/api/interpreter');
        $stack = HandlerStack::create(new MockHandler([
            // Com overpass.private.coffee el desembre del 2026: 200 amb una pàgina d'error en HTML.
            new Response(200, ['Content-Type' => 'text/html'], '<html><p><strong>Error</strong>: runtime error: open64: 2 No such file</p></html>'),
            // Consulta interrompuda: JSON vàlid però amb `remark` d'error (no es pot donar per bona).
            new Response(200, ['Content-Type' => 'application/json'], '{"elements":[],"remark":"runtime error: Query timed out"}'),
            new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents(dirname(__DIR__) . '/Fixtures/providers/overpass.json')),
        ]));
        $this->history = [];
        $stack->push(Middleware::history($this->history));
        $data = (new OverpassPlacesProvider(new HttpClient(new Client(['handler' => $stack]))))->around(new PlacesQuery(41.98, 2.82, 2000, ['museum']));
        $this->assertSame(parse_url(OverpassPlacesProvider::BUILTIN_FALLBACKS[0], PHP_URL_HOST), $this->request(2)->getUri()->getHost());
        $this->assertNotSame([], $data['places']);
    }

    public function testErrorDelProveidorPortaNomesElCodi(): void
    {
        $stack = HandlerStack::create(new MockHandler([new Response(404, [], '{"error":{"code":2010,"message":"Could not find routable point near 2.1 41.3"}}')]));
        try {
            (new OrsRouteProvider(new HttpClient(new Client(['handler' => $stack]))))->route(new RouteQuery([[41.3874, 2.1686], [41.9794, 2.8214]], 'car', false));
            $this->fail('Havia de fallar');
        } catch (\App\Providers\ProviderException $e) {
            $this->assertSame('HTTP 404 de api.heigit.org (codi 2010)', $e->getMessage());
            $this->assertSame(404, $e->status);
        }
    }

    public function testOverpass(): void
    {
        Config::set('providers.overpass.url', 'https://overpass.example/api/interpreter');
        $data = (new OverpassPlacesProvider($this->http('overpass.json')))->around(new PlacesQuery(41.98, 2.82, 2000, ['museum', 'park', 'playground']));

        parse_str((string) $this->request()->getBody(), $form);
        $this->assertStringContainsString('around:2000,41.98000,2.82000', $form['data']);
        $this->assertStringContainsString('["leisure"~"^(park|playground)$"]', $form['data']);

        $this->assertSame(['museum', 'park', 'playground'], array_column($data['places'], 'category'), 'Sense nom, repetits o fora de catàleg es descarten');
        $this->assertSame('way/25864012', $data['places'][1]['osm_id']);
        $this->assertSame(41.9806, $data['places'][1]['lat']);
        $this->assertTrue($data['places'][0]['fee']);
        $this->assertStringContainsString('OpenStreetMap', $data['attribution']);
    }

    public function testOverpassPerArea(): void
    {
        $query = PlacesQuery::area([41.65, 2.3, 42.5, 3.33], ['museum', 'castle'], 400);
        $this->assertSame(['bbox' => [41.65, 2.3, 42.5, 3.33], 'categories' => ['castle', 'museum'], 'limit' => 400, 'v' => PlacesQuery::DATA_VERSION], $query->toArray(), 'la versió de dades invalida la memòria cau quan canvien els camps desats');
        $ql = OverpassPlacesProvider::buildQuery($query);
        $this->assertStringContainsString('nwr(41.6500,2.3000,42.5000,3.3300)["tourism"~"^(museum)$"]["name"];', $ql);
        $this->assertStringContainsString('[timeout:90]', $ql);
        $this->assertStringContainsString('out center tags 800;', $ql);
        $this->assertStringNotContainsString('around:', $ql);
    }

    public function testWikivoyage(): void
    {
        $data = (new WikivoyageProvider($this->http('wikivoyage_es.json')))->summary('Girona', 'es');
        $this->assertSame('es.wikivoyage.org', $this->request()->getUri()->getHost());
        $this->assertSame('Girona', $data['title']);
        $this->assertSame('https://es.wikivoyage.org/wiki/Girona', $data['url']);
        $this->assertSame('CC BY-SA 4.0', $data['license']);
        $this->assertTrue(WikivoyageProvider::normalize(json_decode((string) file_get_contents(dirname(__DIR__) . '/Fixtures/providers/wikivoyage_missing.json'), true), 'es')['missing']);
    }

    public function testUnsplash(): void
    {
        $photos = (new UnsplashPhotoProvider($this->http('unsplash_search.json')))->search('Girona Onyar', 10);
        $this->assertSame('Client-ID unsplash-test', $this->request()->getHeaderLine('Authorization'));
        $this->assertSame('landscape', $this->query()['orientation']);

        $p = $photos[0];
        $this->assertTrue($p->isHotlinked());
        $this->assertStringStartsWith('https://images.unsplash.com/photo-1620912189865?ixid=M3w2&w=1600', $p->imageUrl);
        $this->assertSame('Anna Puig', $p->author);
        $this->assertStringContainsString('utm_medium=referral', (string) $p->authorUrl);
        $this->assertSame('https://api.unsplash.com/photos/Dwu85P9SOIk/download?ixid=M3w2', $p->downloadLocation);
        $this->assertSame(['girona', 'river'], $p->tags);
    }

    public function testOpenverse(): void
    {
        Config::set('providers.openverse.client_id', '');
        $photos = (new OpenversePhotoProvider($this->http('openverse_search.json')))->search('Girona', 10);
        $q = $this->query();
        $this->assertSame('cc0,pdm,by,by-sa', $q['license']);
        $this->assertSame('wide', $q['aspect_ratio']);
        $this->assertSame('', $this->request()->getHeaderLine('Authorization'), 'Sense credencials: mode anònim');

        $this->assertSame('CC BY-SA 2.0', $photos[0]->license);
        $this->assertSame('jordi_v', $photos[0]->author);
        $this->assertSame(['girona', 'cathedral'], $photos[0]->tags);
        $this->assertSame('Domini públic', $photos[1]->license);
        $this->assertNull($photos[1]->author);
        $this->assertFalse($photos[0]->isHotlinked());
    }

    public function testCommons(): void
    {
        $photos = (new CommonsPhotoProvider($this->http('commons_search.json')))->search('Girona', 10);
        $this->assertSame('commons.wikimedia.org', $this->request()->getUri()->getHost());
        $this->assertCount(1, $photos, 'SVG i llicències NC es descarten');
        $p = $photos[0];
        $this->assertSame('Exemple', $p->author, 'L\'HTML d\'extmetadata es neteja');
        $this->assertSame('CC BY-SA 4.0', $p->license);
        $this->assertStringContainsString('1280px', $p->imageUrl);
        $this->assertSame('Les cases de l\'Onyar al capvespre.', $p->description);
        $this->assertSame(['Girona', 'Onyar', 'Houses in Catalonia'], $p->tags);
    }

    public function testHttpErrorsBecomeProviderExceptionsWithoutLeakingKeys(): void
    {
        $stack = HandlerStack::create(new MockHandler([new Response(500), new Response(503)]));
        $client = new HttpClient(new Client(['handler' => $stack]));
        try {
            $client->getJson('https://serpapi.com/search', ['api_key' => 'secreta']);
            $this->fail('Havia de fallar');
        } catch (ProviderException $e) {
            $this->assertSame(503, $e->status, 'Un reintent i després error');
            $this->assertStringNotContainsString('secreta', $e->getMessage());
        }
    }
}
