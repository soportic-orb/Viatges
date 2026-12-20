<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Validació senzilla de formularis. Els missatges surten en l'idioma actiu (t()); les etiquetes
 * dels camps les tradueix qui crida.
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
                    $this->errors[$field] = t('Cal omplir el camp «:label».', ['label' => $label]);
                } else {
                    $this->clean[$field] = null;
                }
                continue;
            }
            if (!is_string($value) && !is_int($value)) {
                $this->errors[$field] = t('El camp «:label» no és vàlid.', ['label' => $label]);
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
                    'email' => filter_var($value, FILTER_VALIDATE_EMAIL) === false ? t('«:label» ha de ser una adreça de correu vàlida.', ['label' => $label]) : null,
                    'min' => mb_strlen($value) < (int) $arg ? t('«:label» ha de tenir com a mínim :min caràcters.', ['label' => $label, 'min' => $arg]) : null,
                    'max' => mb_strlen($value) > (int) $arg ? t('«:label» pot tenir com a màxim :max caràcters.', ['label' => $label, 'max' => $arg]) : null,
                    'in' => !in_array($value, explode(',', (string) $arg), true) ? t('El valor de «:label» no és vàlid.', ['label' => $label]) : null,
                    'int' => filter_var($value, FILTER_VALIDATE_INT) === false ? t('«:label» ha de ser un número enter.', ['label' => $label]) : null,
                    'numeric' => !is_numeric($value) ? t('«:label» ha de ser un número.', ['label' => $label]) : null,
                    'min_value' => is_numeric($value) && (float) $value < (float) $arg ? t('«:label» ha de ser com a mínim :min.', ['label' => $label, 'min' => $arg]) : null,
                    'max_value' => is_numeric($value) && (float) $value > (float) $arg ? t('«:label» pot ser com a màxim :max.', ['label' => $label, 'max' => $arg]) : null,
                    'date' => !self::isDate($value) ? t('«:label» ha de ser una data vàlida.', ['label' => $label]) : null,
                    'confirmed' => $value !== (string) ($this->data[$field . '_confirmation'] ?? '') ? t('La confirmació de «:label» no coincideix.', ['label' => $label]) : null,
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
