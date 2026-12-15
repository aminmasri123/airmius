<?php

namespace Tests\Feature;

use App\Models\ConnectedSportAccount;
use App\Models\ConnectedSportActivity;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SportProviderResilienceTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'synthetic-provider-only';

    private const STRAVA = 'https://www.strava.com/api/v3/athlete/activities*';

    private const CALLBACK = '/settings/sport-integrations/strava/callback';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (['strava', 'google_fit'] as $name) {
            config(["services.$name.client_id" => 'test-only', "services.$name.client_secret" => self::MARKER]);
        }
    }

    private function account(User $owner, string $provider = 'strava', bool $expired = false): ConnectedSportAccount
    {
        return ConnectedSportAccount::create([
            'user_id' => $owner->id, 'provider' => $provider, 'status' => 'connected',
            'display_name' => 'Test account', 'provider_user_id' => self::MARKER.'-id',
            'access_token' => self::MARKER.'-access', 'refresh_token' => self::MARKER.'-refresh',
            'token_expires_at' => $expired ? now()->subMinute() : now()->addHour(),
            'last_synced_at' => now()->subDays(10)->startOfDay(),
        ]);
    }

    public function test_strava_outage_preserves_the_checkpoint_and_retry_imports_once(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $checkpoint = $account->last_synced_at;
        $activity = [['id' => 37, 'name' => 'Synthetic run', 'type' => 'Run', 'start_date' => now()->subDays(9)->toIso8601String()]];
        Http::fake([self::STRAVA => Http::sequence()->push(['message' => self::MARKER], 503)->push($activity)->push($activity)]);
        Sanctum::actingAs($owner);
        $url = "/api/v1/sport-integrations/accounts/{$account->id}/sync";
        $this->postJson($url)->assertUnprocessable()->assertDontSee(self::MARKER)
            ->assertJsonPath('data.account.sync_summary.sync_error', 'temporary');
        $this->assertTrue($account->refresh()->last_synced_at->equalTo($checkpoint));
        $this->assertSame('connected', $account->status);
        $this->assertStringNotContainsString(self::MARKER, json_encode($account->sync_summary));
        $this->postJson($url)->assertOk()->assertJsonPath('data.imported', 1)->assertJsonMissingPath('data.account.sync_summary.sync_error');
        $this->assertStringContainsString('after='.$checkpoint->copy()->subDays(7)->timestamp, Http::recorded()[1][0]->url());
        $this->postJson($url)->assertOk();
        $this->assertSame(1, ConnectedSportActivity::count());
    }

    public function test_timeout_does_not_skip_the_next_account_in_the_scheduled_sync(): void
    {
        $first = $this->account(User::factory()->create());
        $second = $this->account(User::factory()->create());
        $checkpoint = $first->last_synced_at;
        Http::fake([self::STRAVA => Http::sequence()->pushFailedConnection(self::MARKER)->push([])->push([])->push([])]);
        $this->artisan('airmius:sync-sport-integrations')->expectsOutputToContain('Erfolgreich: 1, fehlgeschlagen: 1')->assertSuccessful();
        $this->assertTrue($first->refresh()->last_synced_at->equalTo($checkpoint));
        $this->assertTrue($second->refresh()->last_synced_at->isToday());
        $this->artisan('airmius:sync-sport-integrations')->expectsOutputToContain('Erfolgreich: 2, fehlgeschlagen: 0')->assertSuccessful();
        $this->assertTrue($first->refresh()->last_synced_at->isToday());
    }

    public function test_temporary_refresh_failure_recovers_but_revoked_access_requires_reconnection(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner, 'google_fit', true);
        $checkpoint = $account->last_synced_at;
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push(['error_description' => self::MARKER], 503)
                ->push(['access_token' => 'rotated', 'refresh_token' => 'rotated-refresh', 'expires_in' => 1800])
                ->push(['error' => 'invalid_grant', 'error_description' => self::MARKER], 400),
            'https://www.googleapis.com/fitness/*' => Http::response(['bucket' => []]),
        ]);
        Sanctum::actingAs($owner);
        $url = "/api/v1/sport-integrations/accounts/{$account->id}/sync";
        $this->postJson($url)->assertUnprocessable()->assertJsonPath('data.account.status', 'connected')->assertDontSee(self::MARKER);
        $this->assertTrue($account->refresh()->last_synced_at->equalTo($checkpoint));
        $this->postJson($url)->assertOk()->assertDontSee('rotated');
        $this->assertSame('rotated-refresh', $account->refresh()->refresh_token);
        $checkpoint = $account->last_synced_at;
        $this->travel(1)->hours();
        $this->postJson($url)->assertUnprocessable()->assertDontSee(self::MARKER)
            ->assertJsonPath('data.account.status', 'error')
            ->assertJsonPath('data.account.sync_summary.sync_error', 'reconnect');
        $this->assertTrue($account->refresh()->last_synced_at->equalTo($checkpoint));
    }

    public function test_profile_settings_and_mobile_accounts_hide_old_provider_errors_and_credentials(): void
    {
        $owner = User::factory()->create(['remember_token' => self::MARKER.'-remember']);
        $account = $this->account($owner);
        $account->update(['sync_summary' => [
            'strava_status' => 503, 'strava_error' => self::MARKER, 'message' => self::MARKER, 'debug' => self::MARKER,
        ]]);
        SocialAccount::create([
            'user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => self::MARKER.'-external',
            'email' => 'profile@example.test', 'access_token' => self::MARKER.'-social',
            'refresh_token' => self::MARKER.'-social-refresh',
        ]);
        $this->actingAs($owner)->get('/settings?tab=integrations')->assertOk()->assertDontSee(self::MARKER);
        $this->get('/settings?tab=privacy')->assertOk()->assertDontSee(self::MARKER);
        $this->get('/settings')->assertOk()->assertDontSee(self::MARKER);
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/me')->assertOk()->assertDontSee(self::MARKER)->assertJsonMissingPath('data.password');
        $this->getJson('/api/v1/sport-integrations')->assertOk()->assertDontSee(self::MARKER);
        $this->getJson('/api/v1/privacy')->assertOk()->assertDontSee(self::MARKER);
        Http::assertNothingSent();
    }

    public function test_a_repeated_mobile_request_cannot_downgrade_a_working_connection(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/sport-integrations/strava/request')
            ->assertOk()->assertJsonPath('data.account_id', $account->id)->assertJsonPath('data.status', 'connected');
        $this->assertSame('connected', $account->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_malformed_success_response_never_partially_imports_or_advances_the_checkpoint(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $checkpoint = $account->last_synced_at;
        $activity = ['id' => 741, 'name' => 'Test run', 'type' => 'Run'];
        Http::fake([self::STRAVA => Http::sequence()
            ->push('invalid JSON')
            ->push(['error' => self::MARKER])
            ->push([$activity, ['id' => 742, 'start_date' => 'invalid-date']])
            ->push([$activity])]);
        Sanctum::actingAs($user);
        $url = "/api/v1/sport-integrations/accounts/{$account->id}/sync";
        foreach (range(1, 3) as $attempt) {
            $this->postJson($url)->assertUnprocessable()->assertDontSee(self::MARKER);
            $this->assertSame(0, ConnectedSportActivity::count());
            $this->assertTrue($account->refresh()->last_synced_at->equalTo($checkpoint));
        }
        $this->postJson($url)->assertOk()->assertJsonPath('data.imported', 1);
    }

    public function test_google_fit_retry_imports_the_same_daily_bucket_only_once(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner, 'google_fit');
        $checkpoint = $account->last_synced_at;
        $bucket = ['bucket' => [[
            'startTimeMillis' => now()->startOfDay()->getTimestampMs(),
            'dataset' => [['point' => [[
                'dataTypeName' => 'com.google.distance.delta', 'value' => [['fpVal' => 3000]],
            ]]]],
        ]]];
        Http::fake(['https://www.googleapis.com/fitness/*' => Http::sequence()
            ->push(['error' => ['message' => self::MARKER]], 429)
            ->push($bucket)->push($bucket)]);
        Sanctum::actingAs($owner);
        $url = "/api/v1/sport-integrations/accounts/{$account->id}/sync";
        $this->postJson($url)->assertUnprocessable()->assertDontSee(self::MARKER);
        $this->assertTrue($account->refresh()->last_synced_at->equalTo($checkpoint));
        $this->postJson($url)->assertOk()->assertJsonPath('data.imported', 1);
        $this->postJson($url)->assertOk()->assertJsonPath('data.imported', 1);
        $this->assertEquals(3000, ConnectedSportActivity::sole()->distance_meters);
    }

    public function test_invalid_callback_inputs_cannot_replace_an_existing_connection(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $this->actingAs($owner);
        Http::fake(['https://www.strava.com/oauth/token' => Http::response(['access_token' => ''])]);
        $this->get('/settings/sport-integrations/google-fit/callback?state='.$this->begin().'&code=test')
            ->assertSessionHas('error');
        $this->get(self::CALLBACK.'?error='.self::MARKER.'&state='.$this->begin())
            ->assertSessionHas('error', fn ($error) => ! str_contains($error, self::MARKER));
        $state = $this->begin();
        $this->actingAs(User::factory()->create())->get(self::CALLBACK.'?state='.$state.'&code=test')->assertSessionHas('error');
        Http::assertNothingSent();
        $this->actingAs($owner);
        $this->get(self::CALLBACK.'?code=test&state='.$this->begin())->assertSessionHas('error');
        $this->assertSame(self::MARKER.'-access', $account->refresh()->access_token);
        $this->assertSame(1, ConnectedSportAccount::count());
    }

    public function test_a_planned_provider_cannot_report_a_successful_sync_without_importing(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/sport-integrations/garmin/request')->assertOk()->json('data.account_id');
        $this->postJson("/api/v1/sport-integrations/accounts/$id/sync")
            ->assertUnprocessable()
            ->assertJsonPath('data.ok', false)
            ->assertJsonPath('data.account.status', 'requested')
            ->assertJsonPath('data.account.last_synced_at', null);
        Http::assertNothingSent();
    }

    private function begin(): string
    {
        $response = $this->get('/settings/sport-integrations/strava/connect')->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);

        return $params['state'];
    }

    public function test_callback_refuses_expired_mismatched_and_replayed_states_and_keeps_failures_private(): void
    {
        $this->actingAs(User::factory()->create());
        Http::fake(['https://www.strava.com/oauth/token' => Http::sequence()
            ->push(['error_description' => self::MARKER], 400)
            ->pushFailedConnection(self::MARKER)
            ->push(['access_token' => self::MARKER, 'athlete' => ['id' => 77], 'expires_at' => now()->addHour()->timestamp])]);
        $state = $this->begin();
        $this->travel(16)->minutes();
        $this->get(self::CALLBACK.'?code=test&state='.$state)->assertSessionHas('error');
        Http::assertNothingSent();
        $state = $this->begin();
        Log::spy();
        $this->get(self::CALLBACK.'?state=wrong&code=test')->assertSessionHas('error');
        $this->get(self::CALLBACK.'?state='.$state.'&code=test')->assertSessionHas('error', fn ($error) => ! str_contains($error, self::MARKER));
        $this->get(self::CALLBACK.'?state='.$state.'&code=test')->assertSessionHas('error');
        Http::assertSentCount(1);
        $this->get(self::CALLBACK.'?code=test&state='.$this->begin())->assertSessionHas('error');
        $this->assertSame(0, ConnectedSportAccount::count());
        $this->get(self::CALLBACK.'?code=test&state='.$this->begin())->assertSessionHas('success');
        $this->assertSame('connected', ConnectedSportAccount::sole()->status);
        Log::shouldNotHaveReceived('warning', fn (...$args) => str_contains(json_encode($args), self::MARKER)
            || str_contains(json_encode($args), $state));
    }
}
