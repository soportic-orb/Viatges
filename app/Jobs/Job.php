<?php

declare(strict_types=1);

namespace App\Jobs;

/**
 * Una feina de la cua. Retorna un resultat opcional; si llança una excepció, es reintenta.
 */
interface Job
{
    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function handle(int $jobId, array $payload): ?array;

    /** Si és cert, el worker s'atura després d'aquesta feina (p. ex. després d'una OTA el codi ha canviat). */
    public function stopsWorker(): bool;
}
