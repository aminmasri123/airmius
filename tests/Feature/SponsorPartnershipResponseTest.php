<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Notification;
use App\Models\Sponsor;
use App\Models\SponsorMembership;
use App\Models\SponsorPartnership;
use App\Models\User;
use App\Services\SponsorPartnershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SponsorPartnershipResponseTest extends TestCase
{
    use RefreshDatabase;

    public static function decisions(): array
    {
        return [
            'approval' => ['approve', 'active', 'sponsor.partnership_approved'],
            'rejection' => ['reject', 'rejected', 'sponsor.partnership_rejected'],
        ];
    }

    #[DataProvider('decisions')]
    public function test_private_reply_is_sent_once_to_current_members_only(string $decision, string $status, string $type): void
    {
        [$manager, $owner, $active, $pending, $declined, $foreign] = User::factory()->count(6)->create();
        $club = Club::factory()->create(['owner_id' => $manager->id, 'verification_status' => 'verified', 'is_listed' => true]);
        $sponsor = Sponsor::create(['scope' => 'platform', 'name' => 'QA Marke', 'owner_user_id' => $owner->id]);
        foreach ([[$owner, 'active'], [$active, 'active'], [$pending, 'pending'], [$declined, 'declined']] as [$user, $state]) {
            SponsorMembership::create([
                'sponsor_id' => $sponsor->id, 'user_id' => $user->id, 'email' => $user->email,
                'role' => SponsorMembership::ROLE_ADMINISTRATOR, 'status' => $state,
            ]);
        }
        $service = app(SponsorPartnershipService::class);
        $partnership = $service->create($owner, ['sponsor_id' => $sponsor->id, 'club_id' => $club->id]);
        $stale = $partnership->fresh();
        $endpoint = "/api/v1/sponsor-management/partnerships/{$partnership->id}/decision";
        $payload = ['decision' => $decision, 'note' => 'Unsere Antwort zur Anfrage'];
        $this->actingAs($foreign)->postJson($endpoint, $payload)->assertForbidden();
        $this->actingAs($manager)->postJson($endpoint, $payload)->assertOk()->assertJsonPath('data.status', $status);
        $this->postJson($endpoint, $payload)->assertStatus(409);
        $detail = "/api/v1/sponsor-workspace/partnerships/{$partnership->id}";
        $this->actingAs($owner)->getJson($detail)->assertOk()->assertJsonPath('data.response_note', $payload['note']);
        $this->actingAs($declined)->getJson($detail)->assertNotFound();
        $this->actingAs($pending)->getJson($detail)->assertNotFound();
        $messages = Notification::query()->where('type', $type)->get();
        $this->assertEqualsCanonicalizing([$owner->id, $active->id], $messages->pluck('user_id')->all());
        foreach ($messages as $message) {
            $this->assertSame($payload['note'], $message->data['response_note']);
            $this->assertSame(route('auth.sponsor-workspace.index', [
                'sponsor_id' => $sponsor->id, 'section' => 'partnerships', 'partnership_id' => $partnership->id,
            ]), $message->data['url']);
            $this->assertSame('airmius://sponsors?sponsor_id='.$sponsor->id.'&section=partnerships&partnership_id='.$partnership->id, $message->data['mobile_url']);
        }

        // Two requests can bind the same pending model before the first decision is saved.
        try {
            $service->respond($manager, $stale, $decision !== 'approve', 'Andere Antwort');
            $this->fail('A second decision replaced the original reply.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        try {
            $service->withdraw($owner, $partnership);
            $this->fail('A withdrawal replaced the original reply.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertDatabaseHas('sponsor_partnerships', [
            'id' => $partnership->id, 'status' => $status, 'response_note' => $payload['note'],
        ]);
        $this->assertSame(2, Notification::query()->whereIn('type', ['sponsor.partnership_approved', 'sponsor.partnership_rejected'])->count());
    }
}
