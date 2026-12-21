<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planner;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Repositories\Family\ActivityPlanRepository;
use App\Services\Calendar\MonthGrid;
use App\Services\Engine\Dashboard;

/**
 * Tauler de propostes (inici) i escapades low cost.
 */
final class DashboardController extends Controller
{
    /** Filtres de preu de les escapades (cèntims). Les etiquetes es tradueixen a la vista. */
    public const GETAWAY_PRICES = [15000 => 'Fins a 150 €', 30000 => 'Fins a 300 €', 50000 => 'Fins a 500 €'];

    /** GET /?mes=AAAA-MM&finestra=ID */
    public function index(Request $request): Response
    {
        $dashboard = new Dashboard();
        $all = $dashboard->windows(null);
        $trips = array_values(array_filter($all, static fn (array $g): bool => $g['window']['kind'] === 'trip'));
        $getaways = array_slice(array_values(array_filter($all, static fn (array $g): bool => $g['window']['kind'] === 'getaway')), 0, 4);

        // Calendari de 3 mesos amb els períodes; en triar-ne un es mostren les seves propostes.
        $range = MonthGrid::range($request->query('mes'));
        $selectedId = (int) $request->query('finestra', 0);
        $selected = null;
        $periods = [];
        foreach ($all as $g) {
            $id = (int) $g['window']['id'];
            $periods[$id] = ['cards' => count($g['cards']), 'running' => $g['running']];
            if ($id === $selectedId) {
                $selected = $g;
            }
        }
        if ($selected !== null && MonthGrid::monthParam($request->query('mes')) === null) {
            // Sense mes explícit, la graella comença al mes del període triat.
            $range = MonthGrid::range(substr((string) $selected['window']['starts_on'], 0, 7));
        }

        // Activitats agendades als mesos de la graella (punt verd al dia i llista a sota).
        $plans = (new ActivityPlanRepository())->between($range['start']->format('Y-m-d'), $range['end']->format('Y-m-d'));

        return $this->view('dashboard.index', [
            'title' => t('Inici'),
            'family' => FamilyContext::require(),
            'user' => Auth::user(),
            'next' => $all[0] ?? null,
            'running' => array_values(array_filter($all, static fn (array $g): bool => $g['running'])),
            'saved' => $dashboard->saved(),
            'trips' => $trips,
            'getaways' => $getaways,
            'grid' => $range + [
                'windows' => MonthGrid::windowsByDate(array_column($all, 'window'), $range['start'], $range['end']),
                'periods' => $periods,
                'plans' => self::plansByDate($plans),
            ],
            'agenda' => array_values(array_filter($plans, static fn (array $p): bool => (string) $p['planned_on'] >= date('Y-m-d'))),
            'selected' => $selected,
            'today' => date('Y-m-d'),
        ]);
    }

    /** GET /escapades?preu=15000 */
    public function getaways(Request $request): Response
    {
        $max = (int) $request->query('preu', 0);
        $max = isset(self::GETAWAY_PRICES[$max]) ? $max : null;
        $dashboard = new Dashboard();
        return $this->view('dashboard.getaways', [
            'title' => t('Escapades'),
            'groups' => $dashboard->windows('getaway', $max),
            'max' => $max,
            'prices' => array_map(static fn (string $label): string => t($label), self::GETAWAY_PRICES),
            'discarded' => $request->query('descartades') === '1' ? $dashboard->discarded() : null,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $plans
     * @return array<string, list<string>> data => noms de les activitats agendades
     */
    public static function plansByDate(array $plans): array
    {
        $out = [];
        foreach ($plans as $p) {
            $out[(string) $p['planned_on']][] = (string) ($p['name'] ?? '');
        }
        return $out;
    }
}
