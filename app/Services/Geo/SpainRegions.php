<?php

declare(strict_types=1);

namespace App\Services\Geo;

use App\Core\Config;

/**
 * Comunitats autònomes i zones d'activitats d'Espanya (config/regions.php). Dedueix la comunitat de la
 * població de sortida d'una família a partir del que indica el geocodificador o, si no ho indica, de
 * la província on cau el punt. Només fa servir dades de referència: cap crida externa.
 */
final class SpainRegions
{
    /** @return array<string, array{key: string, zones: list<string>}> Comunitats per codi ISO (sense el prefix ES-) */
    public static function communities(): array
    {
        return (array) Config::get('regions.communities', []);
    }

    public static function defaultCode(): string
    {
        return (string) Config::get('regions.default', 'CT');
    }

    public static function isCode(?string $code): bool
    {
        return $code !== null && isset(self::communities()[$code]);
    }

    /** @return array<string, array{0: float, 1: float, 2: float, 3: float}> Caixa de cada zona d'activitats */
    public static function zones(): array
    {
        return array_map(static fn (array $b): array => array_map('floatval', array_values($b)),
            (array) Config::get('regions.zones', []));
    }

    /** @return list<string> Zones d'activitats de la comunitat */
    public static function zonesOf(string $code): array
    {
        return array_values((array) (self::communities()[$code]['zones'] ?? []));
    }

    /**
     * Caixa que conté totes les zones de la comunitat.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function union(string $code): array
    {
        $all = self::zones();
        $boxes = array_values(array_intersect_key($all, array_flip(self::zonesOf($code))));
        if ($boxes === []) {
            return [40.52, 0.16, 42.86, 3.33];
        }
        return [
            min(array_column($boxes, 0)), min(array_column($boxes, 1)),
            max(array_column($boxes, 2)), max(array_column($boxes, 3)),
        ];
    }

    /**
     * Comunitat a partir dels noms que torna el geocodificador (comunitat o província) o, si no n'hi ha
     * cap de reconegut, de la província que conté el punt.
     *
     * @param list<string|null> $names
     */
    public static function detect(?float $lat, ?float $lon, array $names = []): ?string
    {
        foreach ($names as $name) {
            $code = self::codeFromName($name);
            if ($code !== null) {
                return $code;
            }
        }
        return $lat !== null && $lon !== null ? self::codeFromPoint($lat, $lon) : null;
    }

