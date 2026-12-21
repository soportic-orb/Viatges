<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/**
 * Viatges fets per la família activa (des d'una proposta o afegits a mà), amb valoració.
 */
final class TripDoneRepository extends FamilyScopedRepository
{
    protected string $table = 'trips_done';
    protected array $columns = ['destination_key', 'destination_name', 'starts_on', 'ends_on', 'proposal_id', 'rating', 'note', 'created_by'];
    protected string $orderBy = 'starts_on DESC, id DESC';

    public function forProposal(int $proposalId): ?array
    {
        return Db::first('SELECT * FROM trips_done WHERE family_id = ? AND proposal_id = ?', [$this->familyId(), $proposalId]);
    }

    /** @return array<int, true> proposal_id => cert */
    public function proposalIds(): array
    {
        $out = [];
        foreach (Db::all('SELECT proposal_id FROM trips_done WHERE family_id = ? AND proposal_id IS NOT NULL', [$this->familyId()]) as $r) {
            $out[(int) $r['proposal_id']] = true;
        }
        return $out;
    }

    /**
     * Per a la descoberta del motor: els viatges ben valorats (o sense valorar) compten com a gustos
     * i els mal valorats (1–2 estrelles), com a destinacions a evitar.
     *
     * @return array{liked: list<array{key: string, name: string}>, avoid: list<array{key: string, name: string}>}
     */
    public function history(int $limit = 40): array
    {
        $out = ['liked' => [], 'avoid' => []];
        foreach (Db::all('SELECT destination_key, destination_name, rating FROM trips_done WHERE family_id = ? ORDER BY starts_on DESC, id DESC LIMIT '
            . max(1, min(200, $limit)), [$this->familyId()]) as $r) {
            $bucket = $r['rating'] !== null && (int) $r['rating'] <= 2 ? 'avoid' : 'liked';
            $out[$bucket][] = ['key' => (string) $r['destination_key'], 'name' => (string) $r['destination_name']];
        }
        return $out;
    }

    /**
     * Valoracions per a l'assistent (FamilyFeedback): destinació, tema de la proposta, estrelles i nota.
     *
     * @return list<array{destination_name: string, rating: ?int, note: ?string, proposal_id: ?int, theme: ?string}>
     */
    public function feedbackRows(int $limit = 20): array
    {
        return Db::all(
            'SELECT t.destination_name, t.rating, t.note, t.proposal_id, p.theme FROM trips_done t
             LEFT JOIN proposals p ON p.id = t.proposal_id AND p.family_id = t.family_id
             WHERE t.family_id = ? AND (t.rating IS NOT NULL OR t.note IS NOT NULL)
             ORDER BY t.starts_on DESC, t.id DESC LIMIT ' . max(1, min(100, $limit)),
            [$this->familyId()]
        );
    }
}
