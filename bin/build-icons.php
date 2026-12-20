<?php

declare(strict_types=1);

/**
 * Genera public/assets/icons/sprite.svg a partir de les icones de resources/icons/
 * (Tabler Icons, traç, llicència MIT). Per afegir una icona: copia el seu SVG
 * "outline" a resources/icons/ i torna a executar aquest script.
 *
 * Ús: php bin/build-icons.php
 */

$base = dirname(__DIR__);
$symbols = [];
foreach (glob($base . '/resources/icons/*.svg') ?: [] as $file) {
    $name = basename($file, '.svg');
    $svg = (string) file_get_contents($file);
    if (!preg_match('/<svg[^>]*>(.*)<\/svg>/s', $svg, $m)) {
        fwrite(STDERR, "SVG no vàlid: {$name}\n");
        exit(1);
    }
    $inner = preg_replace('/<path stroke="none" d="M0 0h24v24H0z" fill="none"\s*\/>/', '', $m[1]);
    $inner = trim((string) preg_replace('/\s+/', ' ', (string) $inner));
    // Les variants «-filled» de Tabler s'omplen amb el color del text i no tenen traç.
    $paint = str_ends_with($name, '-filled')
        ? 'fill="currentColor" stroke="none"'
        : 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
    $symbols[] = sprintf('<symbol id="%s" viewBox="0 0 24 24" %s>%s</symbol>', htmlspecialchars($name, ENT_QUOTES), $paint, $inner);
}
$sprite = "<svg xmlns=\"http://www.w3.org/2000/svg\">\n<!-- Tabler Icons (MIT) — generat per bin/build-icons.php -->\n"
    . implode("\n", $symbols) . "\n</svg>\n";
file_put_contents($base . '/public/assets/icons/sprite.svg', $sprite);
echo count($symbols) . " icones escrites a public/assets/icons/sprite.svg\n";
