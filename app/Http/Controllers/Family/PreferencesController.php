<?php

declare(strict_types=1);

namespace App\Http\Controllers\Family;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Http\Controllers\Controller;
use App\Repositories\Family\PreferencesRepository;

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
            'title' => 'Preferències',
            'prefs' => $this->preferences->current(),
            'catalog' => [
                'airports' => $this->catalog('airports'),
                'trip_types' => $this->catalog('trip_types'),
                'lodging_types' => $this->catalog('lodging_types'),
                'transport_modes' => $this->catalog('transport_modes'),
                'child_interests' => $this->catalog('child_interests'),
                'effort_levels' => $this->catalog('effort_levels'),
                'getaway_scope' => $this->catalog('getaway_scope'),
            ],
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
            'origin_station' => 'Estació de sortida', 'origin_place' => 'Població o adreça de sortida',
            'budget_per_night' => 'Pressupost per nit', 'getaway_max' => 'Màxim per escapada',
            'trip_max_travel_hours' => 'Trajecte màxim en viatges', 'getaway_max_travel_hours' => 'Trajecte màxim en escapades',
            'child_effort_level' => 'Esforç màxim', 'child_effort_max_minutes' => 'Durada màxima de les activitats',
        ]);
        $errors = $v->errors();
        $airports = $this->pickList($request->input('origin_airports'), $this->catalog('airports'));
        $modes = $this->pickList($request->input('transport_modes'), $this->catalog('transport_modes'));
        if ($modes === []) {
            $errors['transport_modes'] = 'Tria com a mínim un mitjà de transport.';
        }
        if ($errors !== []) {
            return $this->invalid('/familia/preferencies', $errors, $request->all());
        }
        $c = $v->validated();
        $existing = $this->preferences->current();
        $place = $c['origin_place'];
        $this->preferences->save([
            'origin_airports' => $airports,
            'origin_station' => $c['origin_station'],
            'origin_place' => $place,
            // Les coordenades es calculen (geocodificació) quan canvia la població; fins a F3, buides.
            'origin_lat' => $place === ($existing['origin_place'] ?? null) ? ($existing['origin_lat'] ?? null) : null,
            'origin_lon' => $place === ($existing['origin_place'] ?? null) ? ($existing['origin_lon'] ?? null) : null,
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
        return $this->redirect('/familia/preferencies', 'S\'han desat les preferències.');
    }
}
