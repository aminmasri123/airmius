<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Club;
use App\Models\ContentReport;
use App\Models\Message;
use App\Models\ModerationFlag;
use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use App\Support\ModerationAuditLog;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ContentReportController extends Controller
{
    use AuthorizesRequests;

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['post', 'comment', 'message', 'story', 'user', 'club'])],
            'id' => ['required', 'integer'],
            'reason' => ['required', Rule::in(['insult', 'bullying', 'hate', 'sexual', 'violence', 'threat', 'image_rights', 'spam', 'other'])],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        $model = $this->findReportable($data['type'], (int) $data['id']);
        $this->authorizeReport($model);

        $report = ContentReport::create([
            'reporter_id' => $request->user()->id,
            'reportable_type' => $model::class,
            'reportable_id' => $model->getKey(),
            'reason' => $data['reason'],
            'details' => $data['details'] ?? null,
            'status' => 'open',
        ]);

        ModerationFlag::create([
            'flaggable_type' => $model::class,
            'flaggable_id' => $model->getKey(),
            'user_id' => $request->user()->id,
            'source' => 'user_report',
            'severity' => in_array($data['reason'], ['sexual', 'violence', 'threat', 'hate'], true) ? 'high' : 'medium',
            'categories' => [$data['reason']],
            'matched_terms' => [],
        ]);

        if ($model->isFillable('moderation_status')) {
            $model->forceFill(['moderation_status' => 'reported'])->save();
        }

        ModerationAuditLog::record(
            $report,
            'reported',
            $request->user(),
            null,
            $report->status,
            $report->reason,
            ModerationAuditLog::contentMetadata($model)
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'id' => $report->id,
                    'type' => $data['type'],
                    'reportable_id' => $model->getKey(),
                    'reason' => $report->reason,
                    'status' => $report->status,
                ],
                'message' => __('platform.social.report_sent'),
            ], 201);
        }

        return back()->with('success', __('platform.social.report_sent'));
    }

    public function decision(Request $request, ContentReport $report)
    {
        abort_unless($report->hasRemovedPostAuthor($request->user()), 404);

        return Inertia::render('Auth/Dashboard/Moderation/ReportDecision', [
            'report' => [
                'id' => $report->id,
                'post_id' => $report->reportable_id,
                'content' => $report->removedPost()->content,
                'decision_reason' => $report->decision_reason,
                'appeal_status' => $report->appeal_status,
                'appeal_decision' => $report->appeal_decision,
                'can_appeal' => $report->status !== 'open' && $report->appeal_status === null,
            ],
            'labels' => [
                'title' => __('moderation_report.title'),
                'post' => __('moderation_report.post'),
                'reason' => __('moderation_report.reason'),
                'appeal' => __('moderation_report.appeal'),
                'submit_appeal' => __('moderation_report.submit_appeal'),
                'status' => __('moderation_report.status'),
            ],
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function appeal(Request $request, ContentReport $report)
    {
        $user = $request->user();
        $report = DB::transaction(function () use ($request, $report, $user) {
            $report = ContentReport::query()->lockForUpdate()->findOrFail($report->id);
            $isReporter = (int) $report->reporter_id === (int) $user->id;
            abort_unless($isReporter || $report->hasRemovedPostAuthor($user), 403);
            abort_if($report->status === 'open', 422, 'Eine Beschwerde ist erst nach einer Moderationsentscheidung möglich.');
            abort_if($report->appeal_status === 'pending' || (! $isReporter && $report->appeal_status !== null), 422, 'Zu dieser Meldung wurde bereits eine Beschwerde eingereicht.');

            $data = $request->validate([
                'reason' => ['required', 'string', 'min:10', 'max:2000'],
            ]);
            $previousStatus = $report->appeal_status;
            $report->forceFill([
                'appeal_reason' => $data['reason'],
                'appeal_status' => 'pending',
                'appealed_at' => now(),
                'appeal_decision' => null,
                'appeal_decided_by' => null,
                'appeal_decided_at' => null,
            ])->save();

            ModerationAuditLog::record(
                $report,
                'appeal_submitted',
                $user,
                $previousStatus,
                'pending',
                $data['reason'],
                ModerationAuditLog::contentMetadata($report->reportable)
            );

            return $report;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'id' => $report->id,
                    'status' => $report->status,
                    'appeal_status' => $report->appeal_status,
                    'appealed_at' => $report->appealed_at?->toJSON(),
                ],
                'message' => __('platform.social.appeal_sent'),
            ], 201);
        }

        return back()->with('success', __('platform.social.appeal_sent'));
    }

    private function findReportable(string $type, int $id)
    {
        return match ($type) {
            'post' => Post::findOrFail($id),
            'comment' => Comment::findOrFail($id),
            'message' => Message::findOrFail($id),
            'story' => Story::findOrFail($id),
            'user' => User::findOrFail($id),
            'club' => Club::findOrFail($id),
        };
    }

    private function authorizeReport($model): void
    {
        if ($model instanceof Post) {
            $this->authorize('view', $model);

            return;
        }

        if ($model instanceof Comment) {
            $this->authorize('view', $model->post);

            return;
        }

        if ($model instanceof Message) {
            $conversation = $model->conversation;
            abort_unless($conversation->users()->where('users.id', auth()->id())->exists(), 403);
            abort_if($model->moderation_status === 'removed', 404);
            abort_if($model->hides()->where('user_id', auth()->id())->exists(), 404);

            if ($conversation->type === 'group') {
                $joinedAt = $conversation->users()
                    ->where('users.id', auth()->id())
                    ->value('conversation_users.joined_at');

                abort_if($joinedAt && $model->created_at->lessThan($joinedAt), 403);
            }
        }

        if ($model instanceof Story) {
            $this->authorize('view', $model);

            return;
        }

        if ($model instanceof User) {
            abort_unless(! $model->is(auth()->user()), 422);

            return;
        }

        if ($model instanceof Club) {
            $this->authorize('view', $model);
            abort_if((int) $model->owner_id === (int) auth()->id(), 422);
        }
    }
}
