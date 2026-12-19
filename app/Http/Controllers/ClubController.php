<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\ClubPermissionDelegation;
use App\Models\ClubRoleAssignment;
use App\Models\OrganizationJob;
use App\Models\Sponsor;
use App\Models\Sport;
use App\Models\User;
use App\Services\ClubProfilePayloadService;
use App\Services\ClubService;
use App\Services\MediaOptimizer;
use App\Services\PlanFeatureService;
use App\Support\AppNotification;
use App\Support\ClubActiveMembership;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use App\Support\ClubProfilePermissions;
use App\Support\ClubRoles;
use App\Support\UploadStorage;
use App\Support\Validation\ClubProfileRules;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ClubController extends Controller
{
    use AuthorizesRequests;

    public const MEMBER_ROLES = ClubRoles::ALL;

    public function __construct(
        private ClubService $service,
        private MediaOptimizer $mediaOptimizer,
        private ClubProfilePayloadService $clubProfiles,
        private PlanFeatureService $planFeatures,
    ) {}

    public function index()
    {
        $this->authorize('viewAny', Club::class);

        $user = auth()->user();
        $clubs = Club::query()
            ->linkedToUser($user)
            ->with([
                // Member contact details are private by default. Managers receive
                // the email field below only because they need it for club work.
                'users:id,name,profile_photo_path',
                'teams' => fn ($query) => $query
                    ->whereHas('users', fn ($userQuery) => $userQuery->where('users.id', $user->id))
                    ->withCount('users')
                    ->with('users:id,name'),
            ])
            ->get()
            ->each(function (Club $club) use ($user): void {
                $canManage = $user->can('update', $club);
                $club->setAttribute('can_manage', $canManage);
                $club->setAttribute('has_member_card', ClubActiveMembership::allows($club, (int) $user->id));

                if ($canManage) {
                    $club->load(['users' => fn ($query) => $query->select(
                        'users.id', 'users.name', 'users.email', 'users.profile_photo_path'
                    )]);
                }
                ClubProfilePayloadService::limitTeamWorkspace($club, $user);
            });

        return Inertia::render('Auth/Dashboard/Teams/Index', [
            'clubs' => $clubs,
            'clubRoles' => self::MEMBER_ROLES,
            'sports' => Sport::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'category']),
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Club::class);

        try {
            $validated = $request->validate(ClubProfileRules::store());
        } catch (ValidationException $exception) {
            if (ClubProfileRules::isNameTaken(is_string($request->input('name')) ? $request->input('name') : null)) {
                throw ValidationException::withMessages([
                    ...$exception->errors(),
                    'club_name_taken' => ['1'],
                ]);
            }

            throw $exception;
        }

        $club = $this->service->create(auth()->user(), $validated);

        session(['club_id' => $club->id]);

        return back()->with('success', 'Verein registriert. Der Antrag wartet jetzt auf Prüfung.');
    }

    public function show(Request $request, Club $club)
    {
        $this->authorize('view', $club);

        $payload = $this->clubProfiles->forViewer($club, $request->user());
        $payload['sports'] = Sport::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'category']);

        $user = $request->user();
        $canViewRecruiting = ClubPermissions::allows($club, $user, ClubPermissions::RECRUITING_VIEW);
        $canEditJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_EDIT);
        $canPublishJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_PUBLISH);
        $canDeleteJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_DELETE);
        $jobs = $club->jobs()->latest()->get();
        if (! $canViewRecruiting && ! $canEditJobs && ! $canPublishJobs && ! $canDeleteJobs) {
            $hasMembership = $user ? ClubActiveMembership::allows($club, $user, allowTeamMembership: false) : false;
            $jobs = $jobs->filter(fn (OrganizationJob $job) => $job->is_published
                && ($job->audience === OrganizationJob::AUDIENCE_PUBLIC
                    || ($job->audience === OrganizationJob::AUDIENCE_MEMBERS && $hasMembership)))->values();
        }
        $payload['clubJobsWorkspace'] = [
            'id' => $club->id,
            'name' => $club->name,
            'jobs' => $jobs->values(),
            'can_view_recruiting' => $canViewRecruiting,
            'can_manage_jobs' => $canViewRecruiting,
            'can_edit_jobs' => $canEditJobs,
            'can_publish_jobs' => $canPublishJobs,
            'can_delete_jobs' => $canDeleteJobs,
        ];

        return Inertia::render(
            'Auth/Dashboard/Clubs/Profile',
            $payload,
        );
    }

    public function administration(Request $request, Club $club)
    {
        $this->authorize('view', $club);

        $payload = $this->clubProfiles->forViewer($club, $request->user());
        $viewer = $payload['viewer'] ?? [];
        $hasAccess = (bool) (
            ($viewer['can_manage'] ?? false)
            || ($viewer['can_view_metadata'] ?? false)
            || ($viewer['can_view_finance'] ?? false)
            || ($viewer['is_member'] ?? false)
        );
        abort_unless($hasAccess, 403);

        $canManageAccess = (bool) ($viewer['can_manage'] ?? false);
        $canViewFinance = (bool) ($viewer['can_view_finance'] ?? false);
        $canViewAuditLogs = $canManageAccess || $canViewFinance;
        $payload['administrationMembers'] = $canManageAccess
            ? $this->administrationMembersPayload($club)
            : [];
        $payload['canViewAuditLogs'] = $canViewAuditLogs;
        $payload['auditLogs'] = $canViewAuditLogs
            ? ClubAuditLog::forClub($club, includeFinance: $canViewFinance)
            : [];

        $payload['sports'] = Sport::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'category']);

        $user = $request->user();
        $canViewRecruiting = ClubPermissions::allows($club, $user, ClubPermissions::RECRUITING_VIEW);
        $canEditJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_EDIT);
        $canPublishJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_PUBLISH);
        $canDeleteJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_DELETE);
        $jobs = $club->jobs()->latest()->get();
        if (! $canViewRecruiting && ! $canEditJobs && ! $canPublishJobs && ! $canDeleteJobs) {
            $hasMembership = $user ? ClubActiveMembership::allows($club, $user, allowTeamMembership: false) : false;
            $jobs = $jobs->filter(fn (OrganizationJob $job) => $job->is_published
                && ($job->audience === OrganizationJob::AUDIENCE_PUBLIC
                    || ($job->audience === OrganizationJob::AUDIENCE_MEMBERS && $hasMembership)))->values();
        }
        $payload['clubJobsWorkspace'] = [
            'id' => $club->id,
            'name' => $club->name,
            'jobs' => $jobs->values(),
            'can_view_recruiting' => $canViewRecruiting,
            'can_manage_jobs' => $canViewRecruiting,
            'can_edit_jobs' => $canEditJobs,
            'can_publish_jobs' => $canPublishJobs,
            'can_delete_jobs' => $canDeleteJobs,
        ];

        return Inertia::render(
            'Auth/Dashboard/Clubs/Administration',
            $payload,
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function administrationMembersPayload(Club $club): array
    {
        $roleAssignmentsByUser = Schema::hasTable('club_role_assignments') && Schema::hasTable('club_role_definitions')
            ? ClubRoleAssignment::query()
                ->where('club_id', $club->id)
                ->with('roleDefinition')
                ->orderBy('id')
                ->get()
                ->filter(fn (ClubRoleAssignment $assignment) => $assignment->roleDefinition !== null && $assignment->roleDefinition->is_active)
                ->groupBy('user_id')
            : collect();

        $activeDelegationsByUser = Schema::hasTable('club_permission_delegations')
            ? ClubPermissionDelegation::query()
                ->where('club_id', $club->id)
                ->active()
                ->select('grantee_user_id', DB::raw('COUNT(*) as aggregate'))
                ->groupBy('grantee_user_id')
                ->pluck('aggregate', 'grantee_user_id')
            : collect();

        return $club->users()
            ->select('users.id', 'users.name', 'users.email', 'users.profile_photo_path')
            ->orderBy('users.name')
            ->get()
            ->map(function (User $member) use ($club, $roleAssignmentsByUser, $activeDelegationsByUser) {
                $assignedRoles = ($roleAssignmentsByUser->get($member->id) ?? collect())
                    ->map(fn (ClubRoleAssignment $assignment) => [
                        'id' => (int) $assignment->club_role_definition_id,
                        'name' => (string) $assignment->roleDefinition->name,
                        'scope_type' => (string) ($assignment->scope_type ?? 'club'),
                        'scope_id' => $assignment->scope_id ? (int) $assignment->scope_id : null,
                    ])
                    ->unique(fn (array $role) => $role['id'].':'.$role['scope_type'].':'.($role['scope_id'] ?? 'club'))
                    ->values()
                    ->all();

                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'profile_photo_url' => $member->profile_photo_url,
                    'profile_photo_thumb' => $member->profile_photo_thumb,
                    'club_role' => $member->pivot->role ?? 'member',
                    'is_owner' => (int) $club->owner_id === (int) $member->id,
                    'assigned_roles' => $assignedRoles,
                    'active_delegations_count' => (int) ($activeDelegationsByUser->get($member->id) ?? 0),
                ];
            })
            ->values()
            ->all();
    }

    public function update(Request $request, Club $club)
    {
        ClubProfilePermissions::authorizeUpdate($club, $request->user(), array_keys($request->all()));

        $this->service->update($club, $request->validate(ClubProfileRules::update($club)), $request->user());

        return back()->with('success', 'Club aktualisiert');
    }

    public function storeSponsor(Request $request, Club $club)
    {
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::SPONSORS_EDIT), 403);
        $this->planFeatures->ensureAllows($club, 'sponsors');

        $club->sponsors()->create($this->sponsorData($request) + [
            'scope' => 'club',
        ]);

        return back()->with('success', 'Sponsor erstellt.');
    }

    public function updateSponsor(Request $request, Club $club, Sponsor $sponsor)
    {
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::SPONSORS_EDIT), 403);
        abort_unless((int) $sponsor->club_id === (int) $club->id, 404);
        $this->planFeatures->ensureAllows($club, 'sponsors');

        $sponsor->update($this->sponsorData($request) + [
            'scope' => 'club',
            'club_id' => $club->id,
        ]);

        return back()->with('success', 'Sponsor aktualisiert.');
    }

    public function destroySponsor(Request $request, Club $club, Sponsor $sponsor)
    {
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::SPONSORS_DELETE), 403);
        abort_unless((int) $sponsor->club_id === (int) $club->id, 404);
        $this->planFeatures->ensureAllows($club, 'sponsors');

        $sponsor->delete();

        return back()->with('success', 'Sponsor gelöscht.');
    }

    private function sponsorData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'logo_light' => ['nullable', 'string', 'max:2048'],
            'logo_dark' => ['nullable', 'string', 'max:2048'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        $fallbackLogo = ($data['logo_light'] ?? null) ?: ($data['logo_dark'] ?? null);

        return [
            ...$data,
            'logo' => $fallbackLogo,
            'logo_light' => ($data['logo_light'] ?? null) ?: $fallbackLogo,
            'logo_dark' => ($data['logo_dark'] ?? null) ?: $fallbackLogo,
        ];
    }

    public function updateMember(Request $request, Club $club, User $user)
    {
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::MEMBERS_ROLES), 403);

        abort_unless($club->users()->where('users.id', $user->id)->exists(), 404);

        $data = $request->validate([
            'role' => ['nullable', Rule::in(self::MEMBER_ROLES)],
            'roles' => ['nullable', 'array'],
            'roles.*' => [Rule::in(self::MEMBER_ROLES)],
        ]);

        $currentMembership = $club->users()->where('users.id', $user->id)->first()?->pivot;
        $previousRole = $currentMembership
            ? ClubRoles::primary(ClubRoles::normalize($currentMembership->role, $currentMembership->roles ?? []))
            : null;

        $roles = ClubRoles::normalize($data['role'] ?? null, $data['roles'] ?? []);
        $primaryRole = ClubRoles::primary($roles);

        abort_if(in_array('owner', $roles, true) && (int) $club->owner_id !== (int) $request->user()->id, 403);

        abort_if(
            $club->owner_id === $user->id && ! in_array('owner', $roles, true),
            422,
            'Der aktuelle Owner kann nicht direkt herabgestuft werden. Weise zuerst einem anderen Mitglied die Rolle Owner zu.'
        );

        DB::transaction(function () use ($club, $user, $roles, $primaryRole) {
            $previousOwner = null;

            if (in_array('owner', $roles, true)) {
                $previousOwnerId = $club->owner_id;

                $club->forceFill(['owner_id' => $user->id])->save();

                if ($previousOwnerId && $previousOwnerId !== $user->id) {
                    $club->users()->updateExistingPivot($previousOwnerId, [
                        'role' => 'admin',
                        'roles' => ['admin'],
                    ]);
                    $previousOwner = User::find($previousOwnerId);
                }
            }

            $club->users()->updateExistingPivot($user->id, [
                'role' => $primaryRole,
                'roles' => $roles,
            ]);

            if (in_array('owner', $roles, true)) {
                $this->service->assignClubOwnerRole($user);

                if ($previousOwner) {
                    $this->service->refreshClubOwnerRole($previousOwner);
                }
            }
        });

        if ($previousRole !== $primaryRole) {
            $previousRoleLabel = filled($previousRole)
                ? (ClubRoles::LABELS[$previousRole] ?? $previousRole)
                : __('organization.roles.unknown');

            AppNotification::sendLocalized(
                $user,
                'club.member.role_updated',
                'organization.notifications.club_role_title',
                'organization.notifications.club_role_body',
                [
                    'club' => $club->name,
                    'previous' => filled($previousRole)
                        ? AppNotification::translatedReplacement('organization.roles.club.'.$previousRole, $previousRoleLabel)
                        : AppNotification::translatedReplacement('organization.roles.unknown', $previousRoleLabel),
                    'next' => AppNotification::translatedReplacement(
                        'organization.roles.club.'.$primaryRole,
                        ClubRoles::LABELS[$primaryRole] ?? $primaryRole,
                    ),
                ],
                [
                    'url' => route('auth.club-memberships.index'),
                    'club_id' => $club->id,
                    'previous_role' => $previousRole,
                    'role' => $primaryRole,
                    'roles' => $roles,
                ],
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'club_id' => $club->id,
                    'user_id' => $user->id,
                    'role' => $primaryRole,
                    'roles' => $roles,
                ],
            ]);
        }

        return back()->with('success', 'Vereinsrolle aktualisiert.');
    }

    public function updateImages(Request $request, Club $club)
    {
        ClubProfilePermissions::authorizeBranding($club, $request->user());

        $data = $request->validate([
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        abort_unless($request->hasFile('logo') || $request->hasFile('cover_image'), 422);

        $updates = [];

        if ($request->hasFile('logo')) {
            if ($club->logo) {
                Storage::disk(UploadStorage::disk())->delete($club->logo);
            }

            $updates['logo'] = $this->mediaOptimizer->store($request->file('logo'), 'clubs/'.$club->id.'/profile')['path'];
        }

        if ($request->hasFile('cover_image')) {
            if ($club->cover_image) {
                Storage::disk(UploadStorage::disk())->delete($club->cover_image);
            }

            $updates['cover_image'] = $this->mediaOptimizer->store($request->file('cover_image'), 'clubs/'.$club->id.'/profile')['path'];
        }

        $club->update($updates);
        ClubAuditLog::record($club, $request->user(), 'club.branding.updated', $club, [
            'changed_fields' => array_keys($updates),
        ]);

        return back()->with('success', 'Vereinsbilder aktualisiert.');
    }

    public function destroy(Request $request, Club $club)
    {
        $this->authorize('delete', $club);

        $data = $request->validate([
            'confirmation' => ['required', 'string', 'max:100'],
            'code' => ['required', 'digits:6'],
        ]);
        app(\App\Services\ClubDeletionService::class)->request($club, $request->user(), $data['confirmation'], $data['code']);

        return back()->with('success', __('club_deletion.requested_title'));
    }
}
