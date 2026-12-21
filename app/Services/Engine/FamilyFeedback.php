<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Repositories\Family\TripDoneRepository;
use App\Repositories\Family\VoteRepository;

/**
 * Valoracions de la família per a la descoberta de Claude (0.10.0): les propostes fetes amb estrelles
 * i nota (netejada amb NoteSanitizer) i les que han agradat o no (vots). Claude les fa servir per saber
 * si pot proposar destinacions o plans semblants. Cap nom ni dada personal: només destinació, tema,
 * puntuació i text netejat.
 */
final class FamilyFeedback
{
    public function __construct(private readonly ?NoteSanitizer $sanitizer = null)
    {
    }

    /**
     * @return list<array{destination: string, theme: string, rating: ?int, note: string, liked: ?bool}>
     */
    public function forAi(int $limit = 20): array
    {
        $sanitizer = $this->sanitizer ?? new NoteSanitizer();
        $out = [];
        $seen = [];
        $done = (new TripDoneRepository())->feedbackRows($limit);
        foreach ($done as $r) {
            $out[] = [
                'destination' => (string) $r['destination_name'],
                'theme' => (string) ($r['theme'] ?? ''),
                'rating' => $r['rating'] !== null ? (int) $r['rating'] : null,
                'note' => $r['note'] !== null ? $sanitizer->clean((string) $r['note']) : '',
                'liked' => null,
            ];
            if ($r['proposal_id'] !== null) {
                $seen[(int) $r['proposal_id']] = true;
            }
        }
        // «M'agrada» / «No m'agrada»: el balanç dels vots de la família per proposta.
        $votes = (new VoteRepository())->netByProposal($limit);
        foreach ($votes as $r) {
            if (isset($seen[(int) $r['id']]) || count($out) >= $limit) {
                continue;
            }
            $out[] = [
                'destination' => (string) $r['destination_name'],
                'theme' => (string) ($r['theme'] ?? ''),
                'rating' => null,
                'note' => '',
                'liked' => (int) $r['net'] > 0,
            ];
        }
        return array_slice($out, 0, $limit);
    }
}
