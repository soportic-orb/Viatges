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
    ) {
    }

    /** Encua la composició si encara no s'ha fet (o si va fallar). Retorna l'estat resultant. */
    public function request(int $proposalId): ?string
    {
        $p = $this->proposals->find($proposalId);
        if ($p === null) {
            return null;
        }
        if (in_array($p['compose_status'], ['pending', 'done'], true)) {
            return (string) $p['compose_status'];
        }
        $familyId = FamilyContext::require()->familyId;
        $this->proposals->update($proposalId, ['compose_status' => 'pending']);
        Queue::push('engine.compose', ['proposal_id' => $proposalId, 'family_id' => $familyId], $familyId, 1, 0, 6);
        return 'pending';
    }

    /**
     * Entrada anònima per a Claude i correspondència id curt → id de línia.
     *
     * @return array{input: array<string, mixed>, activities: array<string, int>, lodgings: array<string, int>, stages: int}
     */
    public function input(array $proposal): array
    {
        $start = new DateTimeImmutable((string) $proposal['starts_on']);
        $end = new DateTimeImmutable((string) $proposal['ends_on']);
        $prefs = (new PreferencesRepository())->current();
        $acts = [];
        $lodgs = [];
        $activities = [];
        $lodgings = [];
        $transport = null;
        foreach ($this->items->forProposal((int) $proposal['id']) as $item) {
            $d = $item['data'];
            if ($item['kind'] === 'activity') {
                $id = 'a' . (count($acts) + 1);
                $acts[$id] = (int) $item['id'];
                $activities[] = ['id' => $id, 'name' => $item['title'], 'type' => $d['subtype'] ?? null, 'kind' => $d['kind'] ?? null,
                    'duration_min' => $d['duration_min'] ?? null, 'effort' => $d['effort'] ?? null, 'free' => $d['is_free'] ?? null,
                    'opening_hours' => $d['opening_hours'] ?? null];
            } elseif ($item['kind'] === 'lodging') {
                $id = 'h' . (count($lodgs) + 1);
                $lodgs[$id] = (int) $item['id'];
                $lodgings[] = ['id' => $id, 'name' => $item['title'], 'type' => $d['kind'] ?? null, 'rating' => $d['rating'] ?? null,
                    'stars' => $d['stars'] ?? null, 'free_cancellation' => $d['free_cancellation'] ?? null];
            } elseif ($item['kind'] === 'transport') {
                $transport = ['mode' => $d['mode'] ?? $proposal['transport_mode'], 'minutes' => $d['minutes'] ?? null, 'stages' => $d['stages'] ?? 1];
            }
        }
        $input = [
            'destination' => ['name' => $proposal['destination_name'], 'country' => $proposal['country']],
            'kind' => $proposal['kind'],
            'starts_on' => $start->format('Y-m-d'),
            'ends_on' => $end->format('Y-m-d'),
            'days_count' => (int) $start->diff($end)->days + 1,
            'month' => (int) $start->format('n'),
            'travellers' => EngineProfile::travellers($start),
            'child_effort_level' => $prefs['child_effort_level'] ?? null,
            'child_effort_max_minutes' => $prefs['child_effort_max_minutes'] !== null ? (int) $prefs['child_effort_max_minutes'] : null,
            'child_interests' => array_values((array) $prefs['child_interests']),
            'transport' => $transport,
            'lodgings' => $lodgings,
            'activities' => $activities,
        ];
        return ['input' => $input, 'activities' => $acts, 'lodgings' => $lodgs, 'stages' => (int) ($transport['stages'] ?? 1)];
    }

    /** Esquema de la crida: només admet els identificadors de l'entrada i tants dies com en té el viatge. */
    public static function schemaFor(array $activityIds, array $lodgingIds, int $days): array
    {
        $schema = AiService::schema('compose_plan');
        $day = &$schema['properties']['days'];
        $day['minItems'] = $days;
        $day['maxItems'] = $days;
        $day['items']['properties']['day_number']['maximum'] = $days;
        if ($activityIds !== []) {
            $day['items']['properties']['activity_ids']['items']['enum'] = array_values($activityIds);
        } else {
            $day['items']['properties']['activity_ids']['maxItems'] = 0;
        }
        unset($day);
        $schema['properties']['lodging']['properties']['lodging_id']['enum'] = array_merge(array_values($lodgingIds), [null]);
        return $schema;
    }

    /** Fa la composició (feina del worker). Cert si s'ha pogut compondre. */
    public function compose(int $proposalId): bool
    {
        $p = $this->proposals->find($proposalId);
        if ($p === null || $p['compose_status'] === 'done') {
            return $p !== null;
        }
        $built = $this->input($p);
        $days = (int) $built['input']['days_count'];
        $options = ['schema' => self::schemaFor(array_keys($built['activities']), array_keys($built['lodgings']), $days)];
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
        Db::transaction(function () use ($proposalId, $data, $built, $lodgingItem, $result): void {
            $this->items->deleteKind($proposalId, 'day');
            $days = $data['days'];
            usort($days, static fn (array $a, array $b): int => $a['day_number'] <=> $b['day_number']);
            foreach ($days as $pos => $day) {
                $this->items->insert([
                    'proposal_id' => $proposalId, 'kind' => 'day', 'position' => $pos, 'day_number' => (int) $day['day_number'],
                    'title' => mb_substr((string) $day['title'], 0, 190),
                    'data' => ['summary' => $day['summary'], 'pace' => $day['pace'],
                        'title_es' => mb_substr((string) ($day['title_es'] ?? ''), 0, 190), 'summary_es' => $day['summary_es'] ?? null,
                        'activity_item_ids' => array_map(static fn (string $id): int => $built['activities'][$id], $day['activity_ids'])],
                    'price_kind' => 'estimated',
                ]);
            }
            $this->proposals->update($proposalId, [
                'composition' => [
                    'why' => $data['why'],
                    'why_es' => $data['why_es'] ?? null,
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
}
