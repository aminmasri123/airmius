<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Club;
use App\Models\FamilyCalendarEntry;
use App\Models\Notification;
use App\Models\Post;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use App\Services\UserPrivacyExportService;
use App\Services\UserPrivacyRetentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification as Notifications;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivacyRightsProcessTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_download_privacy_export_from_web_settings(): void
    {
        $user = User::factory()->create([
            'first_name' => 'Amina',
            'last_name' => 'Runner',
            'name' => 'Amina Runner',
            'email' => 'amina@example.test',
            'ads_personalization_consent' => true,
            'ads_measurement_consent' => true,
            'city' => 'Berlin',
        ]);
        $owner = User::factory()->create();
        $club = Club::factory()->create(['name' => 'Airmius SC', 'owner_id' => $owner->id]);
        $team = Team::factory()->create(['name' => 'U18 Sprint', 'club_id' => $club->id]);

        $user->clubs()->attach($club->id, ['role' => 'player', 'membership_status' => 'active']);
        $user->teams()->attach($team->id, ['role' => 'athlete']);
        Post::factory()->create([
            'user_id' => $user->id,
            'club_id' => $club->id,
            'team_id' => $team->id,
            'content' => 'Intervalltraining erfolgreich beendet.',
            'visibility' => 'team',
        ]);
        FamilyCalendarEntry::create([
            'user_id' => $user->id,
            'team_id' => $team->id,
            'shared_with_team' => true,
            'title' => 'Eigener Vereinstermin',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
        ]);
        Notification::create([
            'user_id' => $user->id,
            'type' => 'training.reminder',
            'data' => ['title' => 'Training'],
            'read' => false,
        ]);

        $response = $this->actingAs($user)->get(route('auth.settings.privacy.export'));

        $response->assertOk();
        $this->assertStringContainsString('application/json', (string) $response->headers->get('content-type'));

        $payload = json_decode($response->streamedContent(), true);

        $this->assertSame('airmius.privacy-export.v1', $payload['schema']);
        $this->assertSame('amina@example.test', $payload['profile']['email']);
        $this->assertTrue($payload['privacy_settings']['ads_personalization_consent']);
        $this->assertSame('Airmius SC', $payload['clubs'][0]['name']);
        $this->assertSame('U18 Sprint', $payload['teams'][0]['name']);
        $this->assertSame('Intervalltraining erfolgreich beendet.', $payload['content']['posts'][0]['content']);
        $this->assertSame('Eigener Vereinstermin', $payload['content']['family_calendar_entries'][0]['title']);
        $this->assertTrue($payload['content']['family_calendar_entries'][0]['shared_with_team']);
        $this->assertSame('auth.settings.privacy.export', $payload['rights']['export']['web_route']);
        $this->assertSame('airmius.privacy-rights-process.v1', $payload['rights']['process']['schema']);
        $this->assertSame(30, $payload['rights']['process']['cases']['access']['deadline_days']);
        $this->assertSame('email_code_bound_to_selected_categories', $payload['rights']['process']['cases']['erasure']['identity_check']);
        $this->assertContains('current-user.destroy', $payload['rights']['deletion']['web_routes']);
        $this->assertSame('legal.data-erasure', $payload['rights']['partial_data_erasure']['public_information_route']);
    }

    public function test_calendar_export_includes_only_entries_owned_by_or_about_the_data_subject(): void
    {
        $child = User::factory()->create();
        $guardian = User::factory()->create();
        $otherAthlete = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        FamilyCalendarEntry::create([
            'user_id' => $child->id,
            'title' => 'Child private appointment',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
        ]);
        FamilyCalendarEntry::create([
            'user_id' => $guardian->id,
            'child_user_id' => $child->id,
            'club_id' => $club->id,
            'title' => 'Guardian appointment for child',
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addHour(),
        ]);
        FamilyCalendarEntry::create([
            'user_id' => $otherAthlete->id,
            'shared_with_team' => true,
            'team_id' => $team->id,
            'title' => 'Another athlete shared appointment',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
        ]);

        $entries = app(UserPrivacyExportService::class)->export($child)['content']['family_calendar_entries'];

        $this->assertSame(
            ['Child private appointment', 'Guardian appointment for child'],
            collect($entries)->pluck('title')->all(),
        );
    }

    public function test_privacy_anonymization_removes_calendar_entries_owned_by_or_about_the_user(): void
    {
        $user = User::factory()->create();
        $guardian = User::factory()->create();
        $other = User::factory()->create();
        $owned = FamilyCalendarEntry::create([
            'user_id' => $user->id,
            'title' => 'Private appointment',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
        ]);
        $aboutUser = FamilyCalendarEntry::create([
            'user_id' => $guardian->id,
            'child_user_id' => $user->id,
            'title' => 'Guardian appointment',
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addHour(),
        ]);
        $otherEntry = FamilyCalendarEntry::create([
            'user_id' => $other->id,
            'title' => 'Other user appointment',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
        ]);

        app(UserPrivacyRetentionService::class)->anonymize($user);

        $this->assertDatabaseMissing('family_calendar_entries', ['id' => $owned->id]);
        $this->assertDatabaseMissing('family_calendar_entries', ['id' => $aboutUser->id]);
        $this->assertDatabaseHas('family_calendar_entries', ['id' => $otherEntry->id]);
    }

    public function test_mobile_user_can_read_privacy_rights_process_matrix(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/privacy/rights-process')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')
            ->assertJsonPath('data.schema', 'airmius.privacy-rights-process.v1')
            ->assertJsonPath('data.default_response_deadline_days', 30)
            ->assertJsonPath('data.case_controls.identity_verification_required', true)
            ->assertJsonPath('data.case_controls.decision_note_required', true)
            ->assertJsonPath('data.cases.access.status', 'implemented')
            ->assertJsonPath('data.cases.rectification.identity_check', 'authenticated_session_with_unique_email_validation')
            ->assertJsonPath('data.cases.restriction.status', 'implemented')
            ->assertJsonPath('data.cases.restriction.channels.case_queue', 'privacy.support_case.restriction')
            ->assertJsonPath('data.cases.objection.status', 'implemented')
            ->assertJsonPath('data.cases.objection.channels.case_queue', 'privacy.support_case.objection')
            ->assertJsonPath('data.cases.erasure.channels.api_routes.1', 'api.v1.privacy.data-erasure.destroy');
    }

    public function test_user_can_correct_personal_data_from_web_privacy_process(): void
    {
        Notifications::fake();
        $user = User::factory()->create([
            'first_name' => 'Old',
            'last_name' => 'Name',
            'name' => 'Old Name',
            'email' => 'old@example.test',
            'country' => 'DE',
            'city' => 'Bonn',
        ]);

        $this->actingAs($user)
            ->patch(route('auth.settings.privacy.correct'), [
                'first_name' => 'Neue',
                'last_name' => 'Person',
                'email' => 'neu@example.test',
                'country' => 'fr',
                'city' => 'Paris',
                'profile_visibility' => 'private',
            ])
            ->assertRedirect();

        $fresh = $user->fresh();

        $this->assertSame('Neue Person', $fresh->name);
        $this->assertSame('old@example.test', $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $link = null;
        Notifications::assertSentOnDemand(AccountSecurityNotice::class, function ($notice, $channels, $recipient) use (&$link) {
            if ($recipient->routes['mail'] !== 'neu@example.test') {
                return false;
            }
            $link = $notice->verificationUrl;

            return filled($link);
        });
        $this->actingAs(User::factory()->create())->getJson($link)->assertGone();
        $this->actingAs($user)->get($link)->assertRedirect(route('profile.show'));
        $this->getJson($link)->assertGone();
        $this->assertSame('neu@example.test', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame('FR', $fresh->country);
        $this->assertSame('Paris', $fresh->city);
        $this->assertSame('private', $fresh->profile_visibility);
        $this->assertDatabaseHas('activities', [
            'user_id' => $user->id,
            'type' => 'privacy.profile_corrected',
        ]);
    }

    public function test_mobile_user_can_export_and_correct_privacy_data(): void
    {
        $user = User::factory()->create([
            'first_name' => 'Mobile',
            'last_name' => 'Tester',
            'name' => 'Mobile Tester',
            'email' => 'mobile@example.test',
            'city' => 'Hamburg',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/privacy/export')
            ->assertOk()
            ->assertJsonPath('data.schema', 'airmius.privacy-export.v1')
            ->assertJsonPath('data.profile.email', 'mobile@example.test')
            ->assertJsonPath('data.rights.correction.api_route', 'api.v1.privacy.correct');

        $this->patchJson('/api/v1/privacy/correction', [
            'first_name' => 'Mobile',
            'last_name' => 'Korrigiert',
            'city' => 'Koeln',
            'direct_message_privacy' => 'friends',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Mobile Korrigiert')
            ->assertJsonPath('data.city', 'Koeln')
            ->assertJsonPath('data.direct_message_privacy', 'friends');
    }

    public function test_withdrawal_requires_explicit_selection_on_web_and_mobile(): void
    {
        $user = User::factory()->create(['ads_measurement_consent' => true]);
        $this->actingAs($user);

        foreach ([[], ['consents' => null], ['consents' => []]] as $payload) {
            $this->post(route('auth.settings.privacy.withdraw-consents'), $payload)
                ->assertSessionHasErrors('consents');
            $this->postJson('/api/v1/privacy/withdraw-consents', $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('consents');
        }

        $this->assertTrue($user->fresh()->ads_measurement_consent);
        $this->assertDatabaseMissing('activities', [
            'user_id' => $user->id,
            'type' => 'privacy.consent_withdrawn',
        ]);
    }

    public function test_mobile_user_can_withdraw_specific_and_all_consents(): void
    {
        $user = User::factory()->create([
            'ads_personalization_consent' => true,
            'ads_measurement_consent' => true,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/privacy/withdraw-consents', [
            'consents' => ['ads_personalization'],
        ])
            ->assertOk()
            ->assertJsonPath('data.withdrawn_consents.0', 'ads_personalization')
            ->assertJsonPath('data.privacy_settings.ads_personalization_consent', false)
            ->assertJsonPath('data.privacy_settings.ads_measurement_consent', true);

        $this->assertFalse($user->fresh()->ads_personalization_consent);
        $this->assertTrue($user->fresh()->ads_measurement_consent);

        $this->postJson('/api/v1/privacy/withdraw-consents', [
            'consents' => ['all'],
        ])
            ->assertOk()
            ->assertJsonPath('data.privacy_settings.ads_measurement_consent', false);

        $this->assertFalse($user->fresh()->ads_measurement_consent);
        $this->assertSame(2, Activity::where('user_id', $user->id)->where('type', 'privacy.consent_withdrawn')->count());
    }
}
