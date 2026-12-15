<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\User;
use App\Support\AccountAccess;
use App\Support\AccountType;
use App\Support\MobileSocialLogin;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    private const PROVIDERS = ['google', 'microsoft'];

    public function redirect(Request $request, string $provider)
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);
        $mobile = $request->boolean('mobile');
        $return = $request->string('return_url')->toString();
        $challenge = $request->string('code_challenge')->toString();
        $target = $request->string('redirect')->toString();
        $flow = [
            'provider' => $provider,
            'started' => now()->timestamp,
            'user' => $mobile ? null : Auth::id(),
            'link' => ! $mobile && $request->boolean('link'),
            'account_type' => AccountType::normalize($request->input('account_type')),
            'mobile' => $mobile,
            'locale' => $request->string('locale')->toString() ?: 'de',
            'return' => $this->isAllowedMobileReturnUrl($return, app()->environment(['local', 'testing']))
                ? rtrim($return, '?#') : null,
            'challenge' => $challenge,
            'redirect' => str_starts_with($target, '/') && ! str_starts_with($target, '//')
                && ! str_contains($target, '\\') && ! preg_match('/[\x00-\x20]/', $target) ? $target : null,
        ];

        $request->session()->forget(['social_auth.flow', 'state']);
        if (blank(config("services.{$provider}.client_id")) || blank(config("services.{$provider}.client_secret"))
            || ($mobile && $return !== '' && ! $flow['return'])
            || ($challenge !== '' && ! preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge))
            || ($flow['link'] && ! $flow['user'])) {
            return $this->failure($flow);
        }

        $request->session()->put('social_auth.flow', $flow);

        return $this->driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider)
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);
        $session = $request->session();
        $flow = $session->get('social_auth.flow');
        $state = $session->get('state');
        // Only a matching response consumes the active attempt. A stale browser
        // tab must not discard a newer login or supply its own return address.
        if (! is_array($flow) || $flow['provider'] !== $provider
            || ! is_string($state) || $state === '' || ! is_string($request->input('state'))
            || ! hash_equals($state, $request->input('state'))) {
            return $this->failure([]);
        }
        $session->forget('social_auth.flow');
        if (now()->timestamp - $flow['started'] > 900
            || (! $flow['mobile'] && $flow['user'] !== Auth::id())
            || $request->has('error') || ! $request->filled('code')) {
            $session->forget('state');

            return $this->failure($flow, $request->input('error') === 'access_denied' ? 'cancelled' : 'failed');
        }

        try {
            $identity = $this->driver($provider)->user();
        } catch (\Throwable) {
            // Provider responses can contain personal data. Do not echo them.
            return $this->failure($flow);
        } finally {
            $session->forget('state');
        }
        if (blank($identity->getId())) {
            return $this->failure($flow);
        }

        $account = SocialAccount::query()->where('provider', $provider)
            ->where('provider_user_id', $identity->getId())->first();
        $linking = $flow['link'] ? $request->user() : null;
        if ($flow['user'] && (! $linking || ($account && (int) $account->user_id !== (int) $linking->id))) {
            return $this->failure($flow);
        }
        $email = $this->emailFor($identity);
        $user = $account?->user ?? $linking;
        if (! $account) {
            if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $this->failure($flow);
            }
            $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($existing && ! $existing->is($linking)) {
                return $this->failure($flow, 'link');
            }
            if (! $user && ! Features::enabled(Features::registration())) {
                return $this->failure($flow);
            }
        }
        if ($user && ($user->privacy_status === 'anonymized' || AccountAccess::isSuspended($user))) {
            return $this->failure($flow);
        }

        $created = ! $user;
        try {
            $account = DB::transaction(function () use ($user, $provider, $account, $identity, $email) {
                $user ??= $this->createUser($identity, $email);
                $account ??= new SocialAccount([
                    'user_id' => $user->id,
                    'provider' => $provider,
                    'provider_user_id' => $identity->getId(),
                ]);
                $this->updateAccount($account, $identity);

                return $account;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->failure($flow);
        }
        $user = $account->user;
        if ($created) {
            app(CommerceCheckoutController::class)->trackAttributedAdConversion($request, 'registration', 0, [
                'registered_user_id' => $user->id,
                'provider' => $provider,
                'country' => $user->country,
            ]);
        }

        if ($flow['mobile']) {
            if ($flow['challenge'] !== '') {
                return $this->mobileReturn($flow, ['code' => MobileSocialLogin::issue($account, $flow['challenge'])]);
            }
            // Installed clients which predate the code exchange already parse fragments.
            if ($user->hasEnabledTwoFactorAuthentication()) {
                return $this->failure($flow);
            }

            return $this->mobileReturn($flow, [
                'token' => $user->createToken('mobile-'.$provider)->plainTextToken,
                'token_type' => 'Bearer',
            ]);
        }
        if ($linking) {
            return redirect()->route('auth.settings');
        }
        $session->put('social_auth.account_type', $flow['account_type']);
        if ($flow['redirect']) {
            $session->put('url.intended', url($flow['redirect']));
        }
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $session->put(['login.id' => $user->id, 'login.remember' => true]);

            return redirect()->route('two-factor.login');
        }
        Auth::login($user, remember: true);
        $session->regenerate();

        return redirect()->intended(route('auth.home'));
    }

    private function driver(string $provider)
    {
        return Socialite::driver($provider)
            ->redirectUrl(config("services.{$provider}.redirect") ?: route('social-auth.callback', $provider))
            ->scopes($provider === 'google' ? ['openid', 'profile', 'email'] : ['openid', 'profile', 'email', 'User.Read']);
    }

    private function failure(array $flow, string $error = 'failed')
    {
        if ($flow['mobile'] ?? false) {
            return $this->mobileReturn($flow, ['error' => $error]);
        }
        $message = __('server.auth.social_'.$error);

        return Auth::check()
            ? redirect()->route('auth.settings')->with('error', $message)
            : redirect()->route('login')->withErrors(['social' => $message]);
    }

    private function mobileReturn(array $flow, array $response)
    {
        $url = $flow['return'] ?? 'https://app.airmius.com/auth/callback';
        $fragment = http_build_query($response + ['locale' => $flow['locale'], 'provider' => $flow['provider'], 'challenge' => $flow['challenge']]);

        return redirect()->away($url.'#'.$fragment)
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }

    private function createUser($socialUser, string $email): User
    {
        $name = $socialUser->getName() ?: $socialUser->getNickname() ?: 'Airmius User';
        [$firstName, $lastName] = array_pad(explode(' ', $name, 2), 2, '');
        $user = new User([
            'name' => $name,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'password' => Hash::make(Str::password(32)),
            'country' => 'DE',
        ]);
        if (data_get($socialUser->user, 'email_verified') === true) {
            $user->email_verified_at = now();
        }
        $user->save();

        return $user;
    }

    private function updateAccount(SocialAccount $account, $socialUser): void
    {
        $account->fill([
            'email' => $this->emailFor($socialUser),
            'name' => $socialUser->getName() ?: $socialUser->getNickname(),
            'avatar_url' => $socialUser->getAvatar(),
            'access_token' => $socialUser->token ?? null,
            'refresh_token' => $socialUser->refreshToken ?? null,
            'token_expires_at' => isset($socialUser->expiresIn) ? now()->addSeconds($socialUser->expiresIn) : null,
        ])->save();
    }

    private function emailFor($socialUser): ?string
    {
        $email = $socialUser->getEmail()
            ?: data_get($socialUser->user, 'email')
            ?: data_get($socialUser->user, 'mail')
            ?: data_get($socialUser->user, 'userPrincipalName');

        return $email ? mb_strtolower(trim($email)) : null;
    }

    private function isAllowedMobileReturnUrl(?string $url, bool $allowLocal = false): bool
    {
        if (! $url || ! ($parts = parse_url($url)) || isset($parts['user']) || ($parts['fragment'] ?? '') !== '') {
            return false;
        }
        $scheme = $parts['scheme'] ?? null;
        $host = $parts['host'] ?? null;
        $path = $parts['path'] ?? '';
        if ($scheme === 'airmius') {
            return $host === 'auth' && $path === '/callback' && ! isset($parts['port']);
        }

        if (in_array($host, ['127.0.0.1', 'localhost'], true)) {
            return $allowLocal && in_array($scheme, ['http', 'https'], true);
        }

        return $scheme === 'https' && $host === 'app.airmius.com' && ! isset($parts['port'])
            && in_array($path, ['', '/', '/auth/callback'], true);
    }
}
