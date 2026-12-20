<?php

declare(strict_types=1);

namespace App\Providers\Ai;

interface AiClient
{
    public function name(): string;

    /** @throws \App\Providers\ProviderException */
    public function complete(AiRequest $request): AiResponse;
}
