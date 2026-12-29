<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Taules amb dades privades d'una família (`family_id NOT NULL`). Només s'hi pot
 * accedir des de subclasses de FamilyScopedRepository (app/Repositories/Family/) o
 * des del servei de compartició; ho comprova tests/Isolation/FamilySqlScanTest.php.
 *
 * Cal afegir-hi cada taula nova de família.
 */
final class FamilyTables
{
    public const ALL = [
        'travelers', 'preferences', 'transport_profiles', 'availability_windows',
        'proposal_runs', 'proposals', 'proposal_items', 'price_watches',
        'price_history', 'votes', 'comments', 'trips_done', 'activity_plans', 'activities_custom', 'family_photo_pins',
        'family_holidays', 'shares', 'bookings',
    ];
}
