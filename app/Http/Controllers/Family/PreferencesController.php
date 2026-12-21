<?php

declare(strict_types=1);

namespace App\Http\Controllers\Family;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Core\FamilyContext;
use App\Repositories\Family\PreferencesRepository;
use App\Services\Providers\CallContext;
use App\Services\Family\OriginLocator;
use App\Services\Geo\SpainRegions;

/**
 * Preferències de la família (només family_admin): origen, pressupost, tipus de viatge,
 * allotjament, transports, infants i escapades.
 */
final class PreferencesController extends Controller
{
    public function __construct(private readonly PreferencesRepository $preferences = new PreferencesRepository())
    {
    }

    public function edit(Request $request): Response
    {
        return $this->view('family.preferences', [
            'title' => t('Preferències'),
            'prefs' => $this->preferences->current(),
            'catalog' => [
                'airports' => $this->catalog('airports'),
                'trip_types' => $this->catalog('trip_types'),
                'lodging_types' => $this->catalog('lodging_types'),
                'transport_modes' => $this->catalog('transport_modes'),
                'child_interests' => $this->catalog('child_interests'),
                'effort_levels' => $this->catalog('effort_levels'),
                'getaway_scope' => $this->catalog('getaway_scope'),
                'regions' => SpainRegions::options(),
            ],
            'region' => OriginLocator::regionOf($this->preferences->current()),
        ]);
    }

    public function update(Request $request): Response
    {
        $v = Validator::make($request->all(), [
            'origin_station' => 'max:120',
            'origin_place' => 'max:190',
            'budget_per_night' => 'required|int|min_value:0|max_value:5000',
            'getaway_max' => 'required|int|min_value:0|max_value:20000',
            'trip_max_travel_hours' => 'required|numeric|min_value:0.5|max_value:24',
            'getaway_max_travel_hours' => 'required|numeric|min_value:0.5|max_value:12',
            'child_effort_level' => 'required|in:' . implode(',', array_keys($this->catalog('effort_levels'))),
            'child_effort_max_minutes' => 'required|int|min_value:15|max_value:600',
            'getaway_weekly_email' => 'bool',
        ], [
            'origin_station' => t('Estació de sortida'), 'origin_place' => t('Població o adreça de sortida'),
            'budget_per_night' => t('Pressupost per nit'), 'getaway_max' => t('Màxim per escapada'),
            'trip_max_travel_hours' => t('Trajecte màxim en viatges'), 'getaway_max_travel_hours' => t('Trajecte màxim en escapades'),
            'child_effort_level' => t('Esforç màxim'), 'child_effort_max_minutes' => t('Durada màxima de les activitats'),
        ]);
        $errors = $v->errors();
        $airports = $this->pickList($request->input('origin_airports'), $this->catalog('airports'));
        $modes = $this->pickList($request->input('transport_modes'), $this->catalog('transport_modes'));
        if ($modes === []) {
            $errors['transport_modes'] = t('Tria com a mínim un mitjà de transport.');
        }
        if ($errors !== []) {
            return $this->invalid('/familia/preferencies', $errors, $request->all());
        }
        $c = $v->validated();
        $existing = $this->preferences->current();
        $place = $c['origin_place'];
        [$lat, $lon, $label] = [$existing['origin_lat'] ?? null, $existing['origin_lon'] ?? null, $existing['origin_label'] ?? null];
        // Comunitat autònoma: la triada al formulari; si s'ha canviat la població i la família no ha tocat
        // el desplegable, la que indiqui la nova localització.
        $previousRegion = OriginLocator::regionOf($existing);
        $postedRegion = (string) $request->input('origin_region', '');
        $postedRegion = SpainRegions::isCode($postedRegion) ? $postedRegion : null;
        $region = $postedRegion ?? ($existing['origin_region'] ?? null);
        $notice = null;
        if ($place === null) {
            [$lat, $lon, $label] = [null, null, null];
        } elseif ($place !== ($existing['origin_place'] ?? null) || $lat === null) {
            // Geocodificació un sol cop (memòria cau compartida): només el text de la població, cap altra dada.
            $found = (new OriginLocator())->locate((string) $place, new CallContext(FamilyContext::require()->familyId, 'config'));
            [$lat, $lon, $label] = [$found['lat'], $found['lon'], $found['label']];
            if ($found['region'] !== null && ($postedRegion === null || $postedRegion === $previousRegion)) {
                $region = $found['region'];
            }
            if ($lat === null) {
                $notice = $found['estimate']
                    ? ' ' . t('Ara no s\'ha pogut localitzar la població; es tornarà a provar en desar de nou.')
                    : ' ' . t('No s\'ha trobat la població: reviseu-ne el nom.');
            }
        }
        $this->preferences->save([
            'origin_airports' => $airports,
            'origin_station' => $c['origin_station'],
            'origin_place' => $place,
            'origin_label' => $label,
            'origin_lat' => $lat,
            'origin_lon' => $lon,
            'origin_region' => $region,
            'budget_per_night_cents' => (int) $c['budget_per_night'] * 100,
            'getaway_max_cents' => (int) $c['getaway_max'] * 100,
            'trip_max_travel_minutes' => (int) round((float) $c['trip_max_travel_hours'] * 60),
            'getaway_max_travel_minutes' => (int) round((float) $c['getaway_max_travel_hours'] * 60),
            'trip_types' => $this->pickList($request->input('trip_types'), $this->catalog('trip_types')),
            'lodging_types' => $this->pickList($request->input('lodging_types'), $this->catalog('lodging_types')),
            'transport_modes' => $modes,
            'child_effort_level' => $c['child_effort_level'],
            'child_effort_max_minutes' => (int) $c['child_effort_max_minutes'],
            'child_interests' => $this->pickList($request->input('child_interests'), $this->catalog('child_interests')),
            'getaway_scope' => $this->pickList($request->input('getaway_scope'), $this->catalog('getaway_scope')),
            'getaway_weekly_email' => (bool) $c['getaway_weekly_email'],
        ]);
        return $this->redirect('/familia/preferencies', t('S\'han desat les preferències.') . ($notice ?? ''));
    }
}
