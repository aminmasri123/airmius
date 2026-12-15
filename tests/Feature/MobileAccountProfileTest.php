<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileAccountProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_records_the_app_device_name_for_session_tracking(): void
    {
        $user = User::factory()->create([
            'email' => 'mobile@example.com',
            'password' => Hash::make('Password-123!'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Password-123!',
            'device_name' => 'Airmius Android App',
        ])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'Airmius Android App',
        ]);
    }

    public function test_user_can_change_password_and_other_sessions_are_revoked(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Old-password-123!')]);
        $current = $user->createToken('Pixel 9');
        $other = $user->createToken('Tablet');

        $this->withToken($current->plainTextToken)
            ->putJson('/api/v1/me/password', [
                'current_password' => 'Old-password-123!',
                'password' => 'New-password-456!',
                'password_confirmation' => 'New-password-456!',
            ])
            ->assertOk()
            ->assertJsonPath('data.message', 'Dein Passwort wurde aktualisiert.');

        $this->assertTrue(Hash::check('New-password-456!', $user->refresh()->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $current->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other->accessToken->id]);
    }

    public function test_current_password_must_be_correct(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Old-password-123!')]);
        $token = $user->createToken('Phone')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'wrong',
            'password' => 'New-password-456!',
            'password_confirmation' => 'New-password-456!',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    }

    public function test_user_can_upload_and_remove_profile_photo(): void
    {
        config(['filesystems.private_uploads_disk' => 'local']);
        $disk = Storage::fake(\App\Support\UploadStorage::privateDisk());
        $user = User::factory()->create(['profile_visibility' => 'private']);
        $token = $user->createToken('Phone')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/profile-photo', [
                'photo' => UploadedFile::fake()->image('avatar.jpg', 600, 600),
            ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['profile_photo_url']]);

        $path = $user->refresh()->profile_photo_path;
        $this->assertNotNull($path);
        $disk->assertExists($user->profilePhotoFiles($path));
        $url = $user->profile_photo_url;
        $this->assertStringNotContainsString($path, $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get($user->profile_photo_thumb)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->get($url)->assertNotFound();
        $other = User::factory()->create();
        $this->withToken($other->createToken('Other')->plainTextToken)
            ->get($user->profile_photo_thumb)->assertNotFound();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->deleteJson('/api/v1/me/profile-photo')->assertOk();
        $this->assertNull($user->refresh()->profile_photo_path);
        $disk->assertMissing($user->profilePhotoFiles($path));
        $this->get($url)->assertNotFound();
    }

    public function test_user_can_list_and_end_own_sessions_only(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $current = $user->createToken('Pixel 9');
        $tablet = $user->createToken('Tablet');
        $foreign = $otherUser->createToken('Foreign');

        $this->withToken($current->plainTextToken)
            ->getJson('/api/v1/me/sessions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['device_name' => 'Pixel 9', 'current' => true])
            ->assertJsonFragment(['device_name' => 'Tablet', 'current' => false]);

        $this->withToken($current->plainTextToken)
            ->deleteJson('/api/v1/me/sessions/'.$foreign->accessToken->id)
            ->assertNotFound();

        $this->withToken($current->plainTextToken)
            ->deleteJson('/api/v1/me/sessions/'.$tablet->accessToken->id)
            ->assertOk()
            ->assertJsonPath('data.current_session_ended', false);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tablet->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $foreign->accessToken->id]);
    }

    public function test_revoked_sessions_are_rejected_but_current_and_foreign_devices_remain_valid(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('Current');
        $other = $user->createToken('Revoked');
        $foreign = User::factory()->create()->createToken('Foreign');
        $this->withToken($current->plainTextToken)->deleteJson('/api/v1/me/sessions/others')->assertOk();
        foreach ([[$other, 401], [$current, 200], [$foreign, 200]] as [$token, $status]) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token->plainTextToken)->getJson('/api/v1/me')->assertStatus($status);
        }
    }

    public function test_ending_other_sessions_also_removes_browser_sessions_and_remember_tokens(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $current = $user->createToken('Current');
        \Illuminate\Support\Facades\DB::table('sessions')->insert([
            'id' => 'other-browser', 'user_id' => $user->id,
            'payload' => '', 'last_activity' => time(),
        ]);
        $this->withToken($current->plainTextToken)->deleteJson('/api/v1/me/sessions/others')->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'other-browser']);
        $this->assertNotSame('old-remember-token', $user->fresh()->getRememberToken());
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $current->accessToken->id]);
    }

    public function test_user_can_end_all_other_sessions(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('Phone');
        $user->createToken('Tablet');
        $user->createToken('Browser');

        $this->withToken($current->plainTextToken)
            ->deleteJson('/api/v1/me/sessions/others')
            ->assertOk()
            ->assertJsonPath('data.deleted_count', 2);

        $this->assertCount(1, $user->tokens()->get());
        $this->assertSame($current->accessToken->id, $user->tokens()->first()->id);
    }
}
