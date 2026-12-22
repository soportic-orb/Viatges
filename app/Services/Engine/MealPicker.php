<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\FamilyContext;
use App\Providers\Places\PlacesQuery;
use App\Repositories\Family\ProposalItemRepository;
use App\Repositories\Family\ProposalRepository;
use App\Services\Providers\CallContext;
use App\Services\Queue\Queue;
use App\Services\Travel\TravelData;

/**
 * On dinar i on sopar de cada dia del pla (0.13.0), triat pel servidor i no per Claude: els restaurants
 * d'OpenStreetMap més propers a les parades del dia. Per dinar, a prop de les parades del matí; per sopar,
 * de l'última parada (o de l'allotjament). Si no n'hi ha prou a prop, s'amplia el radi. Cada consulta
 * passa per la memòria cau compartida (30 dies), amb el punt arrodonit perquè dies i famílies la comparteixin.
 */
final class MealPicker
{
    /** Radis que es proven en ordre fins a trobar-ne prou. */
    public const RADII_M = [1200, 3000, 8000];
    public const PER_MEAL = 2;
    private const MIN_FOUND = 3;
    private const LIMIT = 40;

    public const JOB = 'engine.meals';

    /** Si el proveïdor ha fallat una vegada, no s'hi torna a insistir en aquesta execució. */
    private bool $down = false;

    public function __construct(private readonly TravelData $travel = new TravelData())
    {
    }

