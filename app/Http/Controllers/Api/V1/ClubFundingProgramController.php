<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubFundingProgram;
use App\Models\ClubYearPeriod;
use App\Services\ClubFundingProgramService;
use App\Support\ClubPermissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClubFundingProgramController extends Controller
{
    public function __construct(private readonly ClubFundingProgramService $programs) {}

    public function index(Request $request, Club $club)
    {
        $this->programs->authorize($club, $request->user(), ClubPermissions::FINANCE_VIEW);

        $programs = ClubFundingProgram::query()
            ->where('club_id', $club->id)
            ->with(['yearPeriod', 'responsible'])
            ->orderByRaw('deadline_on IS NULL, deadline_on ASC')
            ->latest('id')
            ->get();

        return response()->json(['data' => [
            'programs' => $programs->map(fn (ClubFundingProgram $program) => $this->payload($program)),
            'statuses' => ClubFundingProgram::STATUSES,
            'periods' => ClubYearPeriod::query()
                ->where('club_id', $club->id)
                ->where('type', 'business')
                ->orderByDesc('starts_on')
                ->get(['id', 'name', 'starts_on', 'ends_on']),
            'members' => $club->users()
                ->wherePivot('membership_status', 'active')
                ->orderBy('name')
                ->get(['users.id', 'users.name']),
            'can_manage' => ClubPermissions::allows($club, $request->user(), ClubPermissions::FINANCE_EDIT),
            'can_approve' => ClubPermissions::allows($club, $request->user(), ClubPermissions::FINANCE_APPROVE),
        ]]);
    }

    public function store(Request $request, Club $club)
    {
        $program = $this->programs->create($club, $request->user(), $this->validatedData($request, $club, true));

        return response()->json(['data' => $this->payload($program)], 201);
    }

    public function update(Request $request, Club $club, ClubFundingProgram $fundingProgram)
    {
        $this->programs->ensureClub($club, $fundingProgram);

        $program = $this->programs->update($fundingProgram, $request->user(), $this->validatedData($request, $club));

        return response()->json(['data' => $this->payload($program)]);
    }

    public function transition(Request $request, Club $club, ClubFundingProgram $fundingProgram)
    {
        $this->programs->ensureClub($club, $fundingProgram);

        $data = $request->validate([
            'status' => ['required', Rule::in(ClubFundingProgram::STATUSES)],
            'submitted_on' => ['prohibited_unless:status,submitted', 'sometimes', 'required', 'date'],
            'approved_on' => ['prohibited_unless:status,approved', 'sometimes', 'required', 'date'],
            'paid_out_on' => ['prohibited_unless:status,paid_out', 'sometimes', 'required', 'date'],
            'approved_amount_cents' => ['prohibited_unless:status,approved', 'sometimes', 'required', 'integer', 'min:0', 'max:999999999'],
            'own_contribution_cents' => ['prohibited_unless:status,own_contribution_secured', 'sometimes', 'required', 'integer', 'min:0', 'max:999999999'],
            'paid_out_amount_cents' => ['prohibited_unless:status,paid_out', 'sometimes', 'required', 'integer', 'min:0', 'max:999999999'],
        ]);

        $status = $data['status'];
        unset($data['status']);

        $program = $this->programs->transition($fundingProgram, $request->user(), $status, $data);

        return response()->json(['data' => $this->payload($program)]);
    }

    private function validatedData(Request $request, Club $club, bool $creating = false): array
    {
        $request->merge([
            'program_name' => trim((string) $request->input('program_name')),
            'provider_name' => trim((string) $request->input('provider_name')),
        ]);

        $data = $request->validate([
            'club_year_period_id' => ['nullable', 'integer', Rule::exists('club_year_periods', 'id')->where('club_id', $club->id)->where('type', 'business')],
            'responsible_user_id' => ['nullable', 'integer', Rule::exists('club_user', 'user_id')->where('club_id', $club->id)->where('membership_status', 'active')],
            'program_name' => ['required', 'string', 'max:180'],
            'provider_name' => ['required', 'string', 'max:180'],
            ...($creating ? ['status' => ['sometimes', 'required', Rule::in(['draft', 'ready'])]] : []),
            'deadline_on' => ['nullable', 'date'],
            'requested_amount_cents' => ['required', 'integer', 'min:0', 'max:999999999'],
            'approved_amount_cents' => ['prohibited'],
            'own_contribution_cents' => ['sometimes', 'required', 'integer', 'min:0', 'max:999999999'],
            'paid_out_amount_cents' => ['prohibited'],
            'contact_snapshot' => ['nullable', 'array'],
            'contact_snapshot.name' => ['nullable', 'string', 'max:160'],
            'contact_snapshot.role' => ['nullable', 'string', 'max:160'],
            'contact_snapshot.email' => ['nullable', 'email', 'max:190'],
            'contact_snapshot.phone' => ['nullable', 'string', 'max:80'],
            'application_snapshot' => ['nullable', 'array'],
            'application_snapshot.reference' => ['nullable', 'string', 'max:160'],
            'application_snapshot.channel' => ['nullable', 'string', 'max:80'],
            'application_snapshot.requirements' => ['nullable', 'array'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        // Empty prohibited fields must never override the approval or payment recorded by a reviewer.
        unset($data['approved_amount_cents'], $data['paid_out_amount_cents']);

        return $creating
            ? array_replace([
                'status' => 'draft',
                'approved_amount_cents' => 0,
                'own_contribution_cents' => 0,
                'paid_out_amount_cents' => 0,
            ], $data)
            : $data;
    }

    private function payload(ClubFundingProgram $program): array
    {
        return [
            'id' => $program->id,
            'club_year_period_id' => $program->club_year_period_id,
            'year_period_name' => $program->yearPeriod?->name,
            'responsible_user_id' => $program->responsible_user_id,
            'responsible_name' => $program->responsible?->name,
            'program_name' => $program->program_name,
            'provider_name' => $program->provider_name,
            'status' => $program->status,
            'allowed_transitions' => ClubFundingProgramService::allowedTransitions($program->status),
            'deadline_on' => $program->deadline_on?->format('Y-m-d'),
            'submitted_on' => $program->submitted_on?->format('Y-m-d'),
            'approved_on' => $program->approved_on?->format('Y-m-d'),
            'paid_out_on' => $program->paid_out_on?->format('Y-m-d'),
            'requested_amount_cents' => $program->requested_amount_cents,
            'approved_amount_cents' => $program->approved_amount_cents,
            'own_contribution_cents' => $program->own_contribution_cents,
            'paid_out_amount_cents' => $program->paid_out_amount_cents,
            'contact_snapshot' => $program->contact_snapshot,
            'application_snapshot' => $program->application_snapshot,
            'internal_note' => $program->internal_note,
            'status_changed_by' => $program->status_changed_by,
            'status_changed_at' => $program->status_changed_at?->toJSON(),
        ];
    }
}
