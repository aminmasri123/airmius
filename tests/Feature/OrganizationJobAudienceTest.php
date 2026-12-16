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

    public function test_inertia_withdrawal_refreshes_the_filtered_jobs_when_the_club_has_closed_the_application(): void
    {
        $club = Club::factory()->create();
        $job = $club->jobs()->create([
            'title' => 'QA Coach', 'type' => 'volunteer', 'description' => 'QA', 'is_published' => true,
        ]);
        $candidate = User::factory()->create(['language' => 'de']);
        $other = User::factory()->create();
        $this->actingAs($candidate)->post(route('guest.jobs.interest', $job), [
            'name' => 'QA', 'email' => 'qa@example.test', 'accepted_privacy' => true,
        ])->assertRedirect();
        $application = $job->interests()->sole();
        $directory = route('guest.jobs', ['type' => 'volunteer', 'sort' => 'oldest']);
        $withdraw = route('guest.jobs.withdraw', $application->id);
        $this->get($directory)->assertInertia(fn (Assert $page) => $page
            ->where('jobs.data.0.application_status', 'new'));

        foreach (['hired', 'rejected'] as $status) {
            $application->update(['status' => $status, 'internal_note' => 'Club QA note']);
            $this->actingAs($other)->from($directory)->delete($withdraw, [], ['X-Inertia' => 'true'])
                ->assertNotFound();
            $this->actingAs($candidate)->delete($withdraw)->assertStatus(409);
            $this->from($directory)->delete($withdraw, [], ['X-Inertia' => 'true'])
                ->assertStatus(303)->assertRedirect($directory)->assertSessionHasNoErrors();
            $message = __('recruiting.validation.withdrawal_closed');
            $this->assertNotSame('recruiting.validation.withdrawal_closed', $message);
            $this->get($directory)->assertOk()->assertDontSee('Club QA note')
                ->assertInertia(fn (Assert $page) => $page
                    ->hasFlash('withdrawal', $message)
                    ->where('jobs.data.0.application_status', $status)
                    ->where('jobs.data.0.application_id', $application->id));
            $this->deleteJson('/api/v1/public/recruiting/jobs/applications/'.$application->id)->assertStatus(409);
            $this->assertSame($status, $application->fresh()->status);
        }
    }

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
        foreach ([$members, $draft] as $hidden) {
            $this->get(route('guest.jobs', ['job_id' => $hidden->id]))
                ->assertInertia(fn (Assert $page) => $page->has('jobs.data', 0));
        }
        $directory = $this->getJson($api)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->id);
        $this->assertStringContainsString('private', $directory->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $directory->headers->get('Cache-Control'));
        $this->post(route('guest.jobs.interest', $members), $form)->assertNotFound();
        $this->postJson("$api/{$members->id}/interest", $form, ['Idempotency-Key' => 'members-guest-denied'])->assertNotFound();
        $this->postJson("$api/{$public->id}/interest", $form, ['Idempotency-Key' => 'public-guest-allowed'])->assertCreated();

        $this->actingAs($member)->get(route('guest.jobs', ['job_id' => $members->id]))
            ->assertInertia(fn (Assert $page) => $page->has('jobs.data', 1)->where('jobs.data.0.id', $members->id));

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
        $application = $members->interests()->sole();
        $this->get(route('guest.jobs'))->assertInertia(fn (Assert $page) => $page
            ->where('jobs.data', fn ($jobs) => collect($jobs)->contains('application_id', $application->id)));
        $this->postJson(route('guest.jobs.interest', $members), $form)
            ->assertUnprocessable()->assertJsonValidationErrors('application');
        $this->actingAs($external)->delete(route('guest.jobs.withdraw', $application->id))->assertNotFound();
        $this->actingAs($member)->delete(route('guest.jobs.withdraw', $application->id))->assertRedirect();
        $this->assertDatabaseMissing('organization_job_interests', ['id' => $application->id]);
        $this->post(route('guest.jobs.interest', $members), $form)->assertRedirect();
        $replacement = $members->interests()->sole();
        $this->assertNotSame($application->id, $replacement->id);
        $this->delete(route('guest.jobs.withdraw', $application->id))->assertNotFound();
        $this->assertTrue($replacement->fresh()->is($replacement));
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
