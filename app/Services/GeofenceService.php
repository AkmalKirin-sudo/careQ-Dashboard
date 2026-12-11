<?php

namespace App\Services;

use App\Models\Clinic;
use App\Models\QueueTicket;

/**
 * Verifies patient GPS coordinates against a clinic's geofence.
 *
 * Privacy rule: raw coordinates are used for the calculation only and
 * are never persisted — the ticket keeps just the two verification
 * booleans (outer 5 km / inner 100 m by default).
 */
class GeofenceService
{
    /** Mean Earth radius in meters. */
    private const EARTH_RADIUS_M = 6371000.0;

    /** Meters per degree of latitude (approximation near the equator). */
    private const METERS_PER_DEGREE_LATITUDE = 111320.0;

    /**
     * Great-circle (haversine) distance between the given coordinates
     * and the clinic, in meters.
     */
    public function distanceToClinic(Clinic $clinic, float $latitude, float $longitude): float
    {
        $latFrom = deg2rad($clinic->latitude);
        $latTo = deg2rad($latitude);
        $deltaLat = deg2rad($latitude - $clinic->latitude);
        $deltaLon = deg2rad($longitude - $clinic->longitude);

        $a = sin($deltaLat / 2) ** 2
            + cos($latFrom) * cos($latTo) * sin($deltaLon / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }

    /**
     * Verify the coordinates against both clinic perimeters.
     *
     * @return array{distance_m: float, outer_geofence_verified: bool, inner_geofence_verified: bool}
     */
    public function verify(Clinic $clinic, float $latitude, float $longitude): array
    {
        $distance = $this->distanceToClinic($clinic, $latitude, $longitude);

        return [
            'distance_m' => round($distance, 1),
            'outer_geofence_verified' => $distance <= $clinic->outer_radius_m,
            'inner_geofence_verified' => $distance <= $clinic->inner_radius_m,
        ];
    }

    /**
     * Verify the coordinates and persist the privacy-preserving
     * booleans on the ticket. Coordinates are discarded afterwards.
     *
     * @return array{distance_m: float, outer_geofence_verified: bool, inner_geofence_verified: bool}
     */
    public function markVerified(QueueTicket $ticket, float $latitude, float $longitude): array
    {
        $result = $this->verify($ticket->clinic, $latitude, $longitude);

        $ticket->forceFill([
            'outer_geofence_verified' => $result['outer_geofence_verified'],
            'inner_geofence_verified' => $result['inner_geofence_verified'],
        ])->save();

        return $result;
    }

    /**
     * Simulated patient coordinates offset due north of the clinic by
     * the given distance. Used by the demo seeder and Phase 1
     * simulator buttons so they exercise the real verification path.
     *
     * @return array{latitude: float, longitude: float}
     */
    public static function coordinatesOffsetFrom(Clinic $clinic, float $meters): array
    {
        return [
            'latitude' => round($clinic->latitude + $meters / self::METERS_PER_DEGREE_LATITUDE, 7),
            'longitude' => $clinic->longitude,
        ];
    }
}
