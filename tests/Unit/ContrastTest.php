<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Comprova el contrast AA (>= 4,5:1 per a text normal) de les combinacions de
 * colors que fa servir la interfície, en mode clar i fosc. Llegeix resources/css/app.css.
 */
final class ContrastTest extends TestCase
{
    /** Parelles [text, fons] que apareixen a la interfície. */
    private const PAIRS = [
        ['ink', 'bg'], ['ink', 'surface'], ['ink', 'surface-alt'],
        ['ink-soft', 'bg'], ['ink-soft', 'surface'], ['ink-soft', 'surface-alt'],
        ['accent-ink', 'bg'], ['accent-ink', 'surface'],
        ['#FFFFFF', 'accent-btn'], ['#FFFFFF', 'accent-btn-hover'], ['#FFFFFF', 'brand'], ['#FFFFFF', 'brand-hover'],
        ['on-dark', 'dark'], ['on-dark-soft', 'dark'], ['on-dark-accent', 'dark'],
        ['danger', 'surface'], ['danger', 'bg'],
    ];

    /** @return array<string, array{string}> */
    public static function modes(): array
    {
        return ['clar' => [':root'], 'fosc' => [':root.dark']];
    }

    #[DataProvider('modes')]
    public function testContrastAA(string $selector): void
    {
        $vars = self::variables($selector);
        foreach (self::PAIRS as [$fg, $bg]) {
            $fgHex = str_starts_with($fg, '#') ? $fg : $vars[$fg];
            $bgHex = $vars[$bg];
            $ratio = self::ratio($fgHex, $bgHex);
            self::assertGreaterThanOrEqual(4.5, $ratio, sprintf('%s: %s sobre %s = %.2f:1', $selector, $fg, $bg, $ratio));
        }
    }

    /** @return array<string, string> */
    private static function variables(string $selector): array
    {
        $css = (string) file_get_contents(Config::basePath('resources/css/app.css'));
        $pattern = '/^' . preg_quote($selector, '/') . '\s*\{(.*?)\}/ms';
        self::assertSame(1, preg_match($pattern, $css, $m), "No trobo el bloc {$selector}");
        preg_match_all('/--([a-z-]+):\s*(#[0-9A-Fa-f]{6})/', $m[1], $all, PREG_SET_ORDER);
        $vars = [];
        foreach ($all as [, $name, $hex]) {
            $vars[$name] = $hex;
        }
        return $vars;
    }

    private static function ratio(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $rgb = array_map(fn (string $c): float => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = array_map(fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);
        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    }
}