    /**
     * Cert si algun dia del pla no té on menjar i avui encara no s'ha buscat (plans anteriors a 0.13.0
     * o dies en què el proveïdor no responia).
     *
     * @param list<array<string, mixed>> $days Línies «day» amb `data` descodificat
     */
    public static function missing(array $days): bool
    {
        foreach ($days as $day) {
            if (self::dayMissing((array) ($day['data'] ?? []))) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, mixed> $data */
    private static function dayMissing(array $data): bool
    {
        return (array) ($data['lunch'] ?? []) === [] && (array) ($data['dinner'] ?? []) === []
            && ($data['meals_checked_on'] ?? null) !== self::today();
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    }

    /**
     * Encua la cerca d'on menjar d'un pla ja compost si li falta (com a molt un cop al dia per proposta).
     *
     * @param array<string, mixed> $proposal
     * @param list<array<string, mixed>> $days
     */
    public static function requestIfMissing(array $proposal, array $days): bool
    {
        $composition = json_decode((string) ($proposal['composition'] ?? 'null'), true);
        if ($proposal['compose_status'] !== 'done' || !is_array($composition) || !self::missing($days)
            || ($composition['meals_requested_on'] ?? null) === self::today()) {
            return false;
        }
        $composition['meals_requested_on'] = self::today();
        (new ProposalRepository())->update((int) $proposal['id'], ['composition' => $composition]);
        $familyId = FamilyContext::require()->familyId;
        Queue::push(self::JOB, ['proposal_id' => (int) $proposal['id'], 'family_id' => $familyId], $familyId, 1, 0, 6);
        return true;
    }

    /** Busca on menjar per als dies que no en tenen (feina del worker). Retorna quants dies s'han completat. */
    public function fillProposal(int $proposalId): int
    {
        $proposal = (new ProposalRepository())->find($proposalId);
        if ($proposal === null || $proposal['lat'] === null || $proposal['lon'] === null) {
            return 0;
        }
        $items = new ProposalItemRepository();
        $ctx = new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_PROPOSAL);
        $center = ['lat' => (float) $proposal['lat'], 'lon' => (float) $proposal['lon']];
        $filled = 0;
        foreach ($items->forProposal($proposalId) as $item) {
            if ($item['kind'] !== 'day' || !self::dayMissing($item['data'])) {
                continue;
            }
            $data = self::withMeals($item['data'], $this->forDay($item['data'], $center, $ctx));
            $items->update((int) $item['id'], ['data' => $data]);
            $filled += $data['lunch'] !== [] || $data['dinner'] !== [] ? 1 : 0;
        }
        return $filled;
    }

    /**
     * Desa a les dades d'un dia el resultat de la cerca. Si el proveïdor no ha respost, no es marca com a
     * cercat i es tornarà a provar.
     *
     * @param array<string, mixed> $data
     * @param array{lunch: list<array<string, mixed>>, dinner: list<array<string, mixed>>, anchors: array<string, mixed>, fetched: bool} $meals
     * @return array<string, mixed>
     */
    public static function withMeals(array $data, array $meals): array
    {
        $data['lunch'] = $meals['lunch'];
        $data['dinner'] = $meals['dinner'];
        $data['meal_anchors'] = $meals['anchors'];
        if ($meals['fetched']) {
            $data['meals_checked_on'] = self::today();
        } else {
            unset($data['meals_checked_on']);
        }
        return $data;
    }

    /**
     * @param array<string, mixed> $day Dades d'una línia «day» (franges amb parades)
     * @param array{lat: float, lon: float} $fallback Centre de la destinació
     * @return array{lunch: list<array<string, mixed>>, dinner: list<array<string, mixed>>,
     *     anchors: array{lunch: array{lat: float, lon: float}, dinner: array{lat: float, lon: float}}, fetched: bool}
     */
    public function forDay(array $day, array $fallback, CallContext $ctx): array
    {
        $anchors = self::anchors($day, $fallback);
        $fetched = true;
        $lunch = $this->nearby($anchors['lunch'], $ctx, $fetched);
        $lunch = self::pick($lunch, []);
        $dinnerCandidates = $this->nearby($anchors['dinner'], $ctx, $fetched);
        $dinner = self::pick($dinnerCandidates, array_column($lunch, 'name'));
        return ['lunch' => $lunch, 'dinner' => $dinner, 'anchors' => $anchors, 'fetched' => $fetched];
    }

    /**
     * Punts de referència: dinar al voltant de les parades del matí (o de les primeres), sopar a l'última.
     *
     * @param array<string, mixed> $day
     * @param array{lat: float, lon: float} $fallback
     * @return array{lunch: array{lat: float, lon: float}, dinner: array{lat: float, lon: float}}
     */
    public static function anchors(array $day, array $fallback): array
    {
        $morning = [];
        $all = [];
        foreach ((array) ($day['slots'] ?? []) as $slot) {
            foreach ((array) ($slot['stops'] ?? []) as $stop) {
                $place = (array) ($stop['place'] ?? []);
                if (!isset($place['lat'], $place['lon'])) {
                    continue;
                }
                $point = ['lat' => (float) $place['lat'], 'lon' => (float) $place['lon']];
                $all[] = $point;
                if (($slot['part'] ?? '') === 'morning') {
                    $morning[] = $point;
                }
            }
        }
        $center = static function (array $points) use ($fallback): array {
            if ($points === []) {
                return $fallback;
            }
            return ['lat' => array_sum(array_column($points, 'lat')) / count($points), 'lon' => array_sum(array_column($points, 'lon')) / count($points)];
        };
        return [
            'lunch' => $center($morning !== [] ? $morning : array_slice($all, 0, 2)),
            'dinner' => $all !== [] ? $all[count($all) - 1] : $fallback,
        ];
    }

    /**
     * Restaurants i cafeteries al voltant d'un punt, del més proper al més llunyà.
     *
     * @param array{lat: float, lon: float} $point
     * @return list<array<string, mixed>>
     */
    private function nearby(array $point, CallContext $ctx, bool &$fetched): array
    {
        // ~100 m: dies i famílies que passen pel mateix lloc reaprofiten la consulta.
        $lat = round($point['lat'], 3);
        $lon = round($point['lon'], 3);
        $found = [];
        foreach (self::RADII_M as $radius) {
            $result = $this->down ? null : $this->travel->places(new PlacesQuery($lat, $lon, $radius, ['restaurant', 'cafe'], self::LIMIT), $ctx);
            if ($result === null || !$result->hasData()) {
                $this->down = true;
                $fetched = false;
                return [];
            }
            $found = [];
            foreach ((array) ($result->data['places'] ?? []) as $place) {
                if (!isset($place['lat'], $place['lon'], $place['name']) || !in_array($place['category'] ?? '', ['restaurant', 'cafe'], true)) {
                    continue;
                }
                $found[] = self::snapshot($place, $point);
            }
            if (count(array_filter($found, static fn (array $f): bool => $f['type'] === 'restaurant')) >= self::MIN_FOUND) {
                break;
            }
        }
        usort($found, static fn (array $a, array $b): int => $a['distance_m'] <=> $b['distance_m']);
        return $found;
    }

    /**
     * Els més propers, restaurants abans que cafeteries, sense repetir els d'un altre àpat del dia.
     *
     * @param list<array<string, mixed>> $candidates Ordenats per distància
     * @param list<string> $exclude Noms ja triats
     * @return list<array<string, mixed>>
     */
    public static function pick(array $candidates, array $exclude): array
    {
        $exclude = array_map('mb_strtolower', $exclude);
        $usable = array_values(array_filter($candidates, static fn (array $c): bool => !in_array(mb_strtolower((string) $c['name']), $exclude, true)));
        usort($usable, static fn (array $a, array $b): int => [$a['type'] !== 'restaurant', $a['distance_m']] <=> [$b['type'] !== 'restaurant', $b['distance_m']]);
        $out = [];
        $names = [];
        foreach ($usable as $c) {
            $key = mb_strtolower((string) $c['name']);
            if (isset($names[$key])) {
                continue;
            }
            $names[$key] = true;
            $out[] = $c;
            if (count($out) >= self::PER_MEAL) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $place Lloc normalitzat del proveïdor
     * @param array{lat: float, lon: float} $from
     * @return array<string, mixed> Mateix format que els llocs del pla (PlanPlaces)
     */
    private static function snapshot(array $place, array $from): array
    {
        $url = $place['website'] ?? null;
        $ref = (string) ($place['osm_id'] ?? '');
        return [
            'group' => 'food',
            'type' => (string) $place['category'],
            'name' => mb_substr((string) $place['name'], 0, 190),
            'lat' => round((float) $place['lat'], 6),
            'lon' => round((float) $place['lon'], 6),
            'distance_m' => (int) round(PlanPlaces::haversine($from['lat'], $from['lon'], (float) $place['lat'], (float) $place['lon'])),
            'url' => is_string($url) && preg_match('#^https?://[^\s<>"]+$#i', $url) ? mb_substr($url, 0, 500) : null,
            'osm_ref' => preg_match('#^(node|way|relation)/\d+$#', $ref) ? $ref : null,
            'opening_hours' => isset($place['opening_hours']) ? mb_substr((string) $place['opening_hours'], 0, 255) : null,
            'cuisine' => isset($place['cuisine']) ? mb_substr((string) $place['cuisine'], 0, 80) : null,
        ];
    }
}
