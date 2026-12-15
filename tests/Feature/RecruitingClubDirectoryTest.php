<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecruitingClubDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_directory_only_returns_public_fields_and_accepts_interest_without_exposing_contacts(): void
    {
        Notification::fake();
        $club = Club::factory()->create(['street' => 'InternalLane', 'house_number' => '17', 'city' => 'Laufstadt']);
        $job = $club->jobs()->create([
            'title' => 'QA Coach', 'created_by' => $club->owner_id, 'type' => 'volunteer', 'description' => 'QA',
            'is_published' => true, 'contact_email' => 'qa-internal@example.test', 'application_url' => 'javascript:alert(1)',
        ]);
        $directory = route('guest.jobs', ['address' => 'Laufstadt']);
        $this->get($directory)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('jobs.data.0.id', $job->id)
            ->where('jobs.data.0.club.city', 'Laufstadt')
            ->where('jobs.data.0.application_url', null)
            ->where('jobs.data.0.contact_available', true)
            ->missing('jobs.data.0.contact_email')
            ->missing('jobs.data.0.club.street')
            ->missing('jobs.data.0.club.house_number')
            ->missing('jobs.data.0.created_by'));
        $this->get(route('guest.jobs', ['address' => 'InternalLane']))
            ->assertInertia(fn (Assert $page) => $page->has('jobs.data', 0));
        $this->getJson('/api/v1/public/recruiting/jobs?address=InternalLane')->assertJsonCount(0, 'data');
        $job->update(['application_url' => 'https://apply.example.test/coach']);
        $this->get($directory)->assertInertia(fn (Assert $page) => $page
            ->where('jobs.data.0.application_url', 'https://apply.example.test/coach'));
        $this->from($directory)->post(route('guest.jobs.interest', $job), [
            'name' => 'QA Guest', 'email' => 'qa-guest@example.test', 'accepted_privacy' => true,
        ])->assertRedirect($directory)->assertSessionHasNoErrors();
        $this->assertNull($job->interests()->sole()->user_id);
        $this->get($directory)->assertDontSee('qa-guest@example.test')->assertDontSee('qa-internal@example.test');
    }

    public function test_club_filter_keeps_visibility_and_syncs_only_the_viewers_application(): void
    {
        Notification::fake();
        $club = Club::factory()->create();
        $other = Club::factory()->create();
        $member = User::factory()->create();
        $peer = User::factory()->create();
        foreach ([$member, $peer] as $user) {
            $club->users()->attach($user->id, ['role' => 'member', 'membership_status' => 'active']);
        }
        $job = ['type' => 'volunteer', 'description' => 'Test', 'is_published' => true];
        $internal = $club->jobs()->create([...$job, 'audience' => 'members', 'title' => 'Intern']);
        $club->jobs()->create([...$job, 'title' => 'Abgelaufen', 'ends_at' => now()->subDay()]);
        $other->jobs()->create([...$job, 'title' => 'Anderer Verein']);
        $root = '/api/v1/public/recruiting/jobs';
        $url = "$root?club_id=$club->id";
        $this->getJson("$root?club_id=0")->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs($member);
        $this->postJson("$root/$internal->id/interest", [
            'name' => 'QA', 'email' => 'qa@example.test', 'accepted_privacy' => true,
        ], ['Idempotency-Key' => 'qa-club-interest-001'])->assertCreated();
        $interest = $internal->interests()->sole();
        $interest->update(['status' => 'reviewing', 'internal_note' => 'Private QA']);
        $this->getJson($url)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.application_status', 'reviewing')
            ->assertJsonPath('data.0.application_id', $interest->id)
            ->assertDontSee('Private QA')->assertDontSee('qa@example.test');
        Sanctum::actingAs($peer);
        $this->getJson($url)->assertJsonPath('data.0.application_id', null)
            ->assertJsonPath('data.0.application_status', null);
        Sanctum::actingAs($member);
        $this->deleteJson("$root/applications/$interest->id")->assertOk();
        $this->getJson($url)->assertJsonPath('data.0.application_id', null);
        $this->getJson($root)->assertJsonMissing(['application_id' => $interest->id]);
    }
}
