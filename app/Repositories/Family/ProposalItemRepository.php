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

    public function deleteKind(int $proposalId, string $kind): void
    {
        Db::query('DELETE FROM proposal_items WHERE family_id = ? AND proposal_id = ? AND kind = ?', [$this->familyId(), $proposalId, $kind]);
    }
}
