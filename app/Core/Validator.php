<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Validació senzilla de formularis amb missatges en català.
 *
 * Regles: required, email, min:n, max:n (longitud), in:a,b, confirmed, int, bool.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];
    /** @var array<string, mixed> */
    private array $clean = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules  camp => "required|email|max:190"
     * @param array<string, string> $labels camp => nom visible
     */
    public function __construct(private readonly array $data, private readonly array $rules, private readonly array $labels = [])
    {
        $this->run();
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @param array<string, string> $labels
     */
    public static function make(array $data, array $rules, array $labels = []): self
    {
        return new self($data, $rules, $labels);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @return array<string, mixed> Valors validats (cadenes netes). */
    public function validated(): array
    {
        return $this->clean;
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $raw = $this->data[$field] ?? null;
            $value = is_string($raw) ? trim($raw) : $raw;
            $label = $this->labels[$field] ?? $field;
            $rules = explode('|', $ruleString);
            $present = !($value === null || $value === '' || $value === []);

            if (in_array('bool', $rules, true)) {
                $this->clean[$field] = in_array($value, ['1', 1, true, 'on', 'true'], true);
                continue;
            }
            if (!$present) {
                if (in_array('required', $rules, true)) {
                    $this->errors[$field] = "Cal omplir el camp «{$label}».";
                } else {
                    $this->clean[$field] = null;
                }
                continue;
            }
            if (!is_string($value) && !is_int($value)) {
                $this->errors[$field] = "El camp «{$label}» no és vàlid.";
                continue;
            }
            $value = (string) $value;
            if (in_array('numeric', $rules, true)) {
                // Acceptem la coma decimal habitual en català.
                $value = str_replace(',', '.', $value);
            }
            foreach ($rules as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = match ($name) {
                    'email' => filter_var($value, FILTER_VALIDATE_EMAIL) === false ? "«{$label}» ha de ser una adreça de correu vàlida." : null,
                    'min' => mb_strlen($value) < (int) $arg ? "«{$label}» ha de tenir com a mínim {$arg} caràcters." : null,
                    'max' => mb_strlen($value) > (int) $arg ? "«{$label}» pot tenir com a màxim {$arg} caràcters." : null,
                    'in' => !in_array($value, explode(',', (string) $arg), true) ? "El valor de «{$label}» no és vàlid." : null,
                    'int' => filter_var($value, FILTER_VALIDATE_INT) === false ? "«{$label}» ha de ser un número enter." : null,
                    'numeric' => !is_numeric($value) ? "«{$label}» ha de ser un número." : null,
                    'min_value' => is_numeric($value) && (float) $value < (float) $arg ? "«{$label}» ha de ser com a mínim {$arg}." : null,
                    'max_value' => is_numeric($value) && (float) $value > (float) $arg ? "«{$label}» pot ser com a màxim {$arg}." : null,
                    'date' => !self::isDate($value) ? "«{$label}» ha de ser una data vàlida." : null,
                    'confirmed' => $value !== (string) ($this->data[$field . '_confirmation'] ?? '') ? "La confirmació de «{$label}» no coincideix." : null,
                    default => null,
                };
                if ($error !== null) {
                    $this->errors[$field] = $error;
                    continue 2;
                }
            }
            $this->clean[$field] = in_array('email', $rules, true) ? mb_strtolower($value) : $value;
        }
    }

    private static function isDate(string $value): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }
}
