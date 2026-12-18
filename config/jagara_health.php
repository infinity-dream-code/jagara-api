<?php

return [

    'air_quality' => [
        'base_url' => env(
            'JAGARA_AIR_QUALITY_URL',
            'https://air-quality-api.open-meteo.com/v1/air-quality'
        ),
        'http_timeout' => (int) env('JAGARA_AIR_QUALITY_TIMEOUT', 10),
    ],

    'faskes' => [
        // Sumber utama: tabel hospitals (CSV Kemenkes/SIRS).
        // Overpass opsional: pengoreksi koordinat / tipe non-RS.
        'overpass_url' => env(
            'JAGARA_OVERPASS_URL',
            'https://overpass-api.de/api/interpreter'
        ),
        'overpass_enrich_enabled' => (bool) env('JAGARA_FASKES_OVERPASS_ENRICH', true),
        'http_timeout' => (int) env('JAGARA_FASKES_TIMEOUT', 8),
        'default_radius_m' => (int) env('JAGARA_FASKES_RADIUS_M', 5000),
        'max_radius_m' => (int) env('JAGARA_FASKES_MAX_RADIUS_M', 20000),
        'max_results' => (int) env('JAGARA_FASKES_MAX_RESULTS', 30),
    ],

];
