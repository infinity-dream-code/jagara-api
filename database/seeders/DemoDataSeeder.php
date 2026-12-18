<?php

namespace Database\Seeders;

use App\Models\CheckIn;
use App\Models\Community;
use App\Models\CommunityMembership;
use App\Models\CommunityRosterEntry;
use App\Models\EarthquakeEvent;
use App\Models\EmergencyContact;
use App\Models\SafetyConfirmation;
use App\Models\SosReport;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\Database\Seeder;
/**
 * Data contoh lokal agar DB terisi nyata (bukan hanya PHPUnit).
 * Password semua akun demo: Password123!
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // User model cast `hashed` — kirim plain text.
        $password = 'Password123!';

        $owner = User::query()->updateOrCreate(
            ['phone' => '081211110001'],
            [
                'name' => 'Pak RT Jagara',
                'nik' => '3174010101850001',
                'password' => $password,
                'phone_verified_at' => now(),
                'is_active' => true,
                'check_in_enabled' => true,
                'last_known_latitude' => -6.2088,
                'last_known_longitude' => 106.8456,
                'last_location_at' => now(),
                'last_location_accuracy_m' => 12,
            ]
        );

        $warga = User::query()->updateOrCreate(
            ['phone' => '081222220002'],
            [
                'name' => 'Budi Santoso',
                'nik' => '3174010201900002',
                'password' => $password,
                'phone_verified_at' => now(),
                'is_active' => true,
                'check_in_enabled' => true,
                'last_known_latitude' => -6.2105,
                'last_known_longitude' => 106.8470,
                'last_location_at' => now(),
                'last_location_accuracy_m' => 18,
            ]
        );

        $warga2 = User::query()->updateOrCreate(
            ['phone' => '081233330003'],
            [
                'name' => 'Siti Aminah',
                'nik' => '3174010301920003',
                'password' => $password,
                'phone_verified_at' => now(),
                'is_active' => true,
                'check_in_enabled' => true,
                'last_known_latitude' => -6.2091,
                'last_known_longitude' => 106.8440,
                'last_location_at' => now()->subMinutes(20),
                'last_location_accuracy_m' => 25,
            ]
        );

        foreach ([$owner, $warga, $warga2] as $user) {
            UserLocation::query()->create([
                'user_id' => $user->id,
                'latitude' => $user->last_known_latitude,
                'longitude' => $user->last_known_longitude,
                'accuracy_m' => $user->last_location_accuracy_m,
                'recorded_at' => $user->last_location_at ?? now(),
                'source' => 'seed',
            ]);
        }

        EmergencyContact::query()->updateOrCreate(
            ['user_id' => $warga->id, 'phone' => '081298765432'],
            [
                'name' => 'Ibu Sari',
                'relationship' => 'ibu',
                'is_primary' => true,
                'notify_on_sos' => true,
                'notify_on_need_help' => true,
            ]
        );

        EmergencyContact::query()->updateOrCreate(
            ['user_id' => $warga2->id, 'phone' => '081276543210'],
            [
                'name' => 'Pak Andi',
                'relationship' => 'suami',
                'is_primary' => true,
                'notify_on_sos' => true,
                'notify_on_need_help' => true,
            ]
        );

        $community = Community::query()->updateOrCreate(
            ['code' => 'ID-261218-JAGARA-RT01'],
            [
                'name' => 'RT 01 Menteng Demo',
                'type' => Community::TYPE_RT,
                'province' => 'DKI Jakarta',
                'regency' => 'Jakarta Pusat',
                'district' => 'Menteng',
                'village' => 'Menteng',
                'rt' => '01',
                'rw' => '05',
                'address_text' => 'Demo komunitas JAGARA',
                'owner_user_id' => $owner->id,
                'is_active' => true,
            ]
        );

        foreach (
            [
                [$owner, CommunityMembership::ROLE_OWNER, '3174010101850001'],
                [$warga, CommunityMembership::ROLE_MEMBER, '3174010201900002'],
                [$warga2, CommunityMembership::ROLE_MEMBER, '3174010301920003'],
            ] as [$user, $role, $nik]
        ) {
            CommunityRosterEntry::query()->updateOrCreate(
                ['community_id' => $community->id, 'nik' => $nik],
                [
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'status' => CommunityRosterEntry::STATUS_LINKED,
                    'user_id' => $user->id,
                ]
            );

            CommunityMembership::query()->updateOrCreate(
                ['community_id' => $community->id, 'user_id' => $user->id],
                [
                    'role' => $role,
                    'status' => CommunityMembership::STATUS_ACTIVE,
                    'nik' => $nik,
                    'joined_at' => now(),
                ]
            );
        }

        $quake = EarthquakeEvent::query()->updateOrCreate(
            ['fingerprint' => hash('sha256', 'jagara-demo-seed-quake-1')],
            [
                'bmkg_datetime' => now()->subHours(2),
                'latitude' => -6.22,
                'longitude' => 106.86,
                'magnitude' => 5.1,
                'depth_km' => 12,
                'region' => 'Pusat gempa berada di darat 18 km barat daya JAKARTA',
                'potency' => 'Tidak berpotensi tsunami',
                'source_feed' => 'autogempa',
                'raw_payload' => ['seed' => true],
                'alert_status' => 'notified',
                'primary_source_key' => 'autogempa',
                'data_quality' => 'official',
                'notified_at' => now()->subHours(2),
                'first_seen_at' => now()->subHours(2),
                'last_updated_at' => now()->subHours(2),
            ]
        );

        SafetyConfirmation::query()->updateOrCreate(
            ['user_id' => $warga->id, 'earthquake_event_id' => $quake->id],
            [
                'status' => SafetyConfirmation::STATUS_SAFE,
                'latitude' => $warga->last_known_latitude,
                'longitude' => $warga->last_known_longitude,
                'responded_at' => now()->subHour(),
            ]
        );

        SafetyConfirmation::query()->updateOrCreate(
            ['user_id' => $warga2->id, 'earthquake_event_id' => $quake->id],
            [
                'status' => SafetyConfirmation::STATUS_PENDING,
                'latitude' => null,
                'longitude' => null,
                'responded_at' => null,
            ]
        );

        SafetyConfirmation::query()->updateOrCreate(
            ['user_id' => $owner->id, 'earthquake_event_id' => $quake->id],
            [
                'status' => SafetyConfirmation::STATUS_NEED_HELP,
                'latitude' => $owner->last_known_latitude,
                'longitude' => $owner->last_known_longitude,
                'responded_at' => now()->subMinutes(40),
            ]
        );

        CheckIn::query()->updateOrCreate(
            ['user_id' => $warga->id, 'check_in_date' => now('Asia/Jakarta')->toDateString()],
            [
                'status' => CheckIn::STATUS_PENDING,
                'question' => 'Apakah kondisi Anda baik hari ini?',
                'sent_at' => now(),
            ]
        );

        CheckIn::query()->updateOrCreate(
            ['user_id' => $warga2->id, 'check_in_date' => now('Asia/Jakarta')->toDateString()],
            [
                'status' => CheckIn::STATUS_YES,
                'question' => 'Apakah kondisi Anda baik hari ini?',
                'sent_at' => now()->subHours(3),
                'responded_at' => now()->subHours(2),
            ]
        );

        SosReport::query()->create([
            'user_id' => $warga->id,
            'earthquake_event_id' => $quake->id,
            'trigger_type' => 'manual',
            'status' => SosReport::STATUS_NOTIFIED,
            'latitude' => -6.2105,
            'longitude' => 106.8470,
            'location_accuracy_m' => 15,
            'location_updated_at' => now()->subMinutes(30),
            'message' => 'Seed demo — butuh bantuan tetangga',
            'reported_at' => now()->subMinutes(30),
        ]);

        EarthquakeEvent::factory()->count(3)->create([
            'source_feed' => 'autogempa',
            'first_seen_at' => now()->subDays(1),
            'last_updated_at' => now()->subDays(1),
        ]);

        $this->command?->info('Demo data JAGARA masuk DB.');
        $this->command?->line('Login contoh: 081222220002 / Password123!');
        $this->command?->line('Kode komunitas: ID-261218-JAGARA-RT01');
    }
}
