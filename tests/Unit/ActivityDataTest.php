<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Providers\Geocoding\NominatimReverseGeocoder;
use App\Providers\Photos\PhotoCandidate;
use App\Providers\Places\OverpassPlacesProvider;
use App\Providers\ProviderException;
use App\Providers\Wiki\WikimediaApiProvider;
use App\Services\Activities\ActivityEnricher;
use App\Services\Activities\OpeningHours;
use PHPUnit\Framework\TestCase;

/**
 * Dades de les activitats (0.11.0): etiquetes extra d'OSM, normalització de Wikidata, la Viquipèdia,
 * Commons i Nominatim, tria de la foto i horaris llegibles.
 */
final class ActivityDataTest extends TestCase
{
    public function testEtiquetesExtraDOsm(): void
    {
        $extra = OverpassPlacesProvider::extra([
            'wikidata' => 'Q12345', 'wikipedia' => 'ca:Castell de Cardona', 'addr:city' => 'Cardona',
            'description:ca' => 'Fortalesa medieval', 'description' => 'Fortress', 'wheelchair' => 'limited',
        ]);
        $this->assertSame('Q12345', $extra['wikidata']);
        $this->assertSame('Cardona', $extra['locality']);
        $this->assertSame('Fortalesa medieval', $extra['description']);
        $this->assertSame('limited', $extra['wheelchair']);

        $bad = OverpassPlacesProvider::extra(['wikidata' => 'javascript:alert(1)', 'addr:village' => 'Prades']);
        $this->assertArrayNotHasKey('wikidata', $bad, 'només identificadors Q');
        $this->assertSame('Prades', $bad['locality']);
    }

    public function testEntitatsDeWikidata(): void
    {
        $out = WikimediaApiProvider::normalizeEntities(['entities' => [
            'Q1' => [
                'labels' => ['ca' => ['value' => 'Castell'], 'es' => ['value' => 'Castillo'], 'en' => ['value' => 'Castle']],
                'descriptions' => ['ca' => ['value' => 'fortalesa medieval']],
                'claims' => [
                    'P18' => [['mainsnak' => ['datavalue' => ['value' => 'Castell.jpg']]]],
                    'P131' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q900']]]]],
                ],
                'sitelinks' => ['cawiki' => ['title' => 'Castell de Cardona']],
            ],
            'Q2' => ['missing' => ''],
            'bad' => ['labels' => []],
        ]], ['ca', 'es']);
        $this->assertSame(['Q1'], array_keys($out['entities']));
        $e = $out['entities']['Q1'];
        $this->assertSame(['ca' => 'Castell', 'es' => 'Castillo'], $e['labels']);
        $this->assertSame('Castell.jpg', $e['image']);
        $this->assertSame('Q900', $e['municipality']);
        $this->assertSame(['ca' => 'Castell de Cardona'], $e['sitelinks']);

        $this->expectException(ProviderException::class);
        WikimediaApiProvider::normalizeEntities(['error' => ['code' => 'maxlag']], ['ca']);
    }

    public function testExtractesAmbRedireccions(): void
    {
        $out = WikimediaApiProvider::normalizeExtracts(['query' => [
            'normalized' => [['from' => 'castell_de_cardona', 'to' => 'Castell de cardona']],
            'redirects' => [['from' => 'Castell de cardona', 'to' => 'Castell de Cardona']],
            'pages' => [
                ['title' => 'Castell de Cardona', 'extract' => 'El castell de Cardona és…', 'fullurl' => 'https://ca.wikipedia.org/wiki/Castell_de_Cardona'],
                ['title' => 'Buit', 'missing' => true],
            ],
        ]]);
        $this->assertArrayHasKey('castell_de_cardona', $out['pages'], 'el títol demanat troba la pàgina final');
        $this->assertArrayHasKey('Castell de Cardona', $out['pages']);
        $this->assertArrayNotHasKey('Buit', $out['pages']);
        $this->assertStringContainsString('CC BY-SA', $out['license']);
    }

