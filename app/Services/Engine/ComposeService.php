<?php

declare(strict_types=1);

namespace App\Services\Engine;

use App\Core\Config;
use App\Core\Db;
use App\Core\FamilyContext;
use App\Repositories\Family\PreferencesRepository;
use App\Repositories\Family\ProposalItemRepository;
use App\Repositories\Family\ProposalRepository;
use App\Services\Ai\AiService;
use App\Services\Providers\CallContext;
use App\Services\Queue\Queue;
use DateTimeImmutable;

/**
 * Composició del pla d'una proposta amb Claude (Sonnet; Opus per a rutes de diverses etapes si
 * està activat). Només es fa en obrir el detall. Claude rep les activitats i els allotjaments amb
 * identificadors curts; l'esquema de la crida n'enumera els vàlids i el servidor rebutja qualsevol
 * identificador inexistent (la sortida no és vàlida → un reintent → error controlat).
 */
final class ComposeService
{
    public function __construct(
        private readonly ProposalRepository $proposals = new ProposalRepository(),
        private readonly ProposalItemRepository $items = new ProposalItemRepository(),
        private readonly AiService $ai = new AiService(),
        private readonly MealPicker $meals = new MealPicker(),
    ) {
    }

    /** Encua la composició si encara no s'ha fet (o si va fallar). Retorna l'estat resultant. */
    public function request(int $proposalId): ?string
    {
        $p = $this->proposals->find($proposalId);
        if ($p === null) {
            return null;
        }
        $outdated = $p['compose_status'] === 'done' && !self::isDetailed(self::decode($p['composition'] ?? null));
        if ($p['compose_status'] === 'pending' || ($p['compose_status'] === 'done' && !$outdated)) {
            return (string) $p['compose_status'];
        }
        $familyId = FamilyContext::require()->familyId;
        $this->proposals->update($proposalId, ['compose_status' => 'pending']);
        Queue::push('engine.compose', ['proposal_id' => $proposalId, 'family_id' => $familyId], $familyId, 1, 0, 6);
        return 'pending';
    }

