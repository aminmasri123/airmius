<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\OrganizationJob;
use App\Models\Sport;
use App\Models\Team;
use App\Models\TeamJoinRequest;
use App\Models\User;
use App\Services\ClubOnboardingService;
use App\Services\PlanFeatureService;
use App\Support\BillingOverview;
use App\Support\ClubActiveMembership;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use App\Support\ClubRoles;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class ClubCockpitController extends Controller
{
    public function __construct(
        private PlanFeatureService $planFeatures,
        private ClubOnboardingService $onboarding,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $hasFullClubAccess = $user->hasAnyRole(Roles::FULL_ACCESS);
        $taskWorkspace = in_array($request->query('panel'), ['tasks', 'calendar'], true);

        $clubModels = Club::query()
            ->when(! $hasFullClubAccess, function ($query) use ($user) {
                $query->where(fn ($clubs) => $clubs
                    ->where('owner_id', $user->id)
                    ->orWhereHas('users', fn ($members) => $members->where('users.id', $user->id)));
            })
            ->with(['currentSubscription.plan'])
            ->withCount(['users', 'teams', 'externalMembers', 'posts'])
            ->orderBy('name')
            ->get()
            ->filter(fn (Club $club) => ClubPermissions::allows($club, $user, ClubPermissions::COCKPIT_VIEW)
                || ($taskWorkspace && $this->isActiveMember($club, $user)))
            ->values();
        abort_unless(
            $clubModels->isNotEmpty()
                || $user->hasAnyRole(Roles::CLUB_ADMIN)
                || $user->can('org.manage'),
            403,
        );
        $onboarding = $this->onboarding->forClubs($clubModels);
        $clubs = $clubModels
            ->map(fn (Club $club) => $this->clubSummary(
                $club,
                $onboarding->get((int) $club->id, []),
                ClubPermissions::allows($club, $user, ClubPermissions::COCKPIT_VIEW),
            ))
            ->values();

        return Inertia::render('Auth/Dashboard/ClubCockpit/Index', [
            'clubs' => $clubs,
            'sports' => Sport::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'category']),
        ]);
    }

    public static function userCanView(User $user): bool
    {
        if ($user->hasAnyRole(array_merge(Roles::FULL_ACCESS, Roles::CLUB_ADMIN)) || $user->can('org.manage')) {
            return true;
        }

        return Club::query()
            ->where(fn ($clubs) => $clubs
                ->where('owner_id', $user->id)
                ->orWhereHas('users', fn ($members) => $members->where('users.id', $user->id)))
            ->get()
            ->contains(fn (Club $club) => ClubPermissions::allows($club, $user, ClubPermissions::COCKPIT_VIEW));
    }

    private function isActiveMember(Club $club, User $user): bool
    {
        return Club::query()
            ->linkedToUser($user)
            ->whereKey($club->id)
            ->exists();
    }

    private function clubSummary(Club $club, array $onboarding, bool $managementView = true): array
    {
        if (! $managementView) {
            return [
                'id' => $club->id,
                'can_delete' => false,
                'can_view_finance' => false,
                'can_manage_candidates' => false,
                'can_manage_advertising' => false,
                'can_request_website' => false,
                'name' => $club->name,
                'plan' => [
                    'name' => null,
                    'slug' => null,
                    'member_limit' => null,
                    'team_limit' => null,
                    'storage_gb' => null,
                ],
                'locked' => false,
                'capabilities' => [],
                'role_coverage' => [],
                'governance' => [],
                'onboarding' => [],
                'stats' => [
                    'members' => 0,
                    'member_limit' => null,
                    'teams' => 0,
                    'team_limit' => null,
                    'posts' => 0,
                    'storage_bytes' => 0,
                    'storage_gb' => null,
                    'open_invoice_amount' => 0,
                    'open_invoice_count' => 0,
                    'overdue_invoice_count' => 0,
                    'pending_requests' => 0,
                    'sepa_missing' => 0,
                    'upcoming_events' => 0,
                ],
                'upcoming_events' => [],
                'recent_audit_logs' => [],
                'actions' => [],
            ];
        }

        $teamIds = Team::query()
            ->where('club_id', $club->id)
            ->pluck('id');
        $openInvoices = Invoice::query()
            ->where('club_id', $club->id)
            ->whereIn('status', BillingOverview::OPEN_STATUSES)
            ->get(['id', 'amount', 'status', 'due_date']);
        $openInvoices->loadSum('settledPayments', 'amount');
        $overdueInvoices = $openInvoices
            ->filter(fn (Invoice $invoice) => $invoice->due_date && $invoice->due_date->isPast());
        $pendingTeamRequests = $teamIds->isEmpty()
            ? 0
            : TeamJoinRequest::query()
                ->whereIn('team_id', $teamIds)
                ->where('status', 'pending')
                ->count();
        $pendingMembershipRequests = $club->membershipRequests()
            ->where('status', 'pending')
            ->count();
        $eventQuery = Event::query()
            ->where('status', 'scheduled')
            ->where('start_time', '>=', now())
            ->where(function ($query) use ($club, $teamIds) {
                $query->where('club_id', $club->id)
                    ->when($teamIds->isNotEmpty(), fn ($query) => $query->orWhereIn('team_id', $teamIds));
            });
        $upcomingCount = $eventQuery->count();
        $upcomingEvents = $eventQuery->orderBy('start_time')
            ->limit(3)
            ->get(['id', 'title', 'type', 'start_time', 'location_name', 'location_city']);
        $storageBytes = (int) $club->files()->sum('size');
        $memberUsage = (int) $club->users_count + (int) $club->external_members_count;
        $sepaMissing = (int) DB::table('club_user')
            ->where('club_id', $club->id)
            ->where('membership_status', 'active')
            ->where(function ($query) {
                $query->where('contribution_amount', '>', 0)
                    ->where(function ($missing) {
                        $missing->whereNull('sepa_iban')
                            ->orWhere('sepa_iban', '')
                            ->orWhere('sepa_mandate_active', false);
                    });
            })
            ->count();
        $capabilities = $this->planFeatures->capabilities($club);
        $plan = $club->subscriptionPlan();
        $roleCoverage = $this->roleCoverage($club);
        $governance = $this->governance(
            $club,
            $roleCoverage,
            $openInvoices->count(),
            $overdueInvoices->count(),
            $sepaMissing,
            $pendingMembershipRequests + $pendingTeamRequests,
        );

        return [
            'id' => $club->id,
            'can_delete' => (int) $club->owner_id === (int) request()->user()->id,
            'can_manage_members' => ClubPermissions::allows($club, request()->user(), ClubPermissions::MEMBERS_MANAGE),
            'can_add_member' => ClubPermissions::allows($club, request()->user(), ClubPermissions::MEMBERS_EDIT)
                && ($capabilities['external_members'] || $capabilities['member_invitations']),
            'can_view_finance' => ClubPermissions::allowsAnyScope($club, request()->user(), ClubPermissions::FINANCE_VIEW),
            'can_manage_candidates' => ClubPermissions::editableBy($club, request()->user())
                || ClubPermissions::allows($club, request()->user(), ClubPermissions::MEMBERS_MANAGE),
            'can_manage_advertising' => ClubPermissions::allows($club, request()->user(), ClubPermissions::ADVERTISING_EDIT),
            'can_request_website' => ClubPermissions::allows($club, request()->user(), ClubPermissions::WEBSITE_REQUEST_CREATE),
            'jobs_workspace' => $this->jobsWorkspacePayload($club, request()->user()),
            'name' => $club->name,
            'verification_status' => $club->verification_status,
            'is_official' => (bool) $club->is_official,
            'official_club_number' => $club->official_club_number,
            'requested_official_club_number' => $club->requested_official_club_number,
            'verification_notes' => $club->verification_notes,
            'plan' => [
                'name' => $plan?->name,
                'slug' => $plan?->slug,
                'member_limit' => $plan?->member_limit,
                'team_limit' => $plan?->team_limit,
                'storage_gb' => $plan?->storage_gb,
            ],
            'locked' => ! ($capabilities['club_cockpit'] ?? false),
            'capabilities' => $capabilities,
            'can_open_shop' => $club->canOpenShop(request()->user()),
            'subscription_term' => $club->subscriptionTermFor(request()->user()),
            'can_book_shop' => ! $capabilities['club_commerce'] && ClubPermissions::allows($club, request()->user(), ClubPermissions::SUBSCRIPTIONS_EDIT),
            'role_coverage' => $roleCoverage,
            'governance' => $governance,
            'onboarding' => $onboarding,
            'stats' => [
                'members' => $memberUsage,
                'member_limit' => $plan?->member_limit,
                'teams' => (int) $club->teams_count,
                'team_limit' => $plan?->team_limit,
                'posts' => (int) $club->posts_count,
                'storage_bytes' => $storageBytes,
                'storage_gb' => $plan?->storage_gb,
                'open_invoice_amount' => (float) ($openInvoices->sum(fn (Invoice $invoice) => $invoice->outstandingCents()) / 100),
                'open_invoice_count' => $openInvoices->count(),
                'overdue_invoice_count' => $overdueInvoices->count(),
                'pending_requests' => $pendingMembershipRequests + $pendingTeamRequests,
                'sepa_missing' => $sepaMissing,
                'upcoming_events' => $upcomingCount,
            ],
            'upcoming_events' => $upcomingEvents->map(fn (Event $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'type' => $event->type,
                'start_time' => $event->start_time,
                'location' => trim(collect([$event->location_name, $event->location_city])->filter()->implode(', ')),
            ])->values(),
            'recent_audit_logs' => ClubAuditLog::forClub(
                $club,
                limit: 8,
                includeFinance: ClubPermissions::allowsAnyScope($club, request()->user(), ClubPermissions::FINANCE_VIEW),
            ),
            'approval_inbox' => $this->approvalInbox($club, request()->user()),
            'actions' => $this->actions($club, $pendingMembershipRequests, $pendingTeamRequests, $openInvoices->count(), $sepaMissing, $upcomingCount),
        ];
    }

    private function approvalInbox(Club $club, ?User $user): array
    {
        if (! $user) {
            return ['items' => [], 'total' => 0];
        }

        $items = [];

        if (ClubPermissions::allowsAnyInventoryScope($club, $user, ClubPermissions::INVENTORY_APPROVE) && Schema::hasTable('club_inventory_loans')) {
            $count = DB::table('club_inventory_loans')
                ->where('club_id', $club->id)
                ->where('status', 'pending')
                ->count();
            $items[] = [
                'key' => 'inventory_loans',
                'label' => __('Ausleihanfragen'),
                'count' => $count,
                'href' => route('auth.club-inventory.index', ['club' => $club->id, 'tab' => 'loans']),
            ];
        }

        if (ClubPermissions::allowsAnyInventoryScope($club, $user, ClubPermissions::INVENTORY_EDIT) && Schema::hasTable('club_inventory_maintenance_records')) {
            $count = DB::table('club_inventory_maintenance_records')
                ->where('club_id', $club->id)
                ->whereIn('status', ['open', 'in_progress'])
                ->count();
            $items[] = [
                'key' => 'maintenance',
                'label' => __('Offene Schäden & Wartungen'),
                'count' => $count,
                'href' => route('auth.club-inventory.index', ['club' => $club->id, 'tab' => 'maintenance']),
            ];
        }

        if (ClubPermissions::allowsAnyScope($club, $user, ClubPermissions::FINANCE_APPROVE) && Schema::hasTable('club_procurement_requests')) {
            $count = DB::table('club_procurement_requests')
                ->where('club_id', $club->id)
                ->where('status', 'submitted')
                ->count();
            $items[] = [
                'key' => 'procurements',
                'label' => __('Beschaffungsanträge'),
                'count' => $count,
                'href' => route('auth.clubs.administration', $club->id).'?tab=finance',
            ];
        }

        if (ClubPermissions::allowsAnyScope($club, $user, ClubPermissions::MEMBERS_EDIT) && Schema::hasTable('club_service_hour_records')) {
            $count = DB::table('club_service_hour_records')
                ->where('club_id', $club->id)
                ->where('status', 'pending')
                ->count();
            $items[] = [
                'key' => 'service_hours',
                'label' => __('Offene Dienststunden'),
                'count' => $count,
                'href' => route('auth.clubs.administration', $club->id).'?tab=members',
            ];
        }

        return [
            'items' => $items,
            'total' => collect($items)->sum('count'),
        ];
    }

    private function roleCoverage(Club $club): array
    {
        $members = DB::table('club_user')
            ->where('club_id', $club->id)
            ->get(['user_id', 'role', 'roles', 'membership_status']);

        $elevatedMembers = $members->filter(function ($member) {
            $roles = ClubRoles::normalize($member->role, $this->decodePivotRoles($member->roles));

            return collect($roles)->intersect(ClubRoles::ELEVATED)->isNotEmpty();
        });

        return [
            'members_count' => $members->count(),
            'active_members_count' => $members
                ->where('membership_status', 'active')
                ->where('user_id', '!=', $club->owner_id)
                ->count(),
            'elevated_count' => $elevatedMembers->count(),
            'has_owner' => $elevatedMembers->contains(fn ($member) => in_array('owner', ClubRoles::normalize($member->role, $this->decodePivotRoles($member->roles)), true)),
            'has_admin' => $elevatedMembers->contains(fn ($member) => in_array('admin', ClubRoles::normalize($member->role, $this->decodePivotRoles($member->roles)), true)),
        ];
    }

    private function governance(Club $club, array $roleCoverage, int $openInvoices, int $overdueInvoices, int $sepaMissing, int $pendingRequests): array
    {
        $privacyOpen = (bool) $club->is_listed
            || (bool) $club->teams_are_listed
            || (bool) $club->members_can_post_to_club
            || (bool) $club->members_can_post_to_teams;

        $signals = [
            [
                'key' => 'verification',
                'state' => $club->verification_status === 'verified' ? 'strong' : ($club->verification_status === 'rejected' ? 'risk' : 'watch'),
            ],
            [
                'key' => 'roles',
                'state' => ((int) ($roleCoverage['elevated_count'] ?? 0)) >= 2 ? 'strong' : (((int) ($roleCoverage['elevated_count'] ?? 0)) === 1 ? 'watch' : 'risk'),
            ],
            [
                'key' => 'billing',
                'state' => $overdueInvoices > 0 ? 'risk' : ($openInvoices > 0 ? 'watch' : 'strong'),
            ],
            [
                'key' => 'sepa',
                'state' => $sepaMissing > 0 ? 'risk' : 'strong',
            ],
            [
                'key' => 'privacy',
                'state' => $privacyOpen ? 'watch' : 'strong',
            ],
            [
                'key' => 'requests',
                'state' => $pendingRequests > 0 ? 'watch' : 'strong',
            ],
        ];

        $stateScores = ['strong' => 90, 'watch' => 67, 'risk' => 25];
        $score = (int) round(collect($signals)->avg(fn (array $signal) => $stateScores[$signal['state']] ?? 50));

        return [
            'version' => '2026-06-03.club_governance.v1',
            'score' => $score,
            'level' => $score >= 80 ? 'strong' : ($score >= 50 ? 'watch' : 'risk'),
            'signals' => $signals,
            'tasks' => collect($signals)
                ->filter(fn (array $signal) => $signal['state'] !== 'strong')
                ->map(fn (array $signal) => [
                    'key' => $signal['key'],
                    'state' => $signal['state'],
                    'label_key' => 'clubs.governance.tasks.'.$signal['key'],
                ])
                ->values(),
        ];
    }

    private function decodePivotRoles(mixed $roles): array
    {
        if (is_array($roles)) {
            return $roles;
        }

        if (! is_string($roles) || trim($roles) === '') {
            return [];
        }

        $decoded = json_decode($roles, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function actions(Club $club, int $membershipRequests, int $teamRequests, int $openInvoices, int $sepaMissing, int $upcomingEvents): array
    {
        return [
            [
                'key' => 'requests',
                'count' => $membershipRequests + $teamRequests,
                'href' => route('auth.club-memberships.index', ['club_id' => $club->id, 'tab' => 'requests']),
                'icon' => 'las la-user-check',
            ],
            [
                'key' => 'billing',
                'count' => $openInvoices,
                'href' => route('auth.club-memberships.index', ['club_id' => $club->id, 'tab' => 'invoices']),
                'icon' => 'las la-file-invoice-dollar',
            ],
            [
                'key' => 'sepa',
                'count' => $sepaMissing,
                'href' => route('auth.club-memberships.index', ['club_id' => $club->id, 'tab' => 'members']),
                'icon' => 'las la-university',
            ],
            [
                'key' => 'structure',
                'count' => (int) $club->teams_count,
                'href' => route('auth.teams.index', ['club_id' => $club->id]),
                'icon' => 'las la-sitemap',
            ],
            [
                'key' => 'events',
                'count' => $upcomingEvents,
                'href' => route('auth.club-cockpit.index', ['club_id' => $club->id, 'panel' => 'calendar']),
                'icon' => 'las la-calendar-check',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function jobsWorkspacePayload(Club $club, User $user): array
    {
        $canViewRecruiting = ClubPermissions::allows($club, $user, ClubPermissions::RECRUITING_VIEW);
        $canEditJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_EDIT);
        $canPublishJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_PUBLISH);
        $canDeleteJobs = ClubPermissions::allows($club, $user, ClubPermissions::JOBS_DELETE);
        $jobs = $club->jobs()->latest()->get();

        if (! $canViewRecruiting && ! $canEditJobs && ! $canPublishJobs && ! $canDeleteJobs) {
            $hasMembership = ClubActiveMembership::allows($club, $user, allowTeamMembership: false);
            $jobs = $jobs->filter(fn (OrganizationJob $job) => $job->is_published
                && ($job->audience === OrganizationJob::AUDIENCE_PUBLIC
                    || ($job->audience === OrganizationJob::AUDIENCE_MEMBERS && $hasMembership)))->values();
        }

        return [
            'id' => $club->id,
            'name' => $club->name,
            'jobs' => $jobs->values(),
            'can_view_recruiting' => $canViewRecruiting,
            'can_manage_jobs' => $canViewRecruiting,
            'can_edit_jobs' => $canEditJobs,
            'can_publish_jobs' => $canPublishJobs,
            'can_delete_jobs' => $canDeleteJobs,
        ];
    }
}
