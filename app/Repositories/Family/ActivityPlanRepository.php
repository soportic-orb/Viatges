<?php

declare(strict_types=1);

namespace App\Repositories\Family;

use App\Core\Db;
use App\Repositories\FamilyScopedRepository;

/**
 * Activitats agendades per la família activa (catàleg global o pròpies) per a un dia i, opcionalment,
 * una hora. Surten al calendari de l'Inici i a la pàgina Calendari.
 */
final class ActivityPlanRepository extends FamilyScopedRepository
{
    protected string $table = 'activity_plans';
    protected array $columns = ['activity_id', 'custom_id', 'planned_on', 'starts_at', 'note', 'created_by'];

    /**
     * Agenda entre dues dates (incloses), amb el nom i la posició de l'activitat.
     *
     * @return list<array<string, mixed>>
     */
    public function between(string $from, string $to): array
    {
        return Db::all(
            'SELECT p.*, COALESCE(a.name, c.name) AS name, COALESCE(a.lat, c.lat) AS lat, COALESCE(a.lon, c.lon) AS lon,
                    COALESCE(a.kind, c.kind) AS kind, a.subtype
             FROM activity_plans p
             LEFT JOIN activities a ON a.id = p.activity_id
             LEFT JOIN activities_custom c ON c.id = p.custom_id AND c.family_id = p.family_id
             WHERE p.family_id = ? AND p.planned_on BETWEEN ? AND ?
             ORDER BY p.planned_on, p.starts_at IS NULL, p.starts_at, p.id',
            [$this->familyId(), $from, $to]
        );
    }

    /** @return list<array<string, mixed>> Agenda d'una activitat del catàleg a partir d'avui */
    public function forActivity(int $activityId, string $from): array
    {
        return Db::all(
            'SELECT * FROM activity_plans WHERE family_id = ? AND activity_id = ? AND planned_on >= ?
             ORDER BY planned_on, starts_at IS NULL, starts_at',
            [$this->familyId(), $activityId, $from]
        );
    }

    /** @return list<array<string, mixed>> Agenda d'una activitat pròpia a partir d'avui */
    public function forCustom(int $customId, string $from): array
    {
        return Db::all(
            'SELECT * FROM activity_plans WHERE family_id = ? AND custom_id = ? AND planned_on >= ?
             ORDER BY planned_on, starts_at IS NULL, starts_at',
            [$this->familyId(), $customId, $from]
        );
    }

    /**
     * Ids (del catàleg) de les activitats amb alguna data agendada a partir d'avui.
     *
     * @return array<int, string> activity_id => primera data
     */
    public function upcomingByActivity(string $from): array
    {
        $out = [];
        foreach (Db::all(
            'SELECT activity_id, MIN(planned_on) AS first_on FROM activity_plans
             WHERE family_id = ? AND activity_id IS NOT NULL AND planned_on >= ? GROUP BY activity_id',
            [$this->familyId(), $from]
        ) as $r) {
            $out[(int) $r['activity_id']] = (string) $r['first_on'];
        }
        return $out;
    }
}