    /**
     * Entrada anònima per a Claude, amb els llocs reals de la destinació (activitats, punts d'interès i
     * on menjar) i la correspondència dels identificadors curts.
     *
     * @return array{input: array<string, mixed>, places: array<string, array<string, mixed>>, lodgings: array<string, int>,
     *     activity_items: array<int, int>, stages: int}
     */
    public function input(array $proposal, ?PlanPlaces $planPlaces = null): array
    {
        $start = new DateTimeImmutable((string) $proposal['starts_on']);
        $end = new DateTimeImmutable((string) $proposal['ends_on']);
        $prefs = (new PreferencesRepository())->current();
        $travellers = EngineProfile::travellers($start);
        $lodgs = [];
        $lodgings = [];
        $activityItems = [];
        $transport = null;
        foreach ($this->items->forProposal((int) $proposal['id']) as $item) {
            $d = $item['data'];
            if ($item['kind'] === 'activity' && isset($d['activity_id'])) {
                $activityItems[(int) $d['activity_id']] = (int) $item['id'];
            } elseif ($item['kind'] === 'lodging') {
                $id = 'h' . (count($lodgs) + 1);
                $lodgs[$id] = (int) $item['id'];
                $lodgings[] = ['id' => $id, 'name' => $item['title'], 'type' => $d['kind'] ?? null, 'rating' => $d['rating'] ?? null,
                    'stars' => $d['stars'] ?? null, 'free_cancellation' => $d['free_cancellation'] ?? null];
            } elseif ($item['kind'] === 'transport') {
                $transport = ['mode' => $d['mode'] ?? $proposal['transport_mode'], 'minutes' => $d['minutes'] ?? null, 'stages' => $d['stages'] ?? 1];
            }
        }
        $places = [];
        if ($proposal['lat'] !== null && $proposal['lon'] !== null) {
            $ctx = new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_PROPOSAL);
            $places = ($planPlaces ?? new PlanPlaces())->gather((float) $proposal['lat'], (float) $proposal['lon'],
                array_map('intval', (array) ($travellers['children_ages'] ?? [])), $prefs['child_effort_level'] ?? null,
                array_values((array) $prefs['child_interests']), $ctx)['places'];
        }
        $input = [
            // El tema diferencial (si n'hi ha) és el fil del pla: p. ex. «Tarraco romana».
            'destination' => ['name' => $proposal['destination_name'], 'country' => $proposal['country'], 'theme' => (string) ($proposal['theme'] ?? '')],
            'kind' => $proposal['kind'],
            'starts_on' => $start->format('Y-m-d'),
            'ends_on' => $end->format('Y-m-d'),
            'days_count' => (int) $start->diff($end)->days + 1,
            'month' => (int) $start->format('n'),
            'season' => Season::name($start, $proposal['lat'] !== null ? (float) $proposal['lat'] : null),
            'daylight' => Season::daylight($start, $proposal['lat'] !== null ? (float) $proposal['lat'] : null,
                $proposal['lon'] !== null ? (float) $proposal['lon'] : null),
            'travellers' => $travellers,
            'child_effort_level' => $prefs['child_effort_level'] ?? null,
            'child_effort_max_minutes' => $prefs['child_effort_max_minutes'] !== null ? (int) $prefs['child_effort_max_minutes'] : null,
            'child_interests' => array_values((array) $prefs['child_interests']),
            'transport' => $transport,
            'lodgings' => $lodgings,
        ] + PlanPlaces::forPrompt($places);
        return ['input' => $input, 'places' => $places, 'lodgings' => $lodgs, 'activity_items' => $activityItems,
            'stages' => (int) ($transport['stages'] ?? 1)];
    }

    /**
     * Esquema de la crida: només admet els identificadors de l'entrada (parades: activitats i punts
     * d'interès; àpats: on menjar; passeig: punts d'interès) i tants dies com en té el viatge.
     *
     * @param list<string> $placeIds Identificadors curts (a*, p*, r*)
     * @param list<string> $lodgingIds
     */
    public static function schemaFor(array $placeIds, array $lodgingIds, int $days): array
    {
        $schema = AiService::schema('compose_plan');
        $byPrefix = static fn (array $prefixes): array => array_values(array_filter($placeIds,
            static fn (string $id): bool => in_array($id[0] ?? '', $prefixes, true)));
        $stops = $byPrefix(['a', 'p']);
        $food = $byPrefix(['r']);
        $sights = $byPrefix(['p']);

        $day = &$schema['properties']['days'];
        $day['minItems'] = $days;
        $day['maxItems'] = $days;
        $day['items']['properties']['day_number']['maximum'] = $days;
        $stop = &$day['items']['properties']['slots']['items']['properties']['stops'];
        if ($stops !== []) {
            $stop['items']['properties']['place_id']['enum'] = $stops;
        } else {
            $stop['minItems'] = 0;
            $stop['maxItems'] = 0;
        }
        unset($stop);
        foreach (['lunch_ids', 'dinner_ids'] as $meal) {
            if ($food !== []) {
                $day['items']['properties'][$meal]['items']['enum'] = $food;
            } else {
                $day['items']['properties'][$meal]['maxItems'] = 0;
            }
        }
        unset($day);
        if ($sights !== []) {
            $schema['properties']['walk']['properties']['point_ids']['items']['enum'] = $sights;
        } else {
            $schema['properties']['walk']['properties']['point_ids']['maxItems'] = 0;
        }
        $schema['properties']['lodging']['properties']['lodging_id']['enum'] = array_merge(array_values($lodgingIds), [null]);
        return $schema;
    }

    /** Fa la composició (feina del worker). Cert si s'ha pogut compondre. */
    public function compose(int $proposalId): bool
    {
        $p = $this->proposals->find($proposalId);
        if ($p === null || ($p['compose_status'] === 'done' && self::isDetailed(self::decode($p['composition'] ?? null)))) {
            return $p !== null;
        }
        $built = $this->input($p);
        $days = (int) $built['input']['days_count'];
        $options = ['schema' => self::schemaFor(array_keys($built['places']), array_keys($built['lodgings']), $days)];
        if ($built['stages'] > 1 && Config::get('engine.deep_for_multi_stage', false)) {
            $options['model'] = 'deep';
        }
        $ctx = new CallContext(FamilyContext::require()->familyId, CallContext::PURPOSE_PROPOSAL);
        $result = $this->ai->run('compose_plan', $built['input'], $ctx, $options);
        if (!$result->ok) {
            $this->proposals->update($proposalId, ['compose_status' => 'failed']);
            return false;
        }

        $data = $result->data;
        $lodgingItem = $data['lodging']['lodging_id'] !== null ? $built['lodgings'][$data['lodging']['lodging_id']] : null;
        $places = $built['places'];
        $resolve = static fn (array $ids): array => array_values(array_filter(array_map(
            static fn (string $id): ?array => isset($places[$id]) ? ['id' => $id] + $places[$id] : null,
            array_values(array_unique($ids))
        )));
        $walkPoints = $resolve((array) ($data['walk']['point_ids'] ?? []));
        $days = $data['days'];
        usort($days, static fn (array $a, array $b): int => $a['day_number'] <=> $b['day_number']);
        $rows = [];
        $center = ['lat' => (float) $p['lat'], 'lon' => (float) $p['lon']];
        foreach ($days as $pos => $day) {
            $slots = [];
            $catalogIds = [];
            foreach (self::orderedSlots((array) $day['slots']) as $slot) {
                $stops = [];
                foreach ((array) $slot['stops'] as $stop) {
                    $place = $resolve([(string) $stop['place_id']])[0] ?? null;
                    if ($place === null) {
                        continue;
                    }
                    if (isset($place['activity_id'])) {
                        $catalogIds[] = (int) $place['activity_id'];
                    }
                    $stops[] = ['place' => $place, 'time' => self::time((string) $stop['time']),
                        'duration_min' => (int) $stop['duration_min'], 'why' => (string) $stop['why'], 'why_es' => (string) $stop['why_es']];
                }
                if ($stops !== []) {
                    $slots[] = ['part' => $slot['part'], 'stops' => $stops];
                }
            }
            $dayData = ['summary' => $day['summary'], 'pace' => $day['pace'],
                'title_es' => mb_substr((string) ($day['title_es'] ?? ''), 0, 190), 'summary_es' => $day['summary_es'] ?? null,
                'slots' => $slots,
                // Compatibilitat amb la vista compartida: activitats de la proposta que surten al dia.
                'activity_item_ids' => array_values(array_filter(array_map(
                    static fn (int $id): ?int => $built['activity_items'][$id] ?? null, array_values(array_unique($catalogIds))
                )))];
            // On dinar i on sopar: els tria el servidor a prop de les parades del dia (no Claude).
            $dayData = MealPicker::withMeals($dayData, $p['lat'] !== null && $p['lon'] !== null
                ? $this->meals->forDay($dayData, $center, $ctx)
                : ['lunch' => [], 'dinner' => [], 'anchors' => ['lunch' => $center, 'dinner' => $center], 'fetched' => false]);
            $rows[] = [
                'proposal_id' => $proposalId, 'kind' => 'day', 'position' => $pos, 'day_number' => (int) $day['day_number'],
                'title' => mb_substr((string) $day['title'], 0, 190),
                'data' => $dayData,
                'price_kind' => 'estimated',
            ];
        }
        Db::transaction(function () use ($proposalId, $data, $lodgingItem, $result, $walkPoints, $rows): void {
            $this->items->deleteKind($proposalId, 'day');
            foreach ($rows as $row) {
                $this->items->insert($row);
            }
            $this->proposals->update($proposalId, [
                'composition' => [
                    'version' => 2,
                    'why' => $data['why'],
                    'why_es' => $data['why_es'] ?? null,
                    'walk' => $walkPoints === [] ? null : [
                        'title' => (string) $data['walk']['title'], 'title_es' => (string) $data['walk']['title_es'],
                        'intro' => (string) $data['walk']['intro'], 'intro_es' => (string) $data['walk']['intro_es'],
                        'points' => $walkPoints,
                        'distance_m' => PlanPlaces::walkDistance($walkPoints),
                    ],
                    'lodging' => ['item_id' => $lodgingItem, 'reason' => $data['lodging']['reason'], 'reason_es' => $data['lodging']['reason_es'] ?? null],
                    'tips' => $data['tips'],
                    'tips_es' => $data['tips_es'] ?? null,
                    'model' => $result->model,
                    'prompt_version' => sha1(AiService::prompt('compose_plan')),
                ],
                'compose_status' => 'done',
                'composed_at' => gmdate('Y-m-d H:i:s'),
            ]);
        });
        return true;
    }

    /** Matí, tarda i vespre en aquest ordre, una franja de cada com a màxim. @return list<array<string, mixed>> */
    private static function orderedSlots(array $slots): array
    {
        $order = ['morning' => 0, 'afternoon' => 1, 'evening' => 2];
        $byPart = [];
        foreach ($slots as $slot) {
            $byPart[(string) $slot['part']] ??= $slot;
        }
        uksort($byPart, static fn (string $a, string $b): int => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));
        return array_values($byPart);
    }

    /** Hora orientativa HH:MM, o null si Claude n'ha tornat una de no vàlida. */
    public static function time(string $value): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim($value)) === 1 ? trim($value) : null;
    }

    /** @return array<string, mixed>|null */
    private static function decode(mixed $composition): ?array
    {
        if (is_array($composition)) {
            return $composition;
        }
        $data = is_string($composition) ? json_decode($composition, true) : null;
        return is_array($data) ? $data : null;
    }

    /** Un pla compost abans del format detallat (0.8.0) es pot tornar a preparar. */
    public static function isDetailed(?array $composition): bool
    {
        return (int) ($composition['version'] ?? 1) >= 2;
    }
}
