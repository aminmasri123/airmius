<?php

namespace Tests\Feature;

use App\Support\ProgressiveLoginLockout;
use Illuminate\Auth\Events\PasswordReset;
use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProgressiveLoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_escalation_cooldowns_and_reset(): void
    {
        Cache::flush();
        $lockout = app(ProgressiveLoginLockout::class);
        $email = 'parent@example.test';
        $user = User::factory()->create(['email' => $email]);
        Notification::fake([AccountSecurityNotice::class]);
        foreach ([180, 600, 3600, 3600] as $stage => $seconds) {
            for ($i = 1; $i <= 5; $i++) {
                $this->assertSame($i === 5, $lockout->recordFailure($email));
            }
            $this->assertSame($seconds, $lockout->remainingSeconds(' PARENT@example.test '));
            $this->assertFalse($lockout->recordFailure($email));
            $this->assertSame(($stage + 1) * 5, $lockout->state($email)['attempts']);
            try {
                $lockout->ensureAllowed($email);
                $this->fail('Active lockout must reject login.');
            } catch (ValidationException $exception) {
                $this->assertSame(429, $exception->status);
                $this->assertArrayHasKey('email', $exception->errors());
            }
            $this->travel($seconds)->seconds();
            $lockout->ensureAllowed($email);
        }
        event(new PasswordReset($user));
        Notification::assertSentTo($user, AccountSecurityNotice::class);
        $this->assertSame(0, $lockout->state($email)['attempts']);
        $this->assertSame(0, $lockout->remainingSeconds($email));
        $lockout->recordFailure($email);
        $this->assertSame(1, $lockout->state($email)['attempts']);
    }

    public function test_password_reset_removes_an_active_lockout(): void
    {
        Cache::flush();
        $lockout = app(ProgressiveLoginLockout::class);
        $user = User::factory()->create(['email' => 'USER@example.test']);
        Notification::fake([AccountSecurityNotice::class]);
        for ($i = 0; $i < 5; $i++) {
            $lockout->recordFailure('user@example.test');
        }
        $this->assertSame(180, $lockout->remainingSeconds('user@example.test'));
        $this->assertSame(5, $lockout->state('user@example.test')['attempts']);
        event(new PasswordReset($user));
        Notification::assertSentTo($user, AccountSecurityNotice::class);
        $lockout->ensureAllowed('user@example.test');
        $this->assertSame(0, $lockout->state('user@example.test')['attempts']);
        $this->assertSame(0, $lockout->remainingSeconds('user@example.test'));
    }
}
