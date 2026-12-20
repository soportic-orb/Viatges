<?php

declare(strict_types=1);

namespace Tests\Unit;

use Anthropic\Client;
use App\Core\Config;
use App\Providers\Ai\AiRequest;
use App\Providers\Ai\ClaudeAiClient;
use App\Services\Ai\AiService;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/**
 * El client real amb l'SDK oficial: es comprova la petició que surt (sense xarxa) i la lectura
 * de la resposta, incloent-hi el motiu d'aturada «refusal».
 */
final class ClaudeAiClientTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    private function client(array $body): ClaudeAiClient
    {
        $stack = HandlerStack::create(new MockHandler([new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($body))]));
        $this->history = [];
        $stack->push(Middleware::history($this->history));
        return new ClaudeAiClient(new Client(apiKey: 'sk-test', requestOptions: ['transporter' => new Guzzle(['handler' => $stack]), 'maxRetries' => 0]));
    }

    private function message(string $model, array $content, string $stop = 'end_turn', ?array $details = null): array
    {
        return [
            'id' => 'msg_01', 'type' => 'message', 'role' => 'assistant', 'model' => $model, 'content' => $content,
            'stop_reason' => $stop, 'stop_sequence' => null, 'stop_details' => $details,
            'usage' => ['input_tokens' => 812, 'output_tokens' => 41, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 600],
        ];
    }

    private function request(string $model): AiRequest
    {
        return new AiRequest('photo_pick', $model, AiService::prompt('photo_pick'), ['destination' => 'Girona'], AiService::schema('photo_pick'), 400);
    }

    public function testHaikuRequestAndStructuredOutput(): void
    {
        $client = $this->client($this->message('claude-haiku-5-5', [['type' => 'text', 'text' => '{"index":1,"alt":"Vista del riu"}']]));
        $response = $client->complete($this->request('claude-haiku-5-5'));

        $sent = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('api.anthropic.com', $this->history[0]['request']->getUri()->getHost());
        $this->assertSame('claude-haiku-5-5', $sent['model']);
        $this->assertSame(['type' => 'disabled'], $sent['thinking']);
        $this->assertSame('json_schema', $sent['output_config']['format']['type']);
        $this->assertArrayNotHasKey('maximum', $sent['output_config']['format']['schema']['properties']['index']);
        $this->assertSame('low', $sent['output_config']['effort']);
        $this->assertSame(['type' => 'ephemeral'], $sent['system'][0]['cache_control']);
        $this->assertArrayNotHasKey('fallbacks', $sent, 'Haiku no té fallback del servidor');

        $this->assertSame(['index' => 1, 'alt' => 'Vista del riu'], $response->data);
        $this->assertSame(812, $response->inputTokens);
        $this->assertSame(600, $response->cacheReadTokens);
    }

    public function testSonnetUsesServerSideFallbacksAndHandlesRefusal(): void
    {
        Config::set('providers.ai.server_fallbacks', true);
        $client = $this->client($this->message('claude-sonnet-5-5', [], 'refusal', ['type' => 'refusal', 'category' => 'cyber', 'explanation' => null]));
        $response = $client->complete($this->request('claude-sonnet-5-5'));

        $sent = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('default', $sent['fallbacks']);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $this->history[0]['request']->getHeaderLine('anthropic-beta'));
        $this->assertArrayNotHasKey('thinking', $sent);

        $this->assertTrue($response->refused());
        $this->assertNull($response->data);
        $this->assertSame('cyber', $response->refusalCategory);
    }
}
