<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Validador mínim de JSON Schema per a les sortides de Claude. Subconjunt suportat:
 * type, properties, required, enum, items, minItems/maxItems, minimum/maximum,
 * minLength/maxLength i additionalProperties:false. Retorna la llista d'errors (buida si és vàlid).
 */
final class JsonSchemaValidator
{
    /**
     * @param array<string, mixed> $schema
     * @return list<string>
     */
    public function validate(mixed $value, array $schema, string $path = '$'): array
    {
        $errors = [];
        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $ok = false;
            foreach ($types as $type) {
                if (self::isType($value, (string) $type)) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                return ["{$path}: tipus esperat " . implode('|', $types)];
            }
        }
        if (isset($schema['enum']) && !in_array($value, (array) $schema['enum'], true)) {
            $errors[] = "{$path}: valor fora de l'enumeració";
        }
        if (is_string($value)) {
            $len = mb_strlen($value);
            if (isset($schema['minLength']) && $len < (int) $schema['minLength']) {
                $errors[] = "{$path}: text massa curt";
            }
            if (isset($schema['maxLength']) && $len > (int) $schema['maxLength']) {
                $errors[] = "{$path}: text massa llarg";
            }
        }
        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $errors[] = "{$path}: inferior al mínim";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $errors[] = "{$path}: superior al màxim";
            }
        }
        if (is_array($value) && array_is_list($value) && self::declares($schema, 'array')) {
            if (isset($schema['minItems']) && count($value) < (int) $schema['minItems']) {
                $errors[] = "{$path}: massa pocs elements";
            }
            if (isset($schema['maxItems']) && count($value) > (int) $schema['maxItems']) {
                $errors[] = "{$path}: massa elements";
            }
            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($value as $i => $item) {
                    array_push($errors, ...$this->validate($item, $schema['items'], "{$path}[{$i}]"));
                }
            }
        } elseif (is_array($value) && self::declares($schema, 'object')) {
            foreach ((array) ($schema['required'] ?? []) as $key) {
                if (!array_key_exists((string) $key, $value)) {
                    $errors[] = "{$path}.{$key}: obligatori";
                }
            }
            $properties = (array) ($schema['properties'] ?? []);
            foreach ($value as $key => $item) {
                if (isset($properties[$key])) {
                    array_push($errors, ...$this->validate($item, (array) $properties[$key], "{$path}.{$key}"));
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = "{$path}.{$key}: propietat no permesa";
                }
            }
        }
        return $errors;
    }

    /** @param array<string, mixed> $schema */
    private static function declares(array $schema, string $type): bool
    {
        return !isset($schema['type']) || in_array($type, (array) $schema['type'], true);
    }

    private static function isType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => is_array($value) && ($value === [] || !array_is_list($value)),
            'array' => is_array($value) && array_is_list($value),
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            default => false,
        };
    }
}
