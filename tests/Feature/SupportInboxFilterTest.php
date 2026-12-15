<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\Permission;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class SupportInboxFilterTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX = '/api/v1/admin/support/tickets';

    private User $operator;
    private User $requester;
    private Club $club;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->requester = User::factory()->create();
        $this->club = Club::factory()->create(['owner_id' => $this->requester->id]);
        $this->operator = User::factory()->create();
        $this->club->users()->attach($this->operator->id, [
            'role' => 'financial_controller', 'roles' => ['financial_controller'], 'membership_status' => 'active',
        ]);
        $role = ClubRoleDefinition::create([
            'club_id' => $this->club->id, 'key' => 'qa_support_editor', 'name' => 'Support editor',
            'permissions' => [ClubPermissions::SUPPORT_EDIT], 'is_active' => true,
        ]);
        ClubRoleAssignment::create([
            'club_id' => $this->club->id, 'club_role_definition_id' => $role->id,
            'user_id' => $this->operator->id, 'scope_type' => 'club', 'scope_key' => 'club',
            'assigned_by' => $this->requester->id,
        ]);
        Sanctum::actingAs($this->operator);
    }

    private function ticket(string $subject, array $fields = []): SupportTicket
    {
        return SupportTicket::withoutEvents(fn () => SupportTicket::create([
            'user_id' => $this->requester->id, 'club_id' => $this->club->id, 'name' => $this->requester->name,
            'email' => $this->requester->email, 'subject' => $subject, 'message' => 'Only in the description',
            'category' => 'technical', 'status' => 'open', 'priority' => 'normal', 'due_at' => now()->subDay(),
            ...$fields,
        ]));
    }

    public function test_combined_filters_find_the_oldest_match_and_return_to_the_last_populated_page_after_edit(): void
    {
        $oldest = $this->ticket('Rückfrage 100%_!');
        foreach (range(1, 100) as $i) {
            $this->ticket("Rückfrage $i");
        }
        $this->ticket('Rückfrage hohe Priorität', ['priority' => 'high']);
        $this->ticket('Rückfrage künftig', ['due_at' => now()->addDay()]);
        $this->ticket('Rückfrage Mitglied', ['category' => 'membership']);
        $this->ticket('Anderer Betreff');
        $url = self::INDEX.'?per_page=25&query='.urlencode(' Rückfrage ').'&priority=normal&status=open&category=technical&overdue=1';
        $this->getJson($url.'&focus_ticket_id='.$oldest->id)->assertOk()
            ->assertJsonPath('data.pagination.current_page', 5)->assertJsonPath('data.pagination.total', 101)
            ->assertJsonPath('data.filters.query', 'Rückfrage')->assertJsonCount(1, 'data.tickets')
            ->assertJsonPath('data.tickets.0.id', $oldest->id);
        $this->getJson(self::INDEX.'?query='.urlencode('%_!'))->assertOk()
            ->assertJsonCount(1, 'data.tickets')->assertJsonPath('data.tickets.0.id', $oldest->id);
        $this->patchJson(self::INDEX.'/'.$oldest->id, ['status' => 'closed'])->assertForbidden();
        $this->patchJson(self::INDEX.'/'.$oldest->id, ['status' => 'in_progress'])->assertOk();
        $this->getJson($url.'&page=5')->assertOk()->assertJsonCount(25, 'data.tickets')
            ->assertJsonPath('data.pagination.current_page', 4)->assertJsonPath('data.pagination.total', 100);
        $this->getJson(self::INDEX.'?query=%23'.$oldest->id)->assertOk()->assertJsonCount(1, 'data.tickets')
            ->assertJsonPath('data.tickets.0.status', 'in_progress');
        $this->getJson(self::INDEX.'?query='.str_repeat('x', 121))->assertUnprocessable();
    }

    public function test_inbox_club_pages_preserve_the_filtered_ticket_page_and_drop_revoked_names(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('support.tickets', 'web'));
        Sanctum::actingAs($manager);
        $ids = [];
        foreach (range(1, 103) as $index) {
            $club = Club::factory()->create(['owner_id' => $this->requester->id, 'name' => "Support $index"]);
            $ids[] = $club->id;
            $this->ticket("Group $index", ['club_id' => $club->id, 'due_at' => now()->addDay()]);
        }
        foreach (range(1, 25) as $i) {
            $this->ticket("Archive $i", ['club_id' => $club->id, 'status' => 'closed', 'due_at' => null]);
        }
        $hidden = Club::factory()->create(['owner_id' => $this->requester->id, 'name' => 'Hidden club']);
        $this->ticket('Private case', ['club_id' => $hidden->id, 'is_confidential' => true, 'category' => 'safety']);
        $this->ticket('Conflict', ['club_id' => $hidden->id, 'conflict_user_ids' => [$manager->id]]);

        $this->getJson(self::INDEX)->assertOk()->assertJsonCount(100, 'data.tenants')
            ->assertJsonPath('data.tenant_pagination.total', 103)
            ->assertJsonPath('data.tenant_pagination.last_page', 2);
        $url = self::INDEX.'?tenant_per_page=25&per_page=25';
        $seen = [];
        foreach (range(1, 5) as $page) {
            $data = $this->getJson($url.'&tenant_page='.$page)->assertOk()
                ->assertJsonPath('data.tenant_pagination.current_page', $page)
                ->assertJsonPath('data.pagination.current_page', 1)
                ->assertJsonCount($page === 5 ? 3 : 25, 'data.tenants')
                ->assertJsonPath('data.selected_tenant', null)
                ->assertDontSee('Hidden club')->json('data');
            array_push($seen, ...array_column($data['tenants'], 'club_id'));
        }
        $this->assertSame($ids, $seen);
        $selected = $url.'&page=2&club_id='.$club->id;
        $this->getJson($selected.'&tenant_page=1')->assertOk()
            ->assertJsonPath('data.pagination.total', 26)->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.tickets.0.subject', 'Group 103')
            ->assertJsonPath('data.selected_tenant', ['club_id' => $club->id, 'club_name' => 'Support 103'])
            ->assertJsonPath('data.tenants', fn (array $rows) => ! in_array($club->id, array_column($rows, 'club_id'), true));
        $this->getJson($selected.'&tenant_page=999')->assertOk()
            ->assertJsonPath('data.tenant_pagination.current_page', 5)
            ->assertJsonPath('data.tenants.2.total', 26)->assertJsonPath('data.pagination.current_page', 2);
        $this->getJson($url.'&club_id='.$hidden->id)->assertOk()->assertDontSee('Hidden club')
            ->assertJsonPath('data.selected_tenant', null)->assertJsonCount(0, 'data.tickets');
        $this->getJson(self::INDEX.'?tenant_page=0&tenant_per_page=101')->assertUnprocessable()
            ->assertJsonValidationErrors(['tenant_page', 'tenant_per_page']);
        Sanctum::actingAs($this->operator);
        $this->getJson($selected)->assertForbidden()->assertDontSee('Support 103');
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.tenants')->assertDontSee('Support 103');
        $manager->revokePermissionTo('support.tickets');
        Sanctum::actingAs($manager->fresh());
        $this->getJson($selected)->assertForbidden()->assertDontSee('Support 103');
    }

    public function test_search_never_bypasses_club_confidentiality_or_conflict_filters(): void
    {
        $this->ticket('Visible only');
        $foreign = $this->ticket('Sensitive marker', ['club_id' => Club::factory()->create()->id]);
        $confidential = $this->ticket('Sensitive marker', ['is_confidential' => true, 'category' => 'safety']);
        $conflict = $this->ticket('Sensitive marker', ['conflict_user_ids' => [$this->operator->id]]);
        foreach (['Sensitive', 'Only in the description', '#'.$foreign->id, '#'.$confidential->id, '#'.$conflict->id] as $term) {
            $this->getJson(self::INDEX.'?query='.urlencode($term).'&page=5&per_page=25')->assertOk()
                ->assertJsonPath('data.pagination.current_page', 1)->assertJsonPath('data.pagination.total', 0)
                ->assertJsonCount(0, 'data.tickets')->assertDontSee('Sensitive marker');
        }
        $this->getJson(self::INDEX.'?inbox=safety&query=Sensitive')->assertForbidden();
        $this->getJson(self::INDEX.'?club_id='.$foreign->club_id.'&query=Sensitive')->assertForbidden();
        $this->patchJson(self::INDEX.'/'.$foreign->id, ['priority' => 'urgent'])->assertForbidden();
        $this->assertSame('normal', $foreign->fresh()->priority);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::INDEX.'?query=Visible')->assertForbidden();
    }
}