    /** Comunitat d'un nom de comunitat o de província, en castellà, català, basc o gallec. */
    public static function codeFromName(?string $name): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        $names = self::aliases();
        foreach (explode('/', $name) as $part) {
            $key = self::normalize($part);
            if (isset($names[$key])) {
                return $names[$key];
            }
        }
        return null;
    }

    /**
     * Província que conté el punt. On les caixes se solapen (prop dels límits), guanya aquella en què el
     * punt queda més endins.
     */
    public static function codeFromPoint(float $lat, float $lon): ?string
    {
        $best = null;
        $bestDepth = -1.0;
        foreach ((array) Config::get('regions.provinces', []) as [$code, $box]) {
            [$s, $w, $n, $e] = array_map('floatval', $box);
            if ($lat < $s || $lat > $n || $lon < $w || $lon > $e) {
                continue;
            }
            $depth = min(($lat - $s) / max($n - $s, 0.01), ($n - $lat) / max($n - $s, 0.01),
                ($lon - $w) / max($e - $w, 0.01), ($e - $lon) / max($e - $w, 0.01));
            if ($depth > $bestDepth) {
                [$best, $bestDepth] = [(string) $code, $depth];
            }
        }
        return $best;
    }

    /** Nom visible de la comunitat. */
    public static function name(string $code): string
    {
        return match ($code) {
            'AN' => t('Andalusia'),
            'AR' => t('Aragó'),
            'AS' => t('Astúries'),
            'IB' => t('Illes Balears'),
            'CN' => t('Canàries'),
            'CB' => t('Cantàbria'),
            'CM' => t('Castella-la Manxa'),
            'CL' => t('Castella i Lleó'),
            'CT' => t('Catalunya'),
            'EX' => t('Extremadura'),
            'GA' => t('Galícia'),
            'MD' => t('Comunitat de Madrid'),
            'MC' => t('Regió de Múrcia'),
            'NC' => t('Navarra'),
            'PV' => t('País Basc'),
            'RI' => t('La Rioja'),
            'VC' => t('Comunitat Valenciana'),
            'CE' => t('Ceuta'),
            'ML' => t('Melilla'),
            default => $code,
        };
    }

    /** @return array<string, string> Comunitats per codi, ordenades pel nom visible */
    public static function options(): array
    {
        $out = [];
        foreach (array_keys(self::communities()) as $code) {
            $out[$code] = self::name($code);
        }
        asort($out, SORT_LOCALE_STRING);
        return $out;
    }

    /** Nom visible d'una zona d'activitats. */
    public static function zoneName(string $zone): string
    {
        return match ($zone) {
            'barcelona' => t('Zona de Barcelona'),
            'girona' => t('Zona de Girona'),
            'tarragona' => t('Zona de Tarragona'),
            'lleida' => t('Zona de Lleida'),
            'pirineu' => t('Pirineu'),
            'central' => t('Catalunya Central'),
            'almeria' => t('Província d\'Almeria'),
            'cadiz' => t('Província de Cadis'),
            'cordoba' => t('Província de Còrdova'),
            'granada' => t('Província de Granada'),
            'huelva' => t('Província de Huelva'),
            'jaen' => t('Província de Jaén'),
            'malaga' => t('Província de Màlaga'),
            'sevilla' => t('Província de Sevilla'),
            'huesca' => t('Província d\'Osca'),
            'teruel' => t('Província de Terol'),
            'zaragoza' => t('Província de Saragossa'),
            'las_palmas' => t('Província de Las Palmas'),
            'tenerife' => t('Província de Santa Cruz de Tenerife'),
            'albacete' => t('Província d\'Albacete'),
            'ciudad_real' => t('Província de Ciudad Real'),
            'cuenca' => t('Província de Conca'),
            'guadalajara' => t('Província de Guadalajara'),
            'toledo' => t('Província de Toledo'),
            'avila' => t('Província d\'Àvila'),
            'burgos' => t('Província de Burgos'),
            'leon' => t('Província de Lleó'),
            'palencia' => t('Província de Palència'),
            'salamanca' => t('Província de Salamanca'),
            'segovia' => t('Província de Segòvia'),
            'soria' => t('Província de Sòria'),
            'valladolid' => t('Província de Valladolid'),
            'zamora' => t('Província de Zamora'),
            'badajoz' => t('Província de Badajoz'),
            'caceres' => t('Província de Càceres'),
            'a_coruna' => t('Província de la Corunya'),
            'lugo' => t('Província de Lugo'),
            'ourense' => t('Província d\'Ourense'),
            'pontevedra' => t('Província de Pontevedra'),
            'araba' => t('Àlaba'),
            'bizkaia' => t('Biscaia'),
            'gipuzkoa' => t('Guipúscoa'),
            'alacant' => t('Província d\'Alacant'),
            'castello' => t('Província de Castelló'),
            'valencia' => t('Província de València'),
            default => self::singleZoneName($zone),
        };
    }

    /** Zona única d'una comunitat d'una sola província: porta el nom de la comunitat. */
    private static function singleZoneName(string $zone): string
    {
        foreach (self::communities() as $code => $c) {
            if (($c['zones'] ?? []) === [$zone]) {
                return self::name((string) $code);
            }
        }
        return ucfirst(str_replace('_', ' ', $zone));
    }

    private static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', '·' => '', '’' => "'"]);
        $text = (string) preg_replace('/^(provincia|comunidad autonoma|comunitat autonoma) (de |d\')/', '', $text);
        return trim((string) preg_replace('/[\s\-]+/', ' ', $text));
    }

    /** @return array<string, string> Nom normalitzat (comunitat o província) => codi de comunitat */
    private static function aliases(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $list = [
            'AN' => ['andalucia', 'andalusia', 'almeria', 'cadiz', 'cadis', 'cordoba', 'cordova', 'granada', 'huelva', 'jaen', 'malaga', 'sevilla'],
            'AR' => ['aragon', 'arago', 'huesca', 'osca', 'teruel', 'terol', 'zaragoza', 'saragossa'],
            'AS' => ['asturias', 'asturies', 'principado de asturias', 'principat d\'asturies'],
            'IB' => ['illes balears', 'islas baleares', 'baleares', 'balears', 'balearic islands'],
            'CN' => ['canarias', 'islas canarias', 'canaries', 'illes canaries', 'canary islands', 'las palmas', 'santa cruz de tenerife'],
            'CB' => ['cantabria'],
            'CM' => ['castilla la mancha', 'castella la manxa', 'albacete', 'ciudad real', 'cuenca', 'conca', 'guadalajara', 'toledo'],
            'CL' => ['castilla y leon', 'castella i lleo', 'avila', 'burgos', 'leon', 'lleo', 'palencia', 'salamanca', 'segovia', 'soria', 'valladolid', 'zamora'],
            'CT' => ['cataluna', 'catalunya', 'catalonia', 'barcelona', 'girona', 'gerona', 'tarragona', 'lleida', 'lerida'],
            'EX' => ['extremadura', 'badajoz', 'caceres'],
            'GA' => ['galicia', 'a coruna', 'la coruna', 'la corunya', 'lugo', 'ourense', 'orense', 'pontevedra'],
            'MD' => ['comunidad de madrid', 'comunitat de madrid', 'madrid'],
            'MC' => ['region de murcia', 'regio de murcia', 'murcia', 'murcia region'],
            'NC' => ['navarra', 'nafarroa', 'comunidad foral de navarra'],
            'PV' => ['pais vasco', 'euskadi', 'pais basc', 'basque country', 'araba', 'alava', 'alaba', 'bizkaia', 'vizcaya', 'biscaia', 'gipuzkoa', 'guipuzcoa', 'guipuscoa'],
            'RI' => ['la rioja', 'rioja'],
            'VC' => ['comunidad valenciana', 'comunitat valenciana', 'pais valencia', 'valencia', 'alicante', 'alacant', 'castellon', 'castello', 'castellon de la plana'],
            'CE' => ['ceuta'],
            'ML' => ['melilla'],
        ];
        $map = [];
        foreach ($list as $code => $names) {
            foreach ($names as $n) {
                $map[$n] = $code;
            }
        }
        return $map;
    }
}
