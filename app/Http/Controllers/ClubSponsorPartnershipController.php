<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\SponsorPartnership;
use App\Services\SponsorPartnershipService;
use App\Support\ClubPermissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ClubSponsorPartnershipController extends Controller
{
    public function index(Request $request, Club $club)
    {
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::SPONSORS_EDIT), 403);

        return Inertia::render('Auth/Dashboard/Clubs/SponsorPartnershipList', [
            'club' => $club->only('id', 'name'),
            'requests' => SponsorPartnership::query()
                ->where('club_id', $club->id)
                ->where('status', SponsorPartnership::STATUS_PENDING)
                ->with('sponsor:id,name')
                ->latest('id')
                ->paginate(25)
                ->through(fn (SponsorPartnership $item) => [
                    'id' => $item->id,
                    'sponsor' => $item->sponsor?->only('id', 'name'),
                    'package_code' => $item->package_code,
                ]),
        ]);
    }

    private function authorizePartnership(Request $request, Club $club, SponsorPartnership $partnership): void
    {
        abort_unless((int) $partnership->club_id === (int) $club->id, 404);
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::SPONSORS_EDIT), 403);
    }

    public function show(Request $request, Club $club, SponsorPartnership $partnership)
    {
        $this->authorizePartnership($request, $club, $partnership);
        $partnership->loadMissing('sponsor:id,name');

        return Inertia::render('Auth/Dashboard/Clubs/SponsorPartnership', [
            'club' => $club->only('id', 'name'),
            'partnership' => [
                'id' => $partnership->id,
                'sponsor' => $partnership->sponsor?->only('id', 'name'),
                'status' => $partnership->status,
                'starts_at' => $partnership->starts_at?->toDateString(),
                'ends_at' => $partnership->ends_at?->toDateString(),
                'renewal_deadline' => $partnership->renewal_deadline?->toDateString(),
                'renewal_notice_days' => $partnership->renewal_notice_days,
                'contract_version' => $partnership->contract_version,
                'package_code' => $partnership->package_code,
                'rights_package' => $partnership->rights_package ?? [],
                'individual_offer_terms' => $partnership->individual_offer_terms,
                'response_note' => $partnership->response_note,
            ],
        ]);
    }

    public function decide(Request $request, Club $club, SponsorPartnership $partnership, SponsorPartnershipService $service)
    {
        $this->authorizePartnership($request, $club, $partnership);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->respond($request->user(), $partnership, $data['decision'] === 'approve', $data['note'] ?? null);

        return back();
    }
}
