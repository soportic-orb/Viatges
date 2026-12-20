<?php

declare(strict_types=1);

namespace App\Services\Providers;

/**
 * Qui demana una crida i per a què: decideix la quota que s'aplica i com es registra.
 * La família només serveix per a la quota i les estadístiques; mai forma part de la clau de memòria cau.
 */
final class CallContext
{
    public const PURPOSE_PROPOSAL = 'proposal';
    public const PURPOSE_ALERT = 'alert';
    public const PURPOSE_PHOTO = 'photo';
    public const PURPOSE_SYSTEM = 'system';

    public function __construct(
        public readonly ?int $familyId = null,
        public readonly string $purpose = self::PURPOSE_PROPOSAL,
    ) {
    }

    public static function system(): self
    {
        return new self(null, self::PURPOSE_SYSTEM);
    }

    public function isAlert(): bool
    {
        return $this->purpose === self::PURPOSE_ALERT;
    }
}
