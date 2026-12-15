<?php

use App\Models\Conversation;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\File;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

$allowed = array_map(fn ($dir) => dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition']);
$stateDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
if (PHP_SAPI !== 'cli' || ($_SERVER['argv'][1] ?? '') !== 'seed-teams' || ! app()->environment('browser-qa')
    || ! in_array($stateDir, $allowed, true) || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $stateDir.DIRECTORY_SEPARATOR.'airmius.sqlite'
    || ! str_ends_with($owner->email, '@airmius.test')) {
    throw new RuntimeException('Expected an isolated team fixture.');
}

foreach (['A', 'B'] as $label) {
    $club = $clubs[$label];
    $team = Team::where('club_id', $club['id'])->where('name', $club['team'])->firstOrFail();
    $memberId = $team->users()->where('users.email', $club['memberLogin'].'@airmius.test')->firstOrFail()->id;
    $clubs[$label] += ['teamId' => $team->id, 'memberId' => $memberId];
    $chat = Conversation::create(['type' => 'team', 'club_id' => $club['id'], 'team_id' => $team->id]);
    $chat->users()->attach($memberId, ['joined_at' => now()]);
    $file = File::create([
        'user_id' => $owner->id, 'club_id' => $club['id'], 'team_id' => $team->id,
        'path' => 'private-files/qa-team-'.$team->id.'.txt', 'display_name' => 'Übungsplan '.$team->id,
        'size' => 42, 'type' => 'text/plain',
    ]);
    $clubs[$label] += ['chatId' => $chat->id, 'fileId' => $file->id];
    $sessions = [];
    foreach ([2 => 'present', 16 => 'absent', 60 => 'late', 65 => null] as $days => $attendance) {
        $start = now()->subDays($days)->setTime(16, 0);
        $event = Event::create([
            'user_id' => $owner->id, 'club_id' => $club['id'], 'team_id' => $team->id,
            'type' => 'training', 'visibility' => 'private', 'status' => 'scheduled',
            'title' => 'Übung '.$team->id.'-'.$days, 'start_time' => $start, 'end_time' => $start->copy()->addHour(),
            'completed_at' => $attendance ? $start->copy()->addHours(2) : null,
        ]);
        if ($attendance) {
            EventParticipant::create([
                'user_id' => $memberId, 'event_id' => $event->id, 'status' => 'yes',
                'attendance_status' => $attendance, 'eligible_at' => $start,
                'attendance_verified_at' => $start->copy()->addHour(), 'attendance_verified_by' => $owner->id,
            ]);
        }
        $sessions[] = ['id' => $event->id, 'attendance' => $attendance];
    }
    $clubs[$label]['sessions'] = $sessions;
    $clubs[$label]['trainingId'] = Event::create([
        'user_id' => $owner->id, 'club_id' => $club['id'], 'team_id' => $team->id,
        'type' => 'training', 'visibility' => 'private', 'status' => 'scheduled',
        'title' => 'Teamtraining '.$team->id, 'start_time' => now()->addDay(),
    ])->id;
}
