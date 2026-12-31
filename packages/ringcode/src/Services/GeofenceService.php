<?php

declare(strict_types=1);

namespace RingCode\Services;

use RingCode\Models\Doorbell;

class GeofenceService
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    /**
     * Calcula la distancia en metros entre dos coordenadas geográficas (Haversine).
     */
    public function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return self::EARTH_RADIUS_METERS * $c;
    }

    /**
     * Resuelve la política de geovalla aplicable (timbre o condominio padre si el hijo no la define).
     */
    public function resolveEffectiveDoorbell(Doorbell $doorbell): Doorbell
    {
        if ($doorbell->geofence_enabled) {
            return $doorbell;
        }

        if ($doorbell->parent_doorbell_id !== null) {
            $parent = $doorbell->parentDoorbell;
            if ($parent instanceof Doorbell && $parent->geofence_enabled) {
                return $parent;
            }
        }

        return $doorbell;
    }

    /**
     * Evalúa si el visitante está dentro de la geovalla permitida.
     *
     * @return array{allowed: bool, required: bool, distance_meters: float|null, radius_meters: int}
     */
    public function evaluate(Doorbell $doorbell, ?float $visitorLat, ?float $visitorLng): array
    {
        $effective = $this->resolveEffectiveDoorbell($doorbell);

        if (! $effective->geofence_enabled || $effective->lat === null || $effective->lng === null) {
            return [
                'allowed' => true,
                'required' => false,
                'distance_meters' => null,
                'radius_meters' => $effective->radius_meters,
            ];
        }

        if ($visitorLat === null || $visitorLng === null) {
            return [
                'allowed' => false,
                'required' => true,
                'distance_meters' => null,
                'radius_meters' => $effective->radius_meters,
            ];
        }

        $distance = round(
            $this->distanceMeters($effective->lat, $effective->lng, $visitorLat, $visitorLng),
            2
        );

        return [
            'allowed' => $distance <= (float) $effective->radius_meters,
            'required' => true,
            'distance_meters' => $distance,
            'radius_meters' => $effective->radius_meters,
        ];
    }
}
