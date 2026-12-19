<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\VerifiesSearchActor;
use App\Http\Resources\Api\V1\TeamResource;
use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\Conversation;
use App\Models\Invoice;
use App\Models\OrganizationJob;
use App\Models\Post;
use App\Models\Sport;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\TeamJoinRequest;
use App\Models\TeamRoleOffer;
use App\Models\User;
use App\Models\UserBadge;
use App\Notifications\ExternalTeamInvitation;
use App\Services\ClubProfilePayloadService;
use App\Services\GamificationService;
use App\Services\MediaOptimizer;
use App\Services\PlanFeatureService;
use App\Services\TeamRoleOfferService;
use App\Services\TeamTrainingAttendance;
use App\Support\AppNotification;
use App\Support\ClubActiveMembership;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use App\Support\TeamRoles;
use App\Support\UploadStorage;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class TeamController extends Controller
{
    use AuthorizesRequests;
    use VerifiesSearchActor;

    public const CLUB_MEMBER_ROLES = ['owner', 'admin', 'manager', 'member'];

    public function __construct(
        private MediaOptimizer $mediaOptimizer,
        private PlanFeatureService $planFeatures,
        private GamificationService $gamification,
    ) {}

    public function index()
    {
        $this->authorize('viewAny', Team::class);

        // Existing partnership notifications used this URL before the club review page existed.
        if (request('section') === 'sponsors' && request()->integer('club_id') > 0) {
            return redirect()->route('auth.club-sponsor-partnerships.index', ['club' => request()->integer('club_id')]);
        }

        $user = auth()->user();
        $filters = request()->only(['search', 'sport_type', 'location']);
        $clubs = Team::restrictWorkspaceClubs(Club::query(), $user)
            ->where(function ($query) use ($user) {
                $query->whereHas('users', fn ($userQuery) => $userQuery->where('users.id', $user->id))
                    ->orWhereHas('teams.users', fn ($userQuery) => $userQuery->where('users.id', $user->id));
            })
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'like', "%{$search}%"))
            ->when($filters['sport_type'] ?? null, fn ($query, $sport) => $query->where(function ($query) use ($sport, $user) {
                $query->where('sport_type', 'like', "%{$sport}%")
                    ->orWhereHas('teams', fn ($teamQuery) => $teamQuery
                        ->whereHas('users', fn ($userQuery) => $userQuery->where('users.id', $user->id))
                        ->where('sport_type', 'like', "%{$sport}%"));
            }))
            ->when($filters['location'] ?? null, fn ($query, $location) => $query->where(function ($query) use ($location) {
                $query->where('city', 'like', "%{$location}%")
                    ->orWhere('postal_code', 'like', "%{$location}%")
                    ->orWhere('country', 'like', "%{$location}%");
            }))
            ->orderBy('name')
            ->with([
                'users:id,name,email,profile_photo_path',
                'externalMembers' => fn ($query) => $query
                    ->whereNull('linked_user_id')
                    ->whereNull('membership_ended_at')
                    ->where(function ($statusQuery) {
                        $statusQuery->whereNull('membership_status')
                            ->orWhere('membership_status', '!=', 'former');
                    })
                    ->orderBy('name')
                    ->select(['id', 'club_id', 'name', 'email', 'membership_status', 'invitation_status']),
                'sponsors' => fn ($query) => $query->latest('id'),
                'jobs' => fn ($query) => $query->with('sport:id,name,slug')->latest('id'),
                'yearPeriods' => fn ($query) => $query
                    ->where('type', 'sport')
                    ->orderByDesc('starts_on'),
                'departments:id,club_id,name',
                'teams' => fn ($query) => $query
                    ->withCount(['users', 'externalMembers'])
                    ->with([
                        'users:id,name',
                        'externalMembers:id,club_id,name,email,membership_status,invitation_status',
                        'sportYearPeriod',
                        'joinRequests' => fn ($query) => $query
                            ->where('status', 'pending')
                            ->with('user:id,name,email'),
                    ]),
            ])
            ->get()
            ->each(function (Club $club) use ($user) {
                $club->setAttribute('has_member_card', ClubActiveMembership::allows($club, $user));
                $club->setAttribute('can_manage', $user->can('update', $club));
                $club->setAttribute('can_view_communication', $club->users->contains(fn (User $member) =>
                    $member->is($user) && in_array($member->pivot?->membership_status, [null, 'active'], true))
                    || collect([
                        ClubPermissions::ANNOUNCEMENTS_EDIT, ClubPermissions::ANNOUNCEMENTS_PUBLISH,
                        ClubPermissions::ANNOUNCEMENTS_DELETE, ClubPermissions::SURVEYS_EDIT,
                        ClubPermissions::SURVEYS_CLOSE, ClubPermissions::SURVEYS_DELETE,
                    ])->contains(fn ($permission) => ClubPermissions::allowsAnyScope($club, $user, $permission)));
                $club->setAttribute('can_review_sponsor_partnerships', ClubPermissions::allows($club, $user, ClubPermissions::SPONSORS_EDIT));
                $club->setAttribute('can_view_recruiting', $this->canManageJobsForClub($user, $club));
                $club->setAttribute('can_manage_jobs', $club->getAttribute('can_view_recruiting'));
                $club->setAttribute('can_edit_jobs', ClubPermissions::allows($club, $user, ClubPermissions::JOBS_EDIT));
                $club->setAttribute('can_publish_jobs', ClubPermissions::allows($club, $user, ClubPermissions::JOBS_PUBLISH));
                $club->setAttribute('can_delete_jobs', ClubPermissions::allows($club, $user, ClubPermissions::JOBS_DELETE));
                if (! $club->can_view_recruiting && ! $club->can_edit_jobs && ! $club->can_publish_jobs && ! $club->can_delete_jobs) {
                    $hasMembership = ClubActiveMembership::allows($club, $user, allowTeamMembership: false);
                    $club->setRelation('jobs', $club->jobs->filter(fn (OrganizationJob $job) => $job->is_published
                        && ($job->audience === OrganizationJob::AUDIENCE_PUBLIC
                            || ($job->audience === OrganizationJob::AUDIENCE_MEMBERS && $hasMembership)))->values());
                }
                $canCreateTeamsGlobally = ClubPermissions::allows($club, $user, ClubPermissions::TEAMS_EDIT);
                $teamCreationDepartments = $club->departments
                    ->filter(fn ($department) => $canCreateTeamsGlobally
                        || ClubPermissions::allowsInScope(
                            $club,
                            $user,
                            ClubPermissions::TEAMS_EDIT,
                            'department',
                            (int) $department->id,
                        ))
                    ->map->only(['id', 'name'])
                    ->values();
                $club->setAttribute('can_edit_teams', $canCreateTeamsGlobally || $teamCreationDepartments->isNotEmpty());
                $club->setAttribute('can_create_teams_globally', $canCreateTeamsGlobally);
                $club->setAttribute('team_creation_departments', $teamCreationDepartments);
                $club->setAttribute('can_delete', (int) $club->owner_id === (int) $user->id);
                $club->setAttribute('subscription_capabilities', $this->planFeatures->capabilities($club));
                $club->setRelation('sponsors', $club->sponsors->map(fn ($sponsor) => [
                    'id' => $sponsor->id,
                    'name' => $sponsor->name,
                    'contact_name' => $sponsor->contact_name,
                    'email' => $sponsor->email,
                    'website' => $sponsor->website,
                    'logo' => $sponsor->logo,
                    'logo_light' => $sponsor->logo_light,
                    'logo_dark' => $sponsor->logo_dark,
                    'logo_url' => UploadStorage::url($sponsor->logo),
                    'logo_light_url' => UploadStorage::url($sponsor->logo_light ?: $sponsor->logo),
                    'logo_dark_url' => UploadStorage::url($sponsor->logo_dark ?: $sponsor->logo_light ?: $sponsor->logo),
                    'amount' => $sponsor->amount,
                    'starts_at' => $sponsor->starts_at?->toDateString(),
                    'ends_at' => $sponsor->ends_at?->toDateString(),
                ]));
                $isClubMember = $club->users->contains('id', $user->id);
                $canSeeClubTeams = $isClubMember;
                $teams = $club->can_manage || $canSeeClubTeams
                    ? $club->teams
                    : $club->teams->filter(fn (Team $team) => $team->users->contains('id', $user->id))->values();

                $canJoinClubTeams = $canSeeClubTeams && ! ClubActiveMembership::hasPendingRemoval($club, $user->id);
                $teams->each(function (Team $team) use ($user, $canJoinClubTeams) {
                    $viewerIsMember = $team->users->contains('id', $user->id);
                    $pendingJoinRequest = $team->joinRequests->firstWhere('user_id', $user->id);
                    $canHandleJoinRequests = $user->can('manageMembers', $team);
                    $team->setAttribute('can_manage_members', $canHandleJoinRequests);
                    $team->setAttribute('can_view_competition_insights',
                        ClubPermissions::allowsForTeam($team, $user, ClubPermissions::TRAINER_COCKPIT_VIEW)
                        || (! ClubPermissions::explicitlyDenies($team->club, $user, ClubPermissions::TRAINER_COCKPIT_VIEW)
                            && ($user->can('update', $team)
                                || TeamRoles::hasAnyRole($team, $user, TeamRoles::TEAM_LEADERSHIP_ROLES))));

                    $team->setAttribute('role_offers', app(TeamRoleOfferService::class)->visible($team, $user));
                    $team->setAttribute('can_update_member_roles', $user->can('updateMemberRole', $team));
                    $team->setAttribute('can_manage', $user->can('update', $team));
                    $team->setAttribute('can_remove_members', $this->canRemoveTeamMembers($user, $team));
                    $team->setAttribute('can_delete', $user->can('delete', $team));
                    $team->setAttribute('viewer_is_member', $viewerIsMember);
                    $team->setAttribute('viewer_pending_join_request_id', $pendingJoinRequest?->id);
                    $team->setAttribute('join_mode', $team->join_mode ?: Team::JOIN_MODE_INHERIT_CLUB);
                    $team->setAttribute('effective_join_mode', $team->effectiveJoinMode());
                    $team->setAttribute('allows_direct_join', $team->allowsDirectJoin());
                    $team->setAttribute('can_request_join', $canJoinClubTeams && ! $viewerIsMember && ! $pendingJoinRequest);
                    $team->setAttribute('pending_join_requests', $canHandleJoinRequests
                        ? $team->joinRequests
                            ->map(fn (TeamJoinRequest $joinRequest) => [
                                'id' => $joinRequest->id,
                                'created_at' => $joinRequest->created_at,
                                'user' => $joinRequest->user,
                            ])
                            ->values()
                        : collect());
                    // Send the permission-filtered list only, without the original applicants.
                    $team->unsetRelation('joinRequests');
                });
                $club->setRelation('teams', $teams);
                ClubProfilePayloadService::limitTeamWorkspace($club, $user);
            });
        $receivedInvitations = TeamInvitation::query()
            ->where('recipient_id', $user->id)
            ->where('status', 'pending')
            ->with(['team.club:id,name', 'inviter:id,name'])
            ->latest('id')
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'id' => $invitation->id,
                'role' => $invitation->role,
                'created_at' => $invitation->created_at,
                'team' => [
                    'id' => $invitation->team?->id,
                    'name' => $invitation->team?->name,
                    'sport_type' => $invitation->team?->sport_type,
                    'club' => $invitation->team?->club,
                ],
                'inviter' => $invitation->inviter,
            ]);

        return Inertia::render('Auth/Dashboard/Teams/Index', [
            'clubs' => $clubs,
            'receivedInvitations' => $receivedInvitations,
            'teamRoles' => Team::ROLES,
            'clubRoles' => self::CLUB_MEMBER_ROLES,
            'filters' => $filters,
            'startClubOnboarding' => request()->boolean('create_club'),
            'sports' => Sport::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'category']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'club_id' => ['required', 'exists:clubs,id'],
            'name' => ['required', 'string', 'max:255'],
            'sport_type' => ['nullable', 'string', 'max:120'],
            'join_mode' => ['sometimes', 'nullable', 'string', Rule::in(Team::JOIN_MODES)],
            'club_department_id' => ['nullable', Rule::exists('club_departments', 'id')->where('club_id', $request->integer('club_id'))],
            'sport_year_period_id' => ['sometimes', 'nullable', 'integer', Rule::exists('club_year_periods', 'id')->where(fn ($query) => $query
                ->where('club_id', $request->integer('club_id'))
                ->where('type', 'sport'))],
        ]);

        $club = Club::findOrFail($data['club_id']);

        $user = $request->user();

        $existingTeam = Team::query()
            ->with('club')
            ->where('club_id', $club->id)
            ->where('name', $data['name'])
            ->first();
        $this->authorizeTeamStoreTarget($club, $user, $data, $existingTeam);

        if (! $existingTeam) {
            $this->planFeatures->ensureCanCreateTeam($club);
        }

        $team = DB::transaction(function () use ($club, $data, $user, $existingTeam) {
            $team = $existingTeam ?: Team::query()->create([
                'club_id' => $club->id,
                'name' => $data['name'],
                'sport_type' => $data['sport_type'] ?? 'fussball',
                'join_mode' => $data['join_mode'] ?? Team::JOIN_MODE_INHERIT_CLUB,
                'club_department_id' => $data['club_department_id'] ?? null,
                'sport_year_period_id' => $data['sport_year_period_id'] ?? null,
            ]);

            if ($existingTeam) {
                $team->update([
                    'sport_type' => $data['sport_type'] ?? $team->sport_type,
                    'join_mode' => $data['join_mode'] ?? $team->join_mode ?? Team::JOIN_MODE_INHERIT_CLUB,
                    'club_department_id' => $data['club_department_id'] ?? $team->club_department_id,
                    'sport_year_period_id' => array_key_exists('sport_year_period_id', $data)
                        ? $data['sport_year_period_id']
                        : $team->sport_year_period_id,
                ]);
            }

            $team->users()->syncWithoutDetaching([
                $user->id => ['role' => 'Coach'],
            ]);

            $this->syncTeamChatMembers($team, [$user->id]);

            return $team;
        });

        $this->gamification->grantToTeam($user, $team, 'team_member_joined', $team, [
            'member_id' => $user->id,
            'role' => 'Coach',
        ]);

        return back()->with('success', __('organization.team.created'));
    }

    public function update(Request $request, Team $team)
    {
        $this->authorize('update', $team);

        $previousName = $team->name;
        $previousSportType = $team->sport_type;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sport_type' => ['nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'visibility' => ['sometimes', 'string', Rule::in(Team::VISIBILITIES)],
            'join_mode' => ['sometimes', 'string', Rule::in(Team::JOIN_MODES)],
            'sport_year_period_id' => ['sometimes', 'nullable', 'integer', Rule::exists('club_year_periods', 'id')->where(fn ($query) => $query
                ->where('club_id', $team->club_id)
                ->where('type', 'sport'))],
        ]);

        $team->update([
            'name' => $data['name'],
            'sport_type' => $data['sport_type'] ?? $team->sport_type,
            'description' => array_key_exists('description', $data)
                ? ($data['description'] !== null ? trim($data['description']) : null)
                : $team->description,
            'visibility' => $data['visibility'] ?? $team->visibility ?? Team::VISIBILITY_CLUB,
            'join_mode' => $data['join_mode'] ?? $team->join_mode ?? Team::JOIN_MODE_INHERIT_CLUB,
            'sport_year_period_id' => array_key_exists('sport_year_period_id', $data)
                ? $data['sport_year_period_id']
                : $team->sport_year_period_id,
        ]);

        if ($team->wasChanged(['name', 'sport_type'])) {
            $this->notifyTeamProfileUpdated($team->fresh(['users', 'club']), $request->user(), $previousName, $previousSportType);
        }

        if ($team->wasChanged('sport_year_period_id')) {
            ClubAuditLog::record($team->club, $request->user(), 'club.sport_year.team_assigned', $team, [
                'team_id' => $team->id,
                'sport_year_period_id' => $team->sport_year_period_id,
            ]);
        }

        return back()->with('success', __('organization.team.updated'));
    }

    public function show(Request $request, Team $team)
    {
        $this->authorize('viewProfile', $team);

        $viewer = $request->user();
        $hasInternalAccess = $team->hasInternalAccess($viewer);
        $isMember = $hasInternalAccess && $team->users()->where('users.id', $viewer->id)->exists();
        $hasPendingJoinRequest = $hasInternalAccess && $team->joinRequests()
            ->where('user_id', $viewer->id)
            ->where('status', 'pending')
            ->exists();
        $canManage = $hasInternalAccess && $viewer->can('update', $team);
        $canViewPlanning = $hasInternalAccess && (
            ClubPermissions::allowsForTeam($team, $viewer, ClubPermissions::EVENTS_EDIT)
            || ClubPermissions::allowsForTeam($team, $viewer, ClubPermissions::EVENTS_MANAGE)
            || ClubPermissions::allowsForTeam($team, $viewer, ClubPermissions::TRAINING_PLANS_EDIT)
            || ClubPermissions::allowsForTeam($team, $viewer, ClubPermissions::TRAINER_COCKPIT_VIEW)
        );
        $canRequestJoin = $hasInternalAccess
            && ! $isMember
            && ! $hasPendingJoinRequest
            && $team->club
            && $team->club->users()->where('users.id', $viewer->id)->exists()
            && ! ClubActiveMembership::hasPendingRemoval($team->club, $viewer->id);

        $team->loadCount($hasInternalAccess ? ['users', 'externalMembers', 'events', 'files'] : ['users', 'externalMembers']);
        $relations = [
            'club:id,name,logo,cover_image',
            'sportYearPeriod',
        ];
        if ($hasInternalAccess) {
            $relations['users'] = fn ($query) => $query
                ->select('users.id', 'name', 'profile_photo_path')
                ->orderBy('name');
            $relations['externalMembers'] = fn ($query) => $query
                ->select('club_external_members.id', 'club_id', 'name', 'email', 'membership_status', 'invitation_status')
                ->orderBy('name');
        }
        $team->load($relations);

        $posts = Post::query()
            ->where('team_id', $team->id)
            ->where('moderation_status', '!=', 'removed')
            ->where(function ($query) use ($viewer, $isMember, $hasInternalAccess) {
                $query->where('visibility', 'public');
                if ($hasInternalAccess) {
                    $query->orWhere('user_id', $viewer->id)
                        ->when($isMember, fn ($query) => $query->orWhere('visibility', 'team'));
                }
            })
            ->with(['user:id,name,profile_photo_path', 'club:id,name'])
            ->withCount([
                'comments' => fn ($query) => $query->where('moderation_status', 'approved'),
                'likes',
            ])
            ->latest('id')
            ->limit(8)
            ->get();

        $sportYearPeriods = $canManage && $team->club
            ? $team->club->yearPeriods()
                ->where('type', 'sport')
                ->orderByDesc('starts_on')
                ->get(['id', 'name', 'starts_on', 'ends_on'])
                ->map(fn ($period) => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'starts_on' => $period->starts_on?->toDateString(),
                    'ends_on' => $period->ends_on?->toDateString(),
                ])
                ->values()
            : [];

        $sports = $canManage
            ? Sport::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'category'])
            : [];

        $clubTeams = $hasInternalAccess && $team->club
            ? $team->club->teams()
                ->where('id', '!=', $team->id)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Team $clubTeam) => [
                    'id' => $clubTeam->id,
                    'name' => $clubTeam->name,
                ])
                ->values()
            : [];

        $pendingTransferRequests = $hasInternalAccess
            ? \App\Models\TeamTransferRequest::query()
                ->where('status', 'pending')
                ->where(fn ($query) => $query
                    ->where('source_team_id', $team->id)
                    ->orWhere('target_team_id', $team->id))
                ->with(['user:id,name', 'sourceTeam:id,name', 'targetTeam:id,name'])
                ->latest('id')
                ->get()
                ->map(fn (\App\Models\TeamTransferRequest $transfer) => [
                    'id' => $transfer->id,
                    'user_id' => $transfer->user_id,
                    'user_name' => $transfer->user?->name,
                    'source_team_id' => $transfer->source_team_id,
                    'source_team_name' => $transfer->sourceTeam?->name,
                    'target_team_id' => $transfer->target_team_id,
                    'target_team_name' => $transfer->targetTeam?->name,
                    'role' => $transfer->role,
                    'effective_on' => $transfer->effective_on?->toDateString(),
                    'requested_by' => $transfer->requested_by,
                    'can_decide' => $canManage
                        && (int) $transfer->target_team_id === (int) $team->id
                        && (int) $transfer->requested_by !== (int) $viewer->id,
                ])
                ->values()
            : [];

        return Inertia::render('Auth/Dashboard/Teams/Profile', [
            'teamProfile' => [
                'id' => $team->id,
                'name' => $team->name,
                'sport_type' => $team->sport_type,
                'description' => $team->description,
                'visibility' => $team->visibility ?? Team::VISIBILITY_CLUB,
                'join_mode' => $team->join_mode ?? Team::JOIN_MODE_INHERIT_CLUB,
                'effective_join_mode' => $team->effectiveJoinMode(),
                'allows_direct_join' => $team->allowsDirectJoin(),
                'sport_year_period_id' => $team->sport_year_period_id,
                'sport_year_period' => $team->sportYearPeriod ? [
                    'id' => $team->sportYearPeriod->id,
                    'name' => $team->sportYearPeriod->name,
                    'starts_on' => $team->sportYearPeriod->starts_on?->toDateString(),
                    'ends_on' => $team->sportYearPeriod->ends_on?->toDateString(),
                ] : null,
                'logo' => $team->logo,
                'cover_image' => $team->cover_image,
                'club' => $team->club,
                'users_count' => (int) $team->users_count + (int) ($team->external_members_count ?? 0),
                'events_count' => $hasInternalAccess ? $team->events_count : null,
                'files_count' => $hasInternalAccess ? $team->files_count : null,
                'members' => $hasInternalAccess ? $team->users : [],
                'external_members' => $hasInternalAccess ? $team->externalMembers : [],
                'club_teams' => $clubTeams,
                'pending_transfer_requests' => $pendingTransferRequests,
                'blocking_dependencies' => $canManage ? $team->blockingDependencySummary() : [],
                'role_offers' => $hasInternalAccess ? app(TeamRoleOfferService::class)->visible($team, $viewer) : [],
                'gamification' => $this->gamification->summaryFor($team, 'team'),
                'attendance_stats' => $hasInternalAccess && TeamTrainingAttendance::visibleTo($viewer, $team)
                    ? TeamTrainingAttendance::summary($team)
                    : null,
                'badges' => UserBadge::query()
                    ->where('awardable_type', Team::class)
                    ->where('awardable_id', $team->id)
                    ->with('badge:id,key,name,description,icon')
                    ->latest('id')
                    ->limit(12)
                    ->get()
                    ->pluck('badge')
                    ->values(),
            ],
            'posts' => $posts,
            'sports' => $sports,
            'sportYearPeriods' => $sportYearPeriods,
            'viewer' => [
                'is_member' => $isMember,
                'has_internal_access' => $hasInternalAccess,
                'is_public_view' => ! $hasInternalAccess,
                'has_pending_join_request' => $hasPendingJoinRequest,
                'can_request_join' => $canRequestJoin,
                'allows_direct_join' => $team->allowsDirectJoin(),
                'can_manage' => $canManage,
                'can_view_planning' => $canViewPlanning,
                'can_view_finance' => $hasInternalAccess && ClubPermissions::allowsForTeam($team, $viewer, ClubPermissions::FINANCE_VIEW),
            ],
        ]);
    }

    public function attendanceStats(Request $request, Team $team)
    {
        $this->authorize('view', $team);
        abort_unless(TeamTrainingAttendance::visibleTo($request->user(), $team), 403);

        $data = $request->validate(['days' => ['sometimes', 'integer', 'in:7,30,90,365']]);

        return response()->json([
            'data' => TeamTrainingAttendance::summary($team, $data['days'] ?? null),
        ]);
    }

    public function updateImages(Request $request, Team $team)
    {
        $this->authorize('update', $team);

        $data = $request->validate([
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        abort_unless($request->hasFile('logo') || $request->hasFile('cover_image'), 422);

        $updates = [];

        if ($request->hasFile('logo')) {
            if ($team->logo) {
                Storage::disk(UploadStorage::disk())->delete($team->logo);
            }

            $updates['logo'] = $this->mediaOptimizer->store($request->file('logo'), 'teams/'.$team->id.'/profile')['path'];
        }

        if ($request->hasFile('cover_image')) {
            if ($team->cover_image) {
                Storage::disk(UploadStorage::disk())->delete($team->cover_image);
            }

            $updates['cover_image'] = $this->mediaOptimizer->store($request->file('cover_image'), 'teams/'.$team->id.'/profile')['path'];
        }

        $team->update($updates);

        return back()->with('success', __('organization.team.images_updated'));
    }

    public function destroy(Team $team)
    {
        $this->authorize('delete', $team);

        if ($team->hasBlockingDependencies()) {
            throw ValidationException::withMessages(['team' => __('team_workspace.linked_records')]);
        }

        $team->delete();

        return back()->with('success', __('organization.team.deleted'));
    }

    public function invite(Request $request, Team $team)
    {
        $this->authorize('manageMembers', $team);

        $data = $request->validate([
            'email' => ['required_without:user_id', 'nullable', 'email', 'max:255'],
            'user_id' => ['nullable', 'exists:users,id'],
            'role' => ['required', Rule::in(Team::ROLES)],
        ]);

        $recipient = ! empty($data['user_id'])
            ? User::findOrFail($data['user_id'])
            : User::where('email', strtolower($data['email']))->first();

        if ($recipient) {
            ClubActiveMembership::assertTeamEntryAllowed($team->club, $recipient->id);
            if ($team->users()->where('users.id', $recipient->id)->exists()) {
                throw ValidationException::withMessages([
                    'email' => __('organization.team.already_member'),
                ]);
            }

            $this->planFeatures->ensureCanSendMemberInvitations($team->club);

            $invitation = TeamInvitation::updateOrCreate(
                ['team_id' => $team->id, 'recipient_id' => $recipient->id],
                [
                    'inviter_id' => $request->user()->id,
                    'email' => $recipient->email,
                    'token' => Str::random(64),
                    'role' => $data['role'],
                    'status' => 'pending',
                    'invited_at' => now(),
                    'responded_at' => null,
                ],
            );

            $coachInvitation = $data['role'] === 'Coach';
            AppNotification::sendLocalized(
                $recipient,
                $coachInvitation ? 'team.trainer_mentioned' : 'team.invite',
                $coachInvitation
                    ? 'organization.notifications.team_coach_invite_title'
                    : 'organization.notifications.team_invite_title',
                $coachInvitation
                    ? 'organization.notifications.team_coach_invite_body'
                    : 'organization.notifications.team_invite_body',
                [
                    'team' => $team->name,
                    'role' => AppNotification::translatedReplacement(
                        'organization.roles.team.'.strtolower($data['role']),
                        TeamRoles::definition($data['role'])['label'] ?? $data['role'],
                    ),
                ],
                [
                    'url' => route('auth.teams.index', ['team_invitation' => $invitation->id]),
                    'team_id' => $team->id,
                    'team_name' => $team->name,
                    'club_id' => $team->club_id,
                    'club_name' => $team->club?->name,
                    'invitation_id' => $invitation->id,
                    'role' => $data['role'],
                    'inviter_id' => $request->user()->id,
                    'inviter_name' => $request->user()->name,
                    'inviter_email' => $request->user()->email,
                ],
            );

            return back()->with('success', __('organization.team.invitation_sent'));
        }

        $email = strtolower($data['email']);
        $this->planFeatures->ensureCanSendMemberInvitations($team->club);

        $invitation = TeamInvitation::updateOrCreate(
            ['team_id' => $team->id, 'email' => $email],
            [
                'inviter_id' => $request->user()->id,
                'recipient_id' => null,
                'token' => Str::random(64),
                'role' => $data['role'],
                'status' => 'pending',
                'invited_at' => null,
                'responded_at' => null,
            ],
        );

        try {
            Notification::route('mail', $email)->notify(new ExternalTeamInvitation($invitation->load('team')));
            $invitation->forceFill(['invited_at' => now()])->save();
        } catch (Throwable $exception) {
            Log::warning('External team invitation mail failed.', [
                'team_id' => $team->id,
                'club_id' => $team->club_id,
                'email' => $email,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email' => __('organization.team.email_invitation_failed'),
            ]);
        }

        return back()->with('success', __('organization.team.email_invitation_sent'));
    }

    public function acceptInvitation(Request $request, TeamInvitation $invitation)
    {
        abort_unless($invitation->recipient_id === $request->user()->id, 403);
        abort_unless($invitation->status === 'pending', 422);
        DB::transaction(function () use ($invitation) {
            ClubActiveMembership::prepareTeamEntry($invitation->team->club, $invitation->recipient_id, allowNewMembership: true);
            $invitation->team->users()->syncWithoutDetaching([
                $invitation->recipient_id => ['role' => $invitation->role],
            ]);

            $this->syncTeamChatMembers($invitation->team, [$invitation->recipient_id]);

            $invitation->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);
        });

        $this->gamification->grantToTeam($request->user(), $invitation->team, 'team_member_joined', $invitation, [
            'member_id' => $request->user()->id,
            'role' => $invitation->role,
        ]);

        $this->markTeamInvitationNotificationResponded($invitation->fresh(['team.club']), $request->user(), 'accepted');
        $this->notifyTeamInvitationResponse($invitation->fresh(['team.club', 'inviter']), $request->user(), 'accepted');

        return back()->with('success', __('organization.team.invitation_accepted'));
    }

    public function declineInvitation(Request $request, TeamInvitation $invitation)
    {
        abort_unless($invitation->recipient_id === $request->user()->id, 403);
        abort_unless($invitation->status === 'pending', 422);

        $invitation->update([
            'status' => 'declined',
            'responded_at' => now(),
        ]);

        $this->markTeamInvitationNotificationResponded($invitation->fresh(['team.club']), $request->user(), 'declined');
        $this->notifyTeamInvitationResponse($invitation->fresh(['team.club', 'inviter']), $request->user(), 'declined');

        return back()->with('success', __('organization.team.invitation_declined'));
    }

    public function acceptInvitationByToken(Request $request, string $token)
    {
        $invitation = TeamInvitation::query()
            ->where('token', $token)
            ->where('status', 'pending')
            ->firstOrFail();

        abort_unless(strtolower((string) $invitation->email) === strtolower($request->user()->email), 403);
        DB::transaction(function () use ($invitation, $request) {
            ClubActiveMembership::prepareTeamEntry($invitation->team->club, $request->user()->id, allowNewMembership: true);
            $invitation->team->users()->syncWithoutDetaching([
                $request->user()->id => ['role' => $invitation->role],
            ]);

            $this->syncTeamChatMembers($invitation->team, [$request->user()->id]);

            $invitation->update([
                'recipient_id' => $request->user()->id,
                'status' => 'accepted',
                'responded_at' => now(),
            ]);
        });

        $this->gamification->grantToTeam($request->user(), $invitation->team, 'team_member_joined', $invitation, [
            'member_id' => $request->user()->id,
            'role' => $invitation->role,
        ]);

        $this->markTeamInvitationNotificationResponded($invitation->fresh(['team.club']), $request->user(), 'accepted');
        $this->notifyTeamInvitationResponse($invitation->fresh(['team.club', 'inviter']), $request->user(), 'accepted');

        return redirect()->route('auth.teams.index')->with('success', __('organization.team.invitation_accepted'));
    }

    public function requestJoin(Request $request, Team $team)
    {
        $this->verifySearchActor($request);
        $this->authorize('view', $team);

        if (! $team->club->users()->where('users.id', $request->user()->id)->exists()) {
            throw ValidationException::withMessages([
                'team' => __('organization.team.club_membership_required'),
            ]);
        }

        ClubActiveMembership::assertTeamEntryAllowed($team->club, $request->user()->id);

        if ($team->users()->where('users.id', $request->user()->id)->exists()) {
            throw ValidationException::withMessages([
                'team' => __('organization.team.already_member'),
            ]);
        }

        if ($team->allowsDirectJoin()) {
            DB::transaction(function () use ($team, $request) {
                ClubActiveMembership::prepareTeamEntry($team->club, $request->user()->id, allowNewMembership: false);
                $team->users()->syncWithoutDetaching([
                    $request->user()->id => ['role' => 'Player'],
                ]);
                $this->syncTeamChatMembers($team, [$request->user()->id]);
                TeamJoinRequest::query()
                    ->where('team_id', $team->id)
                    ->where('user_id', $request->user()->id)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'accepted',
                        'responded_at' => now(),
                    ]);
            });

            $this->gamification->grantToTeam($request->user(), $team, 'team_member_joined', $team, [
                'member_id' => $request->user()->id,
                'role' => 'Player',
            ]);

            $this->notifyTeamManagersLocalized(
                $team,
                'team.member_joined_directly',
                'organization.notifications.team_member_joined_directly_title',
                'organization.notifications.team_member_joined_directly_body',
                ['user' => $request->user()->name, 'team' => $team->name],
                [
                    'url' => route('auth.teams.show', $team),
                    'team_id' => $team->id,
                    'club_id' => $team->club_id,
                    'member_id' => $request->user()->id,
                ],
                $request->user()->id,
            );

            return back()->with('success', __('organization.team.joined_directly'));
        }

        $existingRequest = TeamJoinRequest::query()
            ->where('team_id', $team->id)
            ->where('user_id', $request->user()->id)
            ->first();

        if ($existingRequest?->status === 'pending') {
            throw ValidationException::withMessages([
                'team' => __('organization.team.join_request_pending'),
            ]);
        }

        $joinRequest = TeamJoinRequest::updateOrCreate(
            ['team_id' => $team->id, 'user_id' => $request->user()->id],
            ['status' => 'pending', 'responded_at' => null],
        );

        $this->notifyTeamManagersLocalized(
            $team,
            'team.join_request',
            'organization.notifications.team_join_request_title',
            'organization.notifications.team_join_request_body',
            ['user' => $request->user()->name, 'team' => $team->name],
            [
                'url' => route('auth.teams.index', [
                    'team' => $team->id,
                    'team_join_request' => $joinRequest->id,
                ]),
                'team_id' => $team->id,
                'join_request_id' => $joinRequest->id,
            ],
            $request->user()->id,
        );

        return back()->with('success', __('organization.team.join_request_sent'));
    }

    public function approveJoinRequest(Request $request, TeamJoinRequest $joinRequest)
    {
        $this->authorize('manageMembers', $joinRequest->team);

        if ($joinRequest->status !== 'pending') {
            throw ValidationException::withMessages([
                'join_request' => __('organization.team.join_request_closed'),
            ]);
        }
        abort_if(
            (int) $joinRequest->user_id === (int) $request->user()->id,
            422,
            __('organization.team.join_request_second_person'),
        );

        $data = $request->validate([
            'role' => ['nullable', Rule::in(Team::ROLES)],
        ]);
        DB::transaction(function () use ($joinRequest, $data) {
            ClubActiveMembership::prepareTeamEntry($joinRequest->team->club, $joinRequest->user_id, allowNewMembership: true);
            $joinRequest->team->users()->syncWithoutDetaching([
                $joinRequest->user_id => ['role' => $data['role'] ?? 'Player'],
            ]);

            $this->syncTeamChatMembers($joinRequest->team, [$joinRequest->user_id]);

            $joinRequest->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);
        });

        $this->gamification->grantToTeam($request->user(), $joinRequest->team, 'team_member_joined', $joinRequest, [
            'member_id' => $joinRequest->user_id,
            'role' => $data['role'] ?? 'Player',
        ]);

        AppNotification::sendLocalized(
            $joinRequest->user_id,
            'team.join_request_accepted',
            'organization.notifications.team_join_accepted_title',
            'organization.notifications.team_join_accepted_body',
            ['team' => $joinRequest->team->name],
            [
                'url' => route('auth.teams.show', $joinRequest->team),
                'team_id' => $joinRequest->team_id,
                'club_id' => $joinRequest->team->club_id,
            ],
        );

        if (($data['role'] ?? 'Player') === 'Coach') {
            AppNotification::sendLocalized(
                $joinRequest->user_id,
                'team.trainer_mentioned',
                'organization.notifications.team_coach_joined_title',
                'organization.notifications.team_coach_joined_body',
                ['team' => $joinRequest->team->name],
                [
                    'url' => route('auth.teams.index'),
                    'team_id' => $joinRequest->team_id,
                    'club_id' => $joinRequest->team->club_id,
                ],
            );
        }

        if ($request->expectsJson()) {
            return new TeamResource($joinRequest->team->fresh()->load(['club.users', 'users', 'joinRequests.user'])->loadCount(['users', 'events']));
        }

        return back()->with('success', __('organization.team.join_request_approved'));
    }

    public function declineJoinRequest(Request $request, TeamJoinRequest $joinRequest)
    {
        $this->authorize('manageMembers', $joinRequest->team);

        if ($joinRequest->status !== 'pending') {
            throw ValidationException::withMessages([
                'join_request' => __('organization.team.join_request_closed'),
            ]);
        }

        $joinRequest->update([
            'status' => 'declined',
            'responded_at' => now(),
        ]);

        AppNotification::sendLocalized(
            $joinRequest->user_id,
            'team.join_request_declined',
            'organization.notifications.team_join_declined_title',
            'organization.notifications.team_join_declined_body',
            ['team' => $joinRequest->team->name],
            [
                'url' => route('auth.teams.show', $joinRequest->team),
                'team_id' => $joinRequest->team_id,
                'club_id' => $joinRequest->team->club_id,
            ],
        );

        if ($request->expectsJson()) {
            return new TeamResource($joinRequest->team->fresh()->load(['club.users', 'users', 'joinRequests.user'])->loadCount(['users', 'events']));
        }

        return back()->with('success', __('organization.team.join_request_declined'));
    }

    public function storeMember(Request $request, Team $team)
    {
        $this->authorize('manageMembers', $team);

        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'role' => ['required', Rule::in(Team::ROLES)],
            'send_invitation' => ['sometimes', 'boolean'],
            'invitation_channel' => ['sometimes', 'nullable', Rule::in(['internal', 'email', 'both'])],
        ]);

        if ($data['role'] !== TeamRoles::PLAYER) {
            $this->authorize('updateMemberRole', $team);
        }
        $member = User::findOrFail($data['user_id']);

        if (! $team->club->users()->where('users.id', $member->id)->exists()) {
            throw ValidationException::withMessages([
                'user_id' => __('organization.team.club_member_required'),
            ]);
        }

        if ($team->users()->where('users.id', $member->id)->exists()) {
            throw ValidationException::withMessages([
                'user_id' => __('organization.team.member_already_added'),
            ]);
        }

        if (! empty($data['send_invitation'])) {
            $channel = $data['invitation_channel'] ?: 'internal';
            if (in_array($channel, ['email', 'both'], true) && blank($member->email)) {
                throw ValidationException::withMessages([
                    'user_id' => __('organization.team.email_invitation_failed'),
                ]);
            }

            ClubActiveMembership::assertTeamEntryAllowed($team->club, $member->id);
            $this->planFeatures->ensureCanSendMemberInvitations($team->club);

            $invitation = TeamInvitation::updateOrCreate(
                ['team_id' => $team->id, 'recipient_id' => $member->id],
                [
                    'inviter_id' => $request->user()->id,
                    'email' => $member->email,
                    'token' => Str::random(64),
                    'role' => $data['role'],
                    'status' => 'pending',
                    'invited_at' => now(),
                    'responded_at' => null,
                ],
            );

            if (in_array($channel, ['internal', 'both'], true)) {
                $coachInvitation = $data['role'] === 'Coach';
                AppNotification::sendLocalized(
                    $member,
                    $coachInvitation ? 'team.trainer_mentioned' : 'team.invite',
                    $coachInvitation
                        ? 'organization.notifications.team_coach_invite_title'
                        : 'organization.notifications.team_invite_title',
                    $coachInvitation
                        ? 'organization.notifications.team_coach_invite_body'
                        : 'organization.notifications.team_invite_body',
                    [
                        'team' => $team->name,
                        'role' => AppNotification::translatedReplacement(
                            'organization.roles.team.'.strtolower($data['role']),
                            TeamRoles::definition($data['role'])['label'] ?? $data['role'],
                        ),
                    ],
                    [
                        'url' => route('auth.teams.index', ['team_invitation' => $invitation->id]),
                        'team_id' => $team->id,
                        'team_name' => $team->name,
                        'club_id' => $team->club_id,
                        'club_name' => $team->club?->name,
                        'invitation_id' => $invitation->id,
                        'role' => $data['role'],
                        'inviter_id' => $request->user()->id,
                        'inviter_name' => $request->user()->name,
                        'inviter_email' => $request->user()->email,
                    ],
                );
            }

            if (in_array($channel, ['email', 'both'], true)) {
                try {
                    Notification::route('mail', strtolower($member->email))
                        ->notify(new ExternalTeamInvitation($invitation->load('team')));
                } catch (Throwable $exception) {
                    Log::warning('Team invitation mail for internal member failed.', [
                        'team_id' => $team->id,
                        'club_id' => $team->club_id,
                        'user_id' => $member->id,
                        'exception' => $exception::class,
                        'message' => $exception->getMessage(),
                    ]);

                    throw ValidationException::withMessages([
                        'user_id' => __('organization.team.email_invitation_failed'),
                    ]);
                }
            }

            if ($request->expectsJson()) {
                return response()->json(['invited' => true, 'invitation_id' => $invitation->id]);
            }

            return back()->with('success', __('organization.team.invitation_sent'));
        }

        DB::transaction(function () use ($team, $member, $data) {
            ClubActiveMembership::prepareTeamEntry($team->club, $member->id);
            $team->users()->syncWithoutDetaching([
                $member->id => ['role' => TeamRoles::PLAYER],
            ]);

            $this->syncTeamChatMembers($team, [$member->id]);
            if ($data['role'] !== TeamRoles::PLAYER) {
                app(TeamRoleOfferService::class)->change($team, request()->user(), $member, $data['role']);
            }
        });

        AppNotification::sendLocalized(
            $member,
            'team.member_added',
            'organization.notifications.team_member_added_title',
            'organization.notifications.team_member_added_body',
            ['team' => $team->name],
            [
                'url' => route('auth.teams.show', $team),
                'club_id' => $team->club_id,
                'team_id' => $team->id,
                'role' => $data['role'],
                'added_by' => $request->user()->id,
            ],
        );

        if ($request->expectsJson()) {
            return new TeamResource($team->fresh()->load(['club.users', 'users', 'joinRequests.user'])->loadCount(['users', 'events']));
        }

        return back()->with('success', __('organization.team.member_added'));
    }

    public function storeExternalMember(Request $request, Team $team)
    {
        $this->authorize('manageMembers', $team);

        $data = $request->validate([
            'club_external_member_id' => ['required', 'integer', 'exists:club_external_members,id'],
            'role' => ['sometimes', 'nullable', Rule::in(Team::ROLES)],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(Team::ROLES)],
            'send_invitation' => ['sometimes', 'boolean'],
        ]);

        $targetRoles = isset($data['roles'])
            ? TeamRoles::normalize($data['role'] ?? null, $data['roles'])
            : TeamRoles::normalize($data['role'] ?? TeamRoles::PLAYER, []);
        $primaryRole = TeamRoles::primary($targetRoles);

        $externalMember = ClubExternalMember::query()->findOrFail($data['club_external_member_id']);

        if (
            (int) $externalMember->club_id !== (int) $team->club_id
            || $externalMember->linked_user_id !== null
            || $externalMember->membership_ended_at !== null
            || $externalMember->membership_status === 'former'
        ) {
            throw ValidationException::withMessages([
                'club_external_member_id' => __('organization.team.club_member_required'),
            ]);
        }

        if ($team->externalMembers()->where('club_external_members.id', $externalMember->id)->exists()) {
            throw ValidationException::withMessages([
                'club_external_member_id' => __('organization.team.member_already_added'),
            ]);
        }

        $sendInvitation = ! empty($data['send_invitation']);
        if ($sendInvitation && blank($externalMember->email)) {
            throw ValidationException::withMessages([
                'club_external_member_id' => __('organization.team.email_invitation_failed'),
            ]);
        }

        $team->externalMembers()->syncWithoutDetaching([
            $externalMember->id => [
                'role' => $primaryRole,
                'roles' => json_encode($targetRoles),
            ],
        ]);

        if ($sendInvitation) {
            $email = strtolower(trim((string) $externalMember->email));
            $this->planFeatures->ensureCanSendMemberInvitations($team->club);

            $invitation = TeamInvitation::updateOrCreate(
                ['team_id' => $team->id, 'email' => $email],
                [
                    'inviter_id' => $request->user()->id,
                    'recipient_id' => null,
                    'token' => Str::random(64),
                    'role' => $primaryRole,
                    'status' => 'pending',
                    'invited_at' => null,
                    'responded_at' => null,
                ],
            );

            try {
                Notification::route('mail', $email)->notify(new ExternalTeamInvitation($invitation->load('team')));
                $invitation->forceFill(['invited_at' => now()])->save();
                $externalMember->forceFill([
                    'invitation_status' => 'pending',
                    'invited_at' => now(),
                ])->save();
            } catch (Throwable $exception) {
                Log::warning('External team invitation mail failed.', [
                    'team_id' => $team->id,
                    'club_id' => $team->club_id,
                    'email' => $email,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ]);

                throw ValidationException::withMessages([
                    'club_external_member_id' => __('organization.team.email_invitation_failed'),
                ]);
            }
        }

        if ($request->expectsJson()) {
            return new TeamResource($team->fresh()->load(['club.users', 'users', 'externalMembers', 'joinRequests.user'])->loadCount(['users', 'externalMembers', 'events']));
        }

        return back()->with('success', $sendInvitation ? __('organization.team.email_invitation_sent') : __('organization.team.member_added'));
    }

    public function updateExternalMember(Request $request, Team $team, ClubExternalMember $externalMember)
    {
        $this->authorize('updateMemberRole', $team);

        abort_unless((int) $externalMember->club_id === (int) $team->club_id, 404);
        abort_unless($team->externalMembers()->where('club_external_members.id', $externalMember->id)->exists(), 404);

        $data = $request->validate([
            'role' => ['required_without:roles', 'nullable', Rule::in(Team::ROLES)],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(Team::ROLES)],
        ]);

        $targetRoles = isset($data['roles'])
            ? TeamRoles::normalize($data['role'] ?? null, $data['roles'])
            : TeamRoles::normalize($data['role'], []);
        $primaryRole = TeamRoles::primary($targetRoles);

        $team->externalMembers()->updateExistingPivot($externalMember->id, [
            'role' => $primaryRole,
            'roles' => json_encode($targetRoles),
        ]);

        if ($request->expectsJson()) {
            return new TeamResource($team->fresh()->load(['club.users', 'users', 'externalMembers', 'joinRequests.user'])->loadCount(['users', 'externalMembers', 'events']));
        }

        return back()->with('success', __('team_role_offers.updated_title'));
    }

    public function removeExternalMember(Request $request, Team $team, ClubExternalMember $externalMember)
    {
        $this->authorize('removeMember', $team);

        abort_unless((int) $externalMember->club_id === (int) $team->club_id, 404);
        abort_unless($team->externalMembers()->where('club_external_members.id', $externalMember->id)->exists(), 404);

        $team->externalMembers()->detach($externalMember->id);

        if ($request->expectsJson()) {
            return response()->json(['removed' => true]);
        }

        return back()->with('success', __('organization.team.member_removed'));
    }

    public function inviteExternalMember(Request $request, Team $team, ClubExternalMember $externalMember)
    {
        $this->authorize('manageMembers', $team);

        abort_unless((int) $externalMember->club_id === (int) $team->club_id, 404);
        abort_unless($team->externalMembers()->where('club_external_members.id', $externalMember->id)->exists(), 404);

        if (blank($externalMember->email)) {
            throw ValidationException::withMessages([
                'email' => __('organization.team.email_invitation_failed'),
            ]);
        }

        $email = strtolower(trim((string) $externalMember->email));
        $this->planFeatures->ensureCanSendMemberInvitations($team->club);

        $invitation = TeamInvitation::updateOrCreate(
            ['team_id' => $team->id, 'email' => $email],
            [
                'inviter_id' => $request->user()->id,
                'recipient_id' => null,
                'token' => Str::random(64),
                'role' => TeamRoles::PLAYER,
                'status' => 'pending',
                'invited_at' => null,
                'responded_at' => null,
            ],
        );

        try {
            Notification::route('mail', $email)->notify(new ExternalTeamInvitation($invitation->load('team')));
            $invitation->forceFill(['invited_at' => now()])->save();
            $externalMember->forceFill([
                'invitation_status' => 'pending',
                'invited_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            Log::warning('External team invitation resend failed.', [
                'team_id' => $team->id,
                'club_id' => $team->club_id,
                'email' => $email,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email' => __('organization.team.email_invitation_failed'),
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['invited' => true, 'invitation_id' => $invitation->id]);
        }

        return back()->with('success', __('organization.team.email_invitation_sent'));
    }

    public function sendTeamBroadcastMail(Request $request, Team $team)
    {
        $this->authorize('manageMembers', $team);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'include_internal' => ['sometimes', 'boolean'],
            'include_external' => ['sometimes', 'boolean'],
        ]);

        $includeInternal = array_key_exists('include_internal', $data) ? (bool) $data['include_internal'] : true;
        $includeExternal = array_key_exists('include_external', $data) ? (bool) $data['include_external'] : true;

        $recipients = collect();
        if ($includeInternal) {
            $recipients = $recipients->merge(
                $team->users()
                    ->whereNotNull('users.email')
                    ->pluck('users.email')
            );
        }
        if ($includeExternal) {
            $recipients = $recipients->merge(
                $team->externalMembers()
                    ->whereNull('club_external_members.membership_ended_at')
                    ->whereNotNull('club_external_members.email')
                    ->pluck('club_external_members.email')
            );
        }

        $emails = $recipients
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn ($email) => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values();

        if ($emails->isEmpty()) {
            throw ValidationException::withMessages([
                'recipients' => 'Es wurden keine gültigen E-Mail-Adressen im Kader gefunden.',
            ]);
        }

        $sender = $request->user();
        $subject = '['.$team->name.'] '.trim($data['subject']);
        $body = trim($data['body']);
        $sentCount = 0;

        foreach ($emails as $email) {
            try {
                Mail::raw($body, function ($message) use ($email, $subject, $sender): void {
                    $message->to($email)->subject($subject);
                    if (filled($sender?->email)) {
                        $message->replyTo($sender->email, $sender->name);
                    }
                });
                $sentCount++;
            } catch (Throwable $exception) {
                Log::warning('Team broadcast mail failed for recipient.', [
                    'team_id' => $team->id,
                    'club_id' => $team->club_id,
                    'email' => $email,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        if ($sentCount === 0) {
            throw ValidationException::withMessages([
                'recipients' => 'Die Team-E-Mail konnte nicht versendet werden.',
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['sent_count' => $sentCount]);
        }

        return back()->with('success', "Team-E-Mail wurde an {$sentCount} Empfänger gesendet.");
    }

    public function updateMember(Request $request, Team $team, User $user)
    {
        $this->authorize('updateMemberRole', $team);

        $data = $request->validate([
            'role' => ['required_without:roles', 'nullable', Rule::in(Team::ROLES)],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(Team::ROLES)],
        ]);

        $requestedRoles = isset($data['roles'])
            ? TeamRoles::normalize($data['role'] ?? null, $data['roles'])
            : null;
        $primaryRole = $requestedRoles !== null
            ? TeamRoles::primary($requestedRoles)
            : $data['role'];

        $offer = app(TeamRoleOfferService::class)->change($team, $request->user(), $user, $primaryRole, $requestedRoles);

        if ($request->expectsJson()) {
            return new TeamResource($team->fresh()->load(['club.users', 'users', 'joinRequests.user'])->loadCount(['users', 'events']));
        }

        return back()->with('success', $offer ? __('team_role_offers.sent') : __('team_role_offers.updated_title'));
    }

    public function removeMember(Request $request, Team $team, User $user)
    {
        $isLeavingSelf = $request->user()->id === $user->id;
        $data = $isLeavingSelf
            ? $request->validate([
                'reason' => ['nullable', 'string', 'max:1000'],
            ])
            : [];

        if (! $isLeavingSelf) {
            $this->authorize('removeMember', $team);
        }

        abort_unless($team->users()->where('users.id', $user->id)->exists(), 404);

        if ($isLeavingSelf) {
            $hasOpenDebt = Invoice::query()
                ->where('club_id', $team->club_id)
                ->ownedBy($user)
                ->whereIn('status', ['open', 'overdue'])
                ->exists();

            if ($hasOpenDebt) {
                throw ValidationException::withMessages([
                    'team' => __('organization.team.open_invoices_before_leaving'),
                ]);
            }
        }

        app(TeamRoleOfferService::class)->cancelMembershipInvitations($team, $user);
        TeamRoleOffer::where('team_id', $team->id)->where('recipient_id', $user->id)->where('status', 'pending')->update(['status' => 'cancelled', 'responded_at' => now()]);
        $team->users()->detach($user->id);
        $this->removeTeamChatMember($team, $user->id);

        if ($isLeavingSelf) {
            $this->notifyTeamManagersLocalized(
                $team,
                'team.member_left',
                'organization.notifications.team_member_left_title',
                'organization.notifications.team_member_left_body',
                [
                    'user' => $user->name,
                    'team' => $team->name,
                    'reason' => filled($data['reason'] ?? null) ? "\n\n".$data['reason'] : '',
                ],
                [
                    'url' => route('auth.teams.index'),
                    'club_id' => $team->club_id,
                    'team_id' => $team->id,
                    'user_id' => $user->id,
                ],
                $user->id,
            );
        } else {
            AppNotification::sendLocalized(
                $user,
                'team.member_removed',
                'organization.notifications.team_member_removed_title',
                'organization.notifications.team_member_removed_body',
                ['team' => $team->name],
                [
                    'url' => route('auth.notifications.index'),
                    'club_id' => $team->club_id,
                    'team_id' => $team->id,
                ],
            );
        }

        return back()->with('success', $isLeavingSelf
            ? __('organization.team.left')
            : __('organization.team.member_removed'));
    }

    private function notifyTeamProfileUpdated(Team $team, User $actor, string $previousName, ?string $previousSportType): void
    {
        $team->users
            ->where('id', '!=', $actor->id)
            ->each(fn (User $member) => AppNotification::sendLocalized(
                $member,
                'team.profile_updated',
                'organization.notifications.team_profile_updated_title',
                'organization.notifications.team_profile_updated_body',
                ['user' => $actor->name, 'team' => $team->name, 'changes' => ''],
                [
                    'url' => route('auth.teams.show', $team),
                    'club_id' => $team->club_id,
                    'team_id' => $team->id,
                    'updated_by' => $actor->id,
                    'previous_name' => $previousName,
                    'name' => $team->name,
                    'previous_sport_type' => $previousSportType,
                    'sport_type' => $team->sport_type,
                ],
            ));
    }

    private function notifyTeamInvitationResponse(TeamInvitation $invitation, User $responder, string $status): void
    {
        if (! $invitation->inviter_id || $invitation->inviter_id === $responder->id) {
            return;
        }

        $accepted = $status === 'accepted';
        $teamName = $invitation->team?->name ?? 'Team';

        AppNotification::sendLocalized(
            $invitation->inviter_id,
            'team.invitation.'.$status,
            $accepted
                ? 'organization.notifications.team_invitation_accepted_title'
                : 'organization.notifications.team_invitation_declined_title',
            $accepted
                ? 'organization.notifications.team_invitation_accepted_body'
                : 'organization.notifications.team_invitation_declined_body',
            ['user' => $responder->name, 'team' => $teamName],
            [
                'url' => route('auth.teams.index', ['team' => $invitation->team_id]),
                'team_id' => $invitation->team_id,
                'team_name' => $teamName,
                'club_id' => $invitation->team?->club_id,
                'club_name' => $invitation->team?->club?->name,
                'invitation_id' => $invitation->id,
                'invitation_status' => $status,
                'role' => $invitation->role,
                'responder_id' => $responder->id,
                'responder_name' => $responder->name,
                'responder_email' => $responder->email,
            ],
        );
    }

    private function markTeamInvitationNotificationResponded(TeamInvitation $invitation, User $responder, string $status): void
    {
        $accepted = $status === 'accepted';
        $teamName = $invitation->team?->name ?? 'Team';
        $localized = AppNotification::localizedData(
            $responder,
            $accepted
                ? 'organization.notifications.team_invitation_accepted_title'
                : 'organization.notifications.team_invitation_declined_title',
            $accepted
                ? 'organization.notifications.team_invitation_self_accepted_body'
                : 'organization.notifications.team_invitation_self_declined_body',
            ['team' => $teamName],
        ) ?? [];

        \App\Models\Notification::query()
            ->where('user_id', $responder->id)
            ->where('data->invitation_id', $invitation->id)
            ->get()
            ->each(function (\App\Models\Notification $notification) use ($invitation, $status, $localized, $teamName) {
                $data = $notification->data ?: [];
                $notification->update([
                    'read' => false,
                    'data' => array_merge($data, [
                        ...$localized,
                        'team_id' => $invitation->team_id,
                        'team_name' => $teamName,
                        'club_id' => $invitation->team?->club_id,
                        'club_name' => $invitation->team?->club?->name,
                        'invitation_id' => $invitation->id,
                        'invitation_status' => $status,
                        'role' => $invitation->role,
                        'responded_at' => now()->toJSON(),
                    ]),
                ]);
            });
    }

    private function notifyTeamManagersLocalized(
        Team $team,
        string $type,
        string $titleKey,
        ?string $bodyKey,
        array $replace,
        array $data,
        ?int $exceptUserId = null,
    ): void {
        $team->club->users()
            ->get(['users.id', 'users.language'])
            ->concat($team->users()->get(['users.id', 'users.language']))
            ->unique('id')
            ->when($exceptUserId, fn ($users) => $users->where('id', '!=', $exceptUserId))
            ->filter(fn (User $manager) => $manager->can('manageMembers', $team))
            ->each(fn (User $manager) => AppNotification::sendLocalized(
                $manager,
                $type,
                $titleKey,
                $bodyKey,
                $replace,
                $data,
            ));
    }

    private function canRemoveTeamMembers(User $user, Team $team): bool
    {
        return $user->can('removeMember', $team);
    }

    private function syncTeamChatMembers(Team $team, array $newUserIds = []): void
    {
        $participantIds = $team->users()
            ->pluck('users.id')
            ->merge($newUserIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($participantIds->isEmpty()) {
            return;
        }

        $conversation = Conversation::firstOrCreate(
            ['type' => 'team', 'team_id' => $team->id],
            ['club_id' => $team->club_id],
        );

        if (! $conversation->club_id && $team->club_id) {
            $conversation->update(['club_id' => $team->club_id]);
        }

        $existingIds = $conversation->users()
            ->whereIn('users.id', $participantIds)
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id);

        $missingIds = $participantIds->diff($existingIds)->values();

        if ($missingIds->isEmpty()) {
            return;
        }

        $joinedAt = now();

        $conversation->users()->syncWithoutDetaching(
            $missingIds
                ->mapWithKeys(fn (int $id) => [$id => ['joined_at' => $joinedAt]])
                ->all()
        );
    }

    private function removeTeamChatMember(Team $team, int $userId): void
    {
        Conversation::query()
            ->where('type', 'team')
            ->where('team_id', $team->id)
            ->each(fn (Conversation $conversation) => $conversation->users()->detach($userId));
    }

    private function canManageJobsForClub(User $user, Club $club): bool
    {
        return ClubPermissions::allows($club, $user, ClubPermissions::RECRUITING_VIEW);
    }

    private function authorizeTeamStoreTarget(Club $club, User $user, array $data, ?Team $existingTeam): void
    {
        $canEditGlobally = ClubPermissions::allows($club, $user, ClubPermissions::TEAMS_EDIT);
        $departmentId = filled($data['club_department_id'] ?? null)
            ? (int) $data['club_department_id']
            : null;

        abort_unless(
            $canEditGlobally || ($departmentId && ClubPermissions::allowsInScope(
                $club,
                $user,
                ClubPermissions::TEAMS_EDIT,
                'department',
                $departmentId,
            )),
            403,
        );

        if ($existingTeam) {
            abort_unless(
                $canEditGlobally || ClubPermissions::allowsForTeam(
                    $existingTeam,
                    $user,
                    ClubPermissions::TEAMS_EDIT,
                ),
                403,
            );
        }
    }
}
