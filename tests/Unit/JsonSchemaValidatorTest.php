<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Providers\Ai\AiResponse;
use App\Providers\Ai\ClaudeAiClient;
use App\Providers\Ai\MockAiClient;
use App\Services\Ai\AiService;
use App\Services\Ai\CostCalculator;
use App\Services\Ai\JsonSchemaValidator;
use PHPUnit\Framework\TestCase;

final class JsonSchemaValidatorTest extends TestCase
{
    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 10],
            'kind' => ['type' => 'string', 'enum' => ['trip', 'getaway']],
            'score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
            'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 3],
            'note' => ['type' => ['string', 'null']],
            'days' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => ['n' => ['type' => 'integer']],
                'required' => ['n'],
                'additionalProperties' => false,
            ]],
        ],
        'required' => ['name', 'kind', 'score'],
        'additionalProperties' => false,
    ];

    public function testValidDocument(): void
    {
        $doc = ['name' => 'Lisboa', 'kind' => 'trip', 'score' => 80, 'ids' => [1, 2], 'note' => null, 'days' => [['n' => 1]]];
        $this->assertSame([], (new JsonSchemaValidator())->validate($doc, self::SCHEMA));
    }

    public function testErrors(): void
    {
        $doc = ['name' => 'L', 'kind' => 'cruise', 'score' => 120, 'ids' => [], 'extra' => 1, 'days' => [['n' => 'u', 'x' => 1]]];
        $errors = (new JsonSchemaValidator())->validate($doc, self::SCHEMA);
        $this->assertContains('$.name: text massa curt', $errors);
        $this->assertContains("\$.kind: valor fora de l'enumeració", $errors);
        $this->assertContains('$.score: superior al màxim', $errors);
        $this->assertContains('$.ids: massa pocs elements', $errors);
        $this->assertContains('$.extra: propietat no permesa', $errors);
        $this->assertContains('$.days[0].n: tipus esperat integer', $errors);
        $this->assertContains('$.days[0].x: propietat no permesa', $errors);
        $this->assertContains('$.score: obligatori', (new JsonSchemaValidator())->validate(['name' => 'ab', 'kind' => 'trip'], self::SCHEMA));
        $this->assertSame(['$: tipus esperat object'], (new JsonSchemaValidator())->validate([1, 2], self::SCHEMA));
    }

    public function testMockExampleIsValidForEveryTaskSchema(): void
    {
        foreach (array_keys((array) Config::get('ai.tasks')) as $task) {
            $schema = AiService::schema($task);
            $this->assertSame([], (new JsonSchemaValidator())->validate(MockAiClient::example($schema), $schema), $task);
            $this->assertNotSame('', AiService::prompt($task));
        }
    }

    public function testApiSchemaDropsUnsupportedConstraintsButKeepsStructure(): void
    {
        $api = ClaudeAiClient::apiSchema(self::SCHEMA);
        $this->assertArrayNotHasKey('maximum', $api['properties']['score']);
        $this->assertArrayNotHasKey('maxLength', $api['properties']['name']);
        $this->assertSame(1, $api['properties']['ids']['minItems']);
        $this->assertArrayNotHasKey('maxItems', $api['properties']['ids']);
        $this->assertSame(['trip', 'getaway'], $api['properties']['kind']['enum']);
        $this->assertFalse($api['additionalProperties']);
        $this->assertFalse($api['properties']['days']['items']['additionalProperties']);
    }

    public function testApiSchemaPassaLesEnumeracionsNullablesAAnyOf(): void
    {
        // El pla dia a dia limita l'allotjament als identificadors rebuts o null; l'API no accepta enum amb tipus múltiple.
        $schema = \App\Services\Engine\ComposeService::schemaFor(['a1', 'p1', 'r1'], ['h1', 'h2'], 2);
        $lodging = ClaudeAiClient::apiSchema($schema)['properties']['lodging']['properties']['lodging_id'];
        $this->assertSame([['type' => 'string', 'enum' => ['h1', 'h2']], ['type' => 'null']], $lodging['anyOf']);
        $this->assertArrayNotHasKey('enum', $lodging);
        $this->assertArrayNotHasKey('type', $lodging);
        // Sense allotjaments, només es pot respondre null.
        $none = ClaudeAiClient::apiSchema(\App\Services\Engine\ComposeService::schemaFor([], [], 1))['properties']['lodging']['properties']['lodging_id'];
        $this->assertSame(['type' => 'null'], $none);
        // L'esquema local continua igual per a la validació al servidor.
        $this->assertSame(['h1', 'h2', null], $schema['properties']['lodging']['properties']['lodging_id']['enum']);
    }

    public function testCost(): void
    {
        // Haiku 5.5: 0,10 $ entrada i 0,50 $ sortida per milió → 1.000 + 1.000 tokens = 600 micro-USD.
        $this->assertSame(600, CostCalculator::microUsd(new AiResponse([], 'claude-haiku-5-5', 'end_turn', 1000, 1000)));
        // Sonnet 5.5 amb memòria cau: 1000×2 + 500×10 + 2000×0,10 + 400×2×1,25 = 8200.
        $this->assertSame(8200, CostCalculator::microUsd(new AiResponse([], 'claude-sonnet-5-5', 'end_turn', 1000, 500, 2000, 400)));
        // Model desconegut de la família Opus: preus d'Opus.
        $this->assertSame(24000, CostCalculator::microUsd(new AiResponse([], 'claude-opus-9', 'end_turn', 1000, 1000)));
    }
}