    public function testFitxersDeCommonsNomesLliuresIDelHostDeCommons(): void
    {
        $page = static fn (string $title, string $license, string $url): array => ['title' => $title, 'imageinfo' => [[
            'mime' => 'image/jpeg', 'thumburl' => $url, 'descriptionurl' => 'https://commons.wikimedia.org/wiki/' . $title,
            'extmetadata' => ['LicenseShortName' => ['value' => $license], 'Artist' => ['value' => '<a href="x">Joan</a>']],
        ]]];
        $out = WikimediaApiProvider::normalizeFiles(['query' => ['pages' => [
            $page('File:Bo.jpg', 'CC BY-SA 4.0', 'https://upload.wikimedia.org/a/Bo.jpg'),
            $page('File:Nc.jpg', 'CC BY-NC 2.0', 'https://upload.wikimedia.org/a/Nc.jpg'),
            $page('File:Fora.jpg', 'CC0', 'https://example.com/Fora.jpg'),
        ]]]);
        $this->assertSame(['Bo.jpg'], array_keys($out['files']));
        $this->assertSame('CC BY-SA 4.0', $out['files']['Bo.jpg']['license']);
        $this->assertSame('Joan', $out['files']['Bo.jpg']['author'], 'l\'autor es desa sense HTML');
    }

    public function testPoblacioDeNominatim(): void
    {
        $this->assertSame('Olot', NominatimReverseGeocoder::normalize(['address' => ['village' => 'Sant Cristòfol', 'town' => 'Olot']])['locality']);
        $this->assertSame('Girona', NominatimReverseGeocoder::normalize(['address' => ['city' => 'Girona', 'suburb' => 'Barri Vell']])['locality']);
        $out = NominatimReverseGeocoder::normalize(['error' => 'Unable to geocode']);
        $this->assertNull($out['locality']);
        $this->assertStringContainsString('OpenStreetMap', $out['attribution']);
    }

    public function testTriaDeLaFoto(): void
    {
        $photo = static fn (string $title, int $w = 1200, int $h = 800, string $url = 'https://upload.wikimedia.org/x.jpg'): PhotoCandidate
            => new PhotoCandidate('commons', $title, $url, $w, $h, $title);
        $this->assertNull(ActivityEnricher::pick([$photo('Platja de Roses')], 'Castell de Cardona'), 'ha de parlar del lloc');
        $this->assertNull(ActivityEnricher::pick([$photo('Castell de Cardona', 400, 300)], 'Castell de Cardona'), 'massa petita');
        $this->assertNull(ActivityEnricher::pick([$photo('Castell de Cardona', 800, 1200)], 'Castell de Cardona'), 'vertical');
        $this->assertNull(ActivityEnricher::pick([$photo('Castell de Cardona', 1200, 800, 'https://example.com/x.jpg')], 'Castell de Cardona'));
        $ok = ActivityEnricher::pick([$photo('Platja'), $photo('Vista del CASTELL de Cardona')], 'Castell de Cardona');
        $this->assertNotNull($ok);
        $this->assertSame('Vista del CASTELL de Cardona', $ok->title);
        $this->assertNull(ActivityEnricher::pick([$photo('Parc')], 'Pa'), 'noms massa curts no es busquen');
    }

    public function testHorarisLlegibles(): void
    {
        $this->assertSame([], OpeningHours::lines(null));
        $this->assertSame(['Obert sempre'], OpeningHours::lines('24/7'));
        $this->assertSame(['dt–ds 10:00–19:00', 'dg, festius 10:00–14:00', 'dl tancat'],
            OpeningHours::lines('Tu-Sa 10:00-19:00; Su,PH 10:00-14:00; Mo off'));
        $this->assertSame(['abril–octubre dl–dg 09:00–20:00'], OpeningHours::lines('Apr-Oct Mo-Su 09:00-20:00'));
    }
}
