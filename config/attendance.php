<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Lokasi & Radius Absensi
    |--------------------------------------------------------------------------
    |
    | Titik koordinat pusat area absensi dan radius maksimum yang diizinkan
    | (dalam meter) untuk check-in dan check-out.
    |
    */
    'location' => [
        'latitude' => (float) env('ATTENDANCE_LATITUDE', -7.2750211),
        'longitude' => (float) env('ATTENDANCE_LONGITUDE', 112.6469301),
        'max_radius_meters' => (float) env('ATTENDANCE_MAX_RADIUS_METERS', 50),
    ],
];
