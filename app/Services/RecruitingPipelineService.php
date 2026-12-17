<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Conversation;
use App\Models\OrganizationJob;
use App\Models\OrganizationJobInterest;
use App\Models\User;
use App\Support\AppNotification;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use App\Support\Roles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecruitingPipelineService
{
    /** @var array<string, array{edit: bool, contact: bool, delete: bool}> */
    private array $capabilityCache = [];

    public const STATUSES = [
        'new',
        'reviewing',
        'contacted',
        'interview',
        'offered',
        'hired',
        'rejected',
    ];

    private const TRANSITIONS = [
        'new' => ['new', 'reviewing', 'contacted', 'interview', 'rejected'],
        'reviewing' => ['reviewing', 'contacted', 'interview', 'rejected'],
        'contacted' => ['contacted', 'interview', 'offered', 'rejected'],
        'interview' => ['interview', 'contacted', 'offered', 'rejected'],
        'offered' => ['offered', 'interview', 'hired', 'rejected'],
        'hired' => ['hired'],
        'rejected' => ['rejected', 'reviewing'],
    ];

    public function __construct(private readonly RecruitingMatchExplanationService $matchExplanation) {}

    public function canOpen(User $user): bool
    {
        return $this->isGlobalManager($user)
            || $this->clubIdsForPermission($user, ClubPermissions::RECRUITING_VIEW)->isNotEmpty();
    }

    /** @return array<string, mixed> */
    public function payload(User $user, array $filters, int $perPage = 25): array
    {
        $this->capabilityCache = [];
        $this->authorizeOpen($user);

        $filters = $this->normalizeFilters($filters);
        $base = $this->interestQuery($user)
            ->when($filters['job_id'], fn (Builder $query, int $jobId) => $query->where('organization_job_id', $jobId))
            ->when($filters['q'], fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            }));

        $statusCounts = (clone $base)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count);

        // A withdrawal, deletion or status change can remove the last result on a page.
        $perPage = min(max($perPage, 1), 100);
        $total = $filters['status'] ? (int) $statusCounts->get($filters['status'], 0) : (int) $statusCounts->sum();
        $page = min(Paginator::resolveCurrentPage(), max(1, (int) ceil($total / $perPage)));
        $applications = (clone $base)
            ->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status))
            ->with([
                'job:id,club_id,sport_id,title,type,minimum_experience_level,is_published',
                'job.club:id,name',
                'job.sport:id,name,slug',
                'user:id',
                'user.sportProfiles:id,user_id,sport_id,status,experience_level',
                'user.sportProfiles.sport:id,name,slug',
                'conversation:id',
                'conversation.users:id',
                'statusChangedBy:id,name',
            ])
            ->latest('id')
            ->paginate($perPage, page: $page, total: $total)
            ->withQueryString()
            ->through(fn (OrganizationJobInterest $interest) => $this->applicationData($interest, $user));

        $jobs = $this->jobQuery($user)
            ->with(['club:id,name', 'sport:id,name,slug'])
            ->withCount([
                'interests',
                'interests as new_interests_count' => fn (Builder $query) => $query->where('status', 'new'),
            ])
            ->latest('id')
            ->limit(100)
            ->get(['id', 'club_id', 'sport_id', 'title', 'type', 'minimum_experience_level', 'is_published'])
            ->map(fn (OrganizationJob $job) => [
                'id' => $job->id,
                'title' => $job->title,
                'type' => $job->type,
                'is_published' => $job->is_published,
                'club' => $job->club?->only(['id', 'name']),
                'sport' => $job->sport?->only(['id', 'name', 'slug']),
                'minimum_experience_level' => $job->minimum_experience_level,
                'applications_count' => (int) $job->interests_count,
                'new_applications_count' => (int) $job->new_interests_count,
            ])
            ->values();

        return [
            'applications' => $applications,
            'jobs' => $jobs,
            'filters' => $filters,
            'statuses' => self::STATUSES,
            'stats' => [
                'total' => $statusCounts->sum(),
                ...collect(self::STATUSES)->mapWithKeys(fn (string $status) => [
                    $status => (int) $statusCounts->get($status, 0),
                ])->all(),
            ],
            'retention_months' => 6,
        ];
    }

    public function update(User $actor, OrganizationJobInterest $interest, array $data): OrganizationJobInterest
    {
        [$result, $changed] = DB::transaction(function () use ($actor, $interest, $data) {
            $locked = OrganizationJobInterest::query()
                ->with('job.club')
                ->lockForUpdate()
                ->findOrFail($interest->id);
            $this->authorizeJob($actor, $locked->job, ClubPermissions::RECRUITING_EDIT);

            $previousStatus = $locked->status;
            $nextStatus = $data['status'];
            $changed = $previousStatus !== $nextStatus;
            if (! in_array($nextStatus, $this->allowedTransitions($previousStatus), true)) {
                throw ValidationException::withMessages([
                    'status' => __('recruiting.validation.invalid_transition'),
                ]);
            }
            $locked->forceFill([
                'status' => $nextStatus,
                'internal_note' => array_key_exists('internal_note', $data) ? $data['internal_note'] : $locked->internal_note,
                'status_changed_at' => $changed ? now() : $locked->status_changed_at,
                'status_changed_by' => $changed ? $actor->id : $locked->status_changed_by,
                'retention_expires_at' => ($changed || ! $locked->retention_expires_at) && in_array($nextStatus, ['hired', 'rejected'], true)
                    ? now()->addMonths(6)
                    : $locked->retention_expires_at,
            ])->save();

            ClubAuditLog::record($locked->job->club, $actor, 'club.recruiting.application_updated', $locked, [
                'job_id' => $locked->organization_job_id,
                'from' => $previousStatus,
                'to' => $nextStatus,
            ]);

            return [$locked->fresh(['job.club', 'job.sport', 'user', 'statusChangedBy']), $changed];
        });

        if ($result->user && $changed) {
            $this->notifyCandidateStatus($result);
        }

        return $result;
    }

    public function openConversation(User $actor, OrganizationJobInterest $interest): Conversation
    {
        return DB::transaction(function () use ($actor, $interest) {
            $locked = OrganizationJobInterest::query()
                ->with(['job.club', 'conversation.users:id'])
                ->lockForUpdate()
                ->findOrFail($interest->id);
            $this->authorizeJob($actor, $locked->job, ClubPermissions::RECRUITING_CONTACT);
            if (! $locked->user_id || ! $locked->allow_in_app_contact || $locked->status === 'rejected') {
                throw ValidationException::withMessages([
                    'conversation' => __('recruiting.validation.chat_not_available'),
                ]);
            }

            $conversation = $locked->conversation;
            $created = false;
            if (! $conversation) {
                $conversation = Conversation::query()->create([
                    'club_id' => $locked->job->club_id,
                    'owner_id' => $actor->id,
                    'type' => 'group',
                    'name' => __('recruiting.chat.name', ['title' => $locked->job->title]),
                    'description' => __('recruiting.chat.description'),
                ]);
                $locked->forceFill(['conversation_id' => $conversation->id])->save();
                $created = true;
            }

            $conversation->users()->syncWithoutDetaching([
                $locked->user_id => ['joined_at' => now()],
                $actor->id => ['joined_at' => now()],
            ]);

            ClubAuditLog::record($locked->job->club, $actor, 'club.recruiting.chat_opened', $locked, [
                'job_id' => $locked->organization_job_id,
                'conversation_id' => $conversation->id,
                'created' => $created,
            ]);

            if ($created) {
                AppNotification::sendLocalized(
                    $locked->user_id,
                    'recruiting.chat_opened',
                    'recruiting.notifications.chat_title',
                    'recruiting.notifications.chat_body',
                    ['title' => $locked->job->title],
                    [
                        'conversation_id' => $conversation->id,
                        'url' => route('auth.conversations.index', ['conversation' => $conversation->id]),
                        'mobile_url' => 'airmius://chat/'.$conversation->id,
                    ],
                );
            }

            return $conversation->fresh(['users:id']);
        });
    }

    public function erase(User $actor, OrganizationJobInterest $interest): void
    {
        DB::transaction(function () use ($actor, $interest) {
            $locked = OrganizationJobInterest::query()
                ->with('job.club')
                ->lockForUpdate()
                ->findOrFail($interest->id);
            $this->authorizeJob($actor, $locked->job, ClubPermissions::RECRUITING_DELETE);

            ClubAuditLog::record($locked->job->club, $actor, 'club.recruiting.application_erased', $locked, [
                'job_id' => $locked->organization_job_id,
                'status' => $locked->status,
            ]);
            $locked->delete();
        });
    }

    public function authorizeJob(
        User $user,
        OrganizationJob $job,
        string $permission = ClubPermissions::RECRUITING_VIEW,
    ): void {
        if ($this->isGlobalManager($user)) {
            return;
        }

        $job->loadMissing('club');
        $permissions = $job->club ? ClubPermissions::effectiveFor($job->club, $user) : [];
        if (empty($permissions[ClubPermissions::RECRUITING_VIEW]) || empty($permissions[$permission])) {
            throw new AuthorizationException;
        }
    }

    /** @return array{status: ?string, job_id: ?int, q: string} */
    public function normalizeFilters(array $filters): array
    {
        $status = $filters['status'] ?? null;
        $jobId = filter_var($filters['job_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : null,
            'job_id' => $jobId === false ? null : $jobId,
            'q' => mb_substr(trim((string) ($filters['q'] ?? '')), 0, 120),
        ];
    }

    private function authorizeOpen(User $user): void
    {
        if (! $this->canOpen($user)) {
            throw new AuthorizationException;
        }
    }

    private function interestQuery(User $user): Builder
    {
        return OrganizationJobInterest::query()->whereHas('job', function (Builder $query) use ($user) {
            $this->applyJobScope($query, $user);
        });
    }

    private function jobQuery(User $user): Builder
    {
        $query = OrganizationJob::query();
        $this->applyJobScope($query, $user);

        return $query;
    }

    private function applyJobScope(Builder $query, User $user): void
    {
        if (! $this->isGlobalManager($user)) {
            $query->whereIn('club_id', $this->clubIdsForPermission($user, ClubPermissions::RECRUITING_VIEW));
        }
    }

    private function clubIdsForPermission(User $user, string $permission): Collection
    {
        return Club::query()
            ->where(fn (Builder $query) => $query
                ->where('owner_id', $user->id)
                ->orWhereHas('users', fn (Builder $users) => $users->where('users.id', $user->id)))
            ->get()
            ->filter(fn (Club $club) => ClubPermissions::allows($club, $user, $permission))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    private function isGlobalManager(User $user): bool
    {
        return $user->hasAnyRole(Roles::FULL_ACCESS)
            || $user->can('system.manage');
    }

    /** @return array<string, mixed> */
    private function applicationData(OrganizationJobInterest $interest, User $actor): array
    {
        $club = $interest->job?->club;
        $capabilities = $this->recruitingCapabilities($actor, $club);
        $canEdit = $capabilities['edit'];
        $canContact = $capabilities['contact'];
        $canDelete = $capabilities['delete'];
        $actorInConversation = $interest->conversation
            ? $interest->conversation->users->contains('id', $actor->id)
            : false;

        return [
            'id' => $interest->id,
            'job_id' => $interest->organization_job_id,
            'job' => $interest->job ? [
                'id' => $interest->job->id,
                'title' => $interest->job->title,
                'type' => $interest->job->type,
                'is_published' => $interest->job->is_published,
                'club' => $interest->job->club?->only(['id', 'name']),
                'sport' => $interest->job->sport?->only(['id', 'name', 'slug']),
                'minimum_experience_level' => $interest->job->minimum_experience_level,
            ] : null,
            'name' => $interest->name,
            'email' => $interest->email,
            'phone' => $interest->phone,
            'message' => $interest->message,
            'status' => $interest->status,
            'allowed_statuses' => $canEdit ? $this->allowedTransitions($interest->status) : [$interest->status],
            'internal_note' => $interest->internal_note,
            'can_edit' => (bool) $canEdit,
            'can_contact' => (bool) $canContact,
            'can_delete' => (bool) $canDelete,
            'profile_match' => $this->matchExplanation->forInterest($interest),
            'allow_in_app_contact' => (bool) $interest->allow_in_app_contact,
            'can_open_chat' => (bool) $interest->user_id
                && (bool) $interest->allow_in_app_contact
                && $interest->status !== 'rejected'
                && (bool) $canContact,
            'conversation_id' => $actorInConversation ? $interest->conversation_id : null,
            'membership_handoff' => in_array($interest->status, ['offered', 'hired'], true) && $interest->user_id
                ? [
                    'club_id' => $interest->job?->club_id,
                    'web_url' => route('auth.clubs.show', [
                        'club' => $interest->job?->club_id,
                        'apply_membership' => 1,
                        'recruiting_interest_id' => $interest->id,
                    ]),
                    'api_path' => '/api/v1/clubs/'.$interest->job?->club_id,
                ]
                : null,
            'submitted_at' => $interest->created_at?->toIso8601String(),
            'status_changed_at' => $interest->status_changed_at?->toIso8601String(),
            'status_changed_by' => $interest->statusChangedBy?->only(['id', 'name']),
            'retention_expires_at' => $interest->retention_expires_at?->toIso8601String(),
        ];
    }

    /** @return array{edit: bool, contact: bool, delete: bool} */
    private function recruitingCapabilities(User $actor, ?Club $club): array
    {
        if ($this->isGlobalManager($actor)) {
            return ['edit' => true, 'contact' => true, 'delete' => true];
        }

        if (! $club) {
            return ['edit' => false, 'contact' => false, 'delete' => false];
        }

        $key = $actor->id.':'.$club->id;
        if (! array_key_exists($key, $this->capabilityCache)) {
            $effective = ClubPermissions::effectiveFor($club, $actor);
            $this->capabilityCache[$key] = [
                'edit' => (bool) ($effective[ClubPermissions::RECRUITING_EDIT] ?? false),
                'contact' => (bool) ($effective[ClubPermissions::RECRUITING_CONTACT] ?? false),
                'delete' => (bool) ($effective[ClubPermissions::RECRUITING_DELETE] ?? false),
            ];
        }

        return $this->capabilityCache[$key];
    }

    /** @return array<int, string> */
    private function allowedTransitions(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [$status];
    }

    private function notifyCandidateStatus(OrganizationJobInterest $interest): void
    {
        if (! in_array($interest->status, ['offered', 'hired'], true)) {
            AppNotification::sendLocalized(
                $interest->user,
                'recruiting.status_changed',
                'recruiting.notifications.status_title',
                'recruiting.notifications.status_body',
                [
                    'title' => $interest->job->title,
                    'club' => $interest->job->club->name,
                    'status' => AppNotification::translatedReplacement('recruiting.statuses.'.$interest->status, $interest->status),
                ],
                [
                    'job_id' => $interest->organization_job_id,
                    'application_id' => $interest->id,
                    'status' => $interest->status,
                    'url' => route('guest.jobs', ['job_id' => $interest->organization_job_id]),
                ],
            );

            return;
        }
        $titleKey = $interest->status === 'hired'
            ? 'recruiting.notifications.hired_title'
            : 'recruiting.notifications.offer_title';
        $bodyKey = $interest->status === 'hired'
            ? 'recruiting.notifications.hired_body'
            : 'recruiting.notifications.offer_body';

        AppNotification::sendLocalized(
            $interest->user,
            'recruiting.'.$interest->status,
            $titleKey,
            $bodyKey,
            ['title' => $interest->job->title, 'club' => $interest->job->club->name],
            [
                'job_id' => $interest->organization_job_id,
                'application_id' => $interest->id,
                'club_id' => $interest->job->club_id,
                'url' => route('auth.clubs.show', [
                    'club' => $interest->job->club_id,
                    'apply_membership' => 1,
                    'recruiting_interest_id' => $interest->id,
                ]),
                'mobile_url' => 'airmius://clubs/'.$interest->job->club_id,
            ],
        );
    }
}
