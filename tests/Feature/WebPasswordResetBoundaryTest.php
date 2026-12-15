<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebPasswordResetBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public static function languages(): array
    {
        return [
            ['de', 'Wir haben dir den Link zum Zurücksetzen deines Passworts per E-Mail gesendet.', 'Dein Passwort wurde zurückgesetzt.'],
            ['en', 'We have emailed your password reset link.', 'Your password has been reset.'],
            ['fr', 'Nous vous avons envoyé par e-mail le lien de réinitialisation de votre mot de passe.', 'Votre mot de passe a été réinitialisé.'],
            ['ar', 'أرسلنا رابط إعادة تعيين كلمة المرور إلى بريدك الإلكتروني.', 'تمت إعادة تعيين كلمة المرور.'],
        ];
    }

    #[DataProvider('languages')]
    public function test_reset_status_uses_requested_language(string $locale, string $sent, string $reset): void
    {
        Notification::fake();
        $user = User::factory()->create(['language' => 'de']);
        $this->withHeader('X-Locale', $locale)->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', $sent);
        Notification::assertSentTo($user, \App\Notifications\MyCustomResetPassword::class, function ($notification) use ($user, $reset) {
            $this->post('/reset-password', [
                'email' => $user->email, 'token' => $notification->token,
                'password' => 'Synthetic-new-password-123!', 'password_confirmation' => 'Synthetic-new-password-123!',
            ])->assertSessionHas('status', $reset);
            return true;
        });
    }

    public static function roles(): array
    {
        return [['player'], ['coach'], ['club_admin'], ['sponsor']];
    }

    #[DataProvider('roles')]
    public function test_reset_preserves_role_and_rejects_token_reuse(string $role): void
    {
        Notification::fake();
        $this->seed(RolesPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole($role);
        $token = Password::broker()->createToken($user);
        $input = ['email' => $user->email, 'token' => $token, 'password' => 'Synthetic-new-password-123!', 'password_confirmation' => 'Synthetic-new-password-123!'];
        $this->post('/reset-password', $input)->assertSessionHasNoErrors()->assertRedirect('/login');
        $this->assertTrue(Hash::check($input['password'], $user->fresh()->password));
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
        $this->assertTrue($user->fresh()->hasRole($role));
        $this->assertGuest();
        $input['password'] = $input['password_confirmation'] = 'Synthetic-reused-password-123!';
        $this->post('/reset-password', $input)->assertSessionHasErrors('email');
        $this->assertFalse(Hash::check($input['password'], $user->fresh()->password));
    }

    public static function invalidCases(): array
    {
        return [['invalid'], ['expired'], ['wrong-user'], ['mismatch']];
    }

    #[DataProvider('invalidCases')]
    public function test_invalid_reset_does_not_change_password(string $case): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = Password::broker()->createToken($user);
        if ($case === 'expired') {
            $this->travel((int) config('auth.passwords.users.expire') + 1)->minutes();
        }
        $this->post('/reset-password', [
            'email' => $case === 'wrong-user' ? $other->email : $user->email,
            'token' => $case === 'invalid' ? 'invalid-synthetic-token' : $token,
            'password' => 'Synthetic-new-password-123!',
            'password_confirmation' => $case === 'mismatch' ? 'different-password' : 'Synthetic-new-password-123!',
        ])->assertSessionHasErrors($case === 'mismatch' ? 'password' : 'email');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
        $this->assertGuest();
    }
}
