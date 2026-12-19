<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubAnnouncement;
use App\Models\ClubSurvey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClubCommunicationEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_announcement_priority_audience_preview_and_remind_unread_workflow(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($owner->id, ['role' => 'club_admin', 'membership_status' => 'active']);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);

        Sanctum::actingAs($owner);
        $preview = $this->getJson("/api/v1/clubs/{$club->id}/announcements/audience-preview?audience_type=all_members&include_guardians=1");
        $preview->assertOk()->assertJsonPath('data.include_guardians', true);

        $created = $this->postJson("/api/v1/clubs/{$club->id}/announcements", [
            'title' => 'Platzsperre heute',
            'body' => 'Training findet in Halle B statt.',
            'audience_type' => 'all_members',
            'priority' => 'urgent',
            'requires_read_confirmation' => true,
            'include_guardians' => true,
            'publication_mode' => 'now',
        ]);
        $created->assertCreated()
            ->assertJsonPath('data.priority', 'urgent')
            ->assertJsonPath('data.requires_read_confirmation', true)
            ->assertJsonPath('data.include_guardians', true)
            ->assertJsonPath('data.can_remind_unread', true);

        $announcementId = $created->json('data.id');

        // Member cannot call audience-preview or remind-unread
        Sanctum::actingAs($member);
        $this->getJson("/api/v1/clubs/{$club->id}/announcements/audience-preview?audience_type=all_members")->assertForbidden();
        $this->postJson("/api/v1/clubs/{$club->id}/announcements/{$announcementId}/remind-unread")->assertForbidden();

        // Owner can remind unread once, then cooldown blocks immediate repeat
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/clubs/{$club->id}/announcements/{$announcementId}/remind-unread")
            ->assertOk()
            ->assertJsonPath('data.announcement.can_remind_unread', false);

        $this->postJson("/api/v1/clubs/{$club->id}/announcements/{$announcementId}/remind-unread")
            ->assertStatus(422);
    }

    public function test_survey_multiple_choice_visibility_vote_lock_and_csv_export(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($owner->id, ['role' => 'club_admin', 'membership_status' => 'active']);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);

        Sanctum::actingAs($owner);
        $created = $this->postJson("/api/v1/clubs/{$club->id}/surveys", [
            'question' => 'Wann passt der Arbeitseinsatz?',
            'audience_type' => 'all_members',
            'allow_multiple' => true,
            'is_anonymous' => true,
            'results_visibility' => 'after_vote',
            'allow_vote_change' => false,
            'options' => ['Samstag Vormittag', 'Samstag Nachmittag', 'Sonntag'],
        ]);
        $created->assertCreated()
            ->assertJsonPath('data.allow_multiple', true)
            ->assertJsonPath('data.is_anonymous', true)
            ->assertJsonPath('data.results_visibility', 'after_vote')
            ->assertJsonPath('data.allow_vote_change', false);

        $surveyId = $created->json('data.id');
        $optionIds = collect($created->json('data.options'))->pluck('id')->all();

        // Member sees hidden results before voting
        Sanctum::actingAs($member);
        $beforeVote = $this->getJson("/api/v1/clubs/{$club->id}/surveys")->assertOk();
        $surveyRow = collect($beforeVote->json('data'))->firstWhere('id', $surveyId);
        $this->assertFalse($surveyRow['results_visible']);
        $this->assertNull($surveyRow['votes']);

        // Member votes for 2 options
        $this->postJson("/api/v1/clubs/{$club->id}/surveys/{$surveyId}/vote", [
            'option_ids' => [$optionIds[0], $optionIds[1]],
        ])->assertOk()->assertJsonCount(2, 'data.option_ids');

        // Member now sees results, and cannot change vote because allow_vote_change is false
        $afterVote = $this->getJson("/api/v1/clubs/{$club->id}/surveys")->assertOk();
        $surveyRowAfter = collect($afterVote->json('data'))->firstWhere('id', $surveyId);
        $this->assertTrue($surveyRowAfter['results_visible']);
        $this->assertSame(2, $surveyRowAfter['votes']);

        $this->postJson("/api/v1/clubs/{$club->id}/surveys/{$surveyId}/vote", [
            'option_ids' => [$optionIds[2]],
        ])->assertStatus(422);

        // Member cannot export CSV; owner can
        $this->get("/api/v1/clubs/{$club->id}/surveys/{$surveyId}/export")->assertForbidden();

        Sanctum::actingAs($owner);
        $export = $this->get("/api/v1/clubs/{$club->id}/surveys/{$surveyId}/export");
        $export->assertOk();
        $this->assertStringContainsString('Samstag Vormittag', $export->getContent());
    }
}
