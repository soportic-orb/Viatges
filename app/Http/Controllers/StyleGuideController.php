<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;

/**
 * Pàgina de prova de F0: tema, fonts, icones i components amb dades d'exemple.
 * Se substituirà pel tauler de propostes a F5.
 */
final class StyleGuideController
{
    public function show(Request $request): Response
    {
        $proposals = [
            ['name' => 'Lisboa', 'kicker' => 'Viatge · Ciutat', 'dates' => '29 mar – 5 abr · 7 nits', 'fit' => 92,
             'transport' => 'Avió des de BCN', 'transport_icon' => 'plane', 'lodging' => 'Apartament familiar',
             'activities' => 9, 'total_cents' => 248000, 'is_estimate' => false, 'delta_cents' => -6400, 'photo' => null],
            ['name' => 'Costa Vasca', 'kicker' => 'Autocaravana · Platja i natura', 'dates' => '1 – 4 mai · 3 nits', 'fit' => 85,
             'transport' => 'Autocaravana, 612 km', 'transport_icon' => 'caravan', 'lodging' => 'Àrea d\'autocaravanes',
             'activities' => 6, 'total_cents' => 41000, 'is_estimate' => true, 'delta_cents' => 0, 'campervan' => true, 'photo' => null],
            ['name' => 'Cardona', 'kicker' => 'Escapada low cost', 'dates' => '23 – 24 mai · 1 nit', 'fit' => 78,
             'transport' => 'Cotxe, 1 h 25 min', 'transport_icon' => 'car', 'lodging' => 'Hotel, habitació familiar',
             'activities' => 4, 'total_cents' => 19500, 'is_estimate' => true, 'delta_cents' => 1200, 'photo' => null],
        ];
        $colors = [];
        foreach ([
            'blue' => 'Blau corporatiu', 'accent-ink' => 'Text blau', 'accent-btn' => 'Botó primari', 'ink' => 'Tinta',
            'ink-soft' => 'Tinta suau', 'bg' => 'Fons', 'surface' => 'Superfície', 'surface-alt' => 'Superfície alt.',
            'line' => 'Línia', 'brand' => 'Marca', 'dark' => 'Fosc', 'on-dark-accent' => 'Blau sobre fosc',
        ] as $var => $name) {
            $colors[] = ['name' => $name, 'var' => $var];
        }
        return View::page('pages.styleguide', ['proposals' => $proposals, 'colors' => $colors]);
    }
}
