<?php

declare(strict_types=1);

namespace App\Providers\Wiki;

/**
 * Wikimedia simulat: dues de cada tres entitats tenen article, descripció i imatge; les Q9xxxxx són municipis.
 */
final class MockWikimediaProvider implements WikimediaProvider
{
    public static int $calls = 0;

    public function source(): string
    {
        return 'mock_wikimedia';
    }

    public function quotaProvider(): string
    {
        return 'wikimedia';
    }

    public function entities(array $ids, array $langs): array
    {
        self::$calls++;
        $out = [];
        $towns = ['Cardona', 'Montblanc', 'Besalú', 'Olot', 'Tremp', 'Prades', 'Vic'];
        foreach ($ids as $id) {
            $n = (int) substr((string) $id, 1);
            if ($n >= 900000) {
                $town = $towns[$n % count($towns)];
                $out[$id] = ['labels' => ['ca' => $town, 'es' => $town], 'descriptions' => ['ca' => 'municipi'], 'image' => null,
                    'municipality' => null, 'sitelinks' => []];
                continue;
            }
            $rich = $n % 3 !== 0;
            $out[$id] = [
                'labels' => ['ca' => "Lloc {$id}", 'es' => "Lugar {$id}"],
                'descriptions' => $rich ? ['ca' => 'castell medieval sobre un turó', 'es' => 'castillo medieval sobre una colina'] : [],
                'image' => $rich ? "Lloc {$id}.jpg" : null,
                'municipality' => $n >= 900000 ? null : 'Q' . (900000 + $n % 50),
                'sitelinks' => $rich ? ['ca' => "Lloc {$id}", 'es' => "Lugar {$id}"] : [],
            ];
        }
        return ['entities' => $out];
    }

    public function extracts(array $titles, string $lang): array
    {
        self::$calls++;
        $pages = [];
        foreach ($titles as $title) {
            $pages[$title] = [
                'title' => $title,
                'extract' => $lang === 'es'
                    ? "{$title} es un castillo del siglo XI con torre de vigía y vistas sobre el valle. Se puede visitar el patio y la muralla."
                    : "{$title} és un castell del segle XI amb torre de guaita i vistes sobre la vall. Se'n pot visitar el pati i la muralla.",
                'url' => "https://{$lang}.wikipedia.org/wiki/" . rawurlencode(str_replace(' ', '_', $title)),
            ];
        }
        return ['pages' => $pages, 'license' => WikivoyageProvider::LICENSE, 'license_url' => WikivoyageProvider::LICENSE_URL];
    }

    public function files(array $files): array
    {
        self::$calls++;
        $out = [];
        foreach ($files as $file) {
            $out[$file] = [
                'url' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/a0/' . rawurlencode($file) . '/960px-' . rawurlencode($file),
                'page_url' => 'https://commons.wikimedia.org/wiki/File:' . rawurlencode(str_replace(' ', '_', $file)),
                'title' => preg_replace('/\.\w+$/', '', $file) ?? $file,
                'author' => 'Autor de prova',
                'license' => 'CC BY-SA 4.0',
                'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
            ];
        }
        return ['files' => $out];
    }
}
