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

class MobileProfileFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $actor;
    private User $other;
    private UserSportSkill $skill;
    private string $profile;
    private string $list;
    private string $recommend;
    private string $endorse;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->owner, $this->actor, $this->other] = User::factory()->count(3)
            ->create(['profile_visibility' => 'public', 'birth_date' => '1990-01-01'])->all();
        $sport = Sport::create(['name' => 'Lauf', 'slug' => 'qa', 'is_active' => true]);
        UserSport::create(['user_id' => $this->owner->id, 'sport_id' => $sport->id, 'visibility' => 'public']);
        $skill = SportSkill::create(['sport_id' => $sport->id, 'key' => 'start', 'name' => 'Start']);
        $this->skill = UserSportSkill::create([
            'sport_id' => $sport->id, 'user_id' => $this->owner->id, 'sport_skill_id' => $skill->id,
            'self_level' => 'learning', 'is_visible' => true, 'notes' => 'Private Notiz',
        ]);
        $this->profile = '/users/'.$this->owner->id;
        $this->list = '/api/v1'.$this->profile.'/profile-feedback';
        $this->recommend = '/api/v1'.$this->profile.'/recommendations';
        $this->endorse = '/api/v1'.$this->profile.'/skills/'.$this->skill->id.'/endorse';
    }

    public function test_private_submission_approval_rejection_and_retry_across_web_and_app(): void
    {
        $body = ['relationship' => 'visitor', 'body' => str_repeat('Ä', 19).'🏅'];
        foreach ([$this->list, $this->recommend, $this->endorse] as $path) {
            $this->json($path === $this->list ? 'GET' : 'POST', $path)->assertUnauthorized();
        }
        $this->actingAs($this->owner)->postJson($this->recommend, $body)->assertForbidden();
        $this->actingAs($this->actor);
        foreach (['  ', str_repeat('a', 19), str_repeat('b', 1001)] as $text) {
            $this->postJson($this->recommend, [...$body, 'body' => $text])->assertJsonValidationErrors('body');
        }
        $this->postJson($this->recommend, [...$body, 'relationship' => 'trainer'])->assertJsonValidationErrors('relationship');
        $headers = ['Idempotency-Key' => 'qa-profile-recommendation-00001'];
        $id = $this->postJson($this->recommend, $body, $headers)->assertCreated()->json('data.id');
        $this->postJson($this->recommend, $body)->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson($this->list)->assertJsonPath('data.recommendations.0.body', $body['body'])
            ->assertJsonPath('data.relationships', ['visitor'])->assertJsonMissingPath('data.skills.0.notes');
        $this->get($this->profile.'?tab=recommendations')->assertInertia(fn (Assert $p) => $p
            ->where('profileUser.recommendations.0.status', 'pending'));
        $this->actingAs($this->other)->getJson($this->list)->assertJsonCount(0, 'data.recommendations');
        $path = '/api/v1/profile/recommendations/'.$id;
        foreach (['approve', 'reject'] as $action) {
            $this->putJson("$path/$action")->assertForbidden();
        }
        $this->actingAs($this->owner)->getJson($this->list)->assertJsonPath('data.is_self', true)
            ->assertJsonPath('data.recommendations.0.id', $id)->assertJsonPath('data.relationships', []);
        $this->putJson("$path/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->putJson("$path/approve")->assertOk();
        $this->putJson("$path/reject")->assertConflict();
        $this->actingAs($this->actor)->postJson($this->recommend, $body, $headers)
            ->assertHeader('X-Idempotent-Replay', 'true');
        $this->assertSame(1, ProfileRecommendation::count());
        $this->post($this->profile.'/recommendations', [...$body, 'body' => str_repeat('ü', 999).'💙'])->assertRedirect();
        $pending = ProfileRecommendation::where('status', 'pending')->sole();
        $path = "/api/v1/profile/recommendations/{$pending->id}";
        $this->actingAs($this->owner)->putJson("$path/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->putJson("$path/reject")->assertOk();
        $this->putJson("$path/approve")->assertConflict();
        $this->actingAs($this->other)->getJson($this->list)->assertJsonCount(1, 'data.recommendations')
            ->assertJsonPath('data.recommendations.0.status', 'approved');
        $this->get($this->profile.'?tab=recommendations')->assertInertia(fn (Assert $p) => $p
            ->has('profileUser.recommendations', 1)->where('profileUser.recommendations.0.id', $id));
    }

    public function test_role_checked_endorsement_does_not_expose_notes_or_accept_hidden_skills(): void
    {
        $payload = ['level' => 'strong', 'relationship' => 'trainer', 'comment' => str_repeat('é', 399).'🏅'];
        $this->actingAs($this->owner)->postJson($this->endorse, $payload)->assertForbidden();
        $this->actingAs($this->actor)->postJson($this->endorse, $payload)->assertJsonValidationErrors('relationship');
        $this->postJson("/api/v1/users/{$this->other->id}/skills/{$this->skill->id}/endorse", $payload)->assertNotFound();
        $club = Club::create(['name' => 'QA', 'owner_id' => $this->actor->id]);
        $team = Team::create(['name' => 'QA', 'club_id' => $club->id, 'sport_type' => 'lauf']);
        $team->users()->attach($this->actor, ['role' => 'Coach']);
        $team->users()->attach($this->owner, ['role' => 'Player']);
        $this->getJson($this->list)->assertJsonPath('data.relationships', ['visitor', 'team_member', 'trainer']);
        $this->postJson($this->endorse, [...$payload, 'comment' => $payload['comment'].'!'])->assertJsonValidationErrors('comment');
        $this->postJson($this->endorse, $payload)->assertCreated();
        $this->postJson($this->endorse, $payload)->assertOk();
        $this->assertSame($payload['comment'], SkillEndorsement::sole()->comment);
        $this->getJson($this->list)->assertJsonPath('data.skills.0.viewer_has_endorsed', true)
            ->assertJsonPath('data.skills.0.endorsements_count', 1);
        $this->actingAs($this->other)->getJson($this->list)->assertJsonPath('data.skills.0.viewer_has_endorsed', false)
            ->assertJsonMissing(['notes' => 'Private Notiz'])->assertJsonMissing(['comment' => $payload['comment']]);
        $this->skill->update(['is_visible' => false]);
        $this->getJson($this->list)->assertJsonCount(0, 'data.skills');
        $this->postJson($this->endorse)->assertForbidden();
        $this->skill->update(['is_visible' => true]);
        $this->owner->sportProfiles()->update(['visibility' => 'private']);
        $this->getJson($this->list)->assertJsonCount(0, 'data.skills');
        $this->postJson($this->endorse)->assertForbidden();
    }

    public function test_visibility_minor_block_and_scoped_pagination(): void
    {
        foreach (range(1, 13) as $index) {
            ProfileRecommendation::create([
                'profile_user_id' => $this->owner->id, 'author_id' => $this->actor->id,
                'status' => 'pending', 'relationship' => 'visitor', 'body' => str_repeat('X', 20).$index,
            ]);
        }
        $response = $this->actingAs($this->actor)->getJson($this->list)
            ->assertJsonCount(12, 'data.recommendations')->assertJsonPath('data.has_more', true);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->getJson($this->list.'?page=2')->assertJsonCount(1, 'data.recommendations')->assertJsonPath('data.has_more', false);
        $this->actingAs($this->other)->getJson($this->list.'?page=2')->assertJsonCount(0, 'data.recommendations');
        $this->owner->forceFill(['birth_date' => now()->subYears(13)])->save();
        $this->getJson($this->list)->assertForbidden();
        $this->postJson($this->recommend)->assertForbidden();
        $this->owner->forceFill(['birth_date' => '1990-01-01', 'profile_visibility' => 'private'])->save();
        $this->getJson($this->list)->assertForbidden();
        $this->owner->update(['profile_visibility' => 'public']);
        UserBlock::create(['user_id' => $this->owner->id, 'blocked_user_id' => $this->other->id]);
        $this->getJson($this->list)->assertForbidden();
        $this->postJson($this->recommend)->assertForbidden();
        $this->postJson($this->endorse)->assertForbidden();
    }
}
