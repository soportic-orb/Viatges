<?php

declare(strict_types=1);

use App\Core\Config;

/**
 * Paràmetres del motor de propostes. Tot té valor per defecte (OTA: cap clau nova obligatòria a .env).
 */
return [
    // Nombre de candidates que demana la descoberta i quantes es valoren amb preus reals (gasten quota).
    'discover_count' => 12,
    'priced_candidates' => (int) Config::env('ENGINE_PRICED_CANDIDATES', 5),
    // Opus per a rutes de diverses etapes (autocaravana amb més km que el màxim diari).
    'deep_for_multi_stage' => filter_var(Config::env('ENGINE_DEEP_ROUTES', false), FILTER_VALIDATE_BOOL),

    // Propostes automàtiques en desar dates al calendari i, cada dia, per a les finestres que encara no en tenen.
    // on_save: finestres que es llancen en una sola desada (p. ex. en marcar molts caps de setmana de cop);
    // per_family_day: màxim de la tasca diària per família; horizon_days: fins a quants dies endavant.
    'auto' => [
        'enabled' => filter_var(Config::env('ENGINE_AUTO_PROPOSALS', true), FILTER_VALIDATE_BOOL),
        'on_save' => (int) Config::env('ENGINE_AUTO_ON_SAVE', 3),
        'per_family_day' => (int) Config::env('ENGINE_AUTO_PER_FAMILY_DAY', 3),
        'horizon_days' => (int) Config::env('ENGINE_AUTO_HORIZON_DAYS', 365),
    ],

    // Refer les propostes des del panell (0.12.0): de nit, entre start_hour i end_hour (hora de Madrid), com a molt
    // per_night execucions del motor per nit i parallel alhora. S'atura si s'esgota el pressupost de Claude.
    'refresh' => [
        'start_hour' => (int) Config::env('ENGINE_REFRESH_START_HOUR', 1),
        'end_hour' => (int) Config::env('ENGINE_REFRESH_END_HOUR', 6),
        'per_night' => (int) Config::env('ENGINE_REFRESH_PER_NIGHT', 20),
        'parallel' => (int) Config::env('ENGINE_REFRESH_PARALLEL', 2),
    ],

    // Europa (0.15.0): en les escapades amb l'àmbit «Europa amb vol directe» es compta només el temps de vol,
    // fins a getaway_flight_max_minutes. reserved_share: part de les candidates valorades amb preus que es
    // reserva a destinacions de fora d'Espanya i d'Andorra (si n'hi ha que passen el filtre).
    'europe' => [
        'getaway_flight_max_minutes' => (int) Config::env('ENGINE_EUROPE_GETAWAY_FLIGHT_MINUTES', 150),
        'reserved_share' => 0.4,
    ],

    // Pesos per defecte de la puntuació (la família els pot sobreescriure a preferences.score_weights).
    'score_weights' => [
        'price' => 30,
        'fit' => 25,
        'activities' => 20,
        'travel' => 15,
        'novelty' => 10,
    ],

    // Estimacions quan no hi ha dades consultades (sempre es marquen com a estimades).
    'estimates' => [
        'road_factor' => 1.3,          // km per carretera ≈ distància en línia recta × factor
        'car_kmh' => 85,
        'train_kmh' => 110,
        'train_cents_per_km' => 10,    // per adult; infants de 4 a 13 anys, 60 %; menors de 4, gratis
        'bus_kmh' => 70,
        'bus_cents_per_km' => 6,
        'plane_kmh' => 700,
        'plane_overhead_min' => 150,   // anar a l'aeroport, controls, embarcament i sortida
        'plane_min_km' => 300,
        'plane_cents_per_km' => 12,    // per passatger, anada i tornada inclosa
        'lodging_night_cents' => 12000,
        'child_reduced_age' => 4,
        'child_full_age' => 14,
        'child_factor' => 0.6,
    ],

    // Activitats: radi de cerca al voltant de la destinació i quantes se'n desen a cada proposta.
    'activities_radius_m' => 15000,
    'activities_per_proposal' => 8,
    // Opcions d'allotjament que es desen per proposta (d'una sola cerca d'hotels; 0.17.0).
    'lodging_options' => 10,

    // Zones de la pàgina d'activitats: config/regions.php (una consulta a Overpass per zona, en segon
    // pla, renovada cada 30 dies).
    // A escala de zona s'ometen els parcs i els parcs infantils (n'hi ha milers): surten a «Prop de casa».
    'activity_region_categories' => ['museum', 'zoo', 'aquarium', 'theme_park', 'attraction', 'viewpoint',
        'water_park', 'nature_reserve', 'castle', 'beach'],
    'activity_region_limit' => 400,
    'activity_region_refresh_days' => 30,

    // Categories d'OpenStreetMap → atributs de l'activitat. Les edats són orientatives.
    'activity_categories' => [
        'museum' => ['kind' => 'cultural', 'min_age' => 4, 'max_age' => 99, 'effort' => 'low', 'duration_min' => 90, 'interests' => ['museums', 'history', 'arts', 'science']],
        'zoo' => ['kind' => 'cultural', 'min_age' => 0, 'max_age' => 99, 'effort' => 'low', 'duration_min' => 180, 'interests' => ['animals']],
        'aquarium' => ['kind' => 'cultural', 'min_age' => 0, 'max_age' => 99, 'effort' => 'low', 'duration_min' => 120, 'interests' => ['animals', 'water', 'science']],
        'theme_park' => ['kind' => 'sport', 'min_age' => 3, 'max_age' => 99, 'effort' => 'medium', 'duration_min' => 360, 'interests' => ['parks']],
        'attraction' => ['kind' => 'cultural', 'min_age' => 0, 'max_age' => 99, 'effort' => 'low', 'duration_min' => 60, 'interests' => ['history', 'arts']],
        'viewpoint' => ['kind' => 'sport', 'min_age' => 0, 'max_age' => 99, 'effort' => 'medium', 'duration_min' => 60, 'interests' => ['nature']],
        'playground' => ['kind' => 'sport', 'min_age' => 1, 'max_age' => 12, 'effort' => 'low', 'duration_min' => 60, 'interests' => ['parks']],
        'park' => ['kind' => 'sport', 'min_age' => 0, 'max_age' => 99, 'effort' => 'low', 'duration_min' => 90, 'interests' => ['parks', 'nature']],
        'water_park' => ['kind' => 'sport', 'min_age' => 3, 'max_age' => 99, 'effort' => 'medium', 'duration_min' => 300, 'interests' => ['water', 'sports']],
        'nature_reserve' => ['kind' => 'sport', 'min_age' => 3, 'max_age' => 99, 'effort' => 'medium', 'duration_min' => 150, 'interests' => ['nature', 'animals']],
        'castle' => ['kind' => 'cultural', 'min_age' => 3, 'max_age' => 99, 'effort' => 'medium', 'duration_min' => 90, 'interests' => ['history']],
        'beach' => ['kind' => 'sport', 'min_age' => 0, 'max_age' => 99, 'effort' => 'low', 'duration_min' => 180, 'interests' => ['water']],
    ],
];
