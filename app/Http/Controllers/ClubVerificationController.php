<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\ClubNameClaim;
use App\Notifications\ClubVerificationStatusUpdated;
use App\Support\AdminListPages;
use App\Support\AppNotification;
use App\Support\Validation\ClubProfileRules;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ClubVerificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $canManageVerifications = $user->can('system.manage');
        $canReviewNameClaims = $canManageVerifications || $user->can('moderation.manage') || $user->can('admin.moderation.view');

        abort_unless($canReviewNameClaims, 403);

        $input = $request->validate([
            'tab' => ['nullable', 'in:verifications,claims'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'claims_page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'query' => ['nullable', 'string', 'max:120'],
            'verification' => ['nullable', 'in:pending_verification,verified,rejected'],
            'claim_status' => ['nullable', 'in:open,in_review,resolved,rejected'],
        ]);
        $activeTab = $canManageVerifications
            ? ($input['tab'] ?? 'verifications')
            : 'claims';
        $search = trim((string) ($input['query'] ?? ''));
        $status = $input['verification'] ?? '';
        $claimStatus = $input['claim_status'] ?? '';

        $clubs = null;
        $pendingCount = 0;

        if ($canManageVerifications) {
            $matches = Club::query()->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('city', 'like', $like)
                    ->orWhere('official_club_number', 'like', $like)
                    ->orWhere('requested_official_club_number', 'like', $like)
                    ->orWhere('registry_number', 'like', $like)
                    ->orWhereHas('owner', fn ($owner) => $owner->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            });
            $pendingCount = (clone $matches)->where('verification_status', 'pending_verification')->count();
            $clubs = AdminListPages::paginate($matches->with('owner:id,name,email')
                ->when($status, fn ($query) => $query->where('verification_status', $status))
                ->latest('verification_requested_at')->latest('id')
                ->select([
                    'id', 'name', 'sport_type', 'country', 'city', 'owner_id', 'is_official',
                    'official_club_number', 'requested_official_club_number', 'registry_authority', 'registry_number',
                    'verification_status', 'verification_notes', 'verification_requested_at', 'verified_at', 'rejected_at',
                ]), 'page', 25)->withQueryString();
        }

        $claimMatches = ClubNameClaim::query()->when($search !== '', function ($query) use ($search) {
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('claimed_name', 'like', $like)
                ->orWhere('reason', 'like', $like)
                ->orWhere('registry_number', 'like', $like)
                ->orWhere('official_club_number', 'like', $like)
                ->orWhereHas('requester', fn ($requester) => $requester->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->orWhereHas('existingClub', fn ($club) => $club->where('name', 'like', $like)));
        });

        $openClaimsCount = (clone $claimMatches)
            ->whereIn('status', ClubNameClaim::OPEN_STATUSES)
            ->count();

        $claims = AdminListPages::paginate(
            $claimMatches
                ->with([
                    'existingClub:id,name,verification_status,owner_id,city,country,created_at',
                    'existingClub.owner:id,name,email',
                    'requester:id,name,email',
                    'reviewer:id,name',
                ])
                ->when($claimStatus, fn ($query) => $query->where('status', $claimStatus))
                ->latest('id'),
            'claims_page',
            25,
        )->withQueryString();

        $claims->getCollection()->transform(fn (ClubNameClaim $claim) => [
            'id' => $claim->id,
            'claimed_name' => $claim->claimed_name,
            'status' => $claim->status,
            'reason' => $claim->reason,
            'registry_authority' => $claim->registry_authority,
            'registry_number' => $claim->registry_number,
            'official_club_number' => $claim->official_club_number,
            'website_url' => $claim->website_url,
            'contact_email' => $claim->contact_email,
            'contact_phone' => $claim->contact_phone,
            'has_proof' => filled($claim->proof_path),
            'proof_original_name' => $claim->proof_original_name,
            'proof_url' => filled($claim->proof_path) ? route('auth.club-name-claims.proof', $claim->id) : null,
            'admin_note' => $claim->admin_note,
            'decision_reason' => $claim->decision_reason,
            'created_at' => $claim->created_at?->toIso8601String(),
            'reviewed_at' => $claim->reviewed_at?->toIso8601String(),
            'resolved_at' => $claim->resolved_at?->toIso8601String(),
            'requester' => $claim->requester ? [
                'id' => $claim->requester->id,
                'name' => $claim->requester->name,
                'email' => $claim->requester->email,
            ] : null,
            'reviewer' => $claim->reviewer ? [
                'id' => $claim->reviewer->id,
                'name' => $claim->reviewer->name,
            ] : null,
            'existing_club' => $claim->existingClub ? [
                'id' => $claim->existingClub->id,
                'name' => $claim->existingClub->name,
                'verification_status' => $claim->existingClub->verification_status,
                'city' => $claim->existingClub->city,
                'country' => $claim->existingClub->country,
                'created_at' => $claim->existingClub->created_at?->toIso8601String(),
                'profile_url' => route('auth.clubs.show', $claim->existingClub->id),
                'owner' => $claim->existingClub->owner ? [
                    'id' => $claim->existingClub->owner->id,
                    'name' => $claim->existingClub->owner->name,
                    'email' => $claim->existingClub->owner->email,
                ] : null,
            ] : null,
        ]);

        return Inertia::render('Auth/Dashboard/Admin/ClubVerifications/Index', [
            'activeTab' => $activeTab,
            'canManageVerifications' => $canManageVerifications,
            'canReviewNameClaims' => $canReviewNameClaims,
            'canRenameClaimedClubs' => $canManageVerifications,
            'query' => $search,
            'verification' => $status,
            'claimStatus' => $claimStatus,
            'pendingCount' => $pendingCount,
            'openClaimsCount' => $openClaimsCount,
            'clubs' => $clubs ?? [
                'data' => [],
                'links' => [],
                'total' => 0,
            ],
            'claims' => $claims,
        ]);
    }

    public function approve(Request $request, Club $club)
    {
        abort_unless($request->user()->can('system.manage'), 403);
        abort_if((int) $club->owner_id === (int) $request->user()->id, 422, __('validation.approval_second_person'));
        abort_if(ClubProfileRules::isNameTaken($club->name, $club), 422, __('organization.club.name_taken'));

        $data = $request->validate([
            'official_club_number' => ['nullable', 'string', 'max:120'],
            'verification_notes' => ['nullable', 'string', 'max:2000'],
            'mark_official' => ['boolean'],
        ]);

        $number = $data['official_club_number'] ?? $club->requested_official_club_number;
        $markOfficial = (bool) ($data['mark_official'] ?? filled($number));

        $club->forceFill([
            'verification_status' => 'verified',
            'verification_notes' => $data['verification_notes'] ?? null,
            'is_official' => $markOfficial,
            'official_club_number' => $markOfficial ? $number : null,
            'verified_at' => now(),
            'rejected_at' => null,
            'verified_by' => $request->user()->id,
        ])->save();

        $club->owner?->notify(new ClubVerificationStatusUpdated($club));
        if ($club->owner) {
            AppNotification::sendLocalized(
                $club->owner,
                'club.verification_status_updated',
                'organization.notifications.verification_approved_title',
                'organization.notifications.verification_approved_body',
                ['club' => $club->name],
                [
                    'url' => route('auth.clubs.show', $club->id),
                    'club_id' => $club->id,
                    'verification_status' => $club->verification_status,
                ],
            );
        }

        return back()->with('success', __('organization.club.verification_approved'));
    }

    public function reject(Request $request, Club $club)
    {
        abort_unless($request->user()->can('system.manage'), 403);

        $data = $request->validate([
            'verification_notes' => ['required', 'string', 'max:2000'],
        ]);

        $club->forceFill([
            'verification_status' => 'rejected',
            'verification_notes' => $data['verification_notes'],
            'is_official' => false,
            'official_club_number' => null,
            'verified_at' => null,
            'rejected_at' => now(),
            'verified_by' => $request->user()->id,
        ])->save();

        $club->owner?->notify(new ClubVerificationStatusUpdated($club));
        if ($club->owner) {
            AppNotification::sendLocalized(
                $club->owner,
                'club.verification_status_updated',
                'organization.notifications.verification_rejected_title',
                'organization.notifications.verification_rejected_body',
                ['club' => $club->name],
                [
                    'url' => route('auth.clubs.show', $club->id),
                    'club_id' => $club->id,
                    'verification_status' => $club->verification_status,
                    'verification_notes' => $club->verification_notes,
                ],
            );
        }

        return back()->with('success', __('organization.club.verification_rejected'));
    }
}
