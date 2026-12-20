<?php

declare(strict_types=1);

namespace App\Providers;

/**
 * Comú a tots els connectors: nom de la font (part de la clau de memòria cau)
 * i compte de quota (api_quotas.provider) al qual s'imputen les crides.
 */
interface Provider
{
    public function source(): string;

    public function quotaProvider(): string;
}
