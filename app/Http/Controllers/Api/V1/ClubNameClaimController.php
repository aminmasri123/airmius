<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClubNameClaim;
use App\Services\ClubNameClaimService;
use Illuminate\Http\Request;

class ClubNameClaimController extends Controller
{
    public function __construct(private readonly ClubNameClaimService $claims) {}

    public function index(Request $request)
    {
        $items = ClubNameClaim::query()
            ->where('requester_id', $request->user()->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (ClubNameClaim $claim) => [
                'id' => $claim->id,
                'claimed_name' => $claim->claimed_name,
                'status' => $claim->status,
                'reason' => $claim->reason,
                'decision_reason' => $claim->decision_reason,
                'has_proof' => filled($claim->proof_path),
                'created_at' => $claim->created_at?->toIso8601String(),
                'reviewed_at' => $claim->reviewed_at?->toIso8601String(),
                'resolved_at' => $claim->resolved_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => $items,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(ClubNameClaimService::submissionRules());

        $claim = $this->claims->submit($request->user(), $data, $request->file('proof'));

        return response()->json([
            'message' => __('organization.club.name_claim_submitted'),
            'data' => [
                'id' => $claim->id,
                'claimed_name' => $claim->claimed_name,
                'status' => $claim->status,
                'has_proof' => filled($claim->proof_path),
                'created_at' => $claim->created_at?->toIso8601String(),
            ],
        ], 201);
    }
}
