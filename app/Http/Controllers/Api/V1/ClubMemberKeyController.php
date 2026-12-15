<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\User;
use App\Support\ClubMemberKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class ClubMemberKeyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $clubs = Club::query()->where(fn ($query) => $query->where('owner_id', $user->id)
            ->orWhereHas('users', fn ($query) => $query->whereKey($user)))
            ->orderBy('name')->get()
            ->map(fn (Club $club) => [
                'id' => $club->id,
                'name' => $club->name,
                'access' => ClubMemberKey::access($club, $user),
            ])->filter(fn ($row) => $row['access'] !== [])->values();

        // Still allow personal revocation after loss of membership.
        return $this->privateJson([
            'clubs' => $clubs,
            'keys' => $this->keys($user)->get()->map($this->row(...)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'not_regex:/[\p{C}]/u'],
            'club_id' => ['required', 'integer', 'min:1'],
            'access' => ['required', Rule::in(array_keys(ClubMemberKey::ACCESS))],
            'current_password' => ['required', 'string', 'max:1024'],
            'permissions' => ['prohibited'],
            'abilities' => ['prohibited'],
        ]);
        $user = $request->user();
        $club = Club::find($data['club_id']);
        abort_unless($club && in_array($data['access'], ClubMemberKey::access($club, $user), true), 403);
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('account_security.errors.current_password')]);
        }

        $token = DB::transaction(function () use ($user, $data, $club) {
            $actor = User::whereKey($user)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals((string) $actor->password, (string) $user->password), 403);
            $abilities = [ClubMemberKey::PREFIX.$club->id, ClubMemberKey::ACCESS[$data['access']]];

            return $actor->createToken($data['name'], $abilities, now()->addDays(90));
        });

        return $this->privateJson(['secret' => $token->plainTextToken, 'key' => $this->row($token->accessToken)], 201);
    }

    public function destroy(Request $request, int $key): JsonResponse
    {
        $token = $this->keys($request->user())->whereKey($key)->firstOrFail();
        $token->delete();

        return $this->privateJson(['revoked' => true]);
    }

    private function keys(User $user)
    {
        return $user->tokens()->where('abilities', 'like', '%"'.ClubMemberKey::PREFIX.'%')->latest('id');
    }

    private function row(PersonalAccessToken $token): array
    {
        return [
            'id' => $token->id,
            'name' => $token->name,
            'club_id' => ClubMemberKey::clubId($token),
            'access' => $token->can(ClubMemberKey::ACCESS['read']) ? 'read' : 'write',
            'expires_at' => $token->expires_at?->toIso8601String(),
            'last_used_at' => $token->last_used_at?->toIso8601String(),
        ];
    }

    private function privateJson(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status, ['Cache-Control' => 'private, no-store']);
    }
}
