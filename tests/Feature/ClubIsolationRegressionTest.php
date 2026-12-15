<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\File;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubIsolationRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_processed_exit_hides_roster_while_personal_invoice_and_other_club_remain_accessible(): void
    {
        [$reader, $a, $b, $teamA, $teamB] = $this->fixture();
        $a->users()->attach($reader->id, [
            'role' => 'member', 'membership_status' => 'active', 'membership_ends_on' => now()->toDateString(),
        ]);
        $teamA->users()->attach($reader->id, ['role' => 'Coach']);
        $teamA->users()->attach(User::factory()->create()->id, ['role' => 'Player']);
        $invoice = Invoice::create([
            'club_id' => $a->id, 'user_id' => $reader->id, 'membership_user_id' => $reader->id,
            'number' => 'INV-LEGACY', 'amount' => '10.00', 'status' => 'open',
            'issued_at' => now()->subDay(), 'due_date' => now()->addWeek(),
        ]);
        $this->actingAs($reader)->getJson('/api/v1/teams/'.$teamA->id)->assertOk();
        $this->artisan('airmius:process-membership-terminations', ['--date' => now()->toDateString()])->assertExitCode(0);
        $this->assertDatabaseHas('club_user', ['club_id' => $a->id, 'user_id' => $reader->id, 'membership_status' => 'former']);
        $this->getJson('/api/v1/portal/invoices')->assertOk()->assertJsonPath('data.0.number', $invoice->number);
        $this->getJson('/api/v1/teams/'.$teamB->id)->assertOk();
        $this->getJson('/api/v1/teams/'.$teamA->id)->assertNotFound();
        $this->getJson('/api/v1/teams?club_id='.$a->id)->assertForbidden();
        $this->getJson('/api/v1/teams')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $teamB->id);
        $this->get('/teams/'.$teamA->id)->assertForbidden();
        $this->get('/teams')->assertInertia(fn (Assert $page) => $page->has('clubs', 1)->where('clubs.0.id', $b->id));
    }

    public function test_accepting_an_invitation_keeps_the_exact_invoice_payment_and_payer(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $payer = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $other = Club::factory()->create();
        $create = fn ($context, $email, $number) => ClubExternalMember::create([
            'club_id' => $context->id, 'name' => 'Gleicher Name', 'email' => $email, 'role' => 'member',
            'created_by' => $owner->id, 'membership_status' => 'active', 'member_number' => $number,
        ]);
        $external = $create($club, $reader->email, 'M-15');
        $similar = $create($club, $payer->email, 'M-16');
        $foreign = $create($other, $reader->email, 'M-15');
        $makeInvoice = fn ($member, $number, $account = null) => Invoice::create([
            'club_id' => $member->club_id, 'club_external_member_id' => $member->id, 'user_id' => $account?->id,
            'number' => $number, 'amount' => '20.00', 'status' => 'open',
            'issued_at' => now()->subDay(), 'due_date' => now()->addWeek(),
        ]);
        $invoice = $makeInvoice($external, 'QA-SELF');
        $family = $makeInvoice($external, 'QA-FAMILY', $payer);
        $sameName = $makeInvoice($similar, 'QA-SIMILAR');
        $sameNumber = $makeInvoice($foreign, 'QA-FOREIGN');
        $payment = Payment::create([
            'club_id' => $club->id, 'club_external_member_id' => $external->id, 'invoice_id' => $invoice->id,
            'amount' => 5, 'status' => 'paid', 'method' => 'cash', 'paid_at' => now(),
        ]);
        $external->issueInvitation();
        $path = '/api/v1/club-external-invitations/'.$external->invitation_token.'/accept';
        $this->actingAs($payer)->postJson($path)->assertForbidden();
        $this->actingAs($reader)->postJson($path)->assertOk();
        $this->getJson('/api/v1/portal/invoices')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', 'QA-SELF')->assertJsonPath('data.0.outstanding_amount', '15.00');
        $this->assertSame($reader->id, $invoice->fresh()->membership_user_id);
        $this->assertSame($payer->id, $family->fresh()->user_id);
        $this->assertSame($reader->id, $family->fresh()->membership_user_id);
        $this->assertSame($reader->id, $payment->fresh()->user_id);
        $this->assertSame($invoice->id, $payment->fresh()->invoice_id);
        $this->assertSame($similar->id, $sameName->fresh()->club_external_member_id);
        $this->assertSame($foreign->id, $sameNumber->fresh()->club_external_member_id);
        $this->assertNull($sameName->fresh()->user_id);
        $this->assertNull($sameNumber->fresh()->user_id);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_a_closed_financial_year_blocks_the_link_without_losing_the_external_record(): void
    {
        $reader = User::factory()->create();
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $old = $club->yearPeriods()->create(['type' => 'business', 'name' => '2025', 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31']);
        $next = $club->yearPeriods()->create(['type' => 'business', 'name' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        $external = ClubExternalMember::create([
            'club_id' => $club->id, 'name' => 'Test', 'email' => $reader->email, 'role' => 'member',
            'created_by' => $owner->id, 'membership_status' => 'active',
        ]);
        $invoice = Invoice::create([
            'club_id' => $club->id, 'club_external_member_id' => $external->id, 'number' => 'QA-CLOSED',
            'amount' => 10, 'status' => 'open', 'issued_at' => '2025-09-01', 'due_date' => '2025-10-01',
        ]);
        $this->actingAs($owner)->postJson("/api/v1/clubs/{$club->id}/year-periods/{$old->id}/finance-close", [
            'confirmed' => true, 'next_period_id' => $next->id,
        ])->assertOk();
        $external->issueInvitation();
        $this->actingAs($reader)->postJson('/api/v1/club-external-invitations/'.$external->invitation_token.'/accept')
            ->assertUnprocessable();
        $this->assertDatabaseMissing('club_user', ['club_id' => $club->id, 'user_id' => $reader->id]);
        $this->assertSame($external->id, $invoice->fresh()->club_external_member_id);
        $this->assertNull($invoice->fresh()->user_id);
        $this->assertNotNull($external->fresh());
    }

    private function fixture(): array
    {
        $reader = User::factory()->create();
        $a = Club::factory()->create(['name' => 'A', 'tax_number' => 'INTERNAL-A']);
        $b = Club::factory()->create(['name' => 'B', 'tax_number' => 'INTERNAL-B']);
        $teamA = Team::factory()->create(['name' => 'Alpha', 'club_id' => $a->id]);
        $teamB = Team::factory()->create(['name' => 'Bravo', 'club_id' => $b->id]);
        $b->users()->attach($reader->id, ['role' => 'member', 'membership_status' => 'active']);
        $teamB->users()->attach($reader->id, ['role' => 'Player']);

        return [$reader, $a, $b, $teamA, $teamB];
    }

    public function test_automatic_team_selection_uses_the_first_authorized_team_only(): void
    {
        [$reader, $a, $b, $teamA, $teamB] = $this->fixture();
        $this->actingAs($reader)->get('/files?scope=team')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('scope.team_id', $teamB->id));
        $this->get('/files?scope=team&team_id='.$teamA->id)->assertNotFound();
        $this->getJson('/api/v1/files?scope=team&team_id='.$teamA->id)->assertNotFound();
    }

    public function test_team_selector_does_not_send_private_club_metadata_to_a_player(): void
    {
        [$reader, $a, $b, $teamA, $teamB] = $this->fixture();
        $this->actingAs($reader)->get('/files')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('teams', 1)->where('teams.0.id', $teamB->id)
                ->missing('teams.0.club.tax_number')->missing('teams.0.club.sepa_iban')
                ->missing('teams.0.club.verification_notes'));
    }

    public function test_restricted_club_is_removed_from_the_file_selector_and_cannot_be_default(): void
    {
        [$reader, $a, $b] = $this->fixture();
        $a->users()->attach($reader->id, ['role' => 'member', 'membership_status' => 'removal_pending']);
        $this->actingAs($reader)->get('/files')->assertInertia(fn (Assert $page) => $page
            ->has('clubs', 1)->where('clubs.0.id', $b->id));
        $this->get('/files?scope=club')->assertOk()->assertInertia(fn (Assert $page) => $page->where('scope.club_id', $b->id));
        $this->get('/files?scope=club&club_id='.$a->id)->assertNotFound();
        $this->getJson('/api/v1/files?scope=club&club_id='.$a->id)->assertNotFound();
    }

    public function test_team_scope_rejects_an_explicit_parent_club_mismatch_even_for_dual_members(): void
    {
        [$reader, $a, $b, $teamA, $teamB] = $this->fixture();
        $a->users()->attach($reader->id, ['role' => 'member', 'membership_status' => 'active']);
        $teamA->users()->attach($reader->id, ['role' => 'Player']);
        $this->actingAs($reader);
        foreach (['/files', '/api/v1/files', '/api/v1/uploads'] as $path) {
            $url = $path.'?scope=team&team_id='.$teamB->id.'&club_id=';
            $this->get($url.$b->id)->assertOk();
            $this->get($url.$a->id)->assertNotFound();
        }
    }

    public function test_api_file_search_is_literal_and_keeps_scope_when_query_contains_percent_or_underscore(): void
    {
        [$reader, $a, $b] = $this->fixture();
        foreach ([[$a, 'other%.txt'], [$b, 'own%.txt'], [$b, 'own_.txt'], [$b, 'ordinary.txt']] as [$club, $name]) {
            File::create(['user_id' => $club->owner_id, 'club_id' => $club->id, 'path' => 'private-files/'.$name,
                'display_name' => $name, 'type' => 'text/plain', 'size' => 42]);
        }
        $this->actingAs($reader);
        foreach (['%', '_'] as $character) {
            $url = '/files?scope=club&club_id='.$b->id.'&search='.rawurlencode($character);
            $this->get($url)->assertInertia(fn (Assert $page) => $page->where('files.total', 1));
            $this->getJson('/api/v1'.$url)->assertOk()->assertJsonCount(1, 'data.files')
                ->assertJsonPath('data.files.0.display_name', 'own'.$character.'.txt');
        }
    }
}
