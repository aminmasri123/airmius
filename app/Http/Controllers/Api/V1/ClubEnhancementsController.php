<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\User;
use App\Services\ClubFinanceSecurityService;
use App\Services\ClubInvoiceSearchService;
use App\Services\ClubMemberHubService;
use App\Services\ClubOnboardingPreviewService;
use App\Services\ClubReceiptExtractionService;
use App\Services\ClubSepaDryRunService;
use App\Services\MemberVisibilityPreviewService;
use App\Support\ClubPermissions;
use App\Support\ClubRolePresets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClubEnhancementsController extends Controller
{
    public function financeSecurityPolicy(
        Request $request,
        Club $club,
        ClubFinanceSecurityService $securityService
    ): JsonResponse {
        $this->authorizeClubPermission($request, $club, ClubPermissions::FINANCE_VIEW);

        return response()->json([
            'data' => $securityService->policySummary($request->user(), $club),
        ]);
    }

    public function verifyFinanceStepUp(
        Request $request,
        Club $club,
        ClubFinanceSecurityService $securityService
    ): JsonResponse {
        $this->authorizeClubPermission($request, $club, ClubPermissions::FINANCE_VIEW);

        $validated = $request->validate([
            'password' => ['required', 'string'],
            'action' => ['required', 'string', 'max:64'],
        ]);

        $result = $securityService->verifyStepUpPassword(
            $request->user(),
            $club,
            $validated['password'],
            $validated['action']
        );

        if (! $result['verified']) {
            return response()->json([
                'message' => 'Passwortbestätigung fehlgeschlagen.',
                'data' => $result,
            ], 422);
        }

        return response()->json(['data' => $result]);
    }

    public function memberVisibilityPreview(
        Request $request,
        Club $club,
        User $user,
        MemberVisibilityPreviewService $previewService
    ): JsonResponse {
        $actor = $request->user();
        $isSelf = (int) $actor->getKey() === (int) $user->getKey();

        if (! $isSelf && ! $this->hasClubPermission($actor, $club, ClubPermissions::MEMBERS_VIEW)) {
            abort(403, 'Keine Berechtigung für die Sichtbarkeitsvorschau.');
        }

        return response()->json([
            'data' => $previewService->buildPreview($club, $user),
        ]);
    }

    public function searchInvoices(
        Request $request,
        Club $club,
        ClubInvoiceSearchService $searchService
    ): JsonResponse {
        $this->authorizeClubPermission($request, $club, ClubPermissions::FINANCE_VIEW);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:32'],
            'quick_filter' => ['nullable', 'in:overdue,partial,sepa_open,unassigned_account'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $searchService->search($club, $validated, (int) ($validated['per_page'] ?? 25));

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function memberHub(
        Request $request,
        Club $club,
        ClubMemberHubService $hubService
    ): JsonResponse {
        $actor = $request->user();
        $isMember = $club->users()->where('users.id', $actor->getKey())->exists();
        if (! $isMember && ! $this->hasClubPermission($actor, $club, ClubPermissions::MEMBERS_VIEW)) {
            abort(403, 'Kein aktiver Vereinszugang.');
        }

        return response()->json([
            'data' => $hubService->buildHub($club, $actor),
        ]);
    }

    public function analyzeReceipt(
        Request $request,
        Club $club,
        ClubReceiptExtractionService $extractionService
    ): JsonResponse {
        $this->authorizeClubPermission($request, $club, ClubPermissions::FINANCE_EDIT);

        $validated = $request->validate([
            'content_text' => ['nullable', 'string', 'max:20000'],
            'filename' => ['nullable', 'string', 'max:255'],
            'file_hash' => ['nullable', 'string', 'max:128'],
        ]);

        $result = $extractionService->analyze(
            (string) ($validated['content_text'] ?? ''),
            (string) ($validated['filename'] ?? ''),
            $validated['file_hash'] ?? null
        );

        return response()->json(['data' => $result]);
    }

    public function onboardingPreview(
        Request $request,
        Club $club,
        ClubOnboardingPreviewService $onboardingService
    ): JsonResponse {
        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'family_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'members' => ['required', 'array', 'min:1', 'max:12'],
            'members.*.name' => ['required', 'string', 'max:120'],
            'members.*.is_minor' => ['nullable', 'boolean'],
            'members.*.monthly_fee_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
        ]);

        return response()->json([
            'data' => $onboardingService->buildPreview(
                $validated['start_date'],
                $validated['members'],
                (float) ($validated['family_discount_percent'] ?? 0.0)
            ),
        ]);
    }

    public function rolePresets(Request $request, Club $club): JsonResponse
    {
        $this->authorizeClubPermission($request, $club, ClubPermissions::MEMBERS_ROLES);

        return response()->json([
            'data' => ClubRolePresets::all(),
        ]);
    }

    public function sepaDryRun(
        Request $request,
        Club $club,
        ClubSepaDryRunService $dryRunService
    ): JsonResponse {
        $this->authorizeClubPermission($request, $club, ClubPermissions::FINANCE_VIEW);

        $validated = $request->validate([
            'candidates' => ['required', 'array', 'min:1', 'max:500'],
            'candidates.*.invoice_id' => ['required', 'integer'],
            'candidates.*.invoice_number' => ['nullable', 'string', 'max:64'],
            'candidates.*.member_name' => ['nullable', 'string', 'max:120'],
            'candidates.*.amount_cents' => ['required', 'integer', 'min:0'],
            'candidates.*.paid_amount_cents' => ['nullable', 'integer', 'min:0'],
            'candidates.*.has_mandate' => ['nullable', 'boolean'],
            'candidates.*.iban' => ['nullable', 'string', 'max:64'],
            'candidates.*.member_terminated' => ['nullable', 'boolean'],
            'candidates.*.excluded' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'data' => $dryRunService->evaluate($validated['candidates']),
        ]);
    }

    private function authorizeClubPermission(Request $request, Club $club, string $permission): void
    {
        if (! $this->hasClubPermission($request->user(), $club, $permission)) {
            abort(403, 'Fehlende Vereinsberechtigung.');
        }
    }

    private function hasClubPermission(?User $user, Club $club, string $permission): bool
    {
        if (! $user) {
            return false;
        }

        if (method_exists($user, 'hasClubPermission')) {
            return (bool) $user->hasClubPermission($club, $permission);
        }

        return (int) ($club->user_id ?? 0) === (int) $user->getKey();
    }
}
