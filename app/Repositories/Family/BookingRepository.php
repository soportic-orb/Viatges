<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/** Reserves d'hotels i vols de la família activa (0.18.0). */
final class BookingRepository extends FamilyScopedRepository
{
    public const OPEN = ['pending_payment', 'confirmed'];

    protected string $table = 'bookings';
    protected array $columns = [
        'proposal_id', 'kind', 'status', 'title', 'starts_on', 'ends_on', 'provider', 'sandbox', 'prebook_id',
        'transaction_id', 'payment_secret', 'provider_booking_id', 'confirmation_code', 'amount_cents', 'currency',
        'refund_cents', 'cancel_fee_cents', 'free_cancel_until', 'details', 'error', 'created_by', 'confirmed_at',
        'cancelled_at',
    ];
    protected string $orderBy = 'starts_on DESC, id DESC';

    /**
     * Historial: primer les reserves de viatges que encara han de venir, després les passades.
     * Les que no s'han arribat a pagar (anul·lades) no hi surten.
     *
     * @return array{upcoming: list<array<string, mixed>>, past: list<array<string, mixed>>}
     */
    public function history(): array
    {
        // Les que no s'han pagat en dos dies es donen per anul·lades i se n'esborren les dades xifrades.
        Db::query(
            "UPDATE bookings SET status = 'abandoned', payment_secret = NULL, details = JSON_REMOVE(details, '$.holder_sealed')
             WHERE family_id = ? AND status = 'pending_payment' AND created_at < UTC_TIMESTAMP() - INTERVAL 2 DAY",
            [$this->familyId()]
        );
        $rows = Db::all(
            "SELECT * FROM bookings WHERE family_id = ?
               AND status <> 'abandoned'
             ORDER BY starts_on, id",
            [$this->familyId()]
        );
        $today = date('Y-m-d');
        $out = ['upcoming' => [], 'past' => []];
        foreach ($rows as $r) {
            $end = (string) ($r['ends_on'] ?? $r['starts_on']);
            if ($end >= $today) {
                $out['upcoming'][] = $r;
            } else {
                array_unshift($out['past'], $r);
            }
        }
        return $out;
    }

    /**
     * Reclama la reserva per confirmar-la (pending_payment → processing) de manera atòmica: només una de
     * dues tornades simultànies del pagament ho aconsegueix, i així no es reserva dues vegades.
     */
    public function claimForPayment(int $id): bool
    {
        return Db::query(
            "UPDATE bookings SET status = 'processing' WHERE id = ? AND family_id = ? AND status = 'pending_payment'",
            [$id, $this->familyId()]
        )->rowCount() > 0;
    }

    /** @return list<array<string, mixed>> Reserves confirmades o pendents d'una proposta */
    public function forProposal(int $proposalId): array
    {
        return Db::all(
            "SELECT * FROM bookings WHERE family_id = ? AND proposal_id = ? AND status IN ('pending_payment', 'confirmed')
             ORDER BY id",
            [$this->familyId(), $proposalId]
        );
    }
}
