<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserRoleApplication;
use App\Services\Learning\CreatorAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LearningCreatorApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_notifies_admin_and_replies_notify_applicant_and_unlock_courses(): void
    {
        Permission::findOrCreate('system.manage', 'web');
        $admin = User::factory()->create();
        $admin->givePermissionTo('system.manage');
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/learning/studio/courses', [])->assertForbidden();
        $this->postJson('/api/v1/learning-studio/courses', [])->assertForbidden();
        $payload = ['kind' => 'athlete', 'topic' => 'Laufen', 'experience' => 'Fünf Jahre Erfahrung', 'message' => 'Ich möchte Laufkurse anbieten.'];
        $this->postJson('/learning/creator-applications', $payload)->assertCreated();
        $application = UserRoleApplication::where('type', 'course_creator')->sole();
        $this->assertFalse(CreatorAccess::allowed($user));
        $this->assertTrue(Notification::where('user_id', $admin->id)->where('type', 'learning.creator_requested')->exists());
        $this->postJson('/api/v1/learning/creator-applications', $payload)->assertUnprocessable();
        $this->getJson('/learning/creator-applications?review=1')->assertForbidden();
        $this->postJson("/learning/creator-applications/{$application->id}/reply", ['message' => 'Selbstfreigabe', 'status' => 'approved'])->assertForbidden();
        $this->actingAs($admin)->postJson("/learning/creator-applications/{$application->id}/reply", ['message' => 'Willkommen!', 'status' => 'approved'])->assertOk();
        $this->assertTrue(CreatorAccess::allowed($user));
        $this->assertTrue(Notification::where('user_id', $user->id)->where('type', 'learning.creator_response')->exists());
        $notification = Notification::where('user_id', $user->id)->where('type', 'learning.creator_response')->firstOrFail();
        $this->assertStringContainsString('creator-applications', json_encode($notification->data));
        $this->actingAs($user)->getJson('/api/v1/learning/creator-applications')->assertOk()
            ->assertJsonPath('data.applications.data.0.application_data.replies.0.message', 'Willkommen!');
        $this->postJson('/learning/studio/courses', [])->assertUnprocessable();
        $this->postJson('/api/v1/learning-studio/courses', [])->assertUnprocessable();
        $other = User::factory()->create();
        $this->actingAs($other)->getJson('/learning/creator-applications')->assertJsonCount(0, 'data.applications.data');
        $this->actingAs($admin)->postJson("/learning/creator-applications/{$application->id}/reply", ['message' => 'Zugang zurückgenommen', 'status' => 'rejected'])->assertOk();
        $this->assertFalse(CreatorAccess::allowed($user));
        $this->assertCount(2, $application->fresh()->application_data['replies']);
    }

    public function test_foreign_club_cannot_be_claimed_and_approval_does_not_grant_club_roles(): void
    {
        $user = User::factory()->create();
        $club = Club::factory()->create();
        $this->actingAs($user)->postJson('/learning/creator-applications', [
            'kind' => 'club', 'club_id' => $club->id, 'topic' => 'Training', 'experience' => 'Erfahrung', 'message' => 'Kursantrag',
        ])->assertForbidden();
        $user->roleApplications()->create(['type' => 'course_creator', 'status' => 'approved', 'application_data' => ['club_id' => $club->id]]);
        $this->assertFalse(CreatorAccess::allowed($user));
        $this->assertFalse($user->clubs()->whereKey($club->id)->exists());
    }

    public function test_club_owner_and_trainer_can_apply_and_club_authority_is_rechecked(): void
    {
        Permission::findOrCreate('system.manage', 'web');
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $data = ['kind' => 'club', 'club_id' => $club->id, 'topic' => 'Vereinskurse', 'experience' => 'Training', 'message' => 'Unser Kursangebot'];
        $this->actingAs($owner)->postJson('/api/v1/learning/creator-applications', $data)->assertCreated();
        $this->getJson('/learning/creator-applications')->assertOk()->assertJsonPath('data.clubs.0.id', $club->id);
        $application = UserRoleApplication::where('user_id', $owner->id)->sole();
        $application->update(['status' => 'approved']);
        $this->assertTrue(CreatorAccess::allowed($owner));
        $club->update(['owner_id' => User::factory()->create()->id]);
        $club->users()->detach($owner->id);
        $this->assertFalse(CreatorAccess::allowed($owner));
        $trainer = User::factory()->create();
        $this->actingAs($trainer)->postJson('/api/v1/learning/creator-applications', [...$data, 'kind' => 'trainer', 'club_id' => null])->assertCreated();
        $this->assertFalse(CreatorAccess::allowed($trainer));
    }
}
