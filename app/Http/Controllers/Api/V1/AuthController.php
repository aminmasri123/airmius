<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\MobileDeviceToken;
use App\Models\User;
use App\Notifications\MobileVerifyEmail;
use App\Support\AccountAccess;
use App\Support\MobileSocialLogin;
use App\Support\MobileTwoFactorChallenge;
use App\Support\ProgressiveLoginLockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Features;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function registrationEmail(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $exists = User::where('email', $validated['email'])->exists();

        return response()->json([
            'data' => [
                'exists' => $exists,
                'message' => $exists
                    ? __('server.auth.account_exists')
                    : null,
            ],
        ]);
    }

    public function register(Request $request, CreateNewUser $creator)
    {
        abort_unless(Features::enabled(Features::registration()), 404);

        $user = $creator->create($request->all());
        $tokenName = trim((string) $request->input('device_name', '')) ?: 'mobile';
        $verificationEmailSent = true;
        try {
            $user->notify(new MobileVerifyEmail);
        } catch (\Throwable $exception) {
            $verificationEmailSent = false;
            Log::warning('Registration verification notification could not be sent.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);
        }

        return response()->json([
            'data' => [
                'token' => $user->createToken($tokenName)->plainTextToken,
                'token_type' => 'Bearer',
                'user' => new UserResource($user->loadMissing(['roles', 'permissions'])),
                'verification_email_sent' => $verificationEmailSent,
            ],
        ], 201);
    }

    public function login(Request $request, MobileTwoFactorChallenge $challenges)
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        app(ProgressiveLoginLockout::class)->ensureAllowed($credentials['email']);

        if (! Auth::attempt($request->only('email', 'password'))) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $user = $request->user() ?? Auth::user();
        if ($user->hasEnabledTwoFactorAuthentication()) {
            Auth::logout();
        }

        return $this->completeLogin($request, $user, $challenges, $credentials['device_name'] ?? 'mobile');
    }

    public function exchangeSocialLogin(Request $request, MobileTwoFactorChallenge $challenges)
    {
        $input = $request->validate([
            'code' => ['required', 'string', 'size:64'],
            'verifier' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43,128}$/D'],
        ]);
        $user = MobileSocialLogin::redeem($input['code'], $input['verifier']);

        return $this->completeLogin($request, $user, $challenges, 'mobile-social')
            ->header('Cache-Control', 'no-store');
    }

    private function completeLogin(Request $request, User $user, MobileTwoFactorChallenge $challenges, string $tokenName)
    {
        AccountAccess::ensureAllowed($user);
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $challenge = $challenges->issue($user, $tokenName);
            $availableMethods = ['authenticator', 'recovery_code'];

            if ($user->hasVerifiedEmail()) {
                $availableMethods[] = 'email_otp';
            }

            return response()->json([
                'data' => [
                    'two_factor_required' => true,
                    'challenge_token' => $challenge['token'],
                    'expires_in' => $challenge['expires_in'],
                    'available_methods' => $availableMethods,
                ],
            ], 202);
        }

        $token = $user->createToken($tokenName)->plainTextToken;
        \App\Support\LoginActivity::record($user, $request, true);
        return response()->json(['data' => [
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->loadMissing(['roles', 'permissions'])),
        ]]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $login = $user?->currentAccessToken();
        if ($login instanceof PersonalAccessToken && $login->exists) {
            DB::transaction(function () use ($user, $login) {
                $active = $user->tokens()->lockForUpdate()->find($login->getKey());
                if (! $active) {
                    return;
                }
                MobileDeviceToken::query()->where('user_id', $user->id)
                    ->where('personal_access_token_id', $login->getKey())
                    ->whereNull('disabled_at')->update(['disabled_at' => now()]);
                $active->delete();
            }, 3);
        }

        return response()->json([
            'data' => [
                'message' => __('server.auth.logged_out'),
            ],
        ]);
    }
}
