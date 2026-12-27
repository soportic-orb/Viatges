<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Services\Ai\AiService;
use App\Services\Providers\CallContext;
use DateTimeImmutable;

/**
 * Decideix si una proposta encara té sentit en l'època del viatge (0.15.0, refer totes les propostes).
 * Ho fa Claude Haiku amb esquema JSON. Només rep la destinació, el país, el tipus, el tema i les dates
 * (mes, estació i nits), mai cap dada de la família. Si la crida falla, la proposta es manté.
 */
final class SeasonCheck
{
    public const TASK = 'season_check';

    /** @var array<string, bool> Resposta per destinació, tema, tipus i mes (dins d'una mateixa execució) */
    private array $memo = [];

    public function __construct(private readonly AiService $ai = new AiService())
    {
    }

    /**
     * @param array<string, mixed> $p Fila de proposals
     * @return bool|null true: de temporada; false: fora de temporada; null: no se sap (es manté)
     */
    public function inSeason(array $p, CallContext $ctx): ?bool
    {
        $start = new DateTimeImmutable((string) $p['starts_on']);
        $end = new DateTimeImmutable((string) $p['ends_on']);
        $lat = isset($p['lat']) ? (float) $p['lat'] : null;
        $input = [
            'destination' => (string) $p['destination_name'],
            'country' => strtoupper((string) $p['country']),
            'kind' => (string) $p['kind'],
            'theme' => (string) ($p['theme'] ?? ''),
            'month' => (int) $start->format('n'),
            'season' => Season::name($start, $lat),
            'nights' => max(0, (int) $start->diff($end)->days),
        ];
        $key = implode('|', [mb_strtolower($input['destination']), $input['country'], $input['kind'], mb_strtolower($input['theme']), $input['month']]);
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }
        $result = $this->ai->run(self::TASK, $input, $ctx);
        if (!$result->ok || !is_bool($result->data['in_season'] ?? null)) {
            return null; // sense resposta vàlida, no s'esborra res
        }
        return $this->memo[$key] = (bool) $result->data['in_season'];
    }
}
