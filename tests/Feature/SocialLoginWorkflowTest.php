<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use App\Support\MobileTwoFactorChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Tests\TestCase;

final class SocialLoginWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private array $identity = ['sub' => 'qa-social-1', 'email' => 'fixture@example.test', 'name' => 'QA Anna', 'email_verified' => true];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (['google', 'microsoft'] as $provider) {
            config(["services.$provider.client_id" => 'local-client', "services.$provider.client_secret" => 'synthetic-only']);
        }

        // Exercise Socialite's own session state. No provider traffic or real credentials.
        Socialite::shouldReceive('driver')->andReturnUsing(function ($provider) {
            $driver = new class(request(), 'qa', 'qa', route('social-auth.callback', $provider)) extends GoogleProvider {
                public array $identity;

                public function getAccessTokenResponse($code)
                {
                    if ($code !== 'local-ok') {
                        throw new \RuntimeException('Do not display provider internals');
                    }

                    return ['access_token' => 'synthetic-provider-only'];
                }

                protected function getUserByToken($token)
                {
                    return $this->identity;
                }
            };
            $driver->identity = $this->identity;

            return $driver;
        });
    }

    private function start(array $params = [], string $provider = 'google'): string
    {
        $response = $this->get(route('social-auth.redirect', ['provider' => $provider] + $params))->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY) ?? '', $query);
        $this->assertNotEmpty($query['state'] ?? null);

        return $query['state'];
    }

    private function finish(string $state, array $params = [], string $provider = 'google')
    {
        return $this->get(route('social-auth.callback', ['provider' => $provider, 'state' => $state] + $params + ['code' => 'local-ok']));
    }

    private function link(User $user, string $provider = 'google'): void
    {
        SocialAccount::create(['provider' => $provider, 'provider_user_id' => $this->identity['sub'], 'user_id' => $user->id]);
    }

    private function mobileStart(string $verifier): string
    {
        return $this->start([
            'mobile' => 1, 'return_url' => 'airmius://auth/callback', 'locale' => 'de',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]);
    }

    private function handoff(string $state): string
    {
        $response = $this->finish($state)->assertRedirect()->assertHeader('Referrer-Policy', 'no-referrer');
        $url = $response->headers->get('Location');
        $this->assertStringStartsWith('airmius://auth/callback#', $url);
        $this->assertStringNotContainsString('token=', $url);
        $this->assertStringNotContainsString('synthetic-provider', $url);
        parse_str(parse_url($url, PHP_URL_FRAGMENT), $query);
        $this->assertNotEmpty($query['code'] ?? null);

        return $query['code'];
    }

    public function test_new_user_and_repeat_login_preserve_intended_path_and_same_identity(): void
    {
        $state = $this->start(['account_type' => 'coach', 'redirect' => '/training']);
        $this->finish($state)->assertRedirect('/training')->assertSessionHas('social_auth.account_type', 'coach');
        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertArrayNotHasKey('access_token', SocialAccount::sole()->toArray());
        Auth::logout();
        $this->finish($this->start())->assertRedirect(route('auth.home'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_accounts', 1);
    }

    public function test_cancel_returns_to_login_without_user_or_provider_error_or_stale_route(): void
    {
        $state = $this->start(['redirect' => '/training']);
        $result = $this->finish($state, ['error' => 'access_denied', 'error_description' => 'internal QA', 'code' => null]);
        $result->assertRedirect(route('login'))->assertSessionHasErrors('social')->assertSessionMissing('state');
        $this->assertStringNotContainsString('internal QA', session('errors')->first('social'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->finish($state)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->finish($this->start())->assertRedirect(route('auth.home'));
    }

    public function test_expired_flow_and_provider_error_allow_a_fresh_attempt(): void
    {
        $state = $this->start();
        $this->travel(16)->minutes();
        $this->finish($state)->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->finish($this->start(), ['code' => 'provider-failed'])->assertSessionHasErrors('social');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->finish($this->start())->assertRedirect(route('auth.home'));
    }

    public function test_first_link_for_a_known_address_requires_the_signed_in_owner(): void
    {
        $owner = User::factory()->create(['email' => $this->identity['email']]);
        $this->identity['email'] = strtoupper($owner->email);
        $this->finish($this->start())->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('social_accounts', 0);
        $this->actingAs($owner);
        $this->finish($this->start(['link' => 1]))->assertRedirect(route('auth.settings'));
        $this->assertSame($owner->id, SocialAccount::sole()->user_id);
    }

    public function test_linking_never_switches_a_signed_in_browser_to_another_owner(): void
    {
        $owner = User::factory()->create();
        $this->link($owner);
        $viewer = User::factory()->create();
        $this->actingAs($viewer);
        $this->finish($this->start(['link' => 1]))->assertRedirect(route('auth.settings'))->assertSessionHas('error');
        $this->assertAuthenticatedAs($viewer);
        $this->assertSame($owner->id, SocialAccount::sole()->user_id);
    }

    public function test_callback_belongs_to_the_original_provider_session_and_account(): void
    {
        $this->finish($this->start(), [], 'microsoft')->assertSessionHasErrors('social');
        $this->finish('expired-state')->assertSessionHasErrors('social');
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->actingAs($first);
        $state = $this->start(['link' => 1]);
        $this->actingAs($second);
        $this->finish($state)->assertRedirect(route('auth.settings'));
        $this->assertAuthenticatedAs($second);
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_web_login_requires_the_second_factor_for_a_linked_account(): void
    {
        $owner = User::factory()->create(['two_factor_secret' => encrypt('local'), 'two_factor_confirmed_at' => now()]);
        $this->link($owner);
        $this->finish($this->start())->assertRedirect(route('two-factor.login'))->assertSessionHas('login.id', $owner->id);
        $this->assertGuest();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_mobile_handoff_keeps_the_browser_account_separate_and_can_be_redeemed_once(): void
    {
        $browser = User::factory()->create();
        $this->actingAs($browser);
        $verifier = str_repeat('v', 43);
        $code = $this->handoff($this->mobileStart($verifier));
        $mobile = User::where('email', $this->identity['email'])->sole();
        $this->assertSame($mobile->id, SocialAccount::sole()->user_id);
        $this->assertAuthenticatedAs($browser);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $endpoint = '/api/v1/auth/social/exchange';
        $this->postJson($endpoint, ['code' => $code, 'verifier' => str_repeat('b', 43)])->assertUnprocessable();
        $this->postJson($endpoint, compact('code', 'verifier'))->assertOk()
            ->assertJsonPath('data.user.id', $mobile->id)->assertJsonStructure(['data' => ['token']]);
        $this->postJson($endpoint, compact('code', 'verifier'))->assertUnprocessable();
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_mobile_authentication_requires_the_second_factor_before_creating_a_session(): void
    {
        $owner = User::factory()->create(['two_factor_secret' => encrypt('local'), 'two_factor_confirmed_at' => now()]);
        $this->link($owner);
        $verifier = str_repeat('s', 43);
        $code = $this->handoff($this->mobileStart($verifier));
        $response = $this->postJson('/api/v1/auth/social/exchange', compact('code', 'verifier'))
            ->assertStatus(202)->assertJsonPath('data.two_factor_required', true)->assertJsonMissingPath('data.token');
        $this->assertSame($owner->id, app(MobileTwoFactorChallenge::class)->find($response->json('data.challenge_token'))['user_id']);
        $this->assertGuest();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_expired_mobile_handoff_and_revoked_access_create_no_token(): void
    {
        $owner = User::factory()->create();
        $this->link($owner);
        $verifier = str_repeat('q', 43);
        $code = $this->handoff($this->mobileStart($verifier));
        $this->travel(3)->minutes();
        $this->postJson('/api/v1/auth/social/exchange', compact('code', 'verifier'))->assertUnprocessable();
        $code = $this->handoff($this->mobileStart($verifier));
        $owner->forceFill(['account_status' => 'suspended'])->save();
        $this->postJson('/api/v1/auth/social/exchange', compact('code', 'verifier'))->assertStatus(423);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_mobile_cancellation_and_unconfigured_provider_return_a_recognizable_error(): void
    {
        $state = $this->mobileStart(str_repeat('b', 43));
        $result = $this->finish($state, ['error' => 'access_denied']);
        $this->assertStringStartsWith('airmius://auth/callback#error=cancelled', $result->headers->get('Location'));
        config(['services.microsoft.client_id' => null]);
        $this->get('/auth/microsoft/redirect')->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_unverified_address_does_not_skip_verification_and_web_redirect_stays_local(): void
    {
        unset($this->identity['email_verified']);
        $this->finish($this->start(['redirect' => 'https://other.invalid/'], 'microsoft'), [], 'microsoft')
            ->assertRedirect(route('auth.home'));
        $this->assertFalse(User::sole()->hasVerifiedEmail());
    }
}
