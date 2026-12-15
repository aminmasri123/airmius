<?php

namespace App\Services;

use App\Models\ContentReport;
use App\Models\ModerationFlag;
use App\Models\Post;
use App\Models\User;
use App\Support\AppNotification;
use App\Support\ModerationAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class ModerationReportService
{
    public function decide(ContentReport $report, User $actor, array $data): ContentReport
    {
        return DB::transaction(function () use ($report, $actor, $data) {
            $report = ContentReport::query()->lockForUpdate()->findOrFail($report->id);
            $previousStatus = $report->status;
            $wasRemoved = $report->action_taken === 'content_removed';
            if ($wasRemoved && ($data['remove_content'] ?? false)
                && $report->decision_reason === ($data['decision_reason'] ?? null)) {
                return $report;
            }
            $actionTaken = $data['status'];

            if ($data['remove_content'] ?? false) {
                self::removeContent($report->reportable);
                $data['status'] = 'actioned';
                $actionTaken = 'content_removed';
            }

            $report->update([
                'status' => $data['status'],
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'decision_reason' => $data['decision_reason'] ?? null,
                'action_taken' => $actionTaken,
            ]);

            ModerationAuditLog::record(
                $report,
                'decision',
                $actor,
                $previousStatus,
                $report->status,
                $data['decision_reason'] ?? null,
                [
                    ...ModerationAuditLog::contentMetadata($report->reportable),
                    'action_taken' => $actionTaken,
                ]
            );

            if (! $wasRemoved && ($data['remove_content'] ?? false)) {
                $this->notifyPostAuthor($report, 'removed');
            }

            return $report;
        });
    }

    public function decideAppeal(ContentReport $report, User $actor, array $data): ContentReport
    {
        return DB::transaction(function () use ($report, $actor, $data) {
            $report = ContentReport::query()->lockForUpdate()->findOrFail($report->id);
            abort_unless($report->appeal_status === 'pending', 422, 'Zu dieser Meldung ist keine offene Beschwerde vorhanden.');
            $updates = [
                'appeal_status' => $data['appeal_status'],
                'appeal_decision' => $data['appeal_decision'],
                'appeal_decided_by' => $actor->id,
                'appeal_decided_at' => now(),
            ];

            if ($data['appeal_status'] === 'accepted' && $report->status === 'dismissed') {
                $updates['status'] = 'open';
            }

            $report->forceFill($updates)->save();

            if ($data['appeal_status'] === 'accepted' && $post = $report->removedPost()) {
                $this->restorePostUnlessOtherwiseRemoved($post, $report);
            }

            ModerationAuditLog::record(
                $report,
                'appeal_decided',
                $actor,
                'pending',
                $report->appeal_status,
                $data['appeal_decision'],
                [
                    ...ModerationAuditLog::contentMetadata($report->reportable),
                    'report_status' => $report->status,
                ]
            );
            $this->notifyPostAuthor($report, 'appeal_decided');

            return $report;
        });
    }

    private function restorePostUnlessOtherwiseRemoved(Post $post, ContentReport $report): void
    {
        $post = Post::query()->lockForUpdate()->findOrFail($post->id);
        $anotherRemoval = ContentReport::query()
            ->whereMorphedTo('reportable', $post)
            ->whereKeyNot($report->id)
            ->where('action_taken', 'content_removed')
            ->where(fn ($query) => $query->whereNull('appeal_status')->orWhere('appeal_status', '!=', 'accepted'))
            ->exists()
            || ModerationFlag::query()->whereMorphedTo('flaggable', $post)->where('action_taken', 'content_removed')->exists();

        if (! $anotherRemoval && $post->moderation_status === 'removed') {
            $post->forceFill(['moderation_status' => 'approved'])->save();
            $report->setRelation('reportable', $post);
        }
    }

    private function notifyPostAuthor(ContentReport $report, string $event): void
    {
        $post = $report->removedPost();
        if (! $post) {
            return;
        }

        AppNotification::sendLocalized(
            $post->user_id,
            'moderation.'.$event,
            'moderation_report.notifications.'.$event,
            replace: ['post' => $post->id],
            data: [
                'post_id' => $post->id,
                'report_id' => $report->id,
                'url' => route('auth.reports.decision', $report, false),
            ],
            options: ['after_commit' => true, 'bypass_preferences' => true],
        );
    }

    public static function removeContent(?Model $model): void
    {
        if (! $model) {
            return;
        }

        if ($model->isFillable('moderation_status')) {
            $model->forceFill(['moderation_status' => 'removed'])->save();
        }

        if (method_exists($model, 'delete') && $model::class === \App\Models\Message::class) {
            $model->delete();
        }
    }
}
