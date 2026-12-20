<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Config;
use App\Core\Logger;
use App\Providers\Ai\AiClient;
use App\Providers\Ai\AiRequest;
use App\Providers\Ai\ClaudeAiClient;
use App\Providers\Ai\MockAiClient;
use App\Providers\ProviderException;
use App\Services\Providers\CallContext;
use App\Services\Quota\QuotaService;
use App\Services\Quota\UsageRecorder;

/**
 * Executa tasques de Claude: carrega prompt i esquema, crida el client, valida la sortida
 * al servidor (un reintent si no és vàlida) i registra tokens i cost a api_usage per família i model.
 * Mai llança excepcions per culpa de l'API.
 */
final class AiService
{
    private static ?AiClient $fake = null;

    public function __construct(
        private readonly ?AiClient $client = null,
        private readonly JsonSchemaValidator $validator = new JsonSchemaValidator(),
    ) {
    }

    public static function fake(?AiClient $client): void
    {
        self::$fake = $client;
    }

    private function client(): AiClient
    {
        return $this->client ?? self::$fake ?? ((string) Config::get('providers.drivers.ai', 'mock') === 'real'
            ? new ClaudeAiClient() : new MockAiClient());
    }

    /** @return array<string, mixed> Esquema de la tasca */
    public static function schema(string $task): array
    {
        $file = Config::basePath('resources/schemas/' . self::safe($task) . '.json');
        $schema = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($schema)) {
            throw new \RuntimeException("Esquema de la tasca {$task} absent o invàlid");
        }
        return $schema;
    }

    public static function prompt(string $task): string
    {
        $file = Config::basePath('resources/prompts/' . self::safe($task) . '.md');
        if (!is_file($file)) {
            throw new \RuntimeException("Plantilla de la tasca {$task} absent");
        }
        return trim((string) file_get_contents($file));
    }

    /**
     * @param array<string, mixed> $input
     * @param array{schema?: array<string, mixed>, model?: string} $options
     *        schema: esquema ajustat per a aquesta crida (p. ex. enumeracions amb els ids vàlids);
     *        model: fast | main | deep en lloc del de la tasca.
     */
    public function run(string $task, array $input, CallContext $ctx, array $options = []): AiResult
    {
        $config = Config::get("ai.tasks.{$task}");
        if (!is_array($config)) {
            throw new \InvalidArgumentException("Tasca de Claude desconeguda: {$task}");
        }
        $model = (string) Config::get('providers.ai.models.' . ($options['model'] ?? $config['model'] ?? 'fast'));
        $request = new AiRequest($task, $model, self::prompt($task), $input, $options['schema'] ?? self::schema($task),
            (int) ($config['max_tokens'] ?? 1000), (string) ($config['effort'] ?? 'low'));
        // Claude també té quota (global i per família): si s'esgota, el flux continua sense text generat.
        $denied = (new QuotaService())->denialReason('claude', $ctx);
        if ($denied !== null) {
            UsageRecorder::record('claude', $task, $ctx->familyId, $ctx->purpose, false, 'quota', 0, $denied, ['model' => $model]);
            return new AiResult(false, null, 'quota', $model);
        }
        $client = $this->client();
        $lastReason = 'invalid_output';

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $started = hrtime(true);
            try {
                $response = $client->complete($request);
            } catch (ProviderException $e) {
                UsageRecorder::record('claude', $task, $ctx->familyId, $ctx->purpose, false, 'error',
                    (int) ((hrtime(true) - $started) / 1_000_000), $e->getMessage(), ['model' => $model]);
                Logger::log('warning', 'Claude no disponible: ' . $e->getMessage(), ['task' => $task], 'providers');
                return new AiResult(false, null, 'provider_error', $model);
            }
            $ms = (int) ((hrtime(true) - $started) / 1_000_000);
            $errors = $response->refused() ? [] : ($response->data === null ? ['$: JSON no vàlid (stop_reason: ' . ($response->stopReason ?? '?') . ')'] : $this->validator->validate($response->data, $request->schema));
            $status = $response->refused() ? 'error' : ($errors === [] ? 'ok' : 'error');
            $error = $response->refused() ? 'refusal:' . ($response->refusalCategory ?? '') : ($errors[0] ?? null);
            UsageRecorder::record('claude', $task, $ctx->familyId, $ctx->purpose, false, $status, $ms, $error, [
                'model' => $response->model,
                'input_tokens' => $response->inputTokens,
                'output_tokens' => $response->outputTokens,
                'cache_read_tokens' => $response->cacheReadTokens,
                'cache_write_tokens' => $response->cacheWriteTokens,
                'cost_micro_usd' => CostCalculator::microUsd($response),
            ]);
            if ($response->refused()) {
                return new AiResult(false, null, 'refusal', $response->model);
            }
            if ($errors === []) {
                return new AiResult(true, $response->data, null, $response->model);
            }
            Logger::log('warning', 'Sortida de Claude no vàlida', ['task' => $task, 'model' => $response->model, 'stop_reason' => $response->stopReason,
                'output_tokens' => $response->outputTokens, 'errors' => array_slice($errors, 0, 5)], 'providers');
        }
        return new AiResult(false, null, $lastReason, $model);
    }

    private static function safe(string $task): string
    {
        if (!preg_match('/^[a-z0-9_]+$/', $task)) {
            throw new \InvalidArgumentException('Nom de tasca no vàlid');
        }
        return $task;
    }
}
