<?php

namespace App\Support;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MobileSocialLogin
{
    private const LIFETIME = 120;

    public static function issue(SocialAccount $account, string $challenge): string
    {
        $code = Str::random(64);
        Cache::put(self::key($code), [
            'link' => $account->getKey(),
            'user' => $account->user_id,
            'challenge' => $challenge,
        ], self::LIFETIME);

        return $code;
    }

    public static function redeem(string $code, string $verifier): User
    {
        $key = self::key($code);
        $pending = Cache::get($key);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        // Consume once, even when two callbacks arrive at the same time.
        if (! is_array($pending) || ! hash_equals($pending['challenge'], $challenge)
            || ! Cache::add($key.':used', true, self::LIFETIME)) {
            throw self::expired();
        }
        Cache::forget($key);
        $user = SocialAccount::query()->whereKey($pending['link'])
            ->where('user_id', $pending['user'])->first()?->user;

        return $user ?? throw self::expired();
    }

    private static function expired(): ValidationException
    {
        return ValidationException::withMessages(['code' => __('server.auth.social_failed')]);
    }

    private static function key(string $code): string
    {
        return 'social-handoff:'.hash('sha256', $code);
    }
}
