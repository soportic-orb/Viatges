<?php

declare(strict_types=1);

namespace App\Services\Family;

use App\Services\Providers\CallContext;
use App\Services\Travel\TravelData;

/**
 * Coordenades de la població de sortida de la família. Només s'envia el text de la població al
 * geocodificador (cap altra dada) i la resposta passa per la memòria cau compartida.
 */
final class OriginLocator
{
    public function __construct(private readonly TravelData $travel = new TravelData())
    {
    }

    /** Les famílies surten d'Espanya (les rutes, els carburants i els peatges es calculen des d'aquí). */
    public const COUNTRY = 'ES';

    /**
     * @return array{lat: ?float, lon: ?float, label: ?string, estimate: bool} `estimate` indica que el
     *         proveïdor no ha respost (quota o error) i que val la pena tornar-ho a provar més endavant.
     */
    public function locate(string $place, CallContext $ctx): array
    {
        $result = $this->travel->geocode($place, $ctx, self::COUNTRY);
        $first = $result->data['results'][0] ?? null;
        if (!is_array($first) || !isset($first['lat'], $first['lon'])) {
            return ['lat' => null, 'lon' => null, 'label' => null, 'estimate' => $result->isEstimate];
        }
        $label = trim((string) ($first['label'] ?? ''));
        return ['lat' => (float) $first['lat'], 'lon' => (float) $first['lon'],
            'label' => $label !== '' ? mb_substr($label, 0, 190) : null, 'estimate' => false];
    }
}
