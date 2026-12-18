<?php

namespace App\Support;

use App\Services\Location\Haversine as LocationHaversine;

/**
 * Alias spek — implementasi di Services\Location\Haversine.
 */
class Haversine
{
    public static function distanceKm(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2
    ): float {
        return LocationHaversine::distanceKm($lat1, $lon1, $lat2, $lon2);
    }
}
