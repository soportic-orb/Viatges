<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/** Línies d'una proposta (transport, allotjament, activitats, dies). */
final class ProposalItemRepository extends FamilyScopedRepository
{
    protected string $table = 'proposal_items';
    protected array $columns = [
        'proposal_id', 'kind', 'position', 'day_number', 'title', 'data', 'price_cents', 'price_kind', 'consulted_at',
        'booking_url', 'availability_status', 'availability_checked_at',
    ];
    protected string $orderBy = "FIELD(kind, 'transport', 'lodging', 'activity', 'day'), position, id";

    /** @return list<array<string, mixed>> Línies amb `data` descodificat */
    public function forProposal(int $proposalId): array
    {
        return array_map(static function (array $row): array {
            $row['data'] = json_decode((string) ($row['data'] ?? 'null'), true) ?: [];
            return $row;
        }, $this->findBy(['proposal_id' => $proposalId]));
    }

    /**
     * Línies de diverses propostes amb una sola consulta (targetes de llistats).
     *
     * @param list<int> $proposalIds
     * @return array<int, list<array<string, mixed>>> proposal_id => línies amb `data` descodificat
     */
    public function forProposals(array $proposalIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $proposalIds)));
        $out = array_fill_keys($ids, []);
        if ($ids === []) {
            return $out;
        }
        $rows = Db::all(
            'SELECT * FROM proposal_items WHERE family_id = ? AND proposal_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ")
             ORDER BY proposal_id, {$this->orderBy}",
            array_merge([$this->familyId()], $ids)
        );
        foreach ($rows as $row) {
            $row['data'] = json_decode((string) ($row['data'] ?? 'null'), true) ?: [];
            $out[(int) $row['proposal_id']][] = $row;
        }
        return $out;
    }

    public function deleteKind(int $proposalId, string $kind): void
    {
        Db::query('DELETE FROM proposal_items WHERE family_id = ? AND proposal_id = ? AND kind = ?', [$this->familyId(), $proposalId, $kind]);
    }
}
