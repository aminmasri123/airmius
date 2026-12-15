<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Permission;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountDeletionCodeRequested;
use App\Notifications\UserDataErasureCodeRequested;
use App\Services\UserDataErasureService;
use App\Support\GuardianConsentState;
use App\Support\MinorSafety;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountErasureBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function disposableAccount(): array
    {
        $user = User::factory()->create(['password' => 'qa-erasure-pass']);
        $user->forceFill(['profile_photo_path' => "private-files/profiles/{$user->id}/photo.jpg"])->save();
        Storage::disk('local')->put($user->profile_photo_path, 'avatar');
        DB::table('sessions')->insert([
            'id' => "qa-session-{$user->id}", 'user_id' => $user->id, 'payload' => 'qa', 'last_activity' => time(),
        ]);

        return [$user, $user->createToken('qa-mobile')->plainTextToken, Password::createToken($user)];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'filesystems.private_uploads_disk' => 'local',
            'airmius_backup.deletion_ledger_enabled' => false,
            'session.driver' => 'database',
        ]);
        Storage::fake('local');
        Notification::fake();
    }

    private function assertRevoked(array $removed, array $untouched): void
    {
        [$target] = $removed;
        [$other, , $otherReset] = $untouched;
        $this->assertModelMissing($target);
        $this->assertModelExists($other);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $other->id]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
        Storage::disk('local')->assertMissing($target->profile_photo_path);
        Storage::disk('local')->assertExists($other->profile_photo_path);
        $this->assertTrue(Password::tokenExists($other, $otherReset));
    }

    public function test_a_reset_link_does_not_follow_the_address_to_a_new_account(): void
    {
        [$target, , $oldReset] = $this->disposableAccount();
        $this->assertTrue(Password::tokenExists($target, $oldReset));
        $this->actingAs($target)->post('/user/deletion-code', ['password' => 'qa-erasure-pass'])
            ->assertSessionHasNoErrors();
        $code = Notification::sent(new AnonymousNotifiable, AccountDeletionCodeRequested::class)->sole()->code;
        $this->delete('/user', ['code' => $code])->assertSessionHasNoErrors();
        $this->assertModelMissing($target);
        $replacement = User::factory()->create(['email' => $target->email]);
        $this->assertFalse(Password::tokenExists($replacement, $oldReset));
    }

    public function test_admin_deletion_revokes_only_the_target_account(): void
    {
        $target = $this->disposableAccount();
        $other = $this->disposableAccount();
        $manager = User::factory()->create();
        Permission::findOrCreate('users.delete', 'web');
        $manager->givePermissionTo('users.delete');
        $this->actingAs($manager)->deleteJson(route('members.destroy', $target[0]))
            ->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertRevoked($target, $other);
    }

    public function test_an_admin_cannot_delete_a_protected_platform_account_from_web_or_mobile(): void
    {
        $actor = User::factory()->create(['two_factor_secret' => 'qa-secret', 'two_factor_confirmed_at' => now()]);
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
        $protected = User::factory()->create();
        $protected->assignRole(Role::findOrCreate('super_admin', 'web'));
        $regular = User::factory()->create();
        $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->deleteJson(route('members.destroy', $protected))->assertForbidden();
        $this->deleteJson('/api/v1/admin/members/'.$protected->id)->assertForbidden();
        $this->deleteJson('/api/v1/admin/members/'.$actor->id)->assertForbidden();
        $this->assertModelExists($protected);
        $this->assertModelExists($actor);
        $rows = collect($this->getJson('/api/v1/admin/members')->assertOk()->json('data.users.data'))->keyBy('id');
        $this->assertFalse($rows[$actor->id]['can_delete']);
        $this->assertFalse($rows[$protected->id]['can_delete']);
        $this->assertArrayNotHasKey('roles', $rows[$protected->id]);
        $this->assertTrue($rows[$regular->id]['can_delete']);
        $this->deleteJson('/api/v1/admin/members/'.$regular->id)->assertOk();
        $this->assertModelMissing($regular);
    }

    public function test_mobile_deletion_rejects_another_account_then_revokes_every_session(): void
    {
        $target = $this->disposableAccount();
        $other = $this->disposableAccount();
        $this->withToken($target[1])->postJson('/api/v1/account/deletion-code', [
            'password' => 'qa-erasure-pass',
        ])->assertOk();
        $code = Notification::sent(new AnonymousNotifiable, AccountDeletionCodeRequested::class)->sole()->code;
        auth()->forgetGuards();
        $this->withToken($other[1])->deleteJson('/api/v1/account', ['code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertModelExists($other[0]);
        auth()->forgetGuards();
        $this->withToken($target[1])->deleteJson('/api/v1/account', ['code' => $code])->assertOk();
        auth()->forgetGuards();
        $this->withToken($target[1])->getJson('/api/v1/me')->assertUnauthorized();

        $this->assertRevoked($target, $other);
    }

    public function test_partial_erasure_keeps_account_and_rejects_reuse_or_a_different_account(): void
    {
        [$user, $token] = $this->disposableAccount();
        [$other, $otherToken] = $this->disposableAccount();
        $post = Post::factory()->create(['user_id' => $user->id]);
        $control = Post::factory()->create(['user_id' => $other->id]);
        $this->withToken($token)->postJson('/api/v1/privacy/data-erasure-code', [
            'identity' => 'qa-erasure-pass', 'categories' => ['content'],
        ])->assertOk();
        $code = Notification::sent(new AnonymousNotifiable, UserDataErasureCodeRequested::class)->sole()->code;
        $payload = ['code' => $code, 'categories' => ['content']];
        auth()->forgetGuards();
        $this->withToken($otherToken)->postJson('/api/v1/privacy/data-erasure', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        auth()->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/privacy/data-erasure', $payload)->assertOk();
        $this->withToken($token)->postJson('/api/v1/privacy/data-erasure', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertModelMissing($post);
        $this->assertModelExists($control);
        $this->assertModelExists($user);
        Storage::disk('local')->assertExists($user->profile_photo_path);
        auth()->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_profile_erasure_does_not_count_as_reaching_consent_age(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $parent = User::factory()->create(['birth_date' => today()->subYears(40)]);
        $child = User::factory()->create([
            'birth_date' => today()->subYears(13), 'guardian_user_id' => $parent->id,
            'guardian_email' => $parent->email, 'guardian_consent_at' => now(),
        ]);
        $child->assignRole('minor_player');
        $club = Club::factory()->create(['owner_id' => $parent->id]);
        $club->users()->attach($child, ['role' => 'member', 'membership_status' => 'active']);
        $card = '/api/v1/clubs/'.$club->id.'/member-card';
        $token = $child->createToken('qa-mobile')->plainTextToken;
        $oldCard = $this->withToken($token)->getJson($card)->assertOk()->json('data.token.value');
        app(UserDataErasureService::class)->erase($child, ['profile']);

        auth()->forgetGuards();
        $this->withToken($token)->getJson($card)->assertForbidden();
        $this->getJson('/api/v1/guardian/consent')->assertOk()
            ->assertJsonPath('data.required', true)->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.privacy.direct_messages_enabled', false);
        $this->postJson('/api/v1/guardian/consent/resend')->assertUnprocessable()
            ->assertJsonPath('message', 'guardian_email_missing');
        $child->refresh();
        $this->assertNull($child->birth_date);
        $this->assertNull($child->guardian_email);
        $this->assertNull($child->guardian_consent_at);
        $this->assertTrue($child->hasRole('minor_pending_consent'));
        $this->assertFalse($child->hasRole('minor_player'));
        $this->assertFalse(MinorSafety::canDirectMessage($parent, $child));
        $fields = ['first_name' => 'QA', 'last_name' => 'Test', 'gender' => 'not_specified', 'country' => 'DE'];
        $this->putJson('/api/v1/me/profile', $fields + ['birth_date' => '1990-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('birth_date');
        $this->putJson('/api/v1/me/profile', $fields + [
            'birth_date' => today()->subYears(13)->toDateString(),
            'guardian_email' => $parent->email,
        ])->assertOk();
        auth()->forgetGuards();
        $this->withToken($token)->getJson($card)->assertForbidden();
        $this->assertDatabaseHas('club_user', ['user_id' => $child->id, 'club_id' => $club->id, 'membership_status' => 'active']);
        auth()->forgetGuards();
        $this->actingAs($parent)->postJson($card.'/verify', ['token' => $oldCard])->assertUnprocessable();
    }

    public function test_erasing_a_revoked_profile_does_not_promote_a_pending_child_but_a_real_birthday_does(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $child = User::factory()->create(['birth_date' => today()->subYears(13), 'guardian_consent_revoked_at' => now()]);
        $child->assignRole('minor_pending_consent');
        app(UserDataErasureService::class)->erase($child, ['profile']);
        GuardianConsentState::sync($child->refresh());
        $this->assertTrue($child->hasRole('minor_pending_consent'));
        $this->assertFalse($child->hasRole('player'));
        $birthday = User::factory()->create(['birth_date' => today()->subYears(16)]);
        $birthday->assignRole('minor_pending_consent');
        GuardianConsentState::sync($birthday);
        $this->assertFalse($birthday->hasRole('minor_pending_consent'));
        $this->assertTrue($birthday->hasRole('player'));
    }
}
