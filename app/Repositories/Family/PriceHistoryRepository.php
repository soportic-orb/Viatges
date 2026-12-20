<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/**
 * Historial de preus de les propostes de la família activa.
 */
final class PriceHistoryRepository extends FamilyScopedRepository
{
    protected string $table = 'price_history';
    protected array $columns = ['proposal_id', 'item_id', 'price_cents', 'is_estimate', 'is_available', 'checked_at'];

    /** @return list<array{price_cents: int|null, is_estimate: bool, checked_at: string}> Totals d'una proposta, del més antic al més recent */
    /**
     * Com totals(), per a diverses propostes amb una sola consulta.
     *
     * @param list<int> $proposalIds
     * @return array<int, list<array{price_cents: ?int, is_estimate: bool, checked_at: string}>>
     */
    public function totalsMany(array $proposalIds, int $limit = 30): array
    {
        $ids = array_values(array_unique(array_map('intval', $proposalIds)));
        $out = array_fill_keys($ids, []);
        if ($ids === []) {
            return $out;
        }
        $rows = Db::all(
            'SELECT proposal_id, price_cents, is_estimate, checked_at FROM (
                 SELECT proposal_id, price_cents, is_estimate, checked_at,
                        ROW_NUMBER() OVER (PARTITION BY proposal_id ORDER BY checked_at DESC, id DESC) AS rn
                 FROM price_history WHERE family_id = ? AND item_id IS NULL
                 AND proposal_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
             ) h WHERE rn <= ' . max(1, min(365, $limit)) . ' ORDER BY proposal_id, checked_at, rn DESC',
            array_merge([$this->familyId()], $ids)
        );
        foreach ($rows as $r) {
            $out[(int) $r['proposal_id']][] = [
                'price_cents' => $r['price_cents'] !== null ? (int) $r['price_cents'] : null,
                'is_estimate' => (bool) $r['is_estimate'],
                'checked_at' => (string) $r['checked_at'],
            ];
        }
        return $out;
    }

    public function totals(int $proposalId, int $limit = 30): array
    {
        $rows = Db::all(
            'SELECT price_cents, is_estimate, checked_at FROM price_history
             WHERE family_id = ? AND proposal_id = ? AND item_id IS NULL ORDER BY checked_at DESC, id DESC LIMIT ' . max(1, min(365, $limit)),
            [$this->familyId(), $proposalId]
        );
        return array_reverse(array_map(static fn (array $r): array => [
            'price_cents' => $r['price_cents'] !== null ? (int) $r['price_cents'] : null,
            'is_estimate' => (bool) $r['is_estimate'],
            'checked_at' => (string) $r['checked_at'],
        ], $rows));
    }
}
