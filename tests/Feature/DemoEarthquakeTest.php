<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoEarthquakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_status_reports_disabled_by_default(): void
    {
        config(['jagara.demo.enabled' => false]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2088,
            'last_known_longitude' => 106.8456,
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/demo/status', [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.user_has_location', true)
            ->assertJsonPath('data.modes.0', 'near_me');
    }

    public function test_simulate_near_me_when_demo_enabled(): void
    {
        config(['jagara.demo.enabled' => true]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2088,
            'last_known_longitude' => 106.8456,
            'last_location_at' => now(),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->postJson('/api/v1/demo/earthquakes', [
            'mode' => 'near_me',
            'magnitude' => 5.2,
            'offset_km' => 15,
            'depth_km' => 10,
            'sync' => true,
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.demo', true)
            ->assertJsonPath('data.mode', 'near_me')
            ->assertJsonPath('data.earthquake.source_feed', 'demo');

        $this->assertDatabaseHas('earthquake_events', [
            'source_feed' => 'demo',
        ]);
    }

    public function test_simulate_forbidden_when_demo_disabled(): void
    {
        config(['jagara.demo.enabled' => false]);

        $user = User::factory()->create([
            'last_known_latitude' => -6.2088,
            'last_known_longitude' => 106.8456,
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $this->postJson('/api/v1/demo/earthquakes', [
            'mode' => 'near_me',
        ], [
            'Authorization' => 'Bearer '.$token,
        ])->assertForbidden();
    }
}
