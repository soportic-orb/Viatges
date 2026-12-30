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

if (!function_exists('t')) {
    /**
     * Text de la interfície en l'idioma actiu. La clau és el text en català (vegeu App\Core\Lang).
     *
     * @param array<string, scalar|null> $params
     */
    function t(string $text, array $params = []): string
    {
        return \App\Core\Lang::get($text, $params);
    }
}

if (!function_exists('tn')) {
    /**
     * Singular o plural: tn(':n nit', ':n nits', $n).
     *
     * @param array<string, scalar|null> $params
     */
    function tn(string $singular, string $plural, int $n, array $params = []): string
    {
        return \App\Core\Lang::choice($singular, $plural, $n, $params);
    }
}

if (!function_exists('th')) {
    /**
     * Com t(), però per a text amb marques: escapa el text traduït i hi insereix els paràmetres tal
     * qual. Els paràmetres han de ser HTML ja escapat, p. ex. ['family' => '<strong>' . e($nom) . '</strong>'].
     *
     * @param array<string, string> $html
     */
    function th(string $text, array $html = []): string
    {
        $escaped = e(\App\Core\Lang::get($text));
        if ($html === []) {
            return $escaped;
        }
        uksort($html, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $replace = [];
        foreach ($html as $key => $value) {
            $replace[':' . $key] = $value;
        }
        return strtr($escaped, $replace);
    }
}

if (!function_exists('catalog')) {
    /**
     * Catàleg de config/catalog.php (valor => etiqueta) amb les etiquetes en l'idioma actiu.
     *
     * @return array<string|int, string>
     */
    function catalog(string $key): array
    {
        return array_map(static fn (mixed $label): mixed => is_string($label) ? \App\Core\Lang::get($label) : $label,
            (array) Config::get('catalog.' . $key, []));
    }
}

if (!function_exists('format_eur')) {
    /** Formata cèntims com a euros (mateix format en català i castellà): 1.234 € o 1.234,50 €. */
    function format_eur(int $cents, bool $decimals = false): string
    {
        return number_format($cents / 100, $decimals ? 2 : 0, ',', '.') . "\u{00A0}€";
    }
}

if (!function_exists('old')) {
    /** Valor enviat abans d'un error de validació. Accepta camps niats: «pax.3.first_name» o «pax[3][first_name]». */
    function old(string $key, mixed $default = ''): mixed
    {
        $old = \App\Core\Session::getFlash('_old', []);
        if (!is_array($old)) {
            return $default;
        }
        if (array_key_exists($key, $old)) {
            return $old[$key];
        }
        $value = $old;
        foreach (explode('.', str_replace(['][', '[', ']'], ['.', '.', ''], $key)) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }
}

if (!function_exists('field_error')) {
    /** Primer error de validació d'un camp, o null. */
    function field_error(string $key): ?string
    {
        $errors = \App\Core\Session::getFlash('_errors', []);
        $key = isset($errors[$key]) ? $key : str_replace(['][', '[', ']'], ['.', '.', ''], $key);
        return is_array($errors) && isset($errors[$key]) ? (string) $errors[$key] : null;
    }
}

if (!function_exists('url')) {
    /** URL d'una ruta amb nom. */
    function url(string $name, array $params = []): string
    {
        return \App\Core\App::router()->url($name, $params);
    }
}

if (!function_exists('format_datetime')) {
    /** Data i hora (UTC a la BD) en hora local: 20/12/2026 14:05. */
    function format_datetime(?string $utc): string
    {
        if ($utc === null || $utc === '') {
            return '';
        }
        $dt = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        return $dt->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('d/m/Y H:i');
    }
}

if (!function_exists('json_list')) {
    /**
     * Descodifica una columna JSON que conté una llista (o en retorna una de buida).
     *
     * @return list<mixed>
     */
    function json_list(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }
}

if (!function_exists('format_date')) {
    /** Data ISO (Y-m-d) en format curt de l'idioma actiu: «dv. 3 d'abr. 2026» / «vie. 3 abr. 2026». */
    function format_date(string $isoDate, bool $withWeekday = true): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($isoDate, 0, 10));
        if ($d === false) {
            return $isoDate;
        }
        if (\App\Core\Lang::locale() === 'es') {
            $days = ['dom.', 'lun.', 'mar.', 'mié.', 'jue.', 'vie.', 'sáb.'];
            $months = ['ene.', 'feb.', 'mar.', 'abr.', 'may.', 'jun.', 'jul.', 'ago.', 'sept.', 'oct.', 'nov.', 'dic.'];
        } else {
            $days = ['dg.', 'dl.', 'dt.', 'dc.', 'dj.', 'dv.', 'ds.'];
            $months = ['de gen.', 'de febr.', 'de març', 'd\'abr.', 'de maig', 'de juny', 'de jul.', 'd\'ag.', 'de set.', 'd\'oct.', 'de nov.', 'de des.'];
        }
        $text = $d->format('j') . ' ' . $months[(int) $d->format('n') - 1] . ' ' . $d->format('Y');
        return $withWeekday ? $days[(int) $d->format('w')] . ' ' . $text : $text;
    }
}

if (!function_exists('localized')) {
    /**
     * Text redactat per Claude en l'idioma actiu: el camp «<camp>_es» en castellà si existeix i no és buit;
     * si no (propostes antigues o català), el camp original.
     *
     * @param array<string, mixed>|null $source
     */
    function localized(?array $source, string $field): mixed
    {
        if ($source === null) {
            return null;
        }
        if (\App\Core\Lang::locale() === 'es') {
            $es = $source[$field . '_es'] ?? null;
            if ($es !== null && $es !== '' && $es !== []) {
                return $es;
            }
        }
        return $source[$field] ?? null;
    }
}

if (!function_exists('provider_image')) {
    /**
     * URL d'una imatge d'un proveïdor (logotip de companyia, foto d'hotel) si es pot mostrar: https i d'un dels
     * servidors de `providers.liteapi.image_hosts` (els mateixos que permet la CSP). Si no, null.
     */
    function provider_image(mixed $url): ?string
    {
        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return null;
        }
        foreach (preg_split('/[\s,]+/', (string) \App\Core\Config::get('providers.liteapi.image_hosts', '')) ?: [] as $allowed) {
            $allowed = strtolower(trim($allowed));
            if ($allowed === '') {
                continue;
            }
            if ($host === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1)))) {
                return $url;
            }
        }
        return null;
    }
}
