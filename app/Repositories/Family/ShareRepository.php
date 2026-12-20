<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/**
 * Comparticions fetes per la família activa (costat propietari). La lectura des de la família
 * destinatària passa per App\Services\Sharing\SharedAccess.
 */
final class ShareRepository extends FamilyScopedRepository
{
    protected string $table = 'shares';
    protected array $columns = [
        'resource_type', 'proposal_id', 'target_family_id', 'can_view', 'can_clone', 'can_comment',
        'created_by', 'revoked_at', 'revoked_by',
    ];

    /** @return list<array<string, mixed>> Comparticions actives d'una proposta pròpia, amb el nom de la família destinatària */
    public function activeForProposal(int $proposalId): array
    {
        return Db::all(
            "SELECT s.*, COALESCE(NULLIF(f.share_display_name, ''), f.name) AS target_name
             FROM shares s LEFT JOIN families f ON f.id = s.target_family_id
             WHERE s.family_id = ? AND s.proposal_id = ? AND s.revoked_at IS NULL ORDER BY s.id",
            [$this->familyId(), $proposalId]
        );
    }

    /** Compartició activa d'una proposta amb una família (o amb totes si és null). */
    public function activeFor(int $proposalId, ?int $targetFamilyId): ?array
    {
        return Db::first(
            'SELECT * FROM shares WHERE family_id = ? AND proposal_id = ? AND target_family_id <=> ? AND revoked_at IS NULL',
            [$this->familyId(), $proposalId, $targetFamilyId]
        );
    }

    /** @return list<array<string, mixed>> Comparticions actives de la família, amb la proposta i la destinatària */
    public function outgoing(): array
    {
        return Db::all(
            "SELECT s.*, p.destination_name, p.kind, p.starts_on, p.ends_on,
                    COALESCE(NULLIF(f.share_display_name, ''), f.name) AS target_name
             FROM shares s
             JOIN proposals p ON p.id = s.proposal_id AND p.family_id = s.family_id
             LEFT JOIN families f ON f.id = s.target_family_id
             WHERE s.family_id = ? AND s.revoked_at IS NULL ORDER BY s.created_at DESC, s.id DESC",
            [$this->familyId()]
        );
    }

    public function revoke(int $id, ?int $userId): bool
    {
        return Db::query(
            'UPDATE shares SET revoked_at = UTC_TIMESTAMP(), revoked_by = ? WHERE id = ? AND family_id = ? AND revoked_at IS NULL',
            [$userId, $id, $this->familyId()]
        )->rowCount() > 0;
    }
}
