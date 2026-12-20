<?php

declare(strict_types=1);

namespace App\Providers\Wiki;

/**
 * Resum simulat.
 */
final class MockWikiProvider implements WikiProvider
{
    public static int $calls = 0;

    public function source(): string
    {
        return 'mock_wiki';
    }

    public function quotaProvider(): string
    {
        return 'wikivoyage';
    }

    public function summary(string $title, string $lang): array
    {
        self::$calls++;
        if ($lang !== 'es') {
            return ['missing' => true, 'lang' => $lang];
        }
        return [
            'title' => $title,
            'extract' => "{$title} es un destino con casco antiguo, parques y museos, cómodo para visitar en familia.",
            'url' => 'https://es.wikivoyage.org/wiki/' . rawurlencode(str_replace(' ', '_', $title)),
            'lang' => $lang,
            'license' => WikivoyageProvider::LICENSE,
            'license_url' => WikivoyageProvider::LICENSE_URL,
        ];
    }
}
