<?php

namespace Tests\Feature;

use App\Models\Sport;
use App\Models\Club;
use App\Models\Team;
use App\Models\User;
use App\Models\UserSport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WebSportProfilePrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_sport_status_preserves_private_visibility_and_owner(): void
    {
        $owner = User::factory()->create(['profile_visibility' => 'public']);
        $other = User::factory()->create();
        $sport = Sport::create(['name' => 'Testlauf', 'slug' => 'test-run', 'is_active' => true]);
        $profile = UserSport::create([
            'user_id' => $owner->id, 'sport_id' => $sport->id,
            'status' => 'active', 'experience_level' => 'beginner', 'visibility' => 'private',
        ]);
        $foreign = UserSport::create([
            'user_id' => $other->id, 'sport_id' => $sport->id,
            'status' => 'active', 'experience_level' => 'beginner', 'visibility' => 'trainer',
        ]);
        $this->actingAs($owner)->post(route('auth.profile.sports.store'), [
            'sport_id' => $sport->id, 'status' => 'wants_to_learn', 'experience_level' => 'advanced',
            'user_id' => $other->id, 'visibility' => 'public',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('private', $profile->fresh()->visibility);
        $this->assertSame('advanced', $profile->fresh()->experience_level);
        $this->assertSame('active', $foreign->fresh()->status);
        $this->assertSame('trainer', $foreign->fresh()->visibility);
        $this->assertSame(2, UserSport::count());
    }

    public function test_sport_cards_respect_individual_visibility_for_owner_and_stranger(): void
    {
        $owner = User::factory()->create(['profile_visibility' => 'public']);
        $stranger = User::factory()->create();
        $coach = User::factory()->create();
        $teammate = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $coach->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($owner->id, ['role' => 'player']);
        $team->users()->attach($coach->id, ['role' => 'coach']);
        $team->users()->attach($teammate->id, ['role' => 'player']);
        foreach (['public', 'private', 'trainer'] as $visibility) {
            $sport = Sport::create(['name' => 'Sport '.$visibility, 'slug' => 'sport-'.$visibility, 'is_active' => true]);
            UserSport::create([
                'user_id' => $owner->id, 'sport_id' => $sport->id, 'status' => 'active',
                'experience_level' => 'beginner', 'visibility' => $visibility,
            ]);
        }
        foreach ([$owner, $stranger, $coach, $teammate] as $viewer) {
            $this->actingAs($viewer)->getJson("/api/v1/users/{$owner->id}/sport-cv")
                ->assertOk()->assertJsonCount($viewer->is($owner) ? 3 : ($viewer->is($coach) ? 2 : 1), 'data.primary_sports');
            $this->actingAs($viewer)->get(route('auth.users.show', ['user' => $owner, 'tab' => 'sports']))
                ->assertOk()->assertInertia(fn (Assert $page) => $page
                    ->has('profileUser.sport_profiles', $viewer->is($owner) ? 3 : ($viewer->is($coach) ? 2 : 1))
                    ->where('profileUser.sport_profiles.0.sport.slug', 'sport-public')
                );
        }
    }

    public function test_explicit_sport_privacy_change_is_validated_and_stale_quick_edit_cannot_republish_it(): void
    {
        $owner = User::factory()->create();
        $sport = Sport::create(['name' => 'Tennis', 'slug' => 'tennis', 'is_active' => true]);
        $data = ['sport_id' => $sport->id, 'status' => 'active', 'experience_level' => 'elite', 'visibility' => 'private'];
        $url = route('auth.profile.sports.store');
        $this->actingAs($owner)->post($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('private', $owner->sportProfiles()->sole()->visibility);
        $this->post($url, [...$data, 'visibility' => 'public', 'change_visibility' => false])->assertSessionHasNoErrors();
        $this->assertSame('private', $owner->sportProfiles()->sole()->visibility);
        $this->post($url, [...$data, 'visibility' => 'trainer', 'change_visibility' => true])->assertSessionHasNoErrors();
        $this->assertSame('trainer', $owner->sportProfiles()->sole()->visibility);
        $this->post($url, [...$data, 'visibility' => 'invalid', 'change_visibility' => true])->assertSessionHasErrors('visibility');
        $this->assertSame('trainer', $owner->sportProfiles()->sole()->visibility);
    }

    public function test_new_sport_can_be_added_once_and_invalid_values_are_rejected(): void
    {
        $owner = User::factory()->create();
        $sport = Sport::create(['name' => 'Testlauf', 'slug' => 'test-run', 'is_active' => true]);
        $data = ['sport_id' => $sport->id, 'status' => 'active', 'experience_level' => 'beginner'];
        $this->actingAs($owner)->post(route('auth.profile.sports.store'), $data)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('auth.profile.sports.store'), $data)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, UserSport::where('user_id', $owner->id)->count());
        $this->assertDatabaseHas('user_sports', ['user_id' => $owner->id, 'sport_id' => $sport->id, 'visibility' => 'public']);
        $this->post(route('auth.profile.sports.store'), [...$data, 'experience_level' => 'invalid'])
            ->assertSessionHasErrors('experience_level');
        $this->assertDatabaseHas('user_sports', ['user_id' => $owner->id, 'experience_level' => 'beginner']);
    }
}
