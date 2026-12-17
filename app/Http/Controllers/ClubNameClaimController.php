<?php

namespace App\Http\Controllers;

use App\Models\ClubNameClaim;
use App\Services\ClubNameClaimService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ClubNameClaimController extends Controller
{
    public function __construct(private readonly ClubNameClaimService $claims) {}

    public function store(Request $request)
    {
        $data = $request->validate(ClubNameClaimService::submissionRules());

        $claim = $this->claims->submit($request->user(), $data, $request->file('proof'));

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('organization.club.name_claim_submitted'),
                'data' => [
                    'id' => $claim->id,
                    'claimed_name' => $claim->claimed_name,
                    'status' => $claim->status,
                ],
            ], 201);
        }

        return back()->with('success', __('organization.club.name_claim_submitted'));
    }

    public function proof(Request $request, ClubNameClaim $claim)
    {
        $user = $request->user();
        $canView = (int) $claim->requester_id === (int) $user->id
            || $user->can('system.manage')
            || $user->can('moderation.manage')
            || $user->can('admin.moderation.view');

        abort_unless($canView, 403);
        abort_unless(filled($claim->proof_path), 404);

        $disk = Storage::disk(ClubNameClaimService::PROOF_DISK);
        abort_unless($disk->exists($claim->proof_path), 404);

        return $disk->download(
            $claim->proof_path,
            $claim->proof_original_name ?: basename($claim->proof_path),
            [
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            ],
        );
    }

    public function review(Request $request, ClubNameClaim $claim)
    {
        $user = $request->user();
        abort_unless($user->can('system.manage') || $user->can('moderation.manage') || $user->can('admin.moderation.view'), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(ClubNameClaim::ALL_STATUSES)],
            'admin_note' => ['nullable', 'string', 'max:2000'],
            'decision_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->claims->review($claim, $user, $data);

        return back()->with('success', __('organization.club.name_claim_updated'));
    }

    public function renameClub(Request $request, ClubNameClaim $claim)
    {
        abort_unless($request->user()->can('system.manage'), 403);

        $data = $request->validate([
            'new_name' => ['required', 'string', 'max:255'],
            'decision_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->claims->renameExistingClub(
            $claim,
            $request->user(),
            $data['new_name'],
            $data['decision_reason'] ?? null,
        );

        return back()->with('success', __('organization.club.name_claim_club_renamed'));
    }
}
