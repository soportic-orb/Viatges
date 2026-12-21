<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Providers\Ai\AiRequest;
use App\Providers\Ai\MockResponses;
use App\Repositories\DestinationRepository;
use App\Services\Ai\AiService;
use App\Services\Ai\JsonSchemaValidator;
use App\Services\Engine\ComposeService;
use App\Services\Engine\Scorer;
use App\Services\Engine\TravelEstimator;
use PHPUnit\Framework\TestCase;

final class EngineUnitTest extends TestCase
{
    public function testPuntuacioPonderada(): void
    {
        $base = ['total_cents' => 30000, 'budget_cents' => 60000, 'trip_types' => ['beach'], 'wanted_types' => ['beach'],
            'activities' => 6, 'interest_matches' => 3, 'travel_minutes' => 0, 'max_minutes' => 180, 'seen' => false];
        $best = Scorer::score($base);
        $this->assertSame(100, $best['score']);
        $this->assertSame(Scorer::LABELS['price'], $best['breakdown']['price']['label']);

        $worse = Scorer::score(['total_cents' => 120000, 'wanted_types' => ['mountain'], 'activities' => 0, 'interest_matches' => 0,
            'travel_minutes' => 180, 'seen' => true] + $base);
        $this->assertLessThan(25, $worse['score']);

        // Els pesos de la família manen: només el preu compta.
        $onlyPrice = Scorer::score(['trip_types' => ['city']] + $base, ['price' => 1, 'fit' => 0, 'activities' => 0, 'travel' => 0, 'novelty' => 0]);
        $this->assertSame(100, $onlyPrice['score']);
    }

    public function testEstimacions(): void
    {
        $bcnGirona = TravelEstimator::haversineM(41.3874, 2.1686, 41.9794, 2.8214);
        $this->assertEqualsWithDelta(85_000, $bcnGirona, 3_000);
        $this->assertGreaterThan(TravelEstimator::minutes('car', $bcnGirona), TravelEstimator::minutes('plane', $bcnGirona));
        // Infants: menors de 4 gratis, de 4 a 13 amb descompte.
        $this->assertSame(2.0, TravelEstimator::payingUnits(2, [2]));
        $this->assertSame(2.6, TravelEstimator::payingUnits(2, [7]));
        $this->assertSame(3.0, TravelEstimator::payingUnits(2, [15]));
        $this->assertSame(30000, TravelEstimator::lodgingCents(2, 15000));
    }

    public function testClauDeDestinacio(): void
    {
        $this->assertSame('es-cadaques', DestinationRepository::key('Cadaqués', 'ES'));
        $this->assertSame('es-delta-de-l-ebre', DestinationRepository::key("Delta de l'Ebre", 'es'));
        $this->assertSame('fr-perpinya', DestinationRepository::key('Perpinyà', 'FR'));
    }

    public function testElsMocksCompleixenElsEsquemes(): void
    {
        $v = new JsonSchemaValidator();
        $in = ['trip_types' => ['beach'], 'history' => ['avoid' => ['Salou']]];
        $out = MockResponses::for(new AiRequest('discover_destinations', 'm', '', $in, [], 1));
        $this->assertSame([], $v->validate($out, AiService::schema('discover_destinations')));
        $this->assertNotContains('Salou', array_column($out['candidates'], 'name'));

        $in = ['days_count' => 3, 'destination' => ['name' => 'X'], 'activities' => [['id' => 'a1'], ['id' => 'a2']],
            'sights' => [['id' => 'p1'], ['id' => 'p2']], 'restaurants' => [['id' => 'r1'], ['id' => 'r2'], ['id' => 'r3']], 'lodgings' => [['id' => 'h1']]];
        $out = MockResponses::for(new AiRequest('compose_plan', 'm', '', $in, [], 1));
        $this->assertSame([], $v->validate($out, ComposeService::schemaFor(['a1', 'a2', 'p1', 'p2', 'r1', 'r2', 'r3'], ['h1'], 3)));
        // Sense llocs: franges sense parades, àpats i passeig buits.
        $in = ['days_count' => 2, 'destination' => ['name' => 'X'], 'lodgings' => []];
        $out = MockResponses::for(new AiRequest('compose_plan', 'm', '', $in, [], 1));
        $this->assertSame([], $v->validate($out, ComposeService::schemaFor([], [], 2)));
    }

    public function testEsquemaDeComposicioRebutjaIdsInventats(): void
    {
        $v = new JsonSchemaValidator();
        $schema = ComposeService::schemaFor(['a1', 'p1', 'r1'], ['h1'], 1);
        $stop = ['place_id' => 'a1', 'time' => '10:00', 'duration_min' => 60, 'why' => 'w', 'why_es' => 'w'];
        $day = ['day_number' => 1, 'title' => 't', 'title_es' => 't', 'summary' => 's', 'summary_es' => 's', 'pace' => 'calm',
            'slots' => [['part' => 'morning', 'stops' => [$stop]]], 'lunch_ids' => ['r1'], 'dinner_ids' => []];
        $plan = ['why' => 'x', 'why_es' => 'x', 'days' => [$day],
            'walk' => ['title' => 't', 'title_es' => 't', 'intro' => 'i', 'intro_es' => 'i', 'point_ids' => ['p1']],
            'lodging' => ['lodging_id' => 'h1', 'reason' => 'r', 'reason_es' => 'r'], 'tips' => [], 'tips_es' => []];
        $this->assertSame([], $v->validate($plan, $schema));

        $bad = $plan;
        $bad['days'][0]['slots'][0]['stops'][0]['place_id'] = 'a9';   // parada inventada
        $bad['days'][0]['dinner_ids'] = ['a1'];                       // una activitat no és un restaurant
        $bad['walk']['point_ids'] = ['r1'];                           // al passeig només punts d'interès
        $bad['lodging']['lodging_id'] = 'h9';
        $this->assertCount(4, $v->validate($bad, $schema));
        $this->assertNotSame([], $v->validate(['days' => [$day, $day]] + $plan, $schema), 'un sol dia');

        // Sense llocs a l'entrada, cap id és vàlid.
        $this->assertNotSame([], $v->validate($plan, ComposeService::schemaFor([], [], 1)));
        $plan['days'][0]['slots'][0]['stops'] = [];
        $plan['days'][0]['lunch_ids'] = [];
        $plan['walk']['point_ids'] = [];
        $plan['lodging']['lodging_id'] = null;
        $this->assertSame([], $v->validate($plan, ComposeService::schemaFor([], [], 1)));
    }

    public function testHoraIDistanciaDelPasseig(): void
    {
        $this->assertSame('09:30', ComposeService::time(' 09:30 '));
        $this->assertNull(ComposeService::time('9.30h'));
        $this->assertNull(ComposeService::time('25:00'));
        $walk = [['lat' => 41.1189, 'lon' => 1.2445], ['lat' => 41.1170, 'lon' => 1.2580]];
        $this->assertEqualsWithDelta(1150, \App\Services\Engine\PlanPlaces::walkDistance($walk), 60);
        $this->assertSame(0, \App\Services\Engine\PlanPlaces::walkDistance([$walk[0]]));
    }
}
