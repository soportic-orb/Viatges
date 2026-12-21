<?php

declare(strict_types=1);

namespace App\Providers\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Core\Config;
use App\Providers\ProviderException;

/**
 * Claude amb l'SDK oficial per a PHP (anthropic-ai/sdk). Sortida estructurada amb
 * output_config.format (json_schema), prompt caching de la part estable (instruccions)
 * i, per a Sonnet i Opus, fallback del servidor si el model rebutja la petició.
 * Documentació: https://docs.claude.com/en/api/messages i guia de l'SDK de PHP (consultades el 20-12-2026).
 */
final class ClaudeAiClient implements AiClient
{
    public function __construct(private ?Client $client = null)
    {
    }

    public function name(): string
    {
        return 'claude';
    }

    private function client(): Client
    {
        if ($this->client === null) {
            $key = (string) Config::get('providers.ai.key', '');
            if ($key === '') {
                throw new ProviderException('Falta la clau de Claude (panell o ANTHROPIC_API_KEY)');
            }
            $this->client = new Client(
                apiKey: $key,
                requestOptions: ['timeout' => (float) Config::get('providers.ai.timeout', 120), 'maxRetries' => 2],
            );
        }
        return $this->client;
    }

    public function complete(AiRequest $request): AiResponse
    {
        $isHaiku = str_contains($request->model, 'haiku');
        $params = [
            'model' => $request->model,
            'maxTokens' => $request->maxTokens,
            // La part estable (instruccions de la tasca) es desa a la memòria cau de prompts.
            'system' => [['type' => 'text', 'text' => $request->system, 'cacheControl' => ['type' => 'ephemeral']]],
            'messages' => [[
                'role' => 'user',
                'content' => json_encode($request->input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            ]],
            'outputConfig' => [
                'format' => ['type' => 'json_schema', 'schema' => self::apiSchema($request->schema)],
                'effort' => $request->effort,
            ],
        ];
        if ($isHaiku) {
            // Tasques curtes de classificació: sense raonament estès.
            $params['thinking'] = ['type' => 'disabled'];
        } elseif ((bool) Config::get('providers.ai.server_fallbacks', true)) {
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }
        try {
            $message = $this->client()->beta->messages->create(...$params);
        } catch (APIStatusException $e) {
            throw new ProviderException('Claude: error ' . $e->getMessage(), $e->getCode() ?: null, $e);
        } catch (APIConnectionException $e) {
            throw new ProviderException('Claude: sense connexió', null, $e);
        }

        $usage = $message->usage;
        $base = [
            'model' => $message->model,
            'stopReason' => $message->stopReason,
            'inputTokens' => $usage->inputTokens,
            'outputTokens' => $usage->outputTokens,
            'cacheReadTokens' => (int) ($usage->cacheReadInputTokens ?? 0),
            'cacheWriteTokens' => (int) ($usage->cacheCreationInputTokens ?? 0),
        ];
        if ($message->stopReason === 'refusal') {
            $category = $message->stopDetails !== null ? ($message->stopDetails->category ?? 'refusal') : 'refusal';
            return new AiResponse(null, ...$base, refusalCategory: $category);
        }
        $text = '';
        foreach ($message->content as $block) {
            if (($block->type ?? null) === 'text') {
                $text .= $block->text;
            }
        }
        $data = json_decode($text, true);
        return new AiResponse(is_array($data) ? $data : null, ...$base);
    }

    /**
     * La sortida estructurada de l'API no admet totes les restriccions de JSON Schema: s'envien
     * sense límits numèrics ni de longitud, i AiService les valida al servidor amb l'esquema complet.
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    public static function apiSchema(array $schema): array
    {
        foreach (['minimum', 'maximum', 'minLength', 'maxLength', 'maxItems'] as $key) {
            unset($schema[$key]);
        }
        if (isset($schema['minItems']) && (int) $schema['minItems'] > 1) {
            unset($schema['minItems']);
        }
        if (isset($schema['properties']) && is_array($schema['properties'])) {
            foreach ($schema['properties'] as $name => $sub) {
                $schema['properties'][$name] = is_array($sub) ? self::apiSchema($sub) : $sub;
            }
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = self::apiSchema($schema['items']);
        }
        // L'API rebutja una enumeració amb un tipus múltiple (p. ex. ["string", "null"] amb ["h1", null]):
        // es passa a anyOf, amb l'enumeració només a la branca no nul·la.
        if (isset($schema['enum'], $schema['type']) && is_array($schema['type']) && in_array('null', $schema['type'], true)) {
            $types = array_values(array_diff($schema['type'], ['null']));
            $values = array_values(array_filter($schema['enum'], static fn (mixed $v): bool => $v !== null));
            $rest = array_diff_key($schema, ['type' => true, 'enum' => true]);
            $schema = $values === []
                ? $rest + ['type' => 'null']
                : $rest + ['anyOf' => [['type' => count($types) === 1 ? $types[0] : $types, 'enum' => $values], ['type' => 'null']]];
        }
        return $schema;
    }
}
