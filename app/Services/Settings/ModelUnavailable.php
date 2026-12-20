<?php

declare(strict_types=1);

namespace App\Services\Settings;

/** La clau de Claude és vàlida, però un model configurat no existeix o el compte no hi té accés. */
final class ModelUnavailable extends \RuntimeException
{
    public function __construct(public readonly string $model, public readonly string $env)
    {
        parent::__construct("Model no disponible: {$model}");
    }
}
