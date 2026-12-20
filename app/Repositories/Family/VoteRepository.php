<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/**
 * Vots dels membres de la família sobre les propostes (+1 / −1, un per persona).
 */
final class VoteRepository extends FamilyScopedRepository
{
    protected string $table = 'votes';
    protected array $columns = ['proposal_id', 'user_id', 'value'];

    /** Vota; tornar a fer el mateix vot el retira. Retorna el vot resultant (0 = cap). */
    public function toggle(int $proposalId, int $userId, int $value): int
    {
        $current = Db::first('SELECT id, value FROM votes WHERE family_id = ? AND proposal_id = ? AND user_id = ?', [$this->familyId(), $proposalId, $userId]);
        if ($current !== null && (int) $current['value'] === $value) {
            $this->delete((int) $current['id']);
            return 0;
        }
        Db::query(
            'INSERT INTO votes (family_id, proposal_id, user_id, value) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$this->familyId(), $proposalId, $userId, $value]
        );
        return $value;
    }

    /**
     * Recompte per proposta i vot de l'usuari.
     *
     * @param list<int> $proposalIds
     * @return array<int, array{up: int, down: int, mine: int}>
     */
    public function summary(array $proposalIds, int $userId): array
    {
        $proposalIds = array_values(array_unique(array_map('intval', $proposalIds)));
        if ($proposalIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($proposalIds), '?'));
        $out = [];
        foreach ($proposalIds as $id) {
            $out[$id] = ['up' => 0, 'down' => 0, 'mine' => 0];
        }
        foreach (Db::all("SELECT proposal_id, user_id, value FROM votes WHERE family_id = ? AND proposal_id IN ({$in})", array_merge([$this->familyId()], $proposalIds)) as $v) {
            $id = (int) $v['proposal_id'];
            $out[$id][(int) $v['value'] > 0 ? 'up' : 'down']++;
            if ((int) $v['user_id'] === $userId) {
                $out[$id]['mine'] = (int) $v['value'];
            }
        }
        return $out;
    }
}
