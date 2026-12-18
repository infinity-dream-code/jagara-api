<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Community;
use App\Models\CommunityMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityFamilyBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_store_activity_and_read_summary(): void
    {
        $user = User::factory()->create([
            'share_activity_with_community' => true,
        ]);
        $token = $user->createToken('t')->plainTextToken;
        $auth = ['Authorization' => 'Bearer '.$token];

        $this->postJson('/api/v1/activities', [
            'type' => 'run',
            'distance_m' => 5200,
            'duration_seconds' => 1800,
            'started_at' => now()->subHour()->toIso8601String(),
            'ended_at' => now()->toIso8601String(),
        ], $auth)
            ->assertCreated()
            ->assertJsonPath('data.distance_km', 5.2);

        $this->getJson('/api/v1/activities/summary', $auth)
            ->assertOk()
            ->assertJsonPath('data.share_activity_with_community', true)
            ->assertJsonPath('data.total_distance_m', 5200);

        $this->getJson('/api/v1/activities', $auth)
            ->assertOk()
            ->assertJsonPath('data.items.0.distance_m', 5200);
    }

    public function test_family_activity_board_shows_shared_distances(): void
    {
        $owner = User::factory()->create([
            'name' => 'Ayah',
            'share_activity_with_community' => true,
        ]);
        $child = User::factory()->create([
            'name' => 'Anak',
            'share_activity_with_community' => true,
        ]);
        $private = User::factory()->create([
            'name' => 'Pribadi',
            'share_activity_with_community' => false,
        ]);

        $community = Community::create([
            'code' => 'ID-261218-FAM-TEST',
            'name' => 'Keluarga Test',
            'type' => Community::TYPE_FAMILY,
            'owner_user_id' => $owner->id,
            'is_active' => true,
        ]);

        foreach ([$owner, $child, $private] as $user) {
            CommunityMembership::create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'role' => $user->id === $owner->id
                    ? CommunityMembership::ROLE_OWNER
                    : CommunityMembership::ROLE_MEMBER,
                'status' => CommunityMembership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);
        }

        Activity::create([
            'user_id' => $owner->id,
            'type' => 'run',
            'distance_m' => 3000,
            'duration_seconds' => 900,
            'started_at' => now()->subDay(),
            'ended_at' => now()->subDay()->addMinutes(15),
            'share_with_community' => true,
        ]);
        Activity::create([
            'user_id' => $child->id,
            'type' => 'walk',
            'distance_m' => 1500,
            'duration_seconds' => 1200,
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHour(),
            'share_with_community' => true,
        ]);
        Activity::create([
            'user_id' => $private->id,
            'type' => 'run',
            'distance_m' => 9999,
            'duration_seconds' => 600,
            'started_at' => now()->subHour(),
            'share_with_community' => false,
        ]);

        $token = $owner->createToken('t')->plainTextToken;

        $response = $this->getJson(
            '/api/v1/communities/'.$community->id.'/activity-board?period=week',
            ['Authorization' => 'Bearer '.$token]
        )->assertOk();

        $this->assertSame(2, $response->json('data.summary.members_sharing'));
        $this->assertSame(4500, $response->json('data.summary.total_distance_m'));

        $byName = collect($response->json('data.members'))->keyBy('name');
        $this->assertTrue($byName['Ayah']['sharing']);
        $this->assertEquals(3.0, $byName['Ayah']['distance_km']);
        $this->assertTrue($byName['Anak']['sharing']);
        $this->assertEquals(1.5, $byName['Anak']['distance_km']);
        $this->assertFalse($byName['Pribadi']['sharing']);
        $this->assertNull($byName['Pribadi']['distance_m']);
    }

    public function test_activity_board_rejects_non_family_community(): void
    {
        $owner = User::factory()->create();
        $community = Community::create([
            'code' => 'ID-261218-TEST-DESA-RT01',
            'name' => 'RT Test',
            'type' => Community::TYPE_RT,
            'district' => 'Test',
            'village' => 'Desa',
            'rt' => '01',
            'owner_user_id' => $owner->id,
            'is_active' => true,
        ]);
        CommunityMembership::create([
            'community_id' => $community->id,
            'user_id' => $owner->id,
            'role' => CommunityMembership::ROLE_OWNER,
            'status' => CommunityMembership::STATUS_ACTIVE,
            'joined_at' => now(),
        ]);

        $this->getJson(
            '/api/v1/communities/'.$community->id.'/activity-board',
            ['Authorization' => 'Bearer '.$owner->createToken('t')->plainTextToken]
        )->assertStatus(422);
    }

    public function test_share_settings_can_be_toggled(): void
    {
        $user = User::factory()->create(['share_activity_with_community' => false]);
        $token = $user->createToken('t')->plainTextToken;

        $this->putJson('/api/v1/activities/share-settings', [
            'enabled' => true,
        ], [
            'Authorization' => 'Bearer '.$token,
        ])
            ->assertOk()
            ->assertJsonPath('data.share_activity_with_community', true);

        $this->assertTrue($user->fresh()->share_activity_with_community);
    }
}
