<?php

declare(strict_types=1);

namespace App\Services\Travel;

use App\Repositories\Family\TravelerRepository;
use App\Services\Family\Age;

/**
 * Viatgers que van a una proposta (0.19.0, «Qui hi va»). `proposals.traveler_ids` és una llista d'ids de la
 * família o NULL (tota la família). Les cerques de vols i hotels, la vigilància de preus i les reserves fan
 * servir aquest grup; el pressupost estimat per l'IA es manté com es va calcular.
 */
final class ProposalTravelers
{
    /**
     * Ids triats que encara existeixen, o null si van tots (o si la tria ja no deixa cap viatger).
     *
     * @param array<string, mixed> $p Fila de proposals
     * @param list<array<string, mixed>>|null $travelers Viatgers de la família (per no tornar-los a llegir)
     * @return list<int>|null
     */
    public static function selectedIds(array $p, ?array $travelers = null): ?array
    {
        $raw = $p['traveler_ids'] ?? null;
        $ids = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($ids)) {
            return null;
        }
        $travelers ??= (new TravelerRepository())->all();
        $existing = array_map(static fn (array $t): int => (int) $t['id'], $travelers);
        $ids = array_values(array_intersect($existing, array_map('intval', $ids)));
        return $ids === [] || count($ids) === count($existing) ? null : $ids;
    }

    /**
     * Viatgers de la proposta (tots, si no s'ha triat).
     *
     * @param array<string, mixed> $p
     * @return list<array<string, mixed>>
     */
    public static function travelers(array $p): array
    {
        $all = (new TravelerRepository())->all();
        $ids = self::selectedIds($p, $all);
        if ($ids === null) {
            return $all;
        }
        return array_values(array_filter($all, static fn (array $t): bool => in_array((int) $t['id'], $ids, true)));
    }

    /**
     * Grup que viatja (adults i edats dels infants el dia de sortida): els triats o, si no se n'ha triat cap,
     * tota la família d'ara (no la de quan es va fer el pla, que pot haver canviat). Null si no hi ha viatgers.
     *
     * @param array<string, mixed> $p
     * @return array{adults: int, children_ages: list<int>, total: int}|null
     */
    public static function group(array $p): ?array
    {
        if (self::travelers($p) === []) {
            return null;
        }
        $at = new \DateTimeImmutable((string) $p['starts_on']);
        $adults = 0;
        $ages = [];
        foreach (self::travelers($p) as $t) {
            if ($t['kind'] === 'child') {
                $ages[] = Age::at((int) $t['birth_month'], (int) $t['birth_year'], $at);
            } else {
                $adults++;
            }
        }
        sort($ages);
        // Sense cap adult no es pot reservar: com a mínim un (igual que el càlcul de tota la família).
        $adults = max(1, $adults);
        return ['adults' => $adults, 'children_ages' => $ages, 'total' => $adults + count($ages)];
    }
}
