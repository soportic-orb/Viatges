<?php

declare(strict_types=1);

use App\Core\Config;

/**
 * Funcions d'ajuda globals per a les vistes.
 */

if (!function_exists('e')) {
    /** Escapa un valor per a HTML. */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('asset')) {
    /** URL d'un asset de public/ amb versió per invalidar la memòria cau del navegador. */
    function asset(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        $file = Config::basePath('public' . $path);
        $version = is_file($file) ? substr(md5((string) filemtime($file) . filesize($file)), 0, 8) : '0';
        return $path . '?v=' . $version;
    }
}

if (!function_exists('icon')) {
    /** Icona SVG (Tabler, traç) del sprite local. Decorativa per defecte. */
    function icon(string $name, string $class = 'size-5', ?string $label = null): string
    {
        $aria = $label === null ? 'aria-hidden="true" focusable="false"' : 'role="img" aria-label="' . e($label) . '"';
        return '<svg class="' . e($class) . '" ' . $aria . '><use href="' . e(asset('assets/icons/sprite.svg')) . '#' . e($name) . '"></use></svg>';
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return \App\Core\Csrf::field();
    }
}

if (!function_exists('format_eur')) {
    /** Formata cèntims com a euros en català: 1.234 € o 1.234,50 €. */
    function format_eur(int $cents, bool $decimals = false): string
    {
        return number_format($cents / 100, $decimals ? 2 : 0, ',', '.') . "\u{00A0}€";
    }
}
