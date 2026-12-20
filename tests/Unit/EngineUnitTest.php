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

        $in = ['days_count' => 3, 'destination' => ['name' => 'X'], 'activities' => [['id' => 'a1'], ['id' => 'a2']], 'lodgings' => [['id' => 'h1']]];
        $out = MockResponses::for(new AiRequest('compose_plan', 'm', '', $in, [], 1));
        $this->assertSame([], $v->validate($out, ComposeService::schemaFor(['a1', 'a2'], ['h1'], 3)));
    }

    public function testEsquemaDeComposicioRebutjaIdsInventats(): void
    {
        $v = new JsonSchemaValidator();
        $schema = ComposeService::schemaFor(['a1'], ['h1'], 1);
        $plan = ['why' => 'x', 'why_es' => 'x', 'days' => [['day_number' => 1, 'title' => 't', 'title_es' => 't', 'summary' => 's', 'summary_es' => 's',
            'activity_ids' => ['a2'], 'pace' => 'calm']],
            'lodging' => ['lodging_id' => 'h9', 'reason' => 'r', 'reason_es' => 'r'], 'tips' => [], 'tips_es' => []];
        $errors = $v->validate($plan, $schema);
        $this->assertCount(2, $errors);
        $this->assertNotSame([], $v->validate(['days' => [$plan['days'][0], $plan['days'][0]]] + $plan, $schema), 'un sol dia');
        // Sense activitats a l'entrada, cap id és vàlid.
        $this->assertNotSame([], $v->validate($plan, ComposeService::schemaFor([], [], 1)));
        $plan['days'][0]['activity_ids'] = [];
        $plan['lodging']['lodging_id'] = null;
        $this->assertSame([], $v->validate($plan, ComposeService::schemaFor([], [], 1)));
    }
}
