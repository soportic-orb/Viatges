<?php

declare(strict_types=1);

namespace App\Providers\Ai;

/**
 * Claude simulat: genera una sortida mínima vàlida segons l'esquema, o la que torni
 * un gestor registrat per a la tasca (tests). Desa l'última petició per poder inspeccionar
 * el que s'hauria enviat (p. ex. que no hi hagi dades personals).
 */
final class MockAiClient implements AiClient
{
    /** @var array<string, callable(AiRequest): (array<string, mixed>|null)> */
    private static array $handlers = [];
    /** @var list<AiRequest> */
    public static array $requests = [];

    /** @param callable(AiRequest): (array<string, mixed>|null) $handler */
    public static function handle(string $task, callable $handler): void
    {
        self::$handlers[$task] = $handler;
    }

    public static function reset(): void
    {
        self::$handlers = [];
        self::$requests = [];
    }

    public function name(): string
    {
        return 'mock_ai';
    }

    public function complete(AiRequest $request): AiResponse
    {
        self::$requests[] = $request;
        $data = isset(self::$handlers[$request->task])
            ? (self::$handlers[$request->task])($request)
            : (MockResponses::for($request) ?? self::example($request->schema));
        $inputTokens = (int) ceil(strlen((string) json_encode($request->input)) / 4) + 200;
        return new AiResponse(is_array($data) ? $data : null, $request->model, 'end_turn', $inputTokens, 60);
    }

    /** Instància mínima i determinista que compleix l'esquema. */
    public static function example(array $schema): mixed
    {
        if (isset($schema['enum'])) {
            return $schema['enum'][0];
        }
        $type = is_array($schema['type'] ?? null) ? $schema['type'][0] : ($schema['type'] ?? 'object');
        return match ($type) {
            'object' => (function () use ($schema): array {
                $out = [];
                foreach ((array) ($schema['properties'] ?? []) as $name => $sub) {
                    $out[$name] = self::example((array) $sub);
                }
                return $out;
            })(),
            'array' => array_fill(0, (int) ($schema['minItems'] ?? 1), self::example((array) ($schema['items'] ?? ['type' => 'string']))),
            'integer' => (int) ($schema['minimum'] ?? 0),
            'number' => (float) ($schema['minimum'] ?? 0),
            'boolean' => false,
            'null' => null,
            default => self::text((int) ($schema['minLength'] ?? 0), isset($schema['maxLength']) ? (int) $schema['maxLength'] : null),
        };
    }

    /** Text de prova que respecta minLength i maxLength. */
    private static function text(int $min, ?int $max): string
    {
        $text = str_pad('Text de prova', $min, 'x');
        return $max !== null ? mb_substr($text, 0, $max) : $text;
    }
}
