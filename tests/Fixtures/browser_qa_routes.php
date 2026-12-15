<?php

use App\Models\Club;
use App\Models\Team;
use App\Models\TrainingPlan;
use App\Services\Ai\AirmiusAiService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

$allowed = array_map(fn ($dir) => dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition']);
$stateDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
if (! app()->environment('browser-qa') || ! in_array($stateDir, $allowed, true)
    || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $stateDir.DIRECTORY_SEPARATOR.'airmius.sqlite') {
    throw new RuntimeException('Expected an isolated sport map fixture.');
}

class LocalSportMapTrainingAi extends AirmiusAiService
{
    public function capabilities(?User $user = null): array
    {
        $capabilities = parent::capabilities($user);
        $capabilities['training_plan_generation']['tier'] = 'qa';

        return $capabilities;
    }

    public function generateTrainingPlan(User $user, array $context = [], ?callable $progress = null, ?\App\Models\TrainingAiGeneration $generation = null): array
    {
        return [
            'title' => 'Lokale Vorschau', 'summary' => 'Ein lockerer Einstieg.', 'needs_user_confirmation' => true,
            'provider' => 'qa', 'provider_label' => 'Lokaler Test', 'warnings' => [],
            'settings' => ['goal' => $context['goal'], 'weeks' => 1, 'weekly_sessions' => 1, 'phase' => 'base', 'level' => 'beginner'],
            'items' => [[
                'week' => 1, 'title' => 'Lockerer Lauf', 'sport_type' => 'laufen', 'duration_minutes' => 25,
                'intensity' => 'locker', 'load' => 'low', 'todos' => [], 'metrics' => [],
            ]],
        ];
    }
}

if (PHP_SAPI === 'cli-server' && ($_SERVER['HTTP_X_AIRMIUS_QA_ROUTES'] ?? '') === 'local') {
    if (str_contains((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/training/ai/')) {
        app()->bind(AirmiusAiService::class, LocalSportMapTrainingAi::class);
    }
    config([
        'sport_map.routing.provider' => 'local',
        'services.strava.client_id' => 'qa-local',
        'services.strava.client_secret' => 'qa-local',
        'services.strava.redirect' => null,
    ]);
    Http::preventStrayRequests();
    $sportScenario = $_SERVER['HTTP_X_AIRMIUS_QA_SPORT_SYNC'] ?? '';
    $activities = match ($sportScenario) {
        'timeout' => Http::failedConnection('synthetic-provider-only'),
        'unavailable' => Http::response(['message' => 'synthetic-provider-only'], 503),
        'revoked' => Http::response(['message' => 'synthetic-provider-only'], 401),
        default => Http::response([[
            'id' => 99111, 'name' => 'Lokaler Probelauf', 'type' => 'Run', 'sport_type' => 'Run',
            'distance' => 3000, 'moving_time' => 1020, 'elapsed_time' => 1060,
            'start_date' => today()->subDay()->setHour(10)->toISOString(),
        ]]),
    };
    Http::fake([
        'https://www.strava.com/oauth/token' => Http::response([
            'access_token' => 'qa-route-access-only', 'refresh_token' => 'qa-route-refresh-only',
            'athlete' => ['id' => 999001], 'expires_at' => now()->addHour()->timestamp,
        ]),
        'https://www.strava.com/api/v3/athlete/activities*' => $activities,
    ]);

    return;
}

if (PHP_SAPI !== 'cli' || ($_SERVER['argv'][1] ?? '') !== 'seed-routes') {
    throw new RuntimeException('Expected seed-routes.');
}

$fixture = DB::transaction(function () {
    $suffix = bin2hex(random_bytes(5));
    $users = [];
    foreach (['owner', 'runner', 'outsider'] as $label) {
        $users[$label] = User::factory()->create([
            'email' => 'qa-map-'.$label.'-'.$suffix.'@airmius.test', 'name' => 'QA '.$label.' '.$suffix,
            'birth_date' => '1990-01-01', 'language' => 'de', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $users[$label]->assignRole($label === 'owner' ? 'club_admin' : 'player');
    }
    $club = Club::create(['name' => 'Routen '.$suffix, 'owner_id' => $users['owner']->id, 'verification_status' => 'verified']);
    $club->users()->syncWithoutDetaching([$users['owner']->id => ['role' => 'owner', 'membership_status' => 'active']]);
    $club->users()->attach($users['runner']->id, ['role' => 'member', 'membership_status' => 'active']);
    $team = Team::create(['name' => 'Laufgruppe '.$suffix, 'club_id' => $club->id, 'sport_type' => 'running']);
    $team->users()->attach($users['owner']->id, ['role' => 'Coach']);
    $team->users()->attach($users['runner']->id, ['role' => 'Player']);

    $plan = TrainingPlan::create([
        'created_by' => $users['owner']->id, 'team_id' => $team->id,
        'title' => 'Routentest '.$suffix, 'cadence' => 'weekly', 'status' => 'draft', 'share_permission' => 'read',
    ]);
    $plan->assignments()->create(['user_id' => $users['runner']->id, 'permission' => 'read']);

    return [
        'planId' => $plan->id,
        'owner' => strstr($users['owner']->email, '@', true), 'runner' => strstr($users['runner']->email, '@', true),
        'outsider' => strstr($users['outsider']->email, '@', true), 'team' => $team->name, 'teamId' => $team->id,
        'runnerId' => $users['runner']->id, 'clubId' => $club->id,
    ];
});
echo 'BROWSER_QA_ROUTES='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
