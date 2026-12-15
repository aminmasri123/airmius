<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserRoleApplication;
use App\Support\NotificationRouting;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminRoleApplicationListTest extends TestCase
{
    use RefreshDatabase;

    private function reviewer(): User
    {
        $this->seed(RolesPermissionsSeeder::class);
        Queue::fake();
        Mail::fake();
        $reviewer = User::factory()->create();
        $reviewer->givePermissionTo('system.manage');
        $this->actingAs($reviewer);

        return $reviewer;
    }

    private function application(User $user, string $type, string $status = 'pending'): UserRoleApplication
    {
        return UserRoleApplication::create([
            'user_id' => $user->id, 'type' => $type, 'status' => $status,
            'requested_at' => today(), 'message' => 'Antrag für den Sport',
        ]);
    }

    public function test_both_lists_support_the_same_search_and_find_the_same_oldest_request_even_for_tied_dates(): void
    {
        $this->reviewer();
        $oldest = User::factory()->create(['name' => 'Müller Stand', 'email' => 'old.case@airmius.test']);
        foreach (['trainer', 'sponsor'] as $type) {
            $first = $this->application($oldest, $type);
            foreach (range(1, 30) as $i) {
                $this->application(User::factory()->create(['name' => "Müller Stand $i"]), $type);
            }
            $this->application(User::factory()->create(['name' => 'Müller Stand fertig']), $type, 'approved');
            $this->application(User::factory()->create(['name' => 'Andere Person']), $type);
            $base = "/admin/$type-applications";
            $query = '?query='.urlencode('Müller Stand').'&status=pending&page=2';
            $this->getJson('/api/v1'.$base.$query)->assertOk()->assertJsonPath('total', 31)
                ->assertJsonPath('current_page', 2)->assertJsonPath('data.0.id', $first->id);
            $this->get($base.$query)->assertInertia(fn ($page) => $page->where('applications.total', 31)
                ->where('applications.data.5.id', $first->id)->where('counts.reviewed', 1));
            $this->getJson('/api/v1'.$base.'?query=old.case&status=pending&page=6')->assertOk()
                ->assertJsonPath('current_page', 1)->assertJsonPath('total', 1);
            $this->getJson('/api/v1'.$base.'?query=Stand&status=reviewed')->assertOk()
                ->assertJsonPath('total', 1)->assertJsonPath('data.0.status', 'approved');
            $this->get($base.'?status=approved&page=7')->assertOk()
                ->assertInertia(fn ($page) => $page->where('applications.current_page', 1)
                    ->where('applications.total', 1)->where('applications.data.0.status', 'approved'));
            $this->getJson('/api/v1'.$base.'?query=missing.record&page=3')->assertOk()
                ->assertJsonPath('current_page', 1)->assertJsonCount(0, 'data');
            $this->getJson('/api/v1'.$base.'?query='.str_repeat('a', 121))->assertUnprocessable();
        }
    }

    public function test_wrong_list_cannot_decide_an_application_or_open_it_by_id(): void
    {
        $manager = $this->reviewer();
        $user = User::factory()->create();
        $user->assignRole('coach');
        $applications = [
            'trainer' => $this->application($user, 'trainer'),
            'sponsor' => $this->application($user, 'sponsor'),
        ];
        foreach (['trainer' => 'sponsor', 'sponsor' => 'trainer'] as $type => $other) {
            $base = "/admin/$type-applications";
            $wrong = $applications[$other];
            $this->getJson('/api/v1'.$base.'?application_id='.$wrong->id)->assertOk()->assertJsonCount(0, 'data');
            foreach (['approve', 'reject'] as $action) {
                foreach (['', '/api/v1'] as $prefix) {
                    $this->putJson("$prefix$base/$wrong->id/$action", ['review_notes' => 'Falsch'])->assertNotFound();
                    $this->assertSame('pending', $wrong->fresh()->status);
                }
            }
        }
        $this->assertTrue($user->fresh()->hasRole('coach'));
        $this->assertFalse($user->fresh()->hasRole('sponsor'));
        $this->assertDatabaseMissing('notifications', ['user_id' => $user->id, 'type' => 'role.application_status_updated']);
        $manager->revokePermissionTo('system.manage');
        foreach ([$manager->fresh(), $user->fresh()] as $otherUser) {
            $this->actingAs($otherUser);
            foreach ($applications as $type => $application) {
                $path = "/admin/$type-applications";
                $this->get($path)->assertForbidden();
                $this->getJson('/api/v1'.$path)->assertForbidden();
                $this->putJson("$path/$application->id/approve")->assertForbidden();
                $this->putJson("/api/v1$path/$application->id/reject", ['review_notes' => 'Nein'])->assertForbidden();
            }
        }
    }

    public function test_sponsor_review_links_only_open_the_selected_application_including_withdrawals(): void
    {
        $this->reviewer();
        foreach (['role.application_review_requested' => 'pending', 'role.application_withdrawn' => 'withdrawn'] as $event => $status) {
            $selected = $this->application(User::factory()->create(), 'sponsor', $status);
            $this->application(User::factory()->create(), 'sponsor');
            $links = NotificationRouting::normalizeActionData($event, [
                'application_type' => 'sponsor', 'application_id' => (string) $selected->id,
                'action_url' => '/admin/sponsor-applications', 'mobile_url' => 'airmius://admin/sponsor-applications',
            ]);
            $path = '/admin/sponsor-applications?application_id='.$selected->id;
            $this->assertSame($path, $links['action_url']);
            $this->assertSame('airmius:/'.$path, $links['mobile_url']);
            $this->get($path)->assertInertia(fn ($page) => $page->where('applications.total', 1)
                ->where('applications.data.0.id', $selected->id));
            $this->getJson('/api/v1'.$path)->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $selected->id)->assertJsonPath('data.0.status', $status);
        }
        $this->get('/admin/sponsor-applications?status=withdrawn')->assertOk()
            ->assertInertia(fn ($page) => $page->where('applications.total', 1));
        $this->getJson('/api/v1/admin/trainer-applications?status=withdrawn')->assertUnprocessable();
    }
}
