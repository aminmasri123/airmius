<?php

namespace App\Services;

use App\Models\Club;
use App\Models\ClubMemberRemoval;
use App\Models\ClubMemberTimelineEntry;
use App\Models\User;
use App\Support\AppNotification;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use Illuminate\Support\Facades\DB;

class ClubMemberStatusService
{
    /** Apply only the reviewed status. A stale selection must never replace a newer decision. */
    public function change(Club $club, User $actor, array $members, string $status): array
    {
        abort_unless(ClubPermissions::allows($club, $actor, ClubPermissions::MEMBERS_EDIT), 403);

        return DB::transaction(function () use ($club, $actor, $members, $status) {
            $locked = Club::query()->lockForUpdate()->findOrFail($club->id);
            $byType = collect($members)->groupBy('type');
            $users = $locked->users()->whereIn('users.id', $byType->get('member', collect())->pluck('id'))
                ->orderBy('users.id')->lockForUpdate()->get()->keyBy('id');
            $external = $locked->externalMembers()->whereIn('id', $byType->get('external_member', collect())->pluck('id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $pending = ClubMemberRemoval::query()->where('club_id', $club->id)
                ->whereIn('user_id', $users->keys())->whereIn('status', ['pending', 'objected'])
                ->pluck('user_id')->flip();

            $results = [];
            foreach ($members as $selection) {
                $id = (int) $selection['id'];
                $type = $selection['type'];
                $isUser = $type === 'member';
                $subject = ($isUser ? $users : $external)->get($id);
                $record = $isUser ? $subject?->pivot : $subject;
                $before = $record?->membership_status;
                $result = ['type' => $type, 'id' => $id];

                if (! $record || ($isUser && ($id === (int) $locked->owner_id || $id === $actor->id || $pending->has($id)))
                    || str_starts_with((string) $before, 'removal_')
                    || ($status === 'active' && $record->membership_ends_on && \Illuminate\Support\Carbon::parse($record->membership_ends_on)->lt(today()))) {
                    $results[] = $result + ['result' => 'unavailable'];
                    continue;
                }
                if ($before === $status) {
                    $results[] = $result + ['result' => 'unchanged'];
                    continue;
                }
                if ($before !== $selection['previous_status']) {
                    $results[] = $result + ['result' => 'stale'];
                    continue;
                }

                if ($isUser) {
                    $locked->users()->updateExistingPivot($id, ['membership_status' => $status]);
                    self::notify($subject, $locked, $before, $status);
                } else {
                    $subject->update(['membership_status' => $status]);
                }

                ClubMemberTimelineEntry::create([
                    'club_id' => $club->id, 'subject_type' => $type, 'subject_id' => $id,
                    'type' => 'status_change', 'title' => __('organization.club.timeline_status_changed'),
                    'occurred_on' => today()->toDateString(), 'created_by' => $actor->id,
                    'from_value' => $before, 'to_value' => $status,
                ]);
                ClubAuditLog::record($club, $actor, $isUser ? 'club.member.updated' : 'club.member.external_updated', $subject, [
                    ($isUser ? 'user_id' : 'external_member_id') => $id,
                    'changed_fields' => ['membership_status'],
                    'changes' => ['membership_status' => ['from' => $before, 'to' => $status]],
                ]);
                $results[] = $result + ['result' => 'updated'];
            }

            return $results;
        });
    }

    public static function notify(User $user, Club $club, string $previousStatus, string $nextStatus): void
    {
        AppNotification::sendLocalized($user, 'club.member.status_updated',
            'membership_status.title', 'membership_status.body', [
                'club' => $club->name,
                'previous' => AppNotification::translatedReplacement('membership_status.status.'.$previousStatus, $previousStatus),
                'next' => AppNotification::translatedReplacement('membership_status.status.'.$nextStatus, $nextStatus),
            ], [
                'club_id' => $club->id,
                'previous_status' => $previousStatus,
                'membership_status' => $nextStatus,
                'url' => '/notifications',
                'deep_link' => 'airmius://notifications',
            ], ['after_commit' => true]);
    }
}
