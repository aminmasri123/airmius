<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Club;
use App\Models\OrganizationJob;
use App\Models\OrganizationJobInterest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class SelectiveConsentHandoffTest extends TestCase
{
    use RefreshDatabase;

    private function profile(): User
    {
        return User::factory()->create([
            'birth_date' => now()->subYears(25), 'ads_personalization_consent' => true,
            'ads_measurement_consent' => true, 'product_analytics_consent' => true,
        ]);
    }

    private function share(User $candidate): OrganizationJobInterest
    {
        $club = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $job = OrganizationJob::create([
            'club_id' => $club->id, 'created_by' => $club->owner_id, 'title' => 'Training',
            'type' => 'professional', 'description' => 'Club role', 'is_published' => true, 'published_at' => now(),
        ]);

        return OrganizationJobInterest::create([
            'organization_job_id' => $job->id, 'user_id' => $candidate->id, 'name' => $candidate->name,
            'email' => $candidate->email, 'status' => 'new', 'shared_profile_fields' => ['sports'],
            'profile_consent_at' => now(), 'allow_in_app_contact' => true,
        ]);
    }

    public function test_one_settings_request_persists_only_the_selected_withdrawals_and_their_audit(): void
    {
        $user = $this->profile();
        $other = $this->profile();
        $own = $this->share($user);
        $foreign = $this->share($other);
        Sanctum::actingAs($user);
        $fields = ['ads_measurement_consent' => false, 'product_analytics_consent' => false, 'profile_visibility' => 'private'];
        $this->patchJson('/api/v1/settings', $fields)->assertOk();
        $this->getJson('/api/v1/privacy')->assertOk()
            ->assertJsonPath('data.privacy_settings.profile_visibility', 'private')
            ->assertJsonPath('data.privacy_settings.ads_personalization_consent', true)
            ->assertJsonPath('data.privacy_settings.ads_measurement_consent', false)
            ->assertJsonPath('data.privacy_settings.product_analytics_consent', false);
        $log = Activity::where('type', 'privacy.consent_withdrawn');
        $entry = $log->sole();
        $this->assertSame($user->id, $entry->user_id);
        $this->assertEqualsCanonicalizing(['ads_measurement', 'product_analytics'], $entry->data['consents']);
        $this->assertNotEmpty($entry->data['withdrawn_at']);
        $this->assertNotNull($own->refresh()->profile_consent_at);
        $this->assertTrue($other->refresh()->ads_measurement_consent);

        // A retry or the second request from an older app must not duplicate the audit.
        $this->patchJson('/api/v1/settings', $fields)->assertOk();
        $this->postJson('/api/v1/privacy/withdraw-consents', ['consents' => ['ads_measurement', 'product_analytics']])->assertOk();
        $this->assertSame(1, $log->count());
        $this->postJson('/api/v1/privacy/withdraw-consents', ['consents' => ['all']])->assertOk()
            ->assertJsonPath('data.withdrawn_consents.3', 'recruiting_profile_sharing');
        $this->assertSame(2, $log->count());
        $this->assertNull($own->refresh()->profile_consent_at);
        $this->assertNull($own->shared_profile_fields);
        $this->assertTrue($own->allow_in_app_contact);
        $this->assertSame('new', $own->status);
        $this->assertNotNull($foreign->refresh()->profile_consent_at);
    }

    public function test_an_audit_failure_rolls_back_switches_profile_and_the_analytics_event(): void
    {
        $user = $this->profile();
        $before = $user->refresh()->profile_visibility;
        $event = 'eloquent.creating: '.Activity::class;
        $fail = true;
        Event::listen($event, static function (Activity $activity) use (&$fail) {
            if ($fail && $activity->type === 'privacy.consent_withdrawn') {
                throw new RuntimeException('Simulated audit failure');
            }
        });
        Sanctum::actingAs($user);
        $fields = ['ads_measurement_consent' => false, 'product_analytics_consent' => false, 'profile_visibility' => 'private'];
        $this->patchJson('/api/v1/settings', $fields)->assertServerError();
        $this->assertTrue($user->refresh()->ads_measurement_consent);
        $this->assertTrue($user->product_analytics_consent);
        $this->assertSame($before, $user->profile_visibility);
        $this->assertSame(0, Activity::whereIn('type', ['privacy.consent_updated', 'privacy.consent_withdrawn'])->count());
        $fail = false;
        $this->patchJson('/api/v1/settings', $fields)->assertOk();
        $this->assertFalse($user->refresh()->product_analytics_consent);
        $this->assertSame(1, Activity::where('type', 'privacy.consent_withdrawn')->count());
    }

    public function test_web_saving_one_switch_keeps_recruiting_while_confirmed_all_revokes_it(): void
    {
        $user = $this->profile();
        $shared = $this->share($user);
        $this->actingAs($user)->put(route('auth.settings.update'), ['ads_personalization_consent' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($user->refresh()->ads_personalization_consent);
        $this->assertTrue($user->ads_measurement_consent);
        $this->assertNotNull($shared->refresh()->profile_consent_at);
        $this->assertSame(['ads_personalization'], Activity::where('type', 'privacy.consent_withdrawn')->sole()->data['consents']);
        $this->post(route('auth.settings.privacy.withdraw-consents'), ['consents' => ['all']])->assertSessionHasNoErrors();
        $this->assertNull($shared->refresh()->profile_consent_at);
        $this->assertTrue($shared->allow_in_app_contact);
    }
}
