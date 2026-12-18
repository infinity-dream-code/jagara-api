<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hospital extends Model
{
    protected $fillable = [
        'kode_rs',
        'name',
        'phone',
        'address',
        'region',
        'facility_class',
        'bed_count',
        'latitude',
        'longitude',
        'latitude_osm',
        'longitude_osm',
        'coords_source',
        'is_active',
    ];

    protected $casts = [
        'bed_count' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
        'latitude_osm' => 'float',
        'longitude_osm' => 'float',
        'is_active' => 'boolean',
    ];

    public function effectiveLatitude(): float
    {
        return $this->latitude_osm ?? $this->latitude;
    }

    public function effectiveLongitude(): float
    {
        return $this->longitude_osm ?? $this->longitude;
    }

    public function locationAccuracy(): string
    {
        return $this->latitude_osm !== null && $this->longitude_osm !== null
            ? 'osm_enriched'
            : 'approximate';
    }
}
