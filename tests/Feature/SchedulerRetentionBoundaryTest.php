<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AdCampaign;
use App\Models\AdEvent;
use App\Models\ApiIdempotencyKey;
use App\Models\Club;
use App\Models\DomainOutboxEvent;
use App\Models\OrganizationJob;
use App\Models\OrganizationJobInterest;
use App\Models\Story;
use App\Models\User;
use App\Models\WebsiteRequest;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchedulerRetentionBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-03-10 03:00:00'));
    }

    public function test_club_audit_keeps_exactly_seven_days_and_obeys_the_requested_limit(): void
    {
        $club = Club::factory()->create();
        $this->travelTo(now()->setTime(3, 46));
        $expired = collect([1, 2])->map(function () use ($club) {
            $entry = Activity::create(['club_id' => $club->id, 'type' => 'club.member.updated']);
            $entry->forceFill(['created_at' => now()->subDays(7)])->save();

            return $entry;
        });
        $unrelated = Activity::create(['type' => 'platform.activity']);
        $unrelated->forceFill(['created_at' => now()->subDays(10)])->save();
        $command = 'airmius:prune-club-audit-logs --limit=1';
        $this->artisan($command)->assertSuccessful();
        $this->assertSame(2, Activity::where('club_id', $club->id)->count());
        $this->travel(1)->day();
        $this->artisan($command.' --dry-run')->expectsOutput('Would prune 1 club audit entries older than 7 days.')->assertSuccessful();
        $this->assertSame(2, Activity::where('club_id', $club->id)->count());
        $this->artisan($command)->assertSuccessful();
        $this->assertModelMissing($expired[0]);
        $this->assertModelExists($expired[1]);
        foreach ([1, 2] as $run) {
            $this->artisan($command)->assertSuccessful();
            $this->assertModelMissing($expired[1]);
            $this->assertModelExists($unrelated);
        }
    }

    public function test_ad_events_only_expire_after_the_full_retention_period(): void
    {
        $this->travelTo(now()->setTime(3, 45));
        $campaign = AdCampaign::create([
            'name' => 'QA', 'objective' => 'traffic', 'placement' => 'feed', 'creative_format' => 'feed_square',
            'target_url' => 'https://example.test/qa', 'budget_cents' => 1000, 'status' => 'active',
        ]);
        $rows = collect([180, 90])->map(fn ($age) => AdEvent::create([
            'ad_campaign_id' => $campaign->id, 'event_type' => 'impression', 'placement' => 'feed',
            'session_hash' => hash('sha256', 'qa-'.$age), 'occurred_at' => now()->subDays($age),
        ]));
        $this->artisan('airmius:prune-ad-events --limit=1000')->assertSuccessful();
        $this->assertModelExists($rows[0]);
        $this->travel(1)->day();
        foreach ([1, 2] as $run) {
            $this->artisan('airmius:prune-ad-events --limit=1000')->assertSuccessful();
            $this->assertModelMissing($rows[0]);
            $this->assertModelExists($rows[1]);
        }
    }

    public function test_project_and_recruiting_queues_respect_their_separate_expiry_dates(): void
    {
        $user = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $user->id]);
        $job = OrganizationJob::create([
            'club_id' => $club->id, 'created_by' => $user->id, 'title' => 'QA', 'type' => 'professional',
            'description' => 'Aufgabe', 'is_published' => true, 'published_at' => now(),
        ]);
        $websiteDue = today()->addDay()->setTime(3, 48);
        $interestDue = today()->addDay()->setTime(3, 50);
        $project = WebsiteRequest::create([
            'user_id' => $user->id, 'status' => 'done', 'package' => 'website_plus', 'goals' => 'QA',
            'consent_at' => now(), 'status_changed_at' => now(), 'retention_expires_at' => $websiteDue,
        ]);
        $interest = OrganizationJobInterest::create([
            'organization_job_id' => $job->id, 'name' => 'QA', 'email' => 'qa@example.test',
            'status' => 'rejected', 'consent_at' => now(), 'retention_expires_at' => $interestDue,
        ]);
        $website = 'airmius:prune-website-requests --limit=1000';
        $recruiting = 'airmius:prune-recruiting-interests --limit=1000';
        $this->travelTo($websiteDue->copy()->subDay());
        $this->artisan($website)->assertSuccessful();
        $this->assertModelExists($project);
        $this->travel(2)->minutes();
        $this->artisan($recruiting)->assertSuccessful();
        $this->assertModelExists($interest);
        $this->travelTo($websiteDue);
        foreach ([1, 2] as $run) {
            $this->artisan($website)->assertSuccessful();
            $this->assertModelMissing($project);
            $this->assertModelExists($interest);
        }
        $this->travelTo($interestDue);
        foreach ([1, 2] as $run) {
            $this->artisan($recruiting)->assertSuccessful();
            $this->assertModelMissing($interest);
            $this->assertModelExists($job);
            $this->assertModelExists($user);
        }
    }

    public function test_story_pruning_removes_only_due_private_media_and_its_thumbnail(): void
    {
        $disk = Storage::fake('scheduler-stories');
        config(['filesystems.private_uploads_disk' => 'scheduler-stories']);
        $user = User::factory()->create();
        $stories = collect([1, 3])->map(function ($hours) use ($disk, $user) {
            $path = UploadStorage::privatePath("stories/qa-{$hours}.jpg");
            $disk->put($path, 'QA');
            $disk->put($path.'.thumb', 'QA');
            return Story::create([
                'user_id' => $user->id, 'visibility' => 'public', 'moderation_status' => 'approved',
                'media_path' => $path, 'media_thumbnail_path' => $path.'.thumb',
                'media_type' => 'image/jpeg', 'expires_at' => now()->addHours($hours),
            ]);
        });
        $command = 'airmius:prune-expired-stories --limit=500';
        $this->artisan($command)->assertSuccessful();
        $this->assertCount(4, $disk->allFiles());
        $this->travel(1)->hour();
        foreach ([1, 2] as $run) {
            $this->artisan($command)->assertSuccessful();
            $this->assertModelMissing($stories[0]);
            $this->assertModelExists($stories[1]);
            $disk->assertMissing([$stories[0]->media_path, $stories[0]->media_thumbnail_path]);
            $disk->assertExists([$stories[1]->media_path, $stories[1]->media_thumbnail_path]);
        }
    }

    public function test_platform_pruning_retains_exact_boundaries_and_pending_outbox_work(): void
    {
        $this->travelTo(now()->setTime(3, 55));
        $key = ApiIdempotencyKey::create([
            'key' => 'qa-000001', 'actor_key' => 'user:1', 'scope' => 'POST|test',
            'request_hash' => hash('sha256', 'qa'), 'expires_at' => now(),
        ]);
        $events = collect([
            ['published_at' => now()->subDays(30)],
            ['attempts' => 5, 'last_error' => 'QA'],
            ['attempts' => 1],
        ])->map(fn ($changes) => DomainOutboxEvent::create($changes + [
            'id' => (string) Str::uuid(), 'event_name' => 'test.qa', 'aggregate_type' => 'qa',
            'aggregate_id' => (string) Str::uuid(), 'aggregate_version' => 1,
            'payload' => [], 'metadata' => [], 'audience' => [], 'attempts' => 0,
            'occurred_at' => now()->subDays(90), 'available_at' => now(),
        ]));
        $command = 'airmius:prune-platform-delivery --outbox-days=30 --failed-outbox-days=90 --limit=1000';
        $this->artisan($command)->assertSuccessful();
        $this->assertModelExists($key);
        $this->assertDatabaseCount('domain_outbox_events', 3);
        $this->travel(1)->day();
        foreach ([1, 2] as $run) {
            $this->artisan($command)->assertSuccessful();
            $this->assertModelMissing($key);
            $this->assertModelMissing($events[0]);
            $this->assertModelMissing($events[1]);
            $this->assertModelExists($events[2]);
        }
    }
}
