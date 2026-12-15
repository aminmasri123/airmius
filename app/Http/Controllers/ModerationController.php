<?php

namespace App\Http\Controllers;

use App\Models\AccountWarning;
use App\Models\ContentReport;
use App\Models\ModerationFlag;
use App\Services\ModerationReportService;
use App\Support\AdminListPages;
use App\Support\ModerationAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ModerationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'flags_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'reports_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'warnings_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'flags_status' => ['nullable', Rule::in(['all', 'open', 'dismissed', 'actioned'])],
            'reports_status' => ['nullable', Rule::in(['all', 'open', 'dismissed', 'actioned'])],
            'reports_appeal' => ['nullable', Rule::in(['all', 'pending', 'accepted', 'rejected'])],
            'flags_category' => ['nullable', 'string', 'max:255'],
            'warnings_category' => ['nullable', 'string', 'max:255'],
            'flags_severity' => ['nullable', Rule::in(['all', 'low', 'medium', 'high'])],
            'warnings_severity' => ['nullable', Rule::in(['all', 'low', 'medium', 'high'])],
            'warnings_search' => ['nullable', 'string', 'max:255'],
            'warnings_q' => ['nullable', 'string', 'max:255'],
        ]);
        $search = trim($filters['warnings_q'] ?? $filters['warnings_search'] ?? '');
        $filter = static fn ($field) => ($filters[$field] ?? 'all') !== 'all';
        $flags = ModerationFlag::query()->with(['user:id,name', 'flaggable'])
            ->when($filter('flags_status'), fn ($q) => $q->where('status', $filters['flags_status']))
            ->when($filter('flags_severity'), fn ($q) => $q->where('severity', $filters['flags_severity']))
            ->when($filter('flags_category'), fn ($q) => $q->whereJsonContains('categories', $filters['flags_category']));
        $reports = ContentReport::query()->with(['reporter:id,name', 'reportable'])
            ->when($filter('reports_status'), fn ($q) => $q->where('status', $filters['reports_status']))
            ->when($filter('reports_appeal'), fn ($q) => $q->where('appeal_status', $filters['reports_appeal']));
        $warnings = AccountWarning::query()->with(['user:id,name,email,account_status,suspended_until', 'flag'])
            ->when($filter('warnings_severity'), fn ($q) => $q->where('severity', $filters['warnings_severity']))
            ->when($filter('warnings_category'), fn ($q) => $q->whereHas('flag',
                fn ($flag) => $flag->whereJsonContains('categories', $filters['warnings_category'])));
        if ($search !== '') {
            AdminListPages::search($warnings, ['reason', 'user.name', 'user.email'], $search);
        }
        $pages = [];
        foreach (compact('flags', 'reports', 'warnings') as $key => $query) {
            $pages[$key] = AdminListPages::paginate($query->latest()->latest('id'), $key.'_page', 25);
        }

        return Inertia::render('Auth/Dashboard/Admin/Moderation/Index', [
            'tab' => $request->query('tab'),
            'flags' => $pages['flags']->getCollection()->map(fn (ModerationFlag $flag) => $this->flagPayload($flag)),
            'reports' => $pages['reports']->getCollection()->map(fn (ContentReport $report) => $this->reportPayload($report)),
            'reportDecisionLabels' => [
                'post' => __('moderation_report.post'),
                'remove_post' => __('moderation_report.remove_post'),
                'confirm_post' => __('moderation_report.confirm_post'),
                'report_status' => __('moderation_report.report_status'),
                'report_reason' => __('moderation_report.report_reason'),
                'reason' => __('moderation_report.reason'),
                'appeal' => __('moderation_report.appeal'),
                'decision' => __('moderation_report.decision'),
                'accept' => __('moderation_report.accept'),
                'reject' => __('moderation_report.reject'),
                'status' => __('moderation_report.status'),
            ],
            'warningCategory' => $filters['warnings_category'] ?? 'all',
            'warningCategories' => ModerationFlag::availableCategories(true),
            'flagCategories' => ModerationFlag::availableCategories(false),
            'warnings' => $pages['warnings']->getCollection()->map(fn (AccountWarning $warning) => $this->warningPayload($warning)),
            'pagination' => [
                'flags' => AdminListPages::metadata($pages['flags']) + [
                    'status' => $filters['flags_status'] ?? 'all',
                    'category' => $filters['flags_category'] ?? 'all',
                    'severity' => $filters['flags_severity'] ?? 'all',
                ],
                'reports' => AdminListPages::metadata($pages['reports']) + [
                    'status' => $filters['reports_status'] ?? 'all',
                    'appeal' => $filters['reports_appeal'] ?? 'all',
                ],
                'warnings' => AdminListPages::metadata($pages['warnings']) + [
                    'search' => $search,
                    'category' => $filters['warnings_category'] ?? 'all',
                    'severity' => $filters['warnings_severity'] ?? 'all',
                ],
            ],
            'warningSummary' => [
                'open_reports' => ContentReport::query()->where('status', 'open')->count(),
                'open_flags' => ModerationFlag::query()->where('status', 'open')->count(),
                'warnings_90_days' => AccountWarning::query()->where('created_at', '>=', now()->subDays(90))->count(),
                'users_with_warnings_90_days' => AccountWarning::query()
                    ->where('created_at', '>=', now()->subDays(90))
                    ->distinct('user_id')
                    ->count('user_id'),
                'suspended_users' => \App\Models\User::query()->where('account_status', 'suspended')->count(),
            ],
        ]);
    }

    public function updateFlag(Request $request, ModerationFlag $flag)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'dismissed', 'actioned'])],
            'remove_content' => ['nullable', 'boolean'],
            'decision_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $previousStatus = $flag->status;
        $actionTaken = $data['status'];

        if ($data['remove_content'] ?? false) {
            ModerationReportService::removeContent($flag->flaggable);
            $data['status'] = 'actioned';
            $actionTaken = 'content_removed';
        }

        $flag->update([
            'status' => $data['status'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'decision_reason' => $data['decision_reason'] ?? null,
            'action_taken' => $actionTaken,
        ]);

        ModerationAuditLog::record(
            $flag,
            'decision',
            $request->user(),
            $previousStatus,
            $flag->status,
            $data['decision_reason'] ?? null,
            [
                ...ModerationAuditLog::contentMetadata($flag->flaggable),
                'action_taken' => $actionTaken,
            ]
        );

        return back()->with('success', 'Moderationsfall wurde aktualisiert.');
    }

    public function updateReport(Request $request, ContentReport $report, ModerationReportService $service)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'dismissed', 'actioned'])],
            'remove_content' => ['nullable', 'boolean'],
            'decision_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $service->decide($report, $request->user(), $data);

        return back()->with('success', 'Meldung wurde aktualisiert.');
    }

    public function decideReportAppeal(Request $request, ContentReport $report, ModerationReportService $service)
    {
        $data = $request->validate([
            'appeal_status' => ['required', Rule::in(['accepted', 'rejected'])],
            'appeal_decision' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $service->decideAppeal($report, $request->user(), $data);

        return back()->with('success', 'Beschwerde wurde entschieden.');
    }

    private function flagPayload(ModerationFlag $flag): array
    {
        return [
            'id' => $flag->id,
            'source' => $flag->source,
            'severity' => $flag->severity,
            'status' => $flag->status,
            'automated_action' => $flag->automated_action,
            'decision_reason' => $flag->decision_reason,
            'action_taken' => $flag->action_taken,
            'categories' => $flag->categories ?: [],
            'matched_terms' => $flag->matched_terms ?: [],
            'created_at' => $flag->created_at,
            'user' => $flag->user,
            'content' => $this->contentPayload($flag->flaggable),
            'logs' => ModerationAuditLog::forCase($flag)
                ->limit(20)
                ->get()
                ->map(fn ($log) => $this->logPayload($log)),
        ];
    }

    private function reportPayload(ContentReport $report): array
    {
        return [
            'id' => $report->id,
            'reason' => $report->reason,
            'details' => $report->details,
            'status' => $report->status,
            'decision_reason' => $report->decision_reason,
            'action_taken' => $report->action_taken,
            'appeal_reason' => $report->appeal_reason,
            'appeal_status' => $report->appeal_status,
            'appealed_at' => $report->appealed_at,
            'appeal_decision' => $report->appeal_decision,
            'appeal_decided_at' => $report->appeal_decided_at,
            'created_at' => $report->created_at,
            'reporter' => $report->reporter,
            'content' => $this->contentPayload($report->reportable),
            'logs' => ModerationAuditLog::forCase($report)
                ->limit(20)
                ->get()
                ->map(fn ($log) => $this->logPayload($log)),
        ];
    }

    private function warningPayload(AccountWarning $warning): array
    {
        return [
            'id' => $warning->id,
            'severity' => $warning->severity,
            'points' => $warning->points,
            'reason' => $warning->reason,
            'created_at' => $warning->created_at,
            'user' => $warning->user,
            'flag' => $warning->flag ? [
                'id' => $warning->flag->id,
                'categories' => $warning->flag->categories ?: [],
                'matched_terms' => $warning->flag->matched_terms ?: [],
                'status' => $warning->flag->status,
                'automated_action' => $warning->flag->automated_action,
            ] : null,
        ];
    }

    private function contentPayload(?Model $model): ?array
    {
        if (! $model) {
            return null;
        }

        if (method_exists($model, 'user')) {
            $model->loadMissing('user:id,name');
        }

        if (method_exists($model, 'sender')) {
            $model->loadMissing('sender:id,name');
        }

        return [
            'type' => class_basename($model),
            'id' => $model->getKey(),
            'text' => str($model->content ?? $model->message ?? $model->caption ?? $this->fallbackContentText($model))->limit(500)->toString(),
            'image' => $model instanceof \App\Models\Post ? $model->image : ($model instanceof \App\Models\Story ? $model->media_path : null),
            'media_type' => $model instanceof \App\Models\Story ? $model->media_type : null,
            'moderation_status' => $model->moderation_status ?? null,
            'author' => $model->user?->name ?? $model->sender?->name ?? null,
        ];
    }

    private function fallbackContentText(Model $model): string
    {
        if ($model instanceof \App\Models\User) {
            return trim(implode("\n", array_filter([
                'Profil: '.$model->name,
                'E-Mail: '.$model->email,
                $model->bio ? 'Bio: '.$model->bio : null,
            ])));
        }

        return 'Datei oder gelöschter Inhalt';
    }

    private function logPayload($log): array
    {
        return [
            'id' => $log->id,
            'action' => $log->action,
            'previous_status' => $log->previous_status,
            'new_status' => $log->new_status,
            'reason' => $log->reason,
            'metadata' => $log->metadata ?: [],
            'created_at' => $log->created_at,
            'actor' => $log->actor ? [
                'id' => $log->actor->id,
                'name' => $log->actor->name,
            ] : null,
        ];
    }
}
