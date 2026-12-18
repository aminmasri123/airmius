<?php

namespace App\Services;

use App\Models\Club;
use App\Models\ClubMembershipInvoice;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class ClubInvoiceSearchService
{
    public function search(Club $club, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $perPage = max(1, min(100, $perPage));
        $query = ClubMembershipInvoice::query()
            ->where('club_id', $club->getKey())
            ->with(['user:id,name,email']);

        $term = trim((string) ($filters['search'] ?? ''));
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('invoice_number', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhereHas('user', function (Builder $userQuery) use ($like): void {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $query->where('status', $status);
        }

        $quickFilter = trim((string) ($filters['quick_filter'] ?? ''));
        if ($quickFilter === 'overdue') {
            $query->whereIn('status', ['open', 'overdue', 'partial'])
                ->whereDate('due_date', '<', now()->toDateString());
        } elseif ($quickFilter === 'partial') {
            if (Schema::hasColumn('club_membership_invoices', 'paid_amount_cents')) {
                $query->where('paid_amount_cents', '>', 0)
                    ->whereColumn('paid_amount_cents', '<', 'amount_cents');
            } else {
                $query->where('status', 'partial');
            }
        } elseif ($quickFilter === 'sepa_open') {
            $query->whereIn('status', ['open', 'overdue']);
            if (Schema::hasColumn('club_membership_invoices', 'payment_method')) {
                $query->where('payment_method', 'sepa');
            }
        } elseif ($quickFilter === 'unassigned_account') {
            if (Schema::hasColumn('club_membership_invoices', 'money_account_id')) {
                $query->whereNull('money_account_id');
            }
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('due_date', '>=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('due_date', '<=', (string) $filters['date_to']);
        }

        return $query->orderByDesc('id')->paginate($perPage);
    }
}
