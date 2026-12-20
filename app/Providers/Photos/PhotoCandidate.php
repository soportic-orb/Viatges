<?php

declare(strict_types=1);

namespace App\Providers\Photos;

/**
 * Foto candidata per a una destinació, amb tot el necessari per a l'atribució.
 */
final class PhotoCandidate
{
    /** @param list<string> $tags */
    public function __construct(
        public readonly string $provider,
        public readonly string $id,
        public readonly string $imageUrl,
        public readonly int $width,
        public readonly int $height,
        public readonly string $title,
        public readonly string $description = '',
        public readonly array $tags = [],
        public readonly ?string $author = null,
        public readonly ?string $authorUrl = null,
        public readonly ?string $license = null,
        public readonly ?string $licenseUrl = null,
        public readonly ?string $sourceUrl = null,
        public readonly ?string $downloadLocation = null,
    ) {
    }

    public function ratio(): float
    {
        return $this->height > 0 ? $this->width / $this->height : 0.0;
    }

    /** Unsplash obliga a fer hotlinking; la resta es copien en local. */
    public function isHotlinked(): bool
    {
        return $this->provider === 'unsplash';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            (string) $a['provider'], (string) $a['id'], (string) $a['imageUrl'], (int) $a['width'], (int) $a['height'],
            (string) $a['title'], (string) ($a['description'] ?? ''), array_values(array_map('strval', (array) ($a['tags'] ?? []))),
            $a['author'] ?? null, $a['authorUrl'] ?? null, $a['license'] ?? null, $a['licenseUrl'] ?? null,
            $a['sourceUrl'] ?? null, $a['downloadLocation'] ?? null,
        );
    }
}
