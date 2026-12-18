<?php

namespace App\Services\Activity;

use App\Models\Activity;
use App\Models\Community;
use App\Models\CommunityMembership;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use RuntimeException;

class ActivityService
{
    /**
     * @param  array{
     *   type?: string,
     *   distance_m: int,
     *   duration_seconds: int,
     *   steps?: int|null,
     *   calories?: float|int|null,
     *   started_at: string,
     *   ended_at?: string|null,
     *   share_with_community?: bool,
     *   note?: string|null
     * }  $data
     */
    public function store(User $user, array $data): Activity
    {
        $share = array_key_exists('share_with_community', $data)
            ? (bool) $data['share_with_community']
            : (bool) $user->share_activity_with_community;

        return Activity::create([
            'user_id' => $user->id,
            'type' => $data['type'] ?? Activity::TYPE_RUN,
            'distance_m' => (int) $data['distance_m'],
            'duration_seconds' => (int) $data['duration_seconds'],
            'steps' => $data['steps'] ?? null,
            'calories' => $data['calories'] ?? null,
            'started_at' => $data['started_at'],
            'ended_at' => $data['ended_at'] ?? null,
            'share_with_community' => $share,
            'note' => $data['note'] ?? null,
        ]);
    }

    public function listForUser(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return Activity::query()
            ->where('user_id', $user->id)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(min(50, max(1, $perPage)));
    }

    /**
     * @return array{
     *   today_distance_m: int,
     *   today_distance_km: float,
     *   today_duration_seconds: int,
     *   week_distance_m: int,
     *   week_distance_km: float,
     *   week_duration_seconds: int,
     *   total_distance_m: int,
     *   total_distance_km: float,
     *   share_activity_with_community: bool,
     *   timezone: string
     * }
     */
    public function summaryForUser(User $user): array
    {
        $tz = (string) config('jagara.check_in.timezone', 'Asia/Jakarta');
        $todayStart = Carbon::now($tz)->startOfDay()->utc();
        $weekStart = Carbon::now($tz)->startOfWeek(Carbon::MONDAY)->startOfDay()->utc();

        $today = Activity::query()
            ->where('user_id', $user->id)
            ->where('started_at', '>=', $todayStart)
            ->selectRaw('COALESCE(SUM(distance_m),0) as distance_m, COALESCE(SUM(duration_seconds),0) as duration_seconds')
            ->first();

        $week = Activity::query()
            ->where('user_id', $user->id)
            ->where('started_at', '>=', $weekStart)
            ->selectRaw('COALESCE(SUM(distance_m),0) as distance_m, COALESCE(SUM(duration_seconds),0) as duration_seconds')
            ->first();

        $totalM = (int) Activity::query()->where('user_id', $user->id)->sum('distance_m');

        $todayM = (int) ($today->distance_m ?? 0);
        $weekM = (int) ($week->distance_m ?? 0);

        return [
            'today_distance_m' => $todayM,
            'today_distance_km' => round($todayM / 1000, 2),
            'today_duration_seconds' => (int) ($today->duration_seconds ?? 0),
            'week_distance_m' => $weekM,
            'week_distance_km' => round($weekM / 1000, 2),
            'week_duration_seconds' => (int) ($week->duration_seconds ?? 0),
            'total_distance_m' => $totalM,
            'total_distance_km' => round($totalM / 1000, 2),
            'share_activity_with_community' => (bool) $user->share_activity_with_community,
            'timezone' => $tz,
        ];
    }

    public function updateShareSetting(User $user, bool $enabled): User
    {
        $user->forceFill(['share_activity_with_community' => $enabled])->save();

        return $user->fresh();
    }

    /**
     * Papan gerak komunitas family — hanya anggota aktif.
     * Anggota yang tidak share: muncul tanpa angka (privacy).
     *
     * @return array{
     *   community: Community,
     *   period: string,
     *   summary: array<string, mixed>,
     *   members: array<int, array<string, mixed>>,
     *   note: string
     * }
     */
    public function familyBoard(Community $community, string $period = 'week'): array
    {
        if ($community->type !== Community::TYPE_FAMILY) {
            throw new RuntimeException('Papan gerak hanya tersedia untuk komunitas tipe family/keluarga.');
        }

        $tz = (string) config('jagara.check_in.timezone', 'Asia/Jakarta');
        $period = in_array($period, ['today', 'week', 'all'], true) ? $period : 'week';

        $since = match ($period) {
            'today' => Carbon::now($tz)->startOfDay()->utc(),
            'week' => Carbon::now($tz)->startOfWeek(Carbon::MONDAY)->startOfDay()->utc(),
            default => null,
        };

        $memberships = CommunityMembership::query()
            ->with('user')
            ->where('community_id', $community->id)
            ->where('status', CommunityMembership::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        $members = [];
        $sharedCount = 0;
        $totalSharedM = 0;

        foreach ($memberships as $membership) {
            /** @var User|null $user */
            $user = $membership->user;
            if ($user === null) {
                continue;
            }

            $shares = (bool) $user->share_activity_with_community;
            $distanceM = null;
            $duration = null;
            $sessions = null;

            if ($shares) {
                // Opt-in global: agregat aktivitas di periode (jarak dikirim client saat selesai).
                $query = Activity::query()->where('user_id', $user->id);
                if ($since !== null) {
                    $query->where('started_at', '>=', $since);
                }

                $agg = $query
                    ->selectRaw('COALESCE(SUM(distance_m),0) as distance_m, COALESCE(SUM(duration_seconds),0) as duration_seconds, COUNT(*) as sessions')
                    ->first();

                $distanceM = (int) ($agg->distance_m ?? 0);
                $duration = (int) ($agg->duration_seconds ?? 0);
                $sessions = (int) ($agg->sessions ?? 0);
                $sharedCount++;
                $totalSharedM += $distanceM;
            }

            $members[] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'role' => $membership->role,
                'sharing' => $shares,
                'distance_m' => $distanceM,
                'distance_km' => $distanceM === null ? null : round($distanceM / 1000, 2),
                'duration_seconds' => $duration,
                'sessions' => $sessions,
            ];
        }

        usort($members, static function (array $a, array $b): int {
            if ($a['sharing'] !== $b['sharing']) {
                return $a['sharing'] ? -1 : 1;
            }

            return ($b['distance_m'] ?? -1) <=> ($a['distance_m'] ?? -1);
        });

        return [
            'community' => $community,
            'period' => $period,
            'summary' => [
                'members_total' => count($members),
                'members_sharing' => $sharedCount,
                'total_distance_m' => $totalSharedM,
                'total_distance_km' => round($totalSharedM / 1000, 2),
            ],
            'members' => $members,
            'note' => 'Hanya anggota yang mengaktifkan berbagi aktivitas yang menampilkan jarak. Bukan pelacak GPS server — jarak dikirim client saat aktivitas selesai.',
        ];
    }
}
