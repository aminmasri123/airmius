<?php

namespace Tests\Feature;

use App\Support\NotificationRouting;
use Tests\TestCase;

class NotificationTaskTargetTest extends TestCase
{
    public function test_task_targets_use_the_club_and_task_of_the_notification_even_for_stale_urls(): void
    {
        foreach (['assigned', 'progress', 'comment', 'assignment_response'] as $action) {
            $data = NotificationRouting::normalizeActionData('club.task.'.$action, [
                'club_id' => 7, 'task_id' => 41,
                'url' => '/club-cockpit?panel=tasks&club_id=8',
                'mobile_url' => 'airmius://clubs/8/tasks/42',
            ]);
            $this->assertSame('/club-cockpit?panel=tasks&club_id=7&task_id=41', $data['action_url']);
            $this->assertSame('airmius://clubs/7/tasks/41', $data['deep_link']);
            $this->assertSame($data['action_url'], $data['url']);
            $this->assertSame($data['deep_link'], $data['mobile_url']);
        }
    }

    public function test_invalid_task_identifier_leaves_only_the_scoped_list(): void
    {
        foreach ([null, 0, -1, '12&club_id=9'] as $task) {
            $data = NotificationRouting::normalizeActionData('club.task.assigned', [
                'club_id' => 7, 'task_id' => $task,
            ]);
            $this->assertSame('/club-cockpit?panel=tasks&club_id=7', $data['url']);
            $this->assertSame('airmius://clubs/7/tasks', $data['deep_link']);
        }
    }

    public function test_accepted_friendship_targets_the_actual_person_and_keeps_invitation_actions_separate(): void
    {
        $data = NotificationRouting::normalizeActionData('friend.accepted', ['actor_id' => 15, 'url' => '/friends']);
        $this->assertSame('/users/15', $data['url']);
        $this->assertSame('airmius://profile/15', $data['deep_link']);
        $invite = NotificationRouting::normalizeActionData('friend.invite', ['actor_id' => 15, 'url' => '/friends?invite=4']);
        $this->assertSame('/friends?invite=4', $invite['url']);
    }
}
