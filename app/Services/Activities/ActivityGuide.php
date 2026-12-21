<?php

declare(strict_types=1);

namespace App\Services\Activities;

use App\Core\Db;
use App\Jobs\ActivityGuideJob;
use App\Repositories\ActivityDetailRepository;
use App\Repositories\ActivityRepository;
use App\Services\Ai\AiService;
use App\Services\Providers\CallContext;
use App\Services\Queue\Queue;

/**
 * Fitxa per a famílies d'una activitat («què s'hi fa», «per què val la pena amb nens» i un consell), en
 * català i castellà. Claude (Haiku) la redacta una sola vegada, la primera vegada que algú obre l'activitat,
 * i només a partir dels textos de la Viquipèdia, Wikidata o OpenStreetMap: sense font, no hi ha fitxa.
 * A Claude no s'hi envia cap dada de la família: només les dades públiques del lloc.
 */
final class ActivityGuide
{
    /** Text font mínim perquè valgui la pena redactar-ne la fitxa. */
    private const MIN_SOURCE = 60;

    public function __construct(
        private readonly ActivityRepository $activities = new ActivityRepository(),
        private readonly ActivityDetailRepository $details = new ActivityDetailRepository(),
    ) {
    }

    /**
     * Entrada de Claude, o null si no hi ha prou text font.
     *
     * @param array<string, mixed> $activity
     * @param array<string, mixed>|null $details
     * @return array<string, mixed>|null
     */
    public static function input(array $activity, ?array $details): ?array
    {
        $sources = array_filter([
            'wikipedia_ca' => $details['summary_ca'] ?? null,
            'wikipedia_es' => $details['summary_es'] ?? null,
            'wikidata_ca' => $details['description_ca'] ?? null,
            'wikidata_es' => $details['description_es'] ?? null,
            'openstreetmap' => $activity['osm_description'] ?? null,
        ], static fn ($v): bool => is_string($v) && trim($v) !== '');
        if (mb_strlen(implode(' ', $sources)) < self::MIN_SOURCE) {
            return null;
        }
        $subtypes = (array) catalog('activity_subtypes');
        return [
            'name' => (string) $activity['name'],
            'type' => (string) ($subtypes[$activity['subtype'] ?? ''] ?? ($activity['subtype'] ?? '')),
            'place' => (string) ($activity['locality'] ?? $details['municipality'] ?? ''),
            'free' => (bool) ($activity['is_free'] ?? false),
            'opening_hours' => $activity['opening_hours'] ?? null,
            'wheelchair' => $activity['wheelchair'] ?? null,
            'sources' => array_map(static fn (string $t): string => mb_substr(trim($t), 0, 1500), $sources),
        ];
    }

    /**
     * Estat de la fitxa i, si cal, n'encua la redacció.
     *
     * @param array<string, mixed> $activity
     * @param array<string, mixed>|null $details
     * @return 'ready'|'pending'|'none'
     */
    public function ensure(array $activity, ?array $details, ?int $familyId): string
    {
        if (self::decode($details) !== null) {
            return 'ready';
        }
        if (($details['guide_checked_at'] ?? null) !== null || self::input($activity, $details) === null) {
            return 'none';
        }
        if (!self::queued((int) $activity['id'])) {
            Queue::push(ActivityGuideJob::TYPE, ['activity_id' => (int) $activity['id'], 'family_id' => $familyId], $familyId, 2, 0, 8);
        }
        return 'pending';
    }

    /** Redacta i desa la fitxa (feina en segon pla). */
    public function generate(int $activityId, ?int $familyId): bool
    {
        $activity = $this->activities->find($activityId);
        if ($activity === null) {
            return false;
        }
        $details = $this->details->find($activityId);
        if (self::decode($details) !== null) {
            return true;
        }
        $input = self::input($activity, $details);
        if ($input === null) {
            return false;
        }
        $result = (new AiService())->run('activity_guide', $input, new CallContext($familyId, CallContext::PURPOSE_SYSTEM));
        if (!$result->ok) {
            // Quota o error del servei: es podrà tornar a provar. Resposta no vàlida o rebutjada: no s'insisteix.
            if (!in_array($result->reason, ['quota', 'provider_error'], true)) {
                $this->details->save($activityId, ['guide_checked_at' => gmdate('Y-m-d H:i:s')]);
            }
            return false;
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->details->save($activityId, [
            'guide' => json_encode(self::clean((array) $result->data), JSON_UNESCAPED_UNICODE),
            'guide_model' => $result->model,
            'guide_at' => $now,
            'guide_checked_at' => $now,
        ]);
        return true;
    }

    /**
     * Fitxa desada, o null.
     *
     * @param array<string, mixed>|null $details
     * @return array{ca: array{what: string, why: string, tip: string}, es: array{what: string, why: string, tip: string}}|null
     */
    public static function decode(?array $details): ?array
    {
        $guide = isset($details['guide']) ? json_decode((string) $details['guide'], true) : null;
        return is_array($guide) && isset($guide['ca']['what'], $guide['es']['what']) ? $guide : null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, array<string, string>>
     */
    private static function clean(array $data): array
    {
        $out = [];
        foreach (['ca', 'es'] as $lang) {
            foreach (['what', 'why', 'tip'] as $key) {
                $out[$lang][$key] = trim(strip_tags((string) ($data[$lang][$key] ?? '')));
            }
        }
        return $out;
    }

    private static function queued(int $activityId): bool
    {
        return Db::first(
            "SELECT 1 FROM jobs WHERE type = ? AND status IN ('pending', 'running')
               AND JSON_EXTRACT(payload, '$.activity_id') = ? LIMIT 1",
            [ActivityGuideJob::TYPE, $activityId]
        ) !== null;
    }
}
