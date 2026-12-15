<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AdminAssignmentLookup
{
    /** Call within the relevant administration route and its existing second-factor checks. */
    public function search(Request $request, bool $contractsOnly = false, bool $allowGlobalInvoices = false): JsonResponse
    {
        $actor = $request->user();
        $billing = ! $contractsOnly && $actor?->can('billing.manage');
        $subscriptions = ! $contractsOnly && $actor?->can('subscriptions.manage');
        $contracts = $actor?->can('finance.edit') || $actor?->can('system.manage');
        $kind = $request->input('lookup');
        abort_unless(match ($kind) {
            'users' => $contracts || $billing || $subscriptions,
            'clubs' => $subscriptions || $billing,
            'invoices' => $billing,
            default => true, // Unknown input is handled by validation below.
        }, 403);

        $data = $request->validate([
            'lookup' => ['required', Rule::in(['users', 'clubs', 'invoices'])],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'club_id' => ['required_with:user_id', 'integer', 'min:1'],
            'user_id' => ['required_with:club_id', 'integer', 'min:1'],
        ]);
        $search = trim($data['q'] ?? '');
        $pattern = '%'.$search.'%';
        if ($kind === 'invoices') {
            if (isset($data['club_id'], $data['user_id'])) {
                $query = $this->paymentInvoices((int) $data['club_id'], (int) $data['user_id']);
            } else {
                // Older API clients also use the platform-wide invoice picker.
                abort_unless($allowGlobalInvoices, 422);
                $query = $this->openInvoices();
            }
            $columns = ['id', 'number', 'title', 'user_id', 'club_id', 'amount'];
            $query->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', $pattern)->orWhere('title', 'like', $pattern)))
                ->orderByDesc('id');
        } elseif ($kind === 'users') {
            $columns = ['id', 'name', 'email'];
            $query = User::query()->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', $pattern)
                ->orWhere('first_name', 'like', $pattern)
                ->orWhere('last_name', 'like', $pattern)
                ->orWhere('email', 'like', $pattern)
                ->when($subscriptions, fn ($q) => $q->orWhereHas('subscriptions.plan', fn ($p) => $p->where('name', 'like', $pattern)))))
                ->orderBy('name')->orderBy('id');
        } else {
            $columns = ['id', 'name'];
            $query = Club::query()->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', $pattern)
                ->when($subscriptions, fn ($q) => $q->orWhereHas('currentSubscription.plan', fn ($p) => $p->where('name', 'like', $pattern)))))
                ->orderBy('name')->orderBy('id');
        }
        $page = $query->paginate(25, $columns);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($row) => $row->only($columns)),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function openInvoices(): Builder
    {
        return Invoice::query()->whereIn('status', ['open', 'pending', 'overdue']);
    }

    public function paymentInvoices(int $clubId, int $userId): Builder
    {
        // A family contribution may explicitly name a payer other than the member.
        return $this->openInvoices()->where('club_id', $clubId)
            ->where(fn ($q) => $q->where('user_id', $userId)
                ->orWhere(fn ($unspecified) => $unspecified->whereNull('user_id')
                    ->where(fn ($recipient) => $recipient
                        ->where('membership_user_id', $userId)
                        ->orWhereHas('externalMember', fn ($member) => $member
                            ->where('club_id', $clubId)->where('linked_user_id', $userId))
                        ->orWhere(fn ($general) => $general
                            ->whereNull('membership_user_id')->whereNull('club_external_member_id')))));
    }
}
