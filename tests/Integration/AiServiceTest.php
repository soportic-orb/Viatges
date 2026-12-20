<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Db;
use App\Providers\Ai\AiClient;
use App\Providers\Ai\AiRequest;
use App\Providers\Ai\AiResponse;
use App\Providers\Ai\MockAiClient;
use App\Providers\ProviderException;
use App\Services\Ai\AiService;
use App\Services\Providers\CallContext;
use Tests\DatabaseTestCase;

final class AiServiceTest extends DatabaseTestCase
{
    private int $family;

    protected function setUp(): void
    {
        parent::setUp();
        MockAiClient::reset();
        AiService::fake(null);
        Db::query("INSERT INTO families (name) VALUES ('Família IA')");
        $this->family = (int) Db::connection()->lastInsertId();
    }

    protected function tearDown(): void
    {
        MockAiClient::reset();
        AiService::fake(null);
        parent::tearDown();
    }

    private function input(): array
    {
        return ['destination' => 'Girona', 'landmark' => null, 'candidates' => [['index' => 0, 'title' => 'Girona'], ['index' => 1, 'title' => 'Onyar']]];
    }

    public function testFamilyQuotaStopsClaudeCalls(): void
    {
        Db::query("UPDATE api_quotas SET default_family_limit = 1 WHERE provider = 'claude'");
        MockAiClient::handle('photo_pick', fn (): array => ['index' => 0, 'alt' => 'Girona']);
        $ctx = new CallContext($this->family, CallContext::PURPOSE_PHOTO);
        self::assertTrue((new AiService())->run('photo_pick', $this->input(), $ctx)->ok);
        $denied = (new AiService())->run('photo_pick', $this->input(), $ctx);
        self::assertFalse($denied->ok);
        self::assertSame('quota', $denied->reason);
        self::assertCount(1, MockAiClient::$requests, 'Amb la quota esgotada no es crida Claude');
        self::assertSame('quota', Db::first("SELECT status FROM api_usage ORDER BY id DESC LIMIT 1")['status']);
        // Una altra família no en queda afectada.
        Db::query("INSERT INTO families (name) VALUES ('Altra')");
        self::assertTrue((new AiService())->run('photo_pick', $this->input(), new CallContext((int) Db::connection()->lastInsertId()))->ok);
    }

    public function testValidOutputIsReturnedAndCostLogged(): void
    {
        MockAiClient::handle('photo_pick', fn (): array => ['index' => 1, 'alt' => 'Cases de colors sobre el riu Onyar']);
        $result = (new AiService())->run('photo_pick', $this->input(), new CallContext($this->family, CallContext::PURPOSE_PHOTO));

        $this->assertTrue($result->ok);
        $this->assertSame(1, $result->data['index']);
        $request = MockAiClient::$requests[0];
        $this->assertSame('claude-haiku-5-5', $request->model, 'photo_pick fa servir el model ràpid');
        $this->assertSame('low', $request->effort);
        $this->assertStringContainsString('text alternatiu', $request->system);

        $row = Db::first('SELECT * FROM api_usage');
        $this->assertSame('claude', $row['provider']);
        $this->assertSame('photo_pick', $row['endpoint']);
        $this->assertSame($this->family, (int) $row['family_id']);
        $this->assertSame('photo', $row['purpose']);
        $this->assertSame('claude-haiku-5-5', $row['model']);
        $this->assertGreaterThan(0, (int) $row['input_tokens']);
        $this->assertGreaterThan(0, (int) $row['cost_micro_usd']);
    }

    public function testInvalidOutputIsRetriedOnce(): void
    {
        $calls = 0;
        MockAiClient::handle('photo_pick', function () use (&$calls): array {
            return ++$calls === 1 ? ['index' => 99, 'alt' => 'x'] : ['index' => 0, 'alt' => 'Vista de Girona'];
        });
        $result = (new AiService())->run('photo_pick', $this->input(), new CallContext($this->family));
        $this->assertTrue($result->ok);
        $this->assertSame(2, $calls);
        $this->assertSame(['error', 'ok'], array_column(Db::all('SELECT status FROM api_usage ORDER BY id'), 'status'));
    }

    public function testInvalidTwiceFailsCleanly(): void
    {
        MockAiClient::handle('photo_pick', fn (): array => ['index' => 'zero', 'alt' => 'x', 'extra' => true]);
        $result = (new AiService())->run('photo_pick', $this->input(), new CallContext($this->family));
        $this->assertFalse($result->ok);
        $this->assertSame('invalid_output', $result->reason);
        $this->assertSame(2, (int) Db::first("SELECT COUNT(*) AS n FROM api_usage WHERE status = 'error'")['n']);
    }

    public function testRefusalAndApiErrorsDoNotThrow(): void
    {
        AiService::fake(new class () implements AiClient {
            public function name(): string
            {
                return 'refusing';
            }

            public function complete(AiRequest $request): AiResponse
            {
                return new AiResponse(null, $request->model, 'refusal', 100, 0, refusalCategory: 'cyber');
            }
        });
        $result = (new AiService())->run('photo_pick', $this->input(), new CallContext($this->family));
        $this->assertFalse($result->ok);
        $this->assertSame('refusal', $result->reason);
        $this->assertSame('refusal:cyber', Db::first('SELECT error FROM api_usage')['error']);

        AiService::fake(new class () implements AiClient {
            public function name(): string
            {
                return 'down';
            }

            public function complete(AiRequest $request): AiResponse
            {
                throw new ProviderException('Claude: sense connexió');
            }
        });
        $this->assertSame('provider_error', (new AiService())->run('photo_pick', $this->input(), new CallContext($this->family))->reason);
    }
}
