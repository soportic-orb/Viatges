<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/**
 * Vigilàncies de preu de la família activa (una per usuari i proposta).
 */
final class PriceWatchRepository extends FamilyScopedRepository
{
    protected string $table = 'price_watches';
    protected array $columns = [
        'proposal_id', 'user_id', 'threshold_pct', 'baseline_cents', 'is_active', 'last_checked_at',
        'last_alert_cents', 'last_alert_at', 'unavailable_alerted_at',
    ];

    /**
     * Famílies actives amb alguna vigilància activa. És l'únic accés sense família activa: només retorna
     * identificadors perquè el servei faci la feina de cada família amb FamilyContext::runAs().
     *
     * @return list<int>
     */
    public static function familiesWithActiveWatches(): array
    {
        return array_map('intval', array_column(Db::all(
            'SELECT DISTINCT w.family_id FROM price_watches w JOIN families f ON f.id = w.family_id AND f.is_active = 1
             WHERE w.is_active = 1 ORDER BY w.family_id'
        ), 'family_id'));
    }

    public function forUser(int $proposalId, int $userId): ?array
    {
        return Db::first('SELECT * FROM price_watches WHERE family_id = ? AND proposal_id = ? AND user_id = ?', [$this->familyId(), $proposalId, $userId]);
    }

    /**
     * Vigilàncies d'un usuari per a diverses propostes.
     *
     * @param list<int> $proposalIds
     * @return array<int, array<string, mixed>> proposal_id => vigilància
     */
    public function forUserMany(array $proposalIds, int $userId): array
    {
        $ids = array_values(array_unique(array_map('intval', $proposalIds)));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach (Db::all(
            'SELECT * FROM price_watches WHERE family_id = ? AND user_id = ? AND proposal_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_merge([$this->familyId(), $userId], $ids)
        ) as $row) {
            $out[(int) $row['proposal_id']] = $row;
        }
        return $out;
    }

    /** @return list<array<string, mixed>> Vigilàncies actives d'una proposta, amb el correu de l'usuari */
    public function activeForProposal(int $proposalId): array
    {
        return Db::all(
            'SELECT w.*, u.email, u.name AS user_name, u.locale FROM price_watches w JOIN users u ON u.id = w.user_id AND u.is_active = 1
             WHERE w.family_id = ? AND w.proposal_id = ? AND w.is_active = 1 ORDER BY w.id',
            [$this->familyId(), $proposalId]
        );
    }

    /**
     * Propostes amb vigilància activa i dates futures de la família activa, les més properes primer.
     *
     * @return list<int>
     */
    public function proposalsToCheck(string $today): array
    {
        return array_map('intval', array_column(Db::all(
            "SELECT p.id FROM proposals p
             WHERE p.family_id = ? AND p.status = 'saved' AND p.starts_on > ?
               AND EXISTS (SELECT 1 FROM price_watches w WHERE w.proposal_id = p.id AND w.family_id = p.family_id AND w.is_active = 1)
             ORDER BY p.starts_on, p.id",
            [$this->familyId(), $today]
        ), 'id'));
    }

    /** Desactiva les vigilàncies de viatges que ja han començat o de propostes que ja no són guardades. */
    public function deactivateStale(string $today): int
    {
        return Db::query(
            "UPDATE price_watches w JOIN proposals p ON p.id = w.proposal_id AND p.family_id = w.family_id
             SET w.is_active = 0
             WHERE w.family_id = ? AND w.is_active = 1 AND (p.starts_on <= ? OR p.status <> 'saved')",
            [$this->familyId(), $today]
        )->rowCount();
    }

    /** @return array<int, true> proposal_id => cert, per a les vigilàncies actives de l'usuari */
    public function watchedBy(int $userId): array
    {
        $out = [];
        foreach (Db::all('SELECT proposal_id FROM price_watches WHERE family_id = ? AND user_id = ? AND is_active = 1', [$this->familyId(), $userId]) as $r) {
            $out[(int) $r['proposal_id']] = true;
        }
        return $out;
    }

    /** Proposta moguda a unes altres dates: la vigilància continua des del preu nou. */
    public function rebase(int $proposalId, int $baselineCents): void
    {
        Db::query(
            'UPDATE price_watches SET baseline_cents = ?, last_alert_cents = NULL, last_alert_at = NULL, unavailable_alerted_at = NULL
             WHERE family_id = ? AND proposal_id = ?',
            [$baselineCents, $this->familyId(), $proposalId]
        );
    }
}
