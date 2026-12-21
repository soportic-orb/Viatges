<?php

declare(strict_types=1);

namespace App\Services\Activities;

/**
 * Fa llegible l'horari en format d'OpenStreetMap (opening_hours) sense interpretar-lo: tradueix els dies,
 * els mesos i les paraules clau i separa les regles. Si no s'entén, es mostra tal qual.
 * Format: https://wiki.openstreetmap.org/wiki/Key:opening_hours
 */
final class OpeningHours
{
    /** Crides literals a t() perquè el test de traduccions vegi les claus. */
    private static function day(string $code): string
    {
        return match ($code) {
            'Mo' => t('dl'), 'Tu' => t('dt'), 'We' => t('dc'), 'Th' => t('dj'),
            'Fr' => t('dv'), 'Sa' => t('ds'), default => t('dg'),
        };
    }

    private static function month(string $code): string
    {
        return match ($code) {
            'Jan' => t('gener'), 'Feb' => t('febrer'), 'Mar' => t('març'), 'Apr' => t('abril'),
            'May' => t('maig'), 'Jun' => t('juny'), 'Jul' => t('juliol'), 'Aug' => t('agost'),
            'Sep' => t('setembre'), 'Oct' => t('octubre'), 'Nov' => t('novembre'), default => t('desembre'),
        };
    }

    /** @return list<string> Una línia per regla */
    public static function lines(?string $value): array
    {
        $value = trim((string) $value);
        if ($value === '') {
            return [];
        }
        if ($value === '24/7') {
            return [t('Obert sempre')];
        }
        $lines = [];
        foreach (array_filter(array_map('trim', explode(';', $value))) as $rule) {
            $rule = preg_replace_callback('/\b(Mo|Tu|We|Th|Fr|Sa|Su)\b/', static fn (array $m): string => self::day($m[1]), $rule) ?? $rule;
            $rule = preg_replace_callback('/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b/', static fn (array $m): string => self::month($m[1]), $rule) ?? $rule;
            $rule = preg_replace('/\bPH\b/', t('festius'), $rule) ?? $rule;
            $rule = preg_replace('/\b(off|closed)\b/i', t('tancat'), $rule) ?? $rule;
            $rule = str_replace([',', '-'], [', ', '–'], $rule);
            $lines[] = trim((string) preg_replace('/\s+/', ' ', $rule));
        }
        return array_slice($lines, 0, 8);
    }
}
