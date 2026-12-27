<?php

declare(strict_types=1);

/**
 * Catàlegs tancats de la configuració de família. Les claus són identificadors
 * (es desen a la BD i les fa servir el motor); els valors, etiquetes en català.
 */
return [
    'trip_types' => [
        'beach' => 'Platja',
        'mountain' => 'Muntanya',
        'city' => 'Ciutat',
        'nature' => 'Natura',
        'culture' => 'Cultura i història',
        'theme_park' => 'Parcs temàtics',
        'rural' => 'Turisme rural',
        'snow' => 'Neu',
    ],
    'lodging_types' => [
        'hotel' => 'Hotel',
        'apartment' => 'Apartament',
        'rural_house' => 'Casa rural',
        'camping' => 'Càmping',
        'hostel' => 'Alberg',
        'campervan_area' => 'Àrea d\'autocaravanes',
    ],
    'transport_modes' => [
        'plane' => 'Avió',
        'train' => 'Tren',
        'car' => 'Cotxe',
        'campervan' => 'Autocaravana',
        'bus' => 'Autobús',
        'ferry' => 'Vaixell',
    ],
    'child_interests' => [
        'animals' => 'Animals',
        'nature' => 'Natura i excursions',
        'water' => 'Aigua i platja',
        'museums' => 'Museus',
        'science' => 'Ciència',
        'history' => 'Castells i història',
        'sports' => 'Esport',
        'parks' => 'Parcs i jocs',
        'arts' => 'Art i música',
    ],
    'effort_levels' => [
        'low' => 'Baix (passejos curts i planers)',
        'medium' => 'Mitjà (excursions fàcils)',
        'high' => 'Alt (excursions llargues o amb desnivell)',
    ],
    'getaway_scope' => [
        'catalonia' => 'Catalunya',
        'andorra' => 'Andorra',
        'aragon' => 'Aragó',
        'valencia' => 'País Valencià',
        'balearics' => 'Illes Balears',
        'south_france' => 'Sud de França',
        'europe_flights' => 'Europa amb vol directe',
    ],
    'seasons' => [
        'winter' => 'Hivern',
        'spring' => 'Primavera',
        'summer' => 'Estiu',
        'autumn' => 'Tardor',
    ],
    'airports' => [
        'BCN' => 'Barcelona – El Prat (BCN)',
        'GRO' => 'Girona – Costa Brava (GRO)',
        'REU' => 'Reus (REU)',
    ],
    'fuel_types' => [
        'gasoline_95' => 'Gasolina 95',
        'gasoline_98' => 'Gasolina 98',
        'diesel' => 'Gasoil',
        'lpg' => 'GLP',
    ],
    'transport_kinds' => [
        'car' => 'Cotxe',
        'campervan' => 'Autocaravana',
    ],
    'window_kinds' => [
        'trip' => 'Viatge',
        'getaway' => 'Escapada',
    ],
    'activity_kinds' => [
        'cultural' => 'Cultural',
        'sport' => 'Aire lliure i esport',
    ],
    'activity_subtypes' => [
        'museum' => 'Museu',
        'zoo' => 'Zoo',
        'aquarium' => 'Aquàrium',
        'theme_park' => 'Parc temàtic',
        'attraction' => 'Lloc d\'interès',
        'viewpoint' => 'Mirador',
        'playground' => 'Parc infantil',
        'park' => 'Parc',
        'water_park' => 'Parc aquàtic',
        'nature_reserve' => 'Espai natural',
        'castle' => 'Castell',
        'beach' => 'Platja',
    ],
    // Valors per defecte de les preferències d'una família nova.
    'preference_defaults' => [
        'origin_airports' => ['BCN', 'GRO', 'REU'],
        'origin_station' => 'Barcelona Sants',
        'origin_place' => null,
        'budget_per_night_cents' => 15000,
        'getaway_max_cents' => 30000,
        'trip_max_travel_minutes' => 480,
        'getaway_max_travel_minutes' => 180,
        'trip_types' => [],
        'lodging_types' => [],
        'transport_modes' => ['plane', 'train', 'car'],
        'child_effort_level' => 'medium',
        'child_effort_max_minutes' => 120,
        'child_interests' => [],
        'getaway_scope' => ['catalonia', 'andorra', 'europe_flights'],
        'getaway_weekly_email' => false,
    ],
];
