<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\AccountSecurityNotice;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IdentityBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function profile(): array
    {
        return [
            'first_name' => 'Robin', 'last_name' => 'Probe', 'country' => 'DE', 'gender' => 'not_specified',
            'birth_date' => today()->subYears(14)->toDateString(), 'account_type' => 'athlete',
            'guardian_email' => 'SELF@example.test',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(RolesPermissionsSeeder::class);
    }

    public function test_registration_rejects_case_variant_of_own_email_as_guardian_in_web_and_app(): void
    {
        $payload = $this->profile() + [
            'email' => 'self@example.test', 'terms' => true,
            'password' => 'Secure-test-1!', 'password_confirmation' => 'Secure-test-1!',
        ];
        $this->postJson('/api/v1/auth/register', $payload)->assertUnprocessable()->assertJsonValidationErrors('guardian_email');
        $this->post('/register', $payload)->assertSessionHasErrors('guardian_email');
        $this->assertDatabaseMissing('users', ['email' => 'self@example.test']);
        Notification::assertNothingSent();
    }

    public function test_guest_cannot_supply_own_email_as_guardian_by_omitting_or_forging_the_email_field(): void
    {
        $guest = User::factory()->create(['email' => 'self@example.test', 'birth_date' => null]);
        $this->actingAs($guest)->put('/profile-completion', $this->profile())->assertSessionHasErrors('guardian_email');
        Sanctum::actingAs($guest);
        $this->putJson('/api/v1/me/profile', $this->profile() + ['email' => 'other@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('guardian_email');
        $this->assertNull($guest->fresh()->guardian_email);
        $this->assertNull($guest->fresh()->birth_date);
        Notification::assertNothingSent();
    }

    public function test_approved_child_cannot_remove_age_protection_or_transfer_guardian_by_correction(): void
    {
        $child = User::factory()->create([
            'email' => 'self@example.test', 'birth_date' => $this->profile()['birth_date'],
            'guardian_email' => 'guardian@example.test', 'guardian_consent_at' => now(), 'profile_visibility' => 'private',
        ]);
        $child->assignRole('player');
        $payload = ['birth_date' => '1990-01-01', 'profile_visibility' => 'public'];
        $this->actingAs($child)->patch(route('auth.settings.privacy.correct'), $payload)->assertSessionHasErrors('birth_date');
        $this->put('/profile-completion', $payload + $this->profile())->assertSessionHasErrors('birth_date');
        Sanctum::actingAs($child);
        $this->patchJson('/api/v1/privacy/correction', $payload)->assertUnprocessable()->assertJsonValidationErrors('birth_date');
        $this->putJson('/api/v1/me/profile', $payload + $this->profile())->assertUnprocessable()->assertJsonValidationErrors('birth_date');
        $this->patchJson('/api/v1/privacy/correction', ['guardian_email' => 'new@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('guardian_email');
        $this->putJson('/api/v1/me/profile', ['guardian_email' => 'new@example.test'] + $this->profile())
            ->assertUnprocessable()->assertJsonValidationErrors('guardian_email');
        $this->assertSame('private', $child->fresh()->profile_visibility);
        $this->assertSame('guardian@example.test', $child->fresh()->guardian_email);
        $this->assertSame($this->profile()['birth_date'], $child->fresh()->birth_date->toDateString());
    }

    public function test_photo_route_checks_blocks_and_age_even_when_the_older_profile_is_marked_public(): void
    {
        config(['filesystems.private_uploads_disk' => 'identity-avatars']);
        $disk = Storage::fake('identity-avatars');
        $owner = User::factory()->create(['profile_visibility' => 'public', 'birth_date' => '1985-09-10']);
        $photo = "private-files/profile/avatars/{$owner->id}/photo.jpg";
        $owner->forceFill(['profile_photo_path' => $photo])->save();
        $disk->put($photo, 'photo');
        $url = $owner->profile_photo_url;
        $this->get($url)->assertOk();
        $blocked = User::factory()->create();
        UserBlock::create(['user_id' => $owner->id, 'blocked_user_id' => $blocked->id]);
        $this->actingAs($blocked)->get($url)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $other = User::factory()->create();
        $this->actingAs($other)->get($url)->assertOk();
        $owner->forceFill(['birth_date' => $this->profile()['birth_date']])->save();
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner)->get($url)->assertOk();
    }

    public function test_email_change_cannot_claim_guardian_address_even_if_relationship_changed_after_request(): void
    {
        $user = User::factory()->create([
            'birth_date' => $this->profile()['birth_date'], 'email' => 'child@example.test',
            'guardian_email' => 'guardian@example.test', 'guardian_consent_at' => now(),
        ]);
        $this->actingAs($user)->putJson(route('user-profile-information.update'), [
            'email' => 'GUARDIAN@example.test', 'profile_visibility' => 'private',
        ] + $this->profile())->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->patchJson('/api/v1/privacy/correction', ['email' => 'GUARDIAN@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        Notification::assertNothingSent();
        $this->patchJson('/api/v1/privacy/correction', ['email' => 'new@example.test'])
            ->assertOk()->assertJsonPath('email_change_pending', true)->assertJsonPath('data.email', $user->email);
        $link = null;
        Notification::assertSentOnDemand(AccountSecurityNotice::class, function ($notice) use (&$link) {
            if ($notice->verificationUrl) {
                $link = $notice->verificationUrl;

                return true;
            }

            return false;
        });
        $user->forceFill(['guardian_email' => 'NEW@example.test'])->save();
        $this->getJson($link)->assertConflict();
        $this->assertSame('child@example.test', $user->fresh()->email);
    }

    public function test_confirmed_minor_profile_edit_keeps_consent_role_and_contact_and_sends_no_invitation(): void
    {
        $child = User::factory()->create([
            'email' => 'self@example.test', 'birth_date' => $this->profile()['birth_date'],
            'guardian_email' => 'guardian@example.test', 'guardian_consent_at' => now(), 'profile_visibility' => 'private',
        ]);
        $child->assignRole('player');
        $payload = ['guardian_email' => 'guardian@example.test', 'profile_visibility' => 'public'] + $this->profile();
        Sanctum::actingAs($child);
        $this->putJson('/api/v1/me/profile', $payload)->assertOk();
        $this->assertTrue($child->fresh()->hasRole('player'));
        $this->assertNotNull($child->fresh()->guardian_consent_at);
        $this->assertNull($child->fresh()->guardian_consent_token);
        $this->assertSame('private', $child->fresh()->profile_visibility);
        $this->assertSame('Robin', $child->fresh()->first_name);
        Notification::assertNothingSent();
    }
}
