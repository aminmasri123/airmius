<?php

namespace Tests\Feature;

use App\Models\ContentReport;
use App\Models\ModerationFlag;
use App\Models\Permission;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ModerationReportHandoffTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_status_reasons_and_removal_warning_are_available_in_all_four_languages(): void
    {
        foreach (['de', 'en', 'fr', 'ar'] as $locale) {
            $labels = require lang_path($locale.'/moderation_report.php');
            $this->assertSame(['open', 'actioned', 'dismissed'], array_keys($labels['report_status']));
            $this->assertSame([
                'insult', 'bullying', 'hate', 'sexual', 'violence', 'threat', 'image_rights', 'spam', 'other',
            ], array_keys($labels['report_reason']));
            $this->assertNotEmpty($labels['remove_post']);
            $this->assertNotEmpty($labels['confirm_post']);
        }
    }

    public static function appeals(): array
    {
        return [
            'restore on acceptance' => ['accepted', false, 'approved'],
            'preserve independent removal' => ['accepted', true, 'removed'],
            'leave hidden on rejection' => ['rejected', false, 'removed'],
        ];
    }

    #[DataProvider('appeals')]
    public function test_app_decisions_notify_only_the_author_once_and_respect_other_removals(
        string $outcome,
        bool $separateRemoval,
        string $expected,
    ): void {
        $author = User::factory()->create(['language' => 'de']);
        $reporter = User::factory()->create();
        $moderator = User::factory()->create();
        $moderator->givePermissionTo(Permission::findOrCreate('moderation.manage', 'web'));
        $post = Post::factory()->create(['user_id' => $author->id, 'moderation_status' => 'approved', 'visibility' => 'public']);
        $report = ContentReport::create([
            'reporter_id' => $reporter->id, 'reportable_id' => $post->id,
            'reportable_type' => Post::class, 'status' => 'open', 'reason' => 'other',
        ]);
        $path = "/api/v1/admin/platform/moderation/reports/{$report->id}";
        $remove = ['status' => 'actioned', 'remove_content' => true, 'decision_reason' => 'Beitrag ausgeblendet.'];

        Sanctum::actingAs($reporter);
        $this->patchJson($path, $remove)->assertForbidden();
        Sanctum::actingAs($moderator);
        $this->patchJson($path, ['status' => 'invalid'])->assertUnprocessable();
        $this->assertSame('approved', $post->fresh()->moderation_status);
        $this->assertSame(0, $author->appNotifications()->count());
        $this->patchJson($path, $remove)->assertOk();
        $this->assertSame('removed', $post->fresh()->moderation_status);
        $removed = $author->appNotifications()->where('type', 'moderation.removed')->sole();
        $this->assertSame(route('auth.reports.decision', $report, false), $removed->data['url']);
        $this->patchJson($path, $remove)->assertOk();
        $this->assertSame(1, $author->appNotifications()->where('type', 'moderation.removed')->count());

        Sanctum::actingAs($author);
        $this->postJson(route('auth.reports.appeal', $report), [
            'reason' => 'Bitte prüfen Sie den Beitrag erneut.',
        ])->assertCreated();
        if ($separateRemoval) {
            ModerationFlag::create([
                'source' => 'automatic', 'severity' => 'medium', 'status' => 'actioned',
                'flaggable_type' => Post::class, 'flaggable_id' => $post->id, 'action_taken' => 'content_removed',
            ]);
        }
        $decision = ['appeal_status' => $outcome, 'appeal_decision' => 'Der Einspruch wurde geprüft.'];
        Sanctum::actingAs($moderator);
        $this->patchJson($path.'/appeal', $decision)->assertOk()->assertJsonPath('data.appeal_status', $outcome);
        $this->patchJson($path.'/appeal', $decision)->assertUnprocessable();
        $this->patchJson($path, $remove)->assertOk();
        $this->assertSame(1, $author->appNotifications()->where('type', 'moderation.removed')->count());
        $this->assertSame($expected, $post->fresh()->moderation_status);
        $notice = $author->appNotifications()->where('type', 'moderation.appeal_decided')->sole();
        $this->assertSame($report->id, $notice->data['report_id']);
        $this->assertSame(0, $reporter->appNotifications()->whereIn('type', ['moderation.removed', 'moderation.appeal_decided'])->count());
        $this->assertSame(1, $report->logs()->where('action', 'decision')->count());
        $this->assertSame(1, $report->logs()->where('action', 'appeal_decided')->count());
    }
}
