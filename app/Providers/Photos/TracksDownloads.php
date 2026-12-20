<?php

declare(strict_types=1);

namespace App\Providers\Photos;

/**
 * Proveïdors que demanen notificar l'ús d'una foto (Unsplash: download_location).
 */
interface TracksDownloads
{
    /** @throws \App\Providers\ProviderException */
    public function trackDownload(string $downloadLocation): void;
}
