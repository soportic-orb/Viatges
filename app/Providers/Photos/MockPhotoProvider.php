<?php

declare(strict_types=1);

namespace App\Providers\Photos;

use App\Providers\Mock;

/**
 * Fotos simulades: sense imatge real (la interfície mostra el bloc de color de reserva)
 * però amb metadades completes per provar la selecció i l'atribució.
 */
final class MockPhotoProvider implements PhotoProvider
{
    public static int $calls = 0;

    public function __construct(private readonly string $name = 'mock')
    {
    }

    public function source(): string
    {
        return $this->name;
    }

    public function quotaProvider(): string
    {
        return 'unsplash';
    }

    public function search(string $query, int $limit): array
    {
        self::$calls++;
        $seed = Mock::seed([$query]);
        $out = [];
        for ($i = 0; $i < min($limit, 4); $i++) {
            $out[] = new PhotoCandidate(
                provider: $this->name,
                id: 'mock-' . dechex($seed + $i),
                imageUrl: '',
                width: $i === 3 ? 900 : 2400,
                height: $i === 2 ? 2400 : 1600,
                title: ucfirst($query) . ' ' . ['vista general', 'carrer principal', 'retrat al centre', 'detall'][$i],
                description: '',
                tags: $i === 2 ? ['portrait', 'person'] : ['city', 'travel'],
                author: 'Autor de prova',
                authorUrl: null,
                license: 'CC BY 4.0',
                licenseUrl: 'https://creativecommons.org/licenses/by/4.0/',
                sourceUrl: null,
            );
        }
        return $out;
    }
}
