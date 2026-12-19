<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClubAuditMembershipAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_permission_alone_does_not_disclose_other_peoples_join_and_exit_requests(): void
    {
        [$applicant, $leaving, $finance] = User::factory()->count(3)->create(['birth_date' => '1990-01-01']);
        $club = Club::factory()->create([
            'membership_requests_enabled' => true,
            'membership_application_fields' => ['gender' => 'required'],
            'membership_payment_methods' => ['cash'],
            'membership_application_documents' => [],
            'verification_status' => 'verified',
            'is_listed' => true,
        ]);
        $club->users()->attach($leaving, ['role' => 'member', 'membership_status' => 'active']);
        $club->users()->attach($finance, ['role' => 'financial_controller', 'membership_status' => 'active']);
        $path = "/api/v1/clubs/{$club->id}";
        $join = $this->actingAs($applicant)->postJson($path.'/membership-requests', [
            'type' => 'membership', 'application_data' => ['gender' => 'diverse'],
            'message' => 'Privater Aufnahmetext',
        ])->assertCreated()->json('data.id');
        $exit = $this->actingAs($leaving)->postJson($path.'/termination-requests', [
            'requested_termination_on' => today()->addWeek()->toDateString(),
            'termination_reason' => 'Privater Austrittsgrund',
        ])->assertCreated()->json('data.id');
        $this->getJson($path.'/membership-requests')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $exit);
        $this->actingAs($applicant)->getJson($path.'/membership-requests')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $join);
        $this->actingAs($finance)->getJson($path.'/billing')->assertOk();
        $this->getJson($path.'/membership-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->get(route('auth.club-memberships.index'))->assertForbidden();
        $this->get(route('auth.club-finance.index'))->assertOk()
            ->assertDontSee('Privater Aufnahmetext')->assertDontSee('Privater Austrittsgrund');
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.can_view_finance', true)
            ->assertJsonCount(0, 'data.management.membership_requests')
            ->assertJsonCount(0, 'data.management.club_requests')
            ->assertJsonPath('data.management.summary.pending_membership_requests_count', 0)
            ->assertDontSee('Privater Aufnahmetext')->assertDontSee('Privater Austrittsgrund');

        $club->users()->updateExistingPivot($finance->id, [
            'permission_overrides' => [ClubPermissions::MEMBERS_APPROVE => true],
        ]);
        $this->actingAs($finance->fresh())->getJson($path)->assertOk()
            ->assertJsonPath('data.management.summary.pending_membership_requests_count', 2)
            ->assertJsonPath('data.management.club_requests.0.id', $exit)
            ->assertJsonPath('data.management.club_requests.0.termination_reason', 'Privater Austrittsgrund')
            ->assertJsonPath('data.management.membership_requests.1.id', $join)
            ->assertJsonPath('data.management.membership_requests.1.message', 'Privater Aufnahmetext');
        $club->users()->updateExistingPivot($finance->id, ['permission_overrides' => []]);
        $this->actingAs($finance->fresh())->getJson($path)->assertOk()
            ->assertJsonCount(0, 'data.management.club_requests')
            ->assertJsonCount(0, 'data.management.membership_requests');
        $this->getJson($path.'/billing')->assertOk();
        $this->actingAs($club->owner)->postJson($path.'/membership-requests/'.$join.'/approve')
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($applicant->fresh())->getJson($path.'/billing')->assertForbidden();
        $this->getJson($path)->assertOk()->assertJsonMissingPath('data.management.audit_logs');
    }

    public function test_approved_exit_ends_finance_access_at_the_cutoff_only_for_that_club(): void
    {
        $finance = User::factory()->create();
        [$a, $b] = Club::factory()->count(2)->create();
        foreach ([$a, $b] as $club) {
            $club->users()->attach($finance, ['role' => 'financial_controller', 'membership_status' => 'active']);
        }
        $first = ClubAuditLog::record($a, $a->owner, 'club.invoice.reminder_sent');
        $second = ClubAuditLog::record($b, $b->owner, 'club.invoice.reminder_sent');
        $date = today()->addDays(2)->toDateString();
        $pathA = "/api/v1/clubs/{$a->id}";
        $pathB = "/api/v1/clubs/{$b->id}";
        $exit = $this->actingAs($finance)->postJson($pathA.'/termination-requests', [
            'requested_termination_on' => $date, 'termination_reason' => 'Vereinswechsel',
        ])->assertCreated()->json('data.id');
        $this->actingAs($a->owner)->postJson($pathA.'/membership-requests/'.$exit.'/approve')
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $audit = $this->actingAs($finance->fresh())->getJson($pathA.'/billing')->assertOk()
            ->json('data.audit_logs');
        $this->assertSame([$first->id], collect($audit)->where('type', 'club.invoice.reminder_sent')->pluck('id')->all());
        $this->getJson($pathB.'/billing')->assertOk()
            ->assertJsonCount(1, 'data.audit_logs')->assertJsonPath('data.audit_logs.0.id', $second->id);

        $this->artisan('airmius:process-membership-terminations', ['--date' => $date])->assertSuccessful();
        $this->actingAs($finance->fresh())->getJson($pathA.'/billing')->assertForbidden();
        $this->getJson($pathA)->assertOk()->assertJsonMissingPath('data.management.audit_logs');
        $this->getJson($pathB.'/billing')->assertOk()
            ->assertJsonCount(1, 'data.audit_logs')->assertJsonPath('data.audit_logs.0.id', $second->id);
        $this->get(route('auth.club-memberships.index', ['club_id' => $b->id]))->assertForbidden();
        $this->get(route('auth.club-finance.index', ['club_id' => $b->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->has('clubs', 1)->where('clubs.0.id', $b->id)
                ->has('clubs.0.audit_logs', 1)->where('clubs.0.audit_logs.0.id', $second->id));
    }
}
