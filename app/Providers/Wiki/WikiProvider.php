<?php

declare(strict_types=1);

namespace App\Providers\Wiki;

use App\Providers\Provider;

/**
 * Resum d'una destinació. Resposta: {title, extract, url, lang, license, license_url} o
 * {missing: true} si no hi ha article.
 */
interface WikiProvider extends Provider
{
    /** @return array<string, mixed> @throws \App\Providers\ProviderException */
    public function summary(string $title, string $lang): array;
}
