<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Permission;
use App\Models\Sponsor;
use App\Models\SponsorPartnership;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SponsorManagementPaginationTest extends TestCase
{
    use RefreshDatabase;

    private function manager(string $permission): User
    {
        $this->withoutVite();
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate($permission, 'web'));

        return $manager;
    }

    public function test_large_lists_match_web_and_keep_the_selected_club_and_pending_request_reachable(): void
    {
        $admin = $this->manager('system.manage');
        $owner = User::factory()->create();
        $lastClub = Club::factory()->create(['name' => 'Zielverein', 'owner_id' => $owner->id]);
        $old = Sponsor::create(['name' => 'QA Alt', 'scope' => 'club', 'club_id' => $lastClub->id]);
        $first = SponsorPartnership::create([
            'sponsor_id' => $old->id, 'club_id' => $lastClub->id, 'created_by' => $owner->id,
            'package_code' => 'Erstes Paket', 'status' => SponsorPartnership::STATUS_PENDING,
        ]);
        foreach (range(1, 500) as $index) {
            $sponsor = Sponsor::create(['scope' => 'platform', 'name' => 'QA Partner '.$index]);
            if ($index <= 100) {
                $club = Club::factory()->create(['name' => 'Ein Verein '.$index, 'owner_id' => $owner->id]);
                SponsorPartnership::create([
                    'sponsor_id' => $sponsor->id, 'club_id' => $club->id, 'created_by' => $owner->id,
                    'status' => SponsorPartnership::STATUS_PENDING,
                ]);
            }
        }
        $params = '?page=21&clubs_page=5&partnerships_page=5';
        $this->actingAs($admin)->get('/admin/sponsors'.$params)->assertOk()->assertInertia(fn ($page) => $page
            ->where('sponsors.total', 501)->where('sponsors.data.0.id', $old->id)
            ->where('partnershipPagination.total', 101)->where('partnershipRequests.0.id', $first->id)
            ->where('partnershipRequests.0.can_respond', true));
        $edit = '/admin/sponsors/'.$old->id.'/edit';
        $this->get($edit)->assertOk()->assertInertia(fn ($page) => $page->has('clubs', 25)
            ->where('clubPagination.total', 101)->where('selectedClub.id', $lastClub->id));
        $this->get($edit.'?clubs_page=5')->assertOk()->assertInertia(fn ($page) => $page
            ->has('clubs', 1)->where('clubs.0.id', $lastClub->id));
        $url = '/api/v1/sponsor-management';
        $this->getJson($url)->assertOk()->assertJsonCount(500, 'data')
            ->assertJsonCount(100, 'clubs')->assertJsonCount(100, 'partnership_requests')
            ->assertJsonPath('stats.total', 501)->assertJsonMissingPath('pagination');
        $this->getJson($url.$params)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $old->id)->assertJsonPath('data.0.club.id', $lastClub->id)
            ->assertJsonPath('pagination.sponsors.total', 501)->assertJsonPath('pagination.clubs.total', 101)
            ->assertJsonPath('clubs.0.id', $lastClub->id)->assertJsonPath('pagination.partnership_requests.total', 101)
            ->assertJsonPath('partnership_requests.0.id', $first->id);
        $this->getJson($url.$params.'&scope=club&q=Ziel&partnership_query=Erstes&club_query=Ziel')->assertOk()
            ->assertJsonPath('pagination.sponsors.current_page', 1)->assertJsonPath('pagination.sponsors.total', 1)
            ->assertJsonPath('stats.total', 501)->assertJsonPath('pagination.clubs.current_page', 1)
            ->assertJsonPath('pagination.partnership_requests.current_page', 1);
        $this->getJson($url.'?club_picker=1&clubs_page=5')->assertOk()->assertJsonMissingPath('data')
            ->assertJsonMissingPath('partnership_requests')->assertJsonPath('clubs.0.id', $lastClub->id);
        $focus = $url.'?partnership_id='.$first->id;
        $front = $this->getJson($focus)->assertOk()->assertJsonCount(25, 'partnership_requests')
            ->assertJsonPath('partnership_requests.0.id', $first->id);
        $next = $this->getJson($focus.'&partnerships_page=2')->assertOk()->assertJsonCount(25, 'partnership_requests');
        $this->assertEmpty(array_intersect(
            array_column($front->json('partnership_requests'), 'id'),
            array_column($next->json('partnership_requests'), 'id'),
        ));
        $this->getJson($url.'?clubs_page=0')->assertUnprocessable();
        $this->postJson($url.'/partnerships/'.$first->id.'/decision', ['decision' => 'reject'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->getJson($url.$params)->assertOk()->assertJsonPath('pagination.partnership_requests.current_page', 4)
            ->assertJsonPath('pagination.partnership_requests.total', 100)->assertJsonPath('data.0.id', $old->id);
    }

    public function test_search_counts_club_selection_and_decisions_respect_separate_permissions(): void
    {
        $finance = $this->manager('finance.edit');
        [$editor, $owner, $other] = User::factory()->count(3)->create();
        $edit = Club::factory()->create(['owner_id' => $editor->id, 'name' => 'Edit']);
        $delete = Club::factory()->create(['owner_id' => $owner->id, 'name' => 'Delete']);
        $delete->users()->attach($editor->id, [
            'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::SPONSORS_DELETE => true],
        ]);
        $foreign = Club::factory()->create(['owner_id' => $owner->id, 'name' => 'Private']);
        foreach ([$edit, $delete, $foreign] as $club) {
            $sponsor = Sponsor::create(['scope' => 'club', 'club_id' => $club->id, 'name' => 'Brand '.$club->name]);
            $request = SponsorPartnership::create([
                'sponsor_id' => $sponsor->id, 'club_id' => $club->id, 'created_by' => $owner->id,
                'status' => SponsorPartnership::STATUS_PENDING,
            ]);
        }
        $url = '/api/v1/sponsor-management';
        $this->actingAs($editor)->getJson($url.'?page=2&scope=club')->assertOk()
            ->assertJsonPath('stats.total', 2)->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.can_edit', false)->assertJsonPath('data.0.can_delete', true)
            ->assertJsonPath('pagination.partnership_requests.total', 1)
            ->assertJsonPath('partnership_requests.0.club.id', $edit->id)->assertJsonPath('partnership_requests.0.can_respond', true);
        $this->getJson($url.'?club_picker=1')->assertOk()->assertJsonCount(1, 'clubs')->assertJsonPath('clubs.0.id', $edit->id);
        $this->getJson($url.'?q=Private&club_query=Private&partnership_query=Private&partnership_id='.$request->id)
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(0, 'clubs')->assertJsonCount(0, 'partnership_requests');
        $this->getJson($url.'?sponsor_id='.$sponsor->id)->assertNotFound();
        $this->get('/admin/sponsors')->assertForbidden();
        $this->actingAs($finance)->getJson($url.'?partnerships_page=1')->assertOk()
            ->assertJsonPath('partnership_requests.0.can_respond', false);
        $this->postJson($url.'/partnerships/'.$request->id.'/decision', ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($other)->getJson($url.'?club_picker=1')->assertForbidden();
    }
}
