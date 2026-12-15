<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExternalApiContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_scoped_bearers_sync_one_member_and_revoking_the_writer_preserves_read_access(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $foreign = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $reader = $owner->createToken('QA read', ['external.members:read']);
        $writer = $owner->createToken('QA write', ['external.members:write']);
        $members = "/api/v1/external/clubs/{$club->id}/members";
        $elsewhere = "/api/v1/external/clubs/{$foreign->id}/members";
        $payload = ['name' => 'QA Sync', 'email' => 'SYNC@example.test'];

        $this->withToken($writer->plainTextToken)->getJson($members)->assertForbidden();
        $id = $this->postJson($members, $payload)->assertCreated()
            ->assertJsonPath('data.email', 'sync@example.test')->json('data.id');
        $this->postJson($members, $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson($elsewhere, $payload)->assertForbidden();
        $update = $payload + ['role' => 'trainer'];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->putJson("{$members}/{$id}", $update)->assertOk()
                ->assertJsonPath('data.id', $id)->assertJsonPath('data.role', 'trainer');
        }

        app('auth')->forgetGuards();
        $list = $this->withToken($reader->plainTextToken)->getJson($members)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->assertFalse(str_contains($list->getContent(), $reader->plainTextToken));
        $this->getJson($elsewhere)->assertForbidden();
        $this->putJson("{$members}/{$id}", $payload + ['role' => 'manager'])->assertForbidden();

        $writer->accessToken->delete();
        app('auth')->forgetGuards();
        $this->withToken($writer->plainTextToken)->putJson("{$members}/{$id}", $payload + ['role' => 'owner'])
            ->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        app('auth')->forgetGuards();
        $this->withToken($reader->plainTextToken)->getJson("{$members}/{$id}")->assertOk()
            ->assertJsonPath('data.role', 'trainer')->assertJsonPath('meta.tenant.id', $club->id);
        $this->assertDatabaseCount('club_external_members', 1);
        $this->assertSame(['created', 'updated'], Activity::query()
            ->where('subject_type', ClubExternalMember::class)->where('subject_id', $id)
            ->where('type', 'club.member.external_updated')->orderBy('id')->get()->pluck('data.operation')->all());
    }

    public function test_external_member_api_requires_authentication_and_token_ability(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);

        $this->getJson("/api/v1/external/clubs/{$club->id}/members")
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated')
            ->assertJsonStructure(['message', 'errors', 'code', 'error', 'meta']);

        Sanctum::actingAs($owner, ['external.members:write']);

        $this->getJson("/api/v1/external/clubs/{$club->id}/members")
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden')
            ->assertJsonStructure(['message', 'errors', 'code', 'error', 'meta']);
    }

    public function test_external_member_api_is_scoped_to_authorized_club_tenant(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create(['owner_id' => $otherOwner->id]);
        $otherMember = ClubExternalMember::query()->create([
            'club_id' => $otherClub->id,
            'created_by' => $otherOwner->id,
            'name' => 'Other Tenant',
            'email' => 'other@example.test',
            'role' => 'member',
            'membership_status' => 'active',
        ]);

        Sanctum::actingAs($owner, ['external.members:read']);

        $this->getJson("/api/v1/external/clubs/{$club->id}/members/{$otherMember->id}")
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');

        $this->getJson("/api/v1/external/clubs/{$otherClub->id}/members")
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');

        Sanctum::actingAs($owner, ['external.members:write']);

        $this->postJson("/api/v1/external/clubs/{$otherClub->id}/members", [
            'name' => 'Forbidden Create',
            'email' => 'forbidden-create@example.test',
        ])->assertForbidden()->assertJsonPath('code', 'forbidden');

        $this->putJson("/api/v1/external/clubs/{$otherClub->id}/members/{$otherMember->id}", [
            'name' => 'Forbidden Update',
            'email' => $otherMember->email,
        ])->assertForbidden()->assertJsonPath('code', 'forbidden');

        $this->assertDatabaseMissing('club_external_members', [
            'email' => 'forbidden-create@example.test',
        ]);
        $this->assertDatabaseHas('club_external_members', [
            'id' => $otherMember->id,
            'name' => 'Other Tenant',
        ]);
    }

    public function test_external_member_api_paginates_and_exposes_versioned_contract_meta(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);

        ClubExternalMember::query()->create([
            'club_id' => $club->id,
            'created_by' => $owner->id,
            'name' => 'Ada Export',
            'email' => 'ada@example.test',
            'role' => 'member',
            'membership_status' => 'active',
        ]);
        ClubExternalMember::query()->create([
            'club_id' => $club->id,
            'created_by' => $owner->id,
            'name' => 'Ben Export',
            'email' => 'ben@example.test',
            'role' => 'trainer',
            'membership_status' => 'pending',
        ]);

        Sanctum::actingAs($owner, ['external.members:read']);

        $this->getJson("/api/v1/external/clubs/{$club->id}/members?per_page=1")
            ->assertOk()
            ->assertHeader('X-Airmius-Api-Version', 'v1')
            ->assertJsonPath('data.0.email', 'ada@example.test')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.tenant.type', 'club')
            ->assertJsonPath('meta.tenant.id', $club->id)
            ->assertJsonStructure([
                'data',
                'meta' => ['current_page', 'from', 'last_page', 'path', 'per_page', 'to', 'total', 'api_version', 'contract_version', 'request_id', 'tenant'],
                'links' => ['first', 'last', 'prev', 'next'],
            ]);
    }

    public function test_external_member_write_api_creates_updates_and_audits_changes(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);

        Sanctum::actingAs($owner, ['external.members:read', 'external.members:write']);

        $create = $this->postJson("/api/v1/external/clubs/{$club->id}/members", [
            'name' => 'Carla Sync',
            'email' => 'CARLA@example.test',
            'country' => 'de',
            'role' => 'member',
            'membership_status' => 'active',
            'member_number' => 'EXT-100',
            'joined_on' => '2026-09-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'carla@example.test')
            ->assertJsonPath('data.country', 'DE')
            ->assertJsonPath('meta.tenant.id', $club->id);

        $memberId = $create->json('data.id');

        $this->putJson("/api/v1/external/clubs/{$club->id}/members/{$memberId}", [
            'name' => 'Carla Sync',
            'email' => 'carla@example.test',
            'country' => 'DE',
            'role' => 'trainer',
            'membership_status' => 'active',
            'member_number' => 'EXT-101',
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'trainer')
            ->assertJsonPath('data.member_number', 'EXT-101');

        $this->assertDatabaseHas('club_external_members', [
            'id' => $memberId,
            'club_id' => $club->id,
            'email' => 'carla@example.test',
            'role' => 'trainer',
            'member_number' => 'EXT-101',
        ]);

        $this->assertDatabaseHas('activities', [
            'club_id' => $club->id,
            'user_id' => $owner->id,
            'type' => 'club.member.external_updated',
            'subject_type' => ClubExternalMember::class,
            'subject_id' => $memberId,
        ]);

        $latest = Activity::query()->latest('id')->firstOrFail();
        $this->assertSame('external_api', $latest->data['source']);
        $this->assertSame('updated', $latest->data['operation']);
        $this->assertContains('role', $latest->data['changed_fields']);
        $this->assertContains('member_number', $latest->data['changed_fields']);
    }

    public function test_revoked_bearer_token_is_rejected_immediately(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $plainTextToken = $owner->createToken('T36-14', [
            'external.members:read',
            'external.members:write',
        ])->plainTextToken;

        $this->withToken($plainTextToken)
            ->getJson("/api/v1/external/clubs/{$club->id}/members")
            ->assertOk();

        $owner->tokens()->delete();
        app('auth')->forgetGuards();

        $this->withToken($plainTextToken)
            ->getJson("/api/v1/external/clubs/{$club->id}/members")
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->withToken($plainTextToken)
            ->postJson("/api/v1/external/clubs/{$club->id}/members", [
                'name' => 'Must Not Exist',
                'email' => 'revoked@example.test',
            ])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');

        $this->assertDatabaseMissing('club_external_members', [
            'email' => 'revoked@example.test',
        ]);
    }

    public function test_invalid_and_repeated_member_payloads_fail_without_partial_or_duplicate_records(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);

        Sanctum::actingAs($owner, ['external.members:read', 'external.members:write']);

        $this->postJson("/api/v1/external/clubs/{$club->id}/members", [
            'name' => 'Missing Email',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson("/api/v1/external/clubs/{$club->id}/members", [
            'name' => 'Invalid Data',
            'email' => 'not-an-email',
            'membership_status' => 'impossible',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'membership_status']);

        $payload = [
            'name' => 'Retry Safe',
            'email' => 'retry-safe@example.test',
            'membership_status' => 'active',
        ];

        $this->postJson("/api/v1/external/clubs/{$club->id}/members", $payload)
            ->assertCreated();

        $this->postJson("/api/v1/external/clubs/{$club->id}/members", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame(1, ClubExternalMember::query()
            ->where('club_id', $club->id)
            ->where('email', 'retry-safe@example.test')
            ->count());
        $this->assertDatabaseMissing('club_external_members', [
            'name' => 'Missing Email',
        ]);

        $members = "/api/v1/external/clubs/{$club->id}/members";
        $id = $this->postJson($members, ['name' => 'Separate', 'email' => 'separate@example.test'])
            ->assertCreated()->json('data.id');
        $this->putJson("{$members}/{$id}", ['name' => 'Duplicate', 'email' => 'RETRY-SAFE@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseHas('club_external_members', [
            'id' => $id, 'name' => 'Separate', 'email' => 'separate@example.test',
        ]);
    }
}
