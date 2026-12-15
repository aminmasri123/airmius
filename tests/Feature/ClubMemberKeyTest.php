<?php

namespace Tests\Feature;

use App\Models\ApiIdempotencyKey;
use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClubMemberKeyTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/me/club-keys';

    private function loginAsToken(string $token): void
    {
        app('auth')->forgetGuards();
        $this->withToken($token);
    }

    private function input(Club $club, string $access = 'read'): array
    {
        return ['club_id' => $club->id, 'name' => 'Vereinssoftware', 'access' => $access, 'current_password' => 'password'];
    }

    public function test_owner_can_issue_only_for_one_club_and_only_once_see_then_revoke_a_read_key(): void
    {
        $owner = User::factory()->create();
        [$club, $second] = Club::factory()->count(2)->create(['owner_id' => $owner->id]);
        $login = $owner->createToken('phone')->plainTextToken;
        $this->loginAsToken($login);
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(2, 'data.clubs')->assertJsonCount(0, 'data.keys');
        $response = $this->postJson(self::PATH, $this->input($club), ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()->assertJsonPath('data.key.club_id', $club->id)->assertJsonPath('data.key.access', 'read');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(0, ApiIdempotencyKey::count());
        $secret = $response->json('data.secret');
        $keyId = $response->json('data.key.id');
        $this->assertNotEmpty($secret);
        $this->assertNotSame(explode('|', $secret)[1], $owner->tokens()->findOrFail($keyId)->token);
        $this->getJson(self::PATH)->assertJsonCount(1, 'data.keys')->assertJsonMissingPath('data.keys.0.secret')
            ->assertJsonMissingPath('data.keys.0.token')->assertDontSee($secret);
        $this->getJson('/api/v1/me/sessions')->assertOk()->assertJsonCount(1, 'data');
        $this->loginAsToken($secret);
        $members = "/api/v1/external/clubs/{$club->id}/members";
        $this->getJson($members)->assertOk();
        $this->postJson($members, ['email' => 'a@example.test'])->assertForbidden();
        $this->getJson("/api/v1/external/clubs/{$second->id}/members")->assertForbidden();
        foreach (['/api/v1/me', self::PATH, '/api/v1/notifications'] as $path) {
            $this->loginAsToken($secret);
            $this->getJson($path)->assertUnauthorized();
        }
        $this->postJson('/api/v1/teams', [])->assertUnauthorized();
        $this->postJson("/api/v1/clubs/{$club->id}/members/invite-token", [])->assertUnauthorized();
        $this->loginAsToken(User::factory()->create()->createToken('stranger')->plainTextToken);
        $this->deleteJson(self::PATH.'/'.$keyId)->assertNotFound();
        $this->loginAsToken($login);
        $this->deleteJson(self::PATH.'/'.$keyId)->assertOk()->assertJsonPath('data.revoked', true);
        $this->deleteJson(self::PATH.'/'.explode('|', $login)[0])->assertNotFound();
        $this->loginAsToken($secret);
        $this->getJson($members)->assertUnauthorized();
    }

    public function test_write_key_does_not_read_back_details_or_elevate_roles_and_expires(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->loginAsToken($owner->createToken('phone')->plainTextToken);
        $secret = $this->postJson(self::PATH, $this->input($club, 'write'))->assertCreated()->json('data.secret');
        $this->loginAsToken($secret);
        $members = "/api/v1/external/clubs/{$club->id}/members";
        $this->getJson($members)->assertForbidden();
        $input = ['email' => 'club@example.test'];
        $this->postJson($members, $input + ['role' => 'owner'])->assertUnprocessable();
        $id = $this->postJson($members, $input)->assertCreated()->assertJsonMissingPath('data.email')->json('data.id');
        $this->putJson("$members/$id", $input + ['name' => 'QA'])->assertOk()->assertJsonMissingPath('data.name');
        $club->externalMembers()->whereKey($id)->update(['linked_user_id' => $owner->id]);
        $this->putJson("$members/$id", $input)->assertForbidden();
        $this->travel(91)->days();
        $this->loginAsToken($secret);
        $this->postJson($members, $input)->assertUnauthorized();
    }

    public function test_manager_must_keep_active_membership_and_personal_rights(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $manager = User::factory()->create();
        $club->users()->attach($manager->id, ['membership_status' => 'active', 'role' => 'manager']);
        $login = $manager->createToken('phone')->plainTextToken;
        $this->loginAsToken($login);
        $this->getJson(self::PATH)->assertJsonCount(1, 'data.clubs');
        $data = $this->postJson(self::PATH, $this->input($club))->assertCreated()->json('data');
        $this->loginAsToken($data['secret']);
        $members = "/api/v1/external/clubs/{$club->id}/members";
        $this->getJson($members)->assertOk();
        $club->users()->updateExistingPivot($manager->id, ['membership_status' => 'paused']);
        $this->getJson($members)->assertForbidden();
        $this->loginAsToken($login);
        $this->getJson(self::PATH)->assertJsonCount(0, 'data.clubs')->assertJsonCount(1, 'data.keys');
        $this->deleteJson(self::PATH.'/'.$data['key']['id'])->assertOk();
    }

    public function test_ordinary_or_unverified_members_cannot_issue_keys_and_issuance_requires_reauthentication(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $member = User::factory()->create();
        $club->users()->attach($member->id, ['membership_status' => 'active', 'role' => 'member']);
        $this->getJson(self::PATH)->assertUnauthorized();
        $this->actingAs($member)->getJson(self::PATH)->assertJsonCount(0, 'data.clubs');
        $this->postJson(self::PATH, $this->input($club))->assertForbidden();
        $this->actingAs($owner)->postJson(self::PATH, ['current_password' => 'no'] + $this->input($club))
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson(self::PATH, $this->input($club) + ['abilities' => ['*']])->assertUnprocessable();
        $this->postJson(self::PATH, $this->input($club, '*'))->assertUnprocessable();
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($owner)->postJson(self::PATH, $this->input($club))->assertForbidden();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
