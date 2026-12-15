<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Invoice;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebTeamLeaveTest extends TestCase
{
    use RefreshDatabase;

    public static function invoices(): array
    {
        return [
            ['open', 'self', true], ['overdue', 'self', true],
            ['paid', 'self', false], ['cancelled', 'self', false],
            ['open', 'other-user', false], ['open', 'other-club', false],
            ['open', 'membership', true],
            ['open', 'membership', true, true], ['open', 'other-user', false, true],
            ['open', 'other-club', false, true], ['paid', 'self', false, true],
        ];
    }

    #[DataProvider('invoices')]
    public function test_leave_preserves_club_membership_and_respects_invoice_ownership(string $status, string $scope, bool $blocked, bool $mobile = false): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($member->id, ['role' => 'trainer', 'roles' => ['trainer'], 'membership_status' => 'active']);
        $this->actingAs($owner)->post(route('auth.teams.members.store', $team), ['user_id' => $member->id, 'role' => 'Player'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $conversation = DB::table('conversations')->where('team_id', $team->id)->value('id');
        $this->assertNotNull($conversation);
        Invoice::create([
            'club_id' => $scope === 'other-club' ? Club::factory()->create()->id : $club->id,
            'user_id' => in_array($scope, ['other-user', 'membership']) ? $other->id : $member->id,
            'membership_user_id' => $scope === 'membership' ? $member->id : null,
            'number' => 'SYNTHETIC-LEAVE', 'title' => 'Synthetische Rechnung',
            'amount' => 20, 'status' => $status, 'source' => 'manual',
            'due_date' => now()->addWeek(), 'issued_at' => now(),
        ]);
        $response = $this->actingAs($member)->deleteJson(
            $mobile ? "/api/v1/teams/{$team->id}/members/{$member->id}" : route('auth.teams.members.destroy', [$team, $member]),
            $status === 'paid' ? [] : ['reason' => 'Synthetischer Austritt'],
        );
        if ($blocked) {
            $response->assertUnprocessable()->assertJsonValidationErrors('team');
            $this->assertDatabaseHas('team_user', ['team_id' => $team->id, 'user_id' => $member->id]);
            $this->assertDatabaseHas('conversation_users', ['conversation_id' => $conversation, 'user_id' => $member->id]);
        } else {
            $mobile ? $response->assertSuccessful() : $response->assertRedirect();
            $this->assertDatabaseMissing('team_user', ['team_id' => $team->id, 'user_id' => $member->id]);
            $this->assertDatabaseMissing('conversation_users', ['conversation_id' => $conversation, 'user_id' => $member->id]);
        }
        $this->assertDatabaseHas('club_user', ['club_id' => $club->id, 'user_id' => $member->id, 'role' => 'trainer', 'membership_status' => 'active']);
    }
}
