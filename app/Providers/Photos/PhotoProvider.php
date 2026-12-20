<?php

declare(strict_types=1);

namespace App\Providers\Photos;

use App\Providers\Provider;

interface PhotoProvider extends Provider
{
    /** @return list<PhotoCandidate> @throws \App\Providers\ProviderException */
    public function search(string $query, int $limit): array;
}
