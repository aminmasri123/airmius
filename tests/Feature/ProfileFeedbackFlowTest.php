<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ProfileRecommendation;
use App\Models\SkillEndorsement;
use App\Models\Sport;
use App\Models\SportSkill;
use App\Models\Team;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserSport;
use App\Models\UserSportSkill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileFeedbackFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $visitor;
    private UserSportSkill $skill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['profile_visibility' => 'public']);
        $this->visitor = User::factory()->create();
        $sport = Sport::create(['name' => 'QA', 'slug' => 'qa', 'is_active' => true]);
        UserSport::create(['user_id' => $this->owner->id, 'sport_id' => $sport->id, 'visibility' => 'public']);
        $this->skill = $this->createSkill(1, true);
    }

    private function createSkill(int $i, bool $visible): UserSportSkill
    {
        $sport = $this->owner->sportProfiles()->firstOrFail();
        $skill = SportSkill::create(['sport_id' => $sport->sport_id, 'key' => 'skill'.$i, 'name' => 'Skill '.$i]);

        return UserSportSkill::create([
            'sport_id' => $sport->sport_id, 'user_id' => $this->owner->id, 'sport_skill_id' => $skill->id,
            'self_level' => 'learning', 'is_visible' => $visible, 'notes' => 'Nur ich '.$i,
        ]);
    }

    public function test_recommendations_and_one_way_decisions_are_scoped_and_repeatable(): void
    {
        $owner = $this->owner;
        $url = "/users/{$owner->id}/recommendations";
        $other = User::factory()->create();
        $this->actingAs($owner)->postJson($url, [])->assertForbidden();
        $this->actingAs($this->visitor);
        $valid = ['body' => str_repeat('Ä', 19).'🏅', 'relationship' => 'visitor'];
        foreach (['    ', str_repeat('ü', 19), str_repeat('ü', 1001)] as $body) {
            $this->postJson($url, [...$valid, 'body' => $body])->assertJsonValidationErrors('body');
        }
        foreach (['friend', 'trainer', 'club_admin', 'team_member'] as $relationship) {
            $this->postJson($url, [...$valid, 'relationship' => $relationship])->assertJsonValidationErrors('relationship');
        }
        $this->post($url, $valid)->assertRedirect();
        $this->post($url, $valid)->assertRedirect();
        $row = ProfileRecommendation::sole();
        $this->post($url, [...$valid, 'body' => str_repeat('é', 999).'🏅'])->assertRedirect();
        $second = ProfileRecommendation::latest('id')->firstOrFail();
        $this->assertNotSame($row->id, $second->id);
        $this->actingAs($other)->get("/users/{$owner->id}?tab=recommendations")
            ->assertInertia(fn (Assert $p) => $p->has('profileUser.recommendations', 0));
        foreach (['approve', 'reject'] as $action) {
            $this->putJson("/profile/recommendations/{$row->id}/{$action}")->assertForbidden();
        }
        $this->actingAs($owner);
        foreach ([$row->id => 'approve', $second->id => 'reject'] as $id => $action) {
            $opposite = $action === 'approve' ? 'reject' : 'approve';
            foreach ([$action, $action, $opposite] as $choice) {
                $this->put("/profile/recommendations/{$id}/{$choice}")->assertRedirect();
            }
        }
        $this->assertSame('approved', $row->refresh()->status);
        $this->assertSame('rejected', $second->refresh()->status);
        $this->actingAs($other)->getJson("/api/v1/users/{$owner->id}/sport-cv")
            ->assertOk()->assertJsonPath('data.recommendation_summary.approved_count', 1)
            ->assertJsonPath('data.recommendation_summary.has_trainer_recommendation', false);
        $this->get("/users/{$owner->id}?tab=recommendations")
            ->assertInertia(fn (Assert $p) => $p->has('profileUser.recommendations', 1)
                ->where('profileUser.recommendations.0.body', $valid['body']));
    }

    public function test_hidden_profile_skill_block_and_forged_trainer_are_rejected(): void
    {
        $user = $this->owner;
        $viewer = $this->visitor;
        $skill = $this->skill;
        $url = "/users/{$user->id}/skills/{$skill->id}/endorse";
        $rec = "/users/{$user->id}/recommendations";
        $payload = ['level' => 'confirmed', 'relationship' => 'trainer', 'comment' => str_repeat('Ö', 399).'🏅'];
        $this->actingAs($user)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($viewer)->postJson($url, $payload)->assertJsonValidationErrors('relationship');
        $this->postJson($url, ['relationship' => 'visitor', 'level' => 'confirmed', 'comment' => str_repeat('a', 401)])
            ->assertJsonValidationErrors('comment');
        $user->update(['profile_visibility' => 'private']);
        $this->postJson($url)->assertForbidden();
        $this->postJson($rec)->assertForbidden();
        $user->update(['profile_visibility' => 'public']);
        $skill->update(['is_visible' => false]);
        $this->postJson($url)->assertForbidden();
        $skill->update(['is_visible' => true]);
        $user->sportProfiles()->update(['visibility' => 'private']);
        $this->postJson($url)->assertForbidden();
        $user->sportProfiles()->update(['visibility' => 'public']);

        $club = Club::create(['name' => 'Test', 'owner_id' => $viewer->id]);
        $team = Team::create(['name' => 'Laufgruppe', 'club_id' => $club->id, 'sport_type' => 'lauf']);
        $team->users()->attach($viewer, ['role' => 'Coach']);
        $team->users()->attach($user, ['role' => 'Player']);
        $this->post($url, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertRedirect();
        $this->assertSame('trainer', SkillEndorsement::sole()->relationship);
        $this->getJson("/api/v1/users/{$user->id}/sport-cv")->assertJsonPath('data.top_skills.0.verification.status', 'verified');
        UserBlock::create(['user_id' => $user->id, 'blocked_user_id' => $viewer->id]);
        $this->postJson($url)->assertForbidden();
        $this->postJson($rec)->assertForbidden();
        $this->getJson("/api/v1/users/{$user->id}/sport-cv")->assertJsonPath('data.visibility', 'private');
    }

    public function test_mobile_owner_editing_preserves_private_notes_and_skills_beyond_the_public_top_ten(): void
    {
        $user = $this->owner;
        foreach (range(2, 12) as $i) {
            $this->createSkill($i, $i !== 12);
        }
        $skill = $this->skill;
        $url = "/api/v1/sport-skills/{$skill->id}";
        $this->actingAs($user)->getJson('/api/v1/users/me/sport-cv')->assertOk()
            ->assertJsonCount(10, 'data.top_skills')->assertJsonCount(12, 'data.editable_skills')
            ->assertJsonFragment(['notes' => 'Nur ich 12']);
        $note = str_repeat('é', 499).'🏅';
        $payload = ['is_visible' => false, 'self_level' => 'strong', 'notes' => $note];
        $this->patchJson($url, [...$payload, 'notes' => $note.'X'])->assertJsonValidationErrors('notes');
        $this->patchJson($url, $payload)->assertOk()->assertJsonPath('data.notes', $note);
        $this->put("/profile/skills/{$skill->id}", ['self_level' => 'expert'])->assertRedirect();
        $this->assertFalse($skill->refresh()->is_visible);
        $this->assertSame($note, $skill->notes);
        $this->actingAs($this->visitor)->getJson("/api/v1/users/{$user->id}/sport-cv")->assertOk()
            ->assertJsonMissingPath('data.editable_skills')->assertJsonMissing(['notes' => $note]);
        $this->get("/users/{$user->id}?tab=skills")->assertInertia(fn (Assert $p) => $p
            ->has('profileUser.sport_skills', 10)->missing('profileUser.sport_skills.0.notes'));
    }
}
