<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PublicClubProfileNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_same_public_club_stays_public_when_the_viewer_changes(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $otherManager = User::factory()->create();
        $otherManager->assignRole(Role::findOrCreate('club_admin'));
        $club = Club::factory()->create([
            'name' => 'Laufgruppe Nord', 'owner_id' => $owner->id,
            'verification_status' => 'verified', 'is_listed' => true,
            'tax_number' => 'INTERN-NORD', 'contact_details_public' => false,
            'contact_email' => 'private-office@example.test',
        ]);
        $club->users()->attach($member, [
            'role' => 'member', 'membership_status' => 'active', 'member_number' => 'INTERN-MITGLIED',
        ]);

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        ]);
        $url = route('guest.clubs.show', $club);
        $directory = route('guest.vereine', ['search' => $club->name]);
        $public = $this->get($url)->assertOk()
            ->assertJsonPath('props.canOpenClubProfile', false)
            ->assertJsonMissingPath('props.entity.members')
            ->assertJsonMissingPath('props.entity.tax_number')
            ->assertJsonMissingPath('props.entity.contact_email')
            ->json('props.entity');
        $this->assertSame($club->id, $public['id']);
        foreach ([[$owner, true, true], [$member, true, true], [$otherManager, false, false], [$outsider, false, true]] as [$viewer, $linked, $canView]) {
            $this->actingAs($viewer);
            $this->get($directory)->assertOk()
                ->assertJsonPath('props.clubs.0.open_profile', $linked)
                ->assertJsonMissingPath('props.clubs.0.members');
            $response = $this->get($url)->assertOk()
                ->assertJsonPath('props.canOpenClubProfile', $canView)
                ->assertJsonMissingPath('props.viewer')
                ->assertDontSee('INTERN-NORD')->assertDontSee('INTERN-MITGLIED')
                ->assertDontSee('private-office@example.test');
            $this->assertSame($public, $response->json('props.entity'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertSame($viewer->can('view', $club), $canView);
        }

        auth()->logout();
        $this->assertGuest();
        $this->get($directory)->assertOk()->assertJsonMissingPath('props.clubs.0.open_profile');
        $this->get($url)->assertOk()
            ->assertJsonPath('props.canOpenClubProfile', false)
            ->assertJsonPath('props.entity', $public)
            ->assertDontSee('INTERN-MITGLIED');
    }
}
