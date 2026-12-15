<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Team;
use App\Models\User;
use App\Support\ClubActiveMembership;
use App\Support\ClubPermissions;
use App\Support\TeamRoles;
use Illuminate\Support\Facades\DB;

final class TeamTrainingAttendance
{
    public static function summary(Team $team, ?int $days = null): array
    {
        $trainingEvents = Event::query()
            ->where('team_id', $team->id)
            ->where('type', 'training')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('completed_at')
            ->when($days, fn ($query) => $query->where('start_time', '>=', now()->subDays($days)))
            ->pluck('id');

        $totalTrainings = $trainingEvents->count();
        $statusCounts = DB::table('event_participants')
            ->select('user_id', 'attendance_status', DB::raw('COUNT(*) as total'))
            ->whereIn('event_id', $trainingEvents)
            ->whereNotNull('eligible_at')
            ->whereNotNull('attendance_verified_at')
            ->groupBy('user_id', 'attendance_status')
            ->get()
            ->groupBy('user_id');

        $eligibleCounts = DB::table('event_participants')
            ->whereIn('event_id', $trainingEvents)
            ->whereNotNull('eligible_at')
            ->select('user_id', DB::raw('COUNT(*) as total'))
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $historicalMemberIds = $eligibleCounts->keys()->map(fn ($id) => (int) $id);
        $currentMemberIds = $team->users()->pluck('users.id')->map(fn ($id) => (int) $id);

        $members = User::query()
            ->whereIn('id', $currentMemberIds->merge($historicalMemberIds)->unique())
            ->select('id', 'name', 'profile_photo_path')
            ->orderBy('name')
            ->get();

        $rows = $members->map(function (User $member) use ($statusCounts, $eligibleCounts) {
            $counts = $statusCounts->get($member->id, collect())
                ->pluck('total', 'attendance_status');
            $yes = (int) ($counts['present'] ?? 0);
            $late = (int) ($counts['late'] ?? 0);
            $absent = (int) ($counts['absent'] ?? 0);
            $excused = (int) ($counts['excused'] ?? 0);
            $eligible = (int) ($eligibleCounts[$member->id] ?? 0);
            $verified = $yes + $late + $absent + $excused;
            $attended = $yes + $late;

            return [
                'user_id' => $member->id,
                'name' => $member->name,
                'profile_photo_url' => $member->profile_photo_url,
                'trainings_total' => $eligible,
                'attended' => $attended,
                'yes' => $yes,
                'late' => $late,
                'maybe' => 0,
                'no' => $absent + $excused,
                'absent' => $absent,
                'excused' => $excused,
                'no_response' => max(0, $eligible - $verified),
                'attendance_rate' => $eligible > 0 ? round(($attended / $eligible) * 100, 1) : 0,
            ];
        })->sortByDesc('attendance_rate')->values();

        return [
            'event_type' => 'training',
            'trainings_total' => $totalTrainings,
            'members_total' => $rows->count(),
            'members' => $rows,
        ];
    }

    public static function visibleTo(User $user, Team $team): bool
    {
        if (ClubPermissions::allowsBeyondTeamMembership($team, $user, ClubPermissions::MEMBERS_VIEW)) {
            return true;
        }

        if (! $team->club || ! ClubActiveMembership::allows($team->club, $user)
            || ClubPermissions::explicitlyDenies($team->club, $user, ClubPermissions::MEMBERS_VIEW)) {
            return false;
        }

        return $team->users()
            ->where('users.id', $user->id)
            ->wherePivot('role', TeamRoles::COACH)
            ->exists();
    }
}
