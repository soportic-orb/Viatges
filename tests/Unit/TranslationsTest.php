<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Lang;
use PHPUnit\Framework\TestCase;

/**
 * Traduccions (F7 bis): cada text que passa per t()/tn()/th() i cada etiqueta de catàleg té la versió
 * castellana, amb els mateixos :paràmetres, i cap vista no té text visible escrit directament.
 */
final class TranslationsTest extends TestCase
{
    private const CALL = '/(?<![\w>$:])(?:t|tn|th)\(\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*")(?:\s*,\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*"))?/s';

    private const LIT = '(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*")';

    /** Assumptes de correu: es passen sense t() i es tradueixen a Mailer::send en l'idioma del destinatari. */
    private const SUBJECTS = [
        '/(?:Mailer::send|queueMail|->send)\(\s*[^,]+?,\s*' . self::LIT . '/s',
        '/\'subject\'\s*=>\s*' . self::LIT . '/',
    ];

    /** Text visible que pot quedar tal qual a les vistes (marca, codis, símbols). */
    private const ALLOWED_LITERALS = ['Viatges', 'Tabler Icons', 'Unsplash', 'Wikimedia Commons', 'OpenStreetMap', 'CC BY-SA', 'MIT'];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> */
    private static function sourceFiles(): array
    {
        $files = [];
        foreach (['app', 'resources/views', 'config'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                    $files[] = $f->getPathname();
                }
            }
        }
        sort($files);
        return $files;
    }

    private static function unquote(string $literal): string
    {
        $q = $literal[0];
        $body = substr($literal, 1, -1);
        return $q === "'" ? str_replace(["\\\\", "\\'"], ["\\", "'"], $body) : stripcslashes($body);
    }

    /** @return array<string, list<string>> clau => fitxers on surt */
    private static function usedKeys(): array
    {
        $keys = [];
        foreach (self::sourceFiles() as $file) {
            if (str_ends_with($file, 'app/helpers.php') || str_ends_with($file, 'app/Core/Lang.php')) {
                continue;
            }
            preg_match_all(self::CALL, (string) file_get_contents($file), $m, PREG_SET_ORDER);
            foreach ($m as $match) {
                $keys[self::unquote($match[1])][] = $file;
                // tn('singular', 'plural', …): la segona cadena també és una clau.
                if (str_starts_with(ltrim(substr($match[0], 0, 3)), 'tn(') && isset($match[2])) {
                    $keys[self::unquote($match[2])][] = $file;
                }
            }
            foreach (self::SUBJECTS as $pattern) {
                preg_match_all($pattern, (string) file_get_contents($file), $m);
                foreach ($m[1] as $literal) {
                    $keys[self::unquote($literal)][] = $file;
                }
            }
        }
        return $keys;
    }

    /** @return list<string> Etiquetes de text de config/catalog.php */
    private static function catalogLabels(): array
    {
        $catalog = require self::root() . '/config/catalog.php';
        $labels = [];
        foreach ($catalog as $key => $values) {
            if ($key === 'preference_defaults') {
                continue;
            }
            foreach ((array) $values as $label) {
                if (is_string($label)) {
                    $labels[] = $label;
                }
            }
        }
        return $labels;
    }

    /** @return array<string, string> */
    private static function spanish(): array
    {
        Lang::flush();
        return Lang::table('es');
    }

    /** @return list<string> */
    private static function params(string $text): array
    {
        preg_match_all('/:([a-z_]+)/', $text, $m);
        $p = array_values(array_unique($m[1]));
        sort($p);
        return $p;
    }

    public function testTotsElsTextosTenenTraduccio(): void
    {
        $es = self::spanish();
        $missing = [];
        foreach (self::usedKeys() as $key => $files) {
            if (!isset($es[$key])) {
                $missing[] = $key . '  (' . str_replace(self::root() . '/', '', $files[0]) . ')';
            }
        }
        foreach (self::catalogLabels() as $label) {
            if (!isset($es[$label])) {
                $missing[] = $label . '  (config/catalog.php)';
            }
        }
        self::assertSame([], array_values(array_unique($missing)), "Falten traduccions al castellà:\n" . implode("\n", $missing));
    }

    public function testElsParametresCoincideixen(): void
    {
        $wrong = [];
        foreach (self::spanish() as $ca => $es) {
            if (self::params($ca) !== self::params($es)) {
                $wrong[] = "{$ca} => {$es}";
            }
        }
        self::assertSame([], $wrong, 'Els :paràmetres de la traducció han de ser els mateixos');
    }

    public function testCapClauDuplicadaAmbTraduccionsDiferents(): void
    {
        $seen = [];
        $conflicts = [];
        foreach (glob(self::root() . '/resources/lang/es/*.php') ?: [] as $file) {
            $table = require $file;
            self::assertIsArray($table, $file);
            foreach ($table as $ca => $es) {
                self::assertIsString($es, "{$file}: {$ca}");
                self::assertNotSame('', trim($es), "{$file}: {$ca}");
                if (isset($seen[$ca]) && $seen[$ca][0] !== $es) {
                    $conflicts[] = $ca . ' (' . basename($file) . ' / ' . $seen[$ca][1] . ')';
                }
                $seen[$ca] ??= [$es, basename($file)];
            }
        }
        self::assertSame([], $conflicts);
    }

    public function testCapTraduccioSobrera(): void
    {
        $sources = '';
        foreach (self::sourceFiles() as $file) {
            $sources .= file_get_contents($file) . "\n";
        }
        $orphans = [];
        foreach (array_keys(self::spanish()) as $key) {
            $quotedSingle = "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], $key) . "'";
            $quotedDouble = '"' . addcslashes($key, "\"\\\$") . '"';
            if (!str_contains($sources, $quotedSingle) && !str_contains($sources, $quotedDouble)) {
                $orphans[] = $key;
            }
        }
        self::assertSame([], $orphans, 'Traduccions que no fa servir cap fitxer');
    }

    public function testLesVistesNoTenenTextSenseTraduir(): void
    {
        $problems = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/resources/views', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile() || !str_ends_with($f->getFilename(), '.php') || str_contains($f->getPathname(), '/pages/styleguide')) {
                continue;
            }
            $html = (string) file_get_contents($f->getPathname());
            // Fora els blocs de PHP, els comentaris HTML, l'SVG i els scripts.
            $html = (string) preg_replace(['/<\?(?:php|=).*?(?:\?>|$)/s', '/<!--.*?-->/s', '/<(script|style|svg)\b.*?<\/\1>/s'], ' ', $html);
            $where = str_replace(self::root() . '/', '', $f->getPathname());
            // Text entre etiquetes.
            preg_match_all('/>([^<>]*)</', $html, $m);
            foreach ($m[1] as $text) {
                $text = trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($text !== '' && preg_match('/\p{L}{2,}/u', $text) && !in_array($text, self::ALLOWED_LITERALS, true)) {
                    $problems[] = "{$where}: «{$text}»";
                }
            }
            // Atributs visibles o per a lectors de pantalla amb text literal.
            preg_match_all('/(?<=\s)(aria-label|title|alt|placeholder|data-message|data-label)="([^"]*)"/', $html, $a, PREG_SET_ORDER);
            foreach ($a as [, $attr, $value]) {
                if (preg_match('/\p{L}{2,}/u', $value) && !in_array(trim($value), self::ALLOWED_LITERALS, true)) {
                    $problems[] = "{$where}: {$attr}=«{$value}»";
                }
            }
        }
        self::assertSame([], $problems, "Text visible sense t():\n" . implode("\n", $problems));
    }

    public function testFormatsSegonsLIdioma(): void
    {
        Lang::flush();
        self::assertSame('dv. 3 d\'abr. 2026', Lang::with('ca', static fn (): string => format_date('2026-04-03')));
        self::assertSame('vie. 3 abr. 2026', Lang::with('es', static fn (): string => format_date('2026-04-03')));
        self::assertSame('Guardados', Lang::with('es', static fn (): string => t('Guardats')));
        self::assertSame('Guardats', Lang::with('ca', static fn (): string => t('Guardats')));
        self::assertSame('Text sense traducció', Lang::with('es', static fn (): string => t('Text sense traducció')), 'sense traducció, surt el català');
        self::assertSame('Cerrar sesión (Anna)', Lang::with('es', static fn (): string => t('Tanca la sessió (:name)', ['name' => 'Anna'])));
        self::assertSame('&lt;b&gt; <strong>x</strong>', th('<b> :v', ['v' => '<strong>x</strong>']));
    }
}
