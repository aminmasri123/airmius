<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\OrganizationJob;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrganizationJobAudienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_club_members_can_find_and_apply_to_members_offers(): void
    {
        Notification::fake();
        $club = Club::factory()->create();
        $otherClub = Club::factory()->create();
        $member = User::factory()->create();
        $external = User::factory()->create();
        $formerMember = User::factory()->create();
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $otherClub->users()->attach($external->id, ['role' => 'member', 'membership_status' => 'active']);
        $club->users()->attach($formerMember->id, ['role' => 'member', 'membership_status' => 'paused']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($formerMember->id, ['role' => 'player']);

        $attributes = ['type' => 'volunteer', 'description' => 'Synthetisches Testangebot.', 'is_published' => true];
        $public = $club->jobs()->create(['title' => 'Öffentliche Platzpflege', ...$attributes]);
        $members = $club->jobs()->create(['title' => 'Interne Platzpflege', 'audience' => 'members', ...$attributes]);
        $draft = $club->jobs()->create(['title' => 'Entwurf', ...$attributes, 'is_published' => false]);
        $api = '/api/v1/public/recruiting/jobs';
        $form = ['name' => 'QA Bewerber', 'email' => 'volunteer@example.test', 'accepted_privacy' => true];

        $this->get(route('guest.jobs'))->assertInertia(fn (Assert $page) => $page
            ->component('Guest/Jobs')->has('jobs.data', 1)->where('jobs.data.0.id', $public->id));
        $directory = $this->getJson($api)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->id);
        $this->assertStringContainsString('private', $directory->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $directory->headers->get('Cache-Control'));
        $this->post(route('guest.jobs.interest', $members), $form)->assertNotFound();
        $this->postJson("$api/{$members->id}/interest", $form, ['Idempotency-Key' => 'members-guest-denied'])->assertNotFound();
        $this->postJson("$api/{$public->id}/interest", $form, ['Idempotency-Key' => 'public-guest-allowed'])->assertCreated();

        foreach ([$external, $formerMember] as $viewer) {
            $this->actingAs($viewer)->getJson($api)->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->id);
            $this->post(route('guest.jobs.interest', $members), $form)->assertNotFound();
        }

        $this->actingAs($member)->get(route('guest.jobs'))->assertInertia(fn (Assert $page) => $page
            ->component('Guest/Jobs')->has('jobs.data', 2));
        $this->getJson($api)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $members->id, 'audience' => 'members'])
            ->assertJsonMissing(['title' => $draft->title]);
        $this->postJson("$api/{$members->id}/interest", $form, ['Idempotency-Key' => 'active-member-allowed'])->assertCreated();
        $this->assertDatabaseHas('organization_job_interests', [
            'organization_job_id' => $members->id,
            'user_id' => $member->id,
        ]);
        $this->assertSame(1, $members->interests()->count());
    }

    public function test_older_edit_clients_preserve_audience_and_invalid_values_are_rejected(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $payload = ['title' => 'Interner Dienst', 'type' => 'volunteer', 'description' => 'Synthetischer Dienst.', 'is_published' => true];
        $this->actingAs($owner)->post(route('auth.clubs.jobs.store', $club), [...$payload, 'audience' => 'members'])
            ->assertRedirect();
        $job = OrganizationJob::query()->where('title', $payload['title'])->firstOrFail();
        $this->put(route('auth.organization-jobs.update', $job), $payload)->assertRedirect();
        $this->assertSame('members', $job->fresh()->audience);
        $this->putJson(route('auth.organization-jobs.update', $job), [...$payload, 'audience' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('audience');
    }
}
