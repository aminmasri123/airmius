<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Club;
use App\Models\Sponsor;
use App\Models\SponsorDeliverable;
use App\Models\SponsorPartnership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SponsorDeliverableManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_club_owner_without_sponsor_role_sees_only_own_platform_partnership_and_can_manage_deliverables(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create();
        $sponsor = Sponsor::create(['scope' => 'platform', 'name' => 'Shared sponsor']);
        $partnership = SponsorPartnership::create([
            'sponsor_id' => $sponsor->id, 'club_id' => $club->id,
            'created_by' => $owner->id, 'status' => SponsorPartnership::STATUS_ACTIVE,
        ]);
        SponsorPartnership::create([
            'sponsor_id' => $sponsor->id, 'club_id' => $otherClub->id,
            'created_by' => $owner->id, 'status' => SponsorPartnership::STATUS_ACTIVE,
        ]);
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/sponsor-workspace')
            ->assertOk()->assertJsonCount(1, 'data.partners')
            ->assertJsonPath('data.partners.0.id', $partnership->id)
            ->assertJsonPath('data.partners.0.can_edit_deliverables', true);
        $this->postJson('/api/v1/sponsor-management/'.$sponsor->id.'/deliverables', [
            'club_id' => $club->id, 'title' => 'Logo on club website', 'status' => 'planned',
        ])->assertCreated();
        $imageFile = \Illuminate\Http\UploadedFile::fake()->image('proof.jpg', 20, 20);
        $image = 'data:image/jpeg;base64,'.base64_encode(file_get_contents($imageFile->getRealPath()));
        $deliverable = $sponsor->deliverables()->where('club_id', $club->id)->firstOrFail();
        $recipient = User::factory()->create();
        $sponsor->update(['owner_user_id' => $recipient->id]);
        $this->putJson('/api/v1/sponsor-management/'.$sponsor->id.'/deliverables/'.$deliverable->id, [
            'club_id' => $club->id, 'title' => 'Logo on club website',
            'status' => 'fulfilled', 'evidence_images' => [$image],
        ])->assertOk()->assertJsonPath('data.evidence_images.0', $image);
        $audit = Activity::query()->where('type', 'club.sponsor.deliverable.fulfilled')->sole();
        $this->assertTrue($audit->data['has_evidence']);
        $this->assertArrayNotHasKey('evidence_images', $audit->data);
        $messages = $recipient->appNotifications()->where('type', 'sponsor.deliverable_update');
        $this->assertSame(0, $messages->count());
        $notify = route('auth.sponsor-workspace.deliverables.notify', [$sponsor, $deliverable]);
        $this->actingAs($owner)->postJson($notify, ['club_id' => $club->id])->assertOk();
        $this->assertSame($deliverable->id, $messages->sole()->data['deliverable_id']);
        $target = [
            'sponsor_id' => $sponsor->id,
            'section' => 'partnerships',
            'club_id' => $club->id,
            'deliverable_id' => $deliverable->id,
        ];
        $this->assertSame('airmius://sponsors?'.http_build_query($target), $messages->sole()->data['mobile_url']);
        $this->assertSame(route('auth.sponsor-workspace.index', $target), $messages->sole()->data['url']);
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson("/api/v1/sponsor-management/{$sponsor->id}/deliverables/{$deliverable->id}/notify", ['club_id' => $club->id])->assertForbidden();
        $this->actingAs($owner, 'sanctum');
        $this->getJson('/api/v1/sponsor-workspace')
            ->assertOk()->assertJsonPath('data.partners.0.deliverables.0.evidence_images.0', $image);
        $this->postJson('/api/v1/sponsor-management/'.$sponsor->id.'/deliverables', [
            'club_id' => $otherClub->id, 'title' => 'Foreign club',
        ])->assertForbidden();
    }

    public function test_sponsor_owner_can_manage_only_active_partnership_deliverables_with_evidence(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        $sponsor = Sponsor::query()->create([
            'scope' => 'platform',
            'owner_user_id' => $owner->id,
            'name' => 'Test Sponsor',
        ]);
        SponsorPartnership::query()->create([
            'sponsor_id' => $sponsor->id,
            'club_id' => $club->id,
            'created_by' => $owner->id,
            'status' => SponsorPartnership::STATUS_ACTIVE,
        ]);

        $url = route('api.v1.sponsor-management.deliverables.store', $sponsor);
        $this->actingAs($owner, 'sanctum')->postJson($url, [
            'club_id' => $otherClub->id,
            'title' => 'Fremde Leistung',
        ])->assertNotFound();

        $this->actingAs($outsider, 'sanctum')->postJson($url, [
            'club_id' => $club->id,
            'title' => 'Unberechtigte Leistung',
        ])->assertForbidden();

        $this->actingAs($owner, 'sanctum')->postJson($url, [
            'club_id' => $club->id,
            'title' => 'Bandenwerbung',
            'location' => 'Halle 1',
            'due_at' => '2026-11-01',
            'status' => 'planned',
        ])->assertCreated()->assertJsonPath('data.club_id', $club->id);

        $deliverable = SponsorDeliverable::query()->sole();
        $updateUrl = route('api.v1.sponsor-management.deliverables.update', [$sponsor, $deliverable]);
        $this->actingAs($owner, 'sanctum')->putJson($updateUrl, [
            'club_id' => $club->id,
            'title' => 'Bandenwerbung',
            'status' => 'fulfilled',
        ])->assertUnprocessable()->assertJsonValidationErrors('fulfillment_evidence');
        $this->assertSame('planned', $deliverable->refresh()->status);

        $this->actingAs($owner, 'sanctum')->putJson($updateUrl, [
            'club_id' => $club->id,
            'title' => 'Bandenwerbung',
            'status' => 'fulfilled',
            'fulfillment_evidence' => 'Foto REF-123',
        ])->assertOk()->assertJsonPath('data.fulfillment_evidence', 'Foto REF-123');

        $this->actingAs($outsider, 'sanctum')->deleteJson(
            route('api.v1.sponsor-management.deliverables.destroy', [$sponsor, $deliverable]),
        )->assertForbidden();
        $this->assertDatabaseHas('sponsor_deliverables', ['id' => $deliverable->id]);

        $this->actingAs($owner, 'sanctum')->deleteJson(
            route('api.v1.sponsor-management.deliverables.destroy', [$sponsor, $deliverable]),
        )->assertOk();
        $this->assertDatabaseMissing('sponsor_deliverables', ['id' => $deliverable->id]);
    }

    public function test_club_owner_can_document_deliverable_with_place_period_responsible_and_evidence(): void
    {
        $owner = User::factory()->create();
        $responsible = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($responsible->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
        ]);
        $sponsor = Sponsor::query()->create([
            'club_id' => $club->id,
            'scope' => 'club',
            'name' => 'Stadtwerke',
            'verification_status' => 'verified',
        ]);

        $response = $this->actingAs($owner, 'sanctum')->postJson(
            route('api.v1.sponsor-management.deliverables.store', $sponsor),
            [
                'title' => 'Bandenwerbung Heimspiel',
                'location' => 'Sportplatz Nord',
                'starts_at' => '2026-09-01',
                'ends_at' => '2026-09-30',
                'due_at' => '2026-09-15',
                'responsible_user_id' => $responsible->id,
                'status' => 'fulfilled',
                'fulfillment_evidence' => 'Foto im Medienarchiv REF-123 und Abnahme durch Sponsor.',
            ],
        );

        $response->assertCreated()
            ->assertJsonPath('data.location', 'Sportplatz Nord')
            ->assertJsonPath('data.responsible.id', $responsible->id)
            ->assertJsonPath('data.status', 'fulfilled')
            ->assertJsonPath('data.is_overdue', false);

        $deliverable = SponsorDeliverable::query()->sole();
        $this->assertSame($club->id, $deliverable->club_id);
        $this->assertSame($owner->id, $deliverable->fulfilled_by);
        $this->assertNotNull($deliverable->fulfilled_at);

        $audit = Activity::query()->where('type', 'club.sponsor.deliverable.fulfilled')->sole();
        $this->assertSame($club->id, $audit->club_id);
        $this->assertTrue($audit->data['has_evidence']);
        $this->assertArrayNotHasKey('fulfillment_evidence', $audit->data);
    }

    public function test_index_reports_overdue_deliverables_without_cross_club_leakage(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $otherMember = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create(['owner_id' => $otherOwner->id]);
        $sponsor = Sponsor::query()->create(['club_id' => $club->id, 'scope' => 'club', 'name' => 'Local One']);
        $otherSponsor = Sponsor::query()->create(['club_id' => $otherClub->id, 'scope' => 'club', 'name' => 'Local Two']);

        $sponsor->deliverables()->create([
            'club_id' => $club->id,
            'title' => 'Logo im Programmheft',
            'due_at' => now()->subDay()->toDateString(),
            'status' => 'planned',
        ]);
        $otherSponsor->deliverables()->create([
            'club_id' => $otherClub->id,
            'title' => 'Fremder Nachweis',
            'due_at' => now()->subDay()->toDateString(),
            'status' => 'planned',
        ]);

        $response = $this->actingAs($owner, 'sanctum')->getJson(route('api.v1.sponsor-management.index'));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sponsor->id)
            ->assertJsonPath('data.0.deliverables_summary.overdue', 1)
            ->assertJsonPath('data.0.deliverables.0.is_overdue', true);
    }

    public function test_responsible_user_must_belong_to_the_sponsor_club(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $sponsor = Sponsor::query()->create(['club_id' => $club->id, 'scope' => 'club', 'name' => 'Local One']);

        $this->actingAs($owner, 'sanctum')->postJson(
            route('api.v1.sponsor-management.deliverables.store', $sponsor),
            [
                'title' => 'Social-Media-Post',
                'responsible_user_id' => $outsider->id,
            ],
        )->assertUnprocessable()
            ->assertJsonValidationErrors('responsible_user_id');
    }

    public function test_users_cannot_manage_deliverables_for_another_club_sponsor(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $otherMember = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create(['owner_id' => $otherOwner->id]);
        $sponsor = Sponsor::query()->create(['club_id' => $club->id, 'scope' => 'club', 'name' => 'Local One']);
        $deliverable = $sponsor->deliverables()->create([
            'club_id' => $club->id,
            'title' => 'Banner',
            'status' => 'planned',
        ]);
        $otherClub->users()->attach($otherMember->id, [
            'role' => 'manager',
            'roles' => ['manager'],
            'membership_status' => 'active',
        ]);

        $this->actingAs($otherMember, 'sanctum')->putJson(
            route('api.v1.sponsor-management.deliverables.update', [$sponsor, $deliverable]),
            ['title' => 'Manipulierter Banner'],
        )->assertForbidden();

        $this->assertSame('Banner', $deliverable->refresh()->title);
    }
}
