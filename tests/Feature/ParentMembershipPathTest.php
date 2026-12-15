<?php

namespace Tests\Feature;

use App\Mail\PublicGuestConfirmation;
use App\Models\Club;
use App\Models\ClubMembershipRequest;
use App\Models\Notification as AppNotification;
use App\Models\User;
use App\Notifications\GuardianConsentRequested;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ParentMembershipPathTest extends TestCase
{
    use RefreshDatabase;

    private function switchUser(User $user): void
    {
        auth()->forgetGuards();
        $this->actingAs($user->fresh(), 'web');
    }

    public static function approvalRoutes(): array
    {
        return [['web', 'pending'], ['api', 'waitlisted']];
    }

    public function test_a_reminder_after_revocation_leads_to_the_guardian_portal_without_restoring_consent(): void
    {
        Notification::fake();
        $this->seed(RolesPermissionsSeeder::class);
        $parent = User::factory()->create(['birth_date' => '1985-01-01']);
        $parent->assignRole('guardian');
        $child = User::factory()->create([
            'birth_date' => today()->subYears(13), 'guardian_user_id' => $parent->id,
            'guardian_email' => $parent->email, 'guardian_consent_requested_at' => now()->subMinutes(3),
            'guardian_consent_revoked_at' => now()->subMinutes(2),
        ]);
        $child->assignRole('minor_pending_consent');
        $this->switchUser($parent);
        $this->postJson('/api/v1/guardian/children/'.$child->id.'/resend')
            ->assertOk()->assertJsonPath('data.status', 'revoked');
        $mail = Notification::sent($parent, GuardianConsentRequested::class)->sole()->toMail($parent);
        $review = $mail->viewData['reviewUrl'];
        $this->get($review)->assertOk();
        $this->assertSame(route('guardian-access.children'), $review);
        $notice = AppNotification::where('user_id', $parent->id)->where('type', 'guardian.consent_requested')->sole();
        $this->assertSame($review, $notice->data['url']);
        $this->get(route('guardian-consent.show', $child->fresh()->guardian_consent_token))->assertNotFound();
        $this->assertNull($child->fresh()->guardian_consent_at);
        auth('web')->logout();
        auth()->forgetGuards();
        auth()->shouldUse('web');
        $this->get($review)->assertRedirect(route('guardian-access.create'));
    }

    public function test_email_code_alone_is_not_parental_consent_for_a_minor_public_applicant(): void
    {
        Mail::fake();
        Notification::fake();
        $club = Club::factory()->create([
            'membership_requests_enabled' => true, 'verification_status' => 'verified', 'is_listed' => true,
            'membership_application_fields' => ['birth_date' => 'required', 'email' => 'required'],
        ]);
        $url = '/api/v1/public/clubs/'.$club->id.'/membership-applications';
        $data = [
            'name' => 'Jona Reise', 'email' => 'child-public@example.test',
            'application_data' => ['birth_date' => today()->subYears(13)->toDateString(), 'gender' => 'not_specified'],
        ];
        $challenge = $this->postJson($url, $data)->assertStatus(202);
        $this->postJson($url, $data + [
            'challenge' => $challenge->json('data.challenge'),
            'confirmation_code' => Mail::sent(PublicGuestConfirmation::class)->sole()->code,
        ])->assertUnprocessable()->assertJsonValidationErrors('application_data.birth_date');
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseMissing('club_membership_requests', ['club_id' => $club->id]);
    }

    public function test_confirming_an_existing_guest_application_checks_the_declared_birth_date(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $applicant = User::factory()->create(['birth_date' => null]);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $request = ClubMembershipRequest::create([
            'club_id' => $club->id, 'user_id' => $applicant->id, 'type' => 'membership', 'status' => 'pending',
            'application_data' => ['birth_date' => today()->subYears(16)->addDay()->toDateString()],
        ]);
        $this->actingAs($owner)->postJson(route('auth.club-membership-requests.approve', $request))->assertUnprocessable();
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseMissing('club_user', ['club_id' => $club->id, 'user_id' => $applicant->id]);
        $this->travel(1)->days();
        $this->postJson(route('auth.club-membership-requests.approve', $request))->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);
    }

    #[DataProvider('approvalRoutes')]
    public function test_withdrawn_consent_blocks_an_open_request_but_keeps_existing_membership(string $route, string $state): void
    {
        Notification::fake();
        $this->seed(RolesPermissionsSeeder::class);
        $owner = User::factory()->create(['birth_date' => '1985-01-01']);
        $parent = User::factory()->create(['birth_date' => '1987-01-01']);
        $parent->assignRole('guardian');
        $child = User::factory()->create([
            'birth_date' => today()->subYears(13), 'guardian_user_id' => $parent->id,
            'guardian_email' => $parent->email, 'guardian_consent_requested_at' => now(),
        ]);
        $child->assignRole('minor_pending_consent');
        $admitted = Club::factory()->create(['owner_id' => $owner->id]);
        $waiting = Club::factory()->create(['owner_id' => $owner->id, 'membership_requests_enabled' => true]);
        $guardianUrl = '/api/v1/guardian/children/'.$child->id;
        $card = '/api/v1/clubs/'.$admitted->id.'/member-card';
        $this->switchUser($child);
        $this->postJson('/api/v1/clubs/'.$waiting->id.'/membership-requests', ['type' => 'membership'])->assertForbidden();
        $this->switchUser($parent);
        $this->postJson($guardianUrl.'/approve')->assertOk();
        $admitted->users()->attach($child, ['role' => 'member', 'membership_status' => 'active']);
        $this->switchUser($child);
        $firstCode = $this->getJson($card)->assertOk()->assertJsonPath('data.member.membership_status', 'active')
            ->json('data.token.value');
        $secondCode = $this->postJson($card.'/rotate')->assertOk()->json('data.token.value');
        $this->switchUser($owner);
        $this->postJson($card.'/verify', ['token' => $firstCode])->assertOk();

        $application = ClubMembershipRequest::create([
            'club_id' => $waiting->id, 'user_id' => $child->id, 'type' => 'membership', 'status' => $state,
        ]);
        $approve = $route === 'web' ? route('auth.club-membership-requests.approve', $application)
            : '/api/v1/clubs/'.$waiting->id.'/membership-requests/'.$application->id.'/approve';
        $this->switchUser($parent);
        $this->postJson($guardianUrl.'/revoke')->assertOk();
        $this->switchUser($child);
        $this->getJson('/api/v1/guardian/consent')->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->getJson($card)->assertForbidden();
        $this->assertDatabaseHas('club_user', [
            'user_id' => $child->id, 'club_id' => $admitted->id, 'membership_status' => 'active',
        ]);
        $this->switchUser($owner);
        foreach ([$firstCode, $secondCode] as $code) {
            $this->postJson($card.'/verify', ['token' => $code])->assertUnprocessable()
                ->assertJsonMissingPath('data.member');
        }
        $this->postJson($approve)->assertUnprocessable()
            ->assertJsonPath('message', __('guardian.validation.consent_required'));
        $this->assertDatabaseMissing('club_user', ['user_id' => $child->id, 'club_id' => $waiting->id]);
        $this->assertDatabaseHas('club_membership_requests', [
            'id' => $application->id, 'status' => $state, 'reviewed_by' => null, 'applied_at' => null,
        ]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $child->id, 'type' => 'club.membership_request_approved']);

        $this->switchUser($parent);
        $this->postJson($guardianUrl.'/approve')->assertOk();
        $this->switchUser($owner);
        $this->postJson($card.'/verify', ['token' => $secondCode])->assertUnprocessable();
        $response = $this->postJson($approve);
        $route === 'web' ? $response->assertRedirect() : $response->assertOk();
        $this->assertSame('approved', $application->fresh()->status);
        $this->assertDatabaseHas('club_user', [
            'user_id' => $child->id, 'club_id' => $waiting->id, 'membership_status' => 'active',
        ]);
    }
}
