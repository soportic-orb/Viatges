<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Idiomes de la interfície (català i castellà, decisió 16 del PLAN).
 *
 * El text font és el català: t('Guardats') torna el mateix text en català i la traducció de
 * resources/lang/es/*.php (taula «text català => text castellà») en castellà. Si en falta una,
 * es mostra el català (i el test de traduccions falla). Els paràmetres van com a :nom.
 */
final class Lang
{
    public const SUPPORTED = ['ca', 'es'];
    public const DEFAULT = 'ca';
    public const COOKIE = 'viatges_lang';
    public const NAMES = ['ca' => 'Català', 'es' => 'Castellano'];

    private static string $locale = self::DEFAULT;
    /** @var array<string, array<string, string>> */
    private static array $tables = [];

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function set(?string $locale): void
    {
        self::$locale = self::normalize($locale) ?? self::DEFAULT;
    }

    public static function normalize(?string $locale): ?string
    {
        $locale = strtolower(substr(trim((string) $locale), 0, 2));
        return in_array($locale, self::SUPPORTED, true) ? $locale : null;
    }

    /** Executa $fn amb un altre idioma (p. ex. un correu en l'idioma del destinatari). */
    public static function with(?string $locale, callable $fn): mixed
    {
        $previous = self::$locale;
        self::set($locale ?? $previous);
        try {
            return $fn();
        } finally {
            self::$locale = $previous;
        }
    }

    /**
     * Idioma d'un visitant: galeta de preferència i, si no n'hi ha, la capçalera Accept-Language
     * (castellà si el navegador el prefereix al català; si no, català).
     */
    public static function detect(Request $request): string
    {
        $cookie = self::normalize($request->cookie(self::COOKIE));
        if ($cookie !== null) {
            return $cookie;
        }
        foreach (explode(',', (string) $request->header('accept-language', '')) as $part) {
            $code = self::normalize(explode(';', trim($part))[0] ?? '');
            if ($code !== null) {
                return $code;
            }
        }
        return self::DEFAULT;
    }

    /** @param array<string, scalar|null> $params */
    public static function get(string $text, array $params = [], ?string $locale = null): string
    {
        $locale ??= self::$locale;
        if ($locale !== self::DEFAULT) {
            $text = self::table($locale)[$text] ?? $text;
        }
        if ($params === []) {
            return $text;
        }
        // Les claus més llargues primer, perquè :nights no trepitgi :night.
        uksort($params, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $replace = [];
        foreach ($params as $key => $value) {
            $replace[':' . $key] = (string) $value;
        }
        return strtr($text, $replace);
    }

    /**
     * Singular o plural segons $n (el número és el paràmetre :n).
     *
     * @param array<string, scalar|null> $params
     */
    public static function choice(string $singular, string $plural, int $n, array $params = []): string
    {
        return self::get($n === 1 ? $singular : $plural, $params + ['n' => $n]);
    }

    /** @return array<string, string> Traduccions d'un idioma (tots els fitxers de resources/lang/{idioma}/) */
    public static function table(string $locale): array
    {
        if (!isset(self::$tables[$locale])) {
            $table = [];
            foreach (glob(Config::basePath("resources/lang/{$locale}/*.php")) ?: [] as $file) {
                $part = require $file;
                if (is_array($part)) {
                    $table = $part + $table;
                }
            }
            self::$tables[$locale] = $table;
        }
        return self::$tables[$locale];
    }

    /** Només per als tests. */
    public static function flush(): void
    {
        self::$tables = [];
    }
}
