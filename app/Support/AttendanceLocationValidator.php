<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Validasi jarak koordinat GPS user terhadap titik lokasi absensi yang
 * dikonfigurasi pada config/attendance.php menggunakan rumus Haversine.
 */
class AttendanceLocationValidator
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    /**
     * @return array{latitude: float, longitude: float, max_radius_meters: float}
     */
    public static function targetLocation(): array
    {
        return [
            'latitude' => (float) config('attendance.location.latitude', -7.2750211),
            'longitude' => (float) config('attendance.location.longitude', 112.6469301),
            'max_radius_meters' => (float) config('attendance.location.max_radius_meters', 50),
        ];
    }

    /**
     * Hitung jarak antar dua titik koordinat (dalam meter).
     */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($lngDelta / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));

        return self::EARTH_RADIUS_METERS * $c;
    }

    /**
     * Ambil koordinat dari input latitude/longitude atau fallback string "lat,lng" di location.
     *
     * @return array{latitude: float, longitude: float}|null
     */
    public static function extractCoordinates(Request $request): ?array
    {
        $lat = $request->input('latitude');
        $lng = $request->input('longitude');

        if (($lat === null || $lng === null || $lat === '' || $lng === '') && is_string($request->input('location'))) {
            if (preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $request->input('location'), $matches)) {
                $lat = $matches[1];
                $lng = $matches[2];
            }
        }

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }

        $latFloat = (float) $lat;
        $lngFloat = (float) $lng;

        if ($latFloat < -90 || $latFloat > 90 || $lngFloat < -180 || $lngFloat > 180) {
            return null;
        }

        return [
            'latitude' => $latFloat,
            'longitude' => $lngFloat,
        ];
    }

    /**
     * Validasi apakah request absensi berada dalam radius yang diizinkan.
     *
     * @return array{
     *     ok: bool,
     *     message?: string,
     *     distance_meters?: float,
     *     max_radius_meters: float,
     *     latitude?: float,
     *     longitude?: float
     * }
     */
    public static function validateRequest(Request $request): array
    {
        $target = self::targetLocation();
        $coords = self::extractCoordinates($request);

        if (!$coords) {
            return [
                'ok' => false,
                'message' => 'Lokasi GPS wajib diaktifkan untuk melakukan absensi.',
                'max_radius_meters' => $target['max_radius_meters'],
            ];
        }

        $distance = self::distanceMeters(
            $coords['latitude'],
            $coords['longitude'],
            $target['latitude'],
            $target['longitude']
        );

        if ($distance > $target['max_radius_meters']) {
            $roundedDistance = (int) round($distance);
            $maxRadius = (int) round($target['max_radius_meters']);

            return [
                'ok' => false,
                'message' => "Anda berada di luar area absensi (jarak sekitar {$roundedDistance} meter, maksimal {$maxRadius} meter).",
                'distance_meters' => round($distance, 2),
                'max_radius_meters' => $target['max_radius_meters'],
                'latitude' => $coords['latitude'],
                'longitude' => $coords['longitude'],
            ];
        }

        return [
            'ok' => true,
            'distance_meters' => round($distance, 2),
            'max_radius_meters' => $target['max_radius_meters'],
            'latitude' => $coords['latitude'],
            'longitude' => $coords['longitude'],
        ];
    }
}
