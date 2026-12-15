<?php

namespace Tests\Feature;

use App\Models\AdCampaign;
use App\Models\Club;
use App\Models\Sponsor;
use App\Models\SponsorMembership;
use App\Models\SponsorPartnership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SponsorLogoVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_verified_current_sponsor_logos_offer_theme_variants(): void
    {
        $logo = 'https://example.test/brand.png';
        $sponsor = Sponsor::create([
            'name' => 'Nord', 'scope' => 'platform', 'verification_status' => 'verified',
            'logo' => $logo, 'logo_light' => 'https://example.test/light.png', 'logo_dark' => 'https://example.test/dark.png',
        ]);
        $campaign = AdCampaign::create([
            'sponsor_id' => $sponsor->id, 'name' => 'Nord', 'objective' => 'traffic',
            'placement' => 'sponsor_section', 'creative_format' => 'banner_wide',
            'creative_image_url' => $logo, 'target_url' => 'https://example.test',
            'budget_cents' => 10000, 'status' => 'active', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
        ]);
        $this->actingAs(User::factory()->create(['birth_date' => now()->subYears(30)]));
        $get = fn () => $this->getJson('/api/v1/ads/active?placement=sponsor_section&defer_impression=1')
            ->assertOk()->assertJsonPath('id', $campaign->id);
        $get()->assertJsonPath('image_url', $logo)->assertJsonPath('image_light_url', $sponsor->logo_light)
            ->assertJsonPath('image_dark_url', $sponsor->logo_dark);
        $campaign->update(['creative_image_url' => 'https://example.test/standalone.jpg']);
        $get()->assertJsonPath('image_url', $campaign->creative_image_url)->assertJsonMissingPath('image_light_url')
            ->assertJsonMissingPath('image_dark_url');
        $campaign->update(['creative_image_url' => $logo]);
        $sponsor->update(['ends_at' => today()->subDay()]);
        $get()->assertJsonMissingPath('image_dark_url');
        $sponsor->update(['ends_at' => null, 'verification_status' => 'pending_review']);
        $get()->assertJsonMissingPath('image_light_url')->assertJsonMissingPath('image_dark_url');
    }

    public function test_old_notification_prioritises_only_partnerships_of_the_authorised_organisation(): void
    {
        [$owner, $other] = User::factory()->count(2)->create();
        $sponsor = Sponsor::create(['scope' => 'platform', 'name' => 'Nord', 'owner_user_id' => $owner->id]);
        $foreign = Sponsor::create(['scope' => 'platform', 'name' => 'West', 'owner_user_id' => $other->id]);
        $create = fn ($brand) => SponsorPartnership::create([
            'sponsor_id' => $brand->id, 'created_by' => $brand->owner_user_id, 'club_id' => Club::factory()->create()->id,
            'status' => SponsorPartnership::STATUS_REJECTED, 'response_note' => 'Antwort '.$brand->name,
        ]);
        $target = $create($sponsor);
        $otherTarget = $create($foreign);
        for ($i = 0; $i < 50; $i++) {
            $latest = $create($sponsor);
        }
        $this->actingAs($owner);
        $workspace = "/api/v1/sponsor-workspace?sponsor_id={$sponsor->id}";
        $this->getJson($workspace)->assertOk()->assertJsonCount(50, 'data.partners')
            ->assertJsonPath('data.partners.0.id', $latest->id);
        $this->getJson($workspace."&partnership_id={$target->id}")->assertOk()
            ->assertJsonCount(50, 'data.partners')->assertJsonPath('data.partners.0.id', $target->id)
            ->assertJsonPath('data.partners.0.response_note', 'Antwort Nord');
        $this->getJson($workspace."&partnership_id={$otherTarget->id}")->assertOk()
            ->assertJsonPath('data.partners.0.id', $latest->id)->assertJsonMissing(['response_note' => 'Antwort West']);
        $this->withoutVite()->get('/sponsor-cockpit?sponsor_id='.$sponsor->id.'&partnership_id='.$target->id)
            ->assertOk()->assertInertia(fn ($page) => $page->where('workspace.partners.0.id', $target->id));
        $this->actingAs($other)->getJson("/api/v1/sponsor-workspace?sponsor_id={$foreign->id}&partnership_id={$target->id}")
            ->assertOk()->assertJsonCount(1, 'data.partners')->assertJsonMissing(['response_note' => 'Antwort Nord']);
        $link = "?sponsor_id={$sponsor->id}&partnership_id={$target->id}";
        $membership = SponsorMembership::create([
            'sponsor_id' => $sponsor->id, 'user_id' => $other->id, 'email' => $other->email,
            'role' => SponsorMembership::ROLE_ADMINISTRATOR, 'status' => 'active',
        ]);
        $this->getJson('/api/v1/sponsor-workspace'.$link)->assertOk()
            ->assertJsonPath('data.partners.0.id', $target->id);
        $membership->update(['status' => 'declined']);
        $this->getJson('/api/v1/sponsor-workspace'.$link)->assertOk()
            ->assertJsonPath('data.partners.0.id', $otherTarget->id)->assertJsonMissing(['response_note' => 'Antwort Nord']);
        $this->get('/sponsor-cockpit'.$link)->assertOk()->assertInertia(fn ($page) => $page
            ->has('workspace.partners', 1)->where('workspace.partners.0.id', $otherTarget->id));
        $this->getJson('/api/v1/sponsor-workspace/partnerships/'.$target->id)->assertNotFound();
    }
}
