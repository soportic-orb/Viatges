<?php

declare(strict_types=1);

namespace App\Http\Controllers\Planner;

use App\Core\Auth;
use App\Core\FamilyContext;
use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Services\Engine\Dashboard;

/**
 * Tauler de propostes (inici) i escapades low cost.
 */
final class DashboardController extends Controller
{
    /** Filtres de preu de les escapades (cèntims). Les etiquetes es tradueixen a la vista. */
    public const GETAWAY_PRICES = [15000 => 'Fins a 150 €', 30000 => 'Fins a 300 €', 50000 => 'Fins a 500 €'];

    /** GET / */
    public function index(Request $request): Response
    {
        $dashboard = new Dashboard();
        $trips = $dashboard->windows('trip');
        $getaways = $dashboard->windows('getaway', null, 4);
        $all = array_merge($trips, $getaways);
        usort($all, static fn (array $a, array $b): int => strcmp((string) $a['window']['starts_on'], (string) $b['window']['starts_on']));
        return $this->view('dashboard.index', [
            'title' => t('Inici'),
            'family' => FamilyContext::require(),
            'user' => Auth::user(),
            'next' => $all[0] ?? null,
            'running' => array_values(array_filter($all, static fn (array $g): bool => $g['running'])),
            'saved' => $dashboard->saved(),
            'trips' => $trips,
            'getaways' => $getaways,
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
}
