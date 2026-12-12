<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Sponsor;
use App\Models\SponsorPartnership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubSponsorPartnershipReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_review_only_their_clubs_request_and_approve_it(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create(['owner_id' => $other->id]);
        $sponsor = Sponsor::create(['scope' => 'platform', 'name' => 'QA Sponsor']);
        $request = SponsorPartnership::create([
            'club_id' => $club->id, 'sponsor_id' => $sponsor->id,
            'created_by' => $owner->id, 'status' => SponsorPartnership::STATUS_PENDING,
            'individual_offer_terms' => 'Synthetic agreement',
            'renewal_deadline' => '2027-10-01', 'renewal_notice_days' => 30, 'contract_version' => 'v1',
        ]);
        $foreign = SponsorPartnership::create([
            'club_id' => $otherClub->id, 'sponsor_id' => $sponsor->id,
            'created_by' => $other->id, 'status' => SponsorPartnership::STATUS_PENDING,
        ]);
        $url = route('auth.club-sponsor-partnerships.show', [$club, $request]);
        $decision = route('auth.club-sponsor-partnerships.decide', [$club, $request]);

        $this->actingAs($other)->get($url)->assertForbidden();
        $this->get(route('auth.club-sponsor-partnerships.index', $club))->assertForbidden();
        $this->postJson($decision, ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($owner)->get(route('auth.club-sponsor-partnerships.show', [$otherClub, $request]))->assertNotFound();
        $this->get(route('auth.teams.index', ['club_id' => $club->id, 'section' => 'sponsors']))
            ->assertRedirect(route('auth.club-sponsor-partnerships.index', $club));
        $this->get(route('auth.club-sponsor-partnerships.index', $club))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Dashboard/Clubs/SponsorPartnershipList')
            ->has('requests.data', 1)
            ->where('requests.data.0.id', $request->id));
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Dashboard/Clubs/SponsorPartnership')
            ->where('club.id', $club->id)
            ->where('partnership.id', $request->id)
            ->where('partnership.renewal_deadline', '2027-10-01')
            ->where('partnership.renewal_notice_days', 30)
            ->where('partnership.contract_version', 'v1')
            ->where('partnership.individual_offer_terms', 'Synthetic agreement'));
        $this->post($decision, ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(SponsorPartnership::STATUS_ACTIVE, $request->fresh()->status);
        $this->assertSame(SponsorPartnership::STATUS_PENDING, $foreign->fresh()->status);
        $this->postJson($decision, ['decision' => 'reject'])->assertStatus(409);
    }
}
