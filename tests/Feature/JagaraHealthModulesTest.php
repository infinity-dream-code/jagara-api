<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JagaraHealthModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_air_quality_uses_user_location_and_open_meteo(): void
    {
        Http::fake([
            'air-quality-api.open-meteo.com/*' => Http::response([
                'current' => [
                    'time' => '2026-12-17T10:00',
                    'us_aqi' => 42,
                    'pm2_5' => 12.5,
                    'pm10' => 20.1,
                ],
            ]),
        ]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->getJson('/api/v1/air-quality', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.aqi_us', 42)
            ->assertJsonPath('data.category', 'Baik');
    }

    public function test_faskes_nearby_from_hospitals_db_without_overpass(): void
    {
        config(['jagara_health.faskes.overpass_enrich_enabled' => false]);

        Hospital::query()->create([
            'kode_rs' => '3271013',
            'name' => 'RS Sehat Jakarta',
            'phone' => '021123',
            'address' => 'Jl. Contoh 1',
            'region' => 'JAKARTA',
            'facility_class' => 'RS',
            'bed_count' => 100,
            'latitude' => -6.201,
            'longitude' => 106.801,
            'coords_source' => 'csv',
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->getJson('/api/v1/faskes/nearby?radius_m=3000', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'RS Sehat Jakarta')
            ->assertJsonPath('data.items.0.type', 'hospital')
            ->assertJsonPath('data.items.0.source', 'Kemenkes')
            ->assertJsonPath('data.items.0.location_accuracy', 'approximate');
    }

    public function test_faskes_nearby_enriches_coords_from_overpass_when_available(): void
    {
        config(['jagara_health.faskes.overpass_enrich_enabled' => true]);

        Hospital::query()->create([
            'kode_rs' => '3271999',
            'name' => 'RS Umum Sehat',
            'phone' => null,
            'address' => 'Jl. Lama',
            'region' => 'JAKARTA',
            'facility_class' => 'RS',
            'bed_count' => 50,
            'latitude' => -6.25,
            'longitude' => 106.90,
            'coords_source' => 'csv',
            'is_active' => true,
        ]);

        Http::fake([
            'overpass-api.de/*' => Http::response([
                'elements' => [
                    [
                        'type' => 'node',
                        'id' => 99,
                        'lat' => -6.201,
                        'lon' => 106.801,
                        'tags' => [
                            'name' => 'RS Umum Sehat',
                            'amenity' => 'hospital',
                        ],
                    ],
                ],
            ]),
        ]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->getJson('/api/v1/faskes/nearby?radius_m=20000', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'RS Umum Sehat')
            ->assertJsonPath('data.items.0.location_accuracy', 'osm_enriched')
            ->assertJsonPath('data.items.0.latitude', -6.201)
            ->assertJsonPath('data.items.0.longitude', 106.801);

        $this->assertDatabaseHas('hospitals', [
            'kode_rs' => '3271999',
            'coords_source' => 'osm_enriched',
        ]);
    }

    public function test_faskes_nearby_still_ok_when_overpass_down(): void
    {
        config(['jagara_health.faskes.overpass_enrich_enabled' => true]);

        Hospital::query()->create([
            'kode_rs' => '3271001',
            'name' => 'RS Cadangan',
            'latitude' => -6.205,
            'longitude' => 106.805,
            'coords_source' => 'csv',
            'is_active' => true,
        ]);

        Http::fake([
            'overpass-api.de/*' => Http::response('capacity', 502),
        ]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2,
            'last_known_longitude' => 106.8,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $this->getJson('/api/v1/faskes/nearby?radius_m=5000', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'RS Cadangan')
            ->assertJsonPath('data.items.0.location_accuracy', 'approximate');
    }
}
