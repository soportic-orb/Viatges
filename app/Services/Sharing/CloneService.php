<?php

declare(strict_types=1);

namespace App\Services\Sharing;

use App\Repositories\DestinationRepository;
use App\Services\Engine\Engine;

/**
 * Clona una proposta compartida a la família activa i la recalcula amb les seves dades: una execució
 * del motor amb un sol candidat (la destinació de la proposta), sobre una finestra pròpia. Es tornen a
 * consultar el trajecte des del seu origen, l'allotjament per als seus viatgers i les activitats per a
 * les edats dels seus infants; el pla dia a dia es redacta en obrir la proposta, com qualsevol altra.
 */
final class CloneService
{
    private const REASON = 'Proposta compartida per :family, recalculada amb les vostres dades.';

    public function __construct(
        private readonly Engine $engine = new Engine(),
        private readonly DestinationRepository $destinations = new DestinationRepository(),
    ) {
    }

    /**
     * @param array<string, mixed> $share SharedAccess::find()
     * @param array<string, mixed> $projection SharedAccess::projection()
     * @return int Id de l'execució
     */
    public function start(array $share, array $projection, int $windowId, ?int $userId): int
    {
        $d = $this->destinations->find((string) $projection['destination_key']);
        $candidate = [
            'key' => (string) $projection['destination_key'],
            'name' => (string) $projection['name'],
            'country' => (string) $projection['country'],
            'lat' => (float) ($d['lat'] ?? $projection['lat']),
            'lon' => (float) ($d['lon'] ?? $projection['lon']),
            'airport_iata' => $d['airport_iata'] ?? null,
            'station' => $d['station'] ?? null,
            'landmark' => (string) ($d['landmark_query'] ?? ''),
            'trip_types' => [],
            // Es desa en català i en castellà, com els motius que redacta Claude (reason / reason_es).
            'reason' => mb_substr(\App\Core\Lang::get(self::REASON, ['family' => $projection['owner_name']], 'ca'), 0, 300),
            'reason_es' => mb_substr(\App\Core\Lang::get(self::REASON, ['family' => $projection['owner_name']], 'es'), 0, 300),
        ];
        $runId = $this->engine->startClone($windowId, $userId, $candidate, [
            'share_id' => (int) $share['id'],
            'source_proposal_id' => (int) $share['proposal_id'],
            'origin_family_id' => (int) $share['family_id'],
        ]);
        if ($runId === null) {
            throw new \RuntimeException('Finestra inexistent');
        }
        return $runId;
    }
}
