<?php

namespace App\Support;

use App\Models\SponsorPartnership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Callers apply club permissions before passing a query to the list. */
final class SponsorManagementLists
{
    public readonly array $filters;

    public function __construct(Request $request, private readonly bool $legacy = false)
    {
        $request->validate([
            'page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'clubs_page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'partnerships_page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'q' => ['nullable', 'string', 'max:120'],
            'club_query' => ['nullable', 'string', 'max:120'],
            'partnership_query' => ['nullable', 'string', 'max:120'],
            'scope' => ['nullable', 'string'],
        ]);
        $scope = $request->input('scope');
        $this->filters = [
            'scope' => in_array($scope, ['platform', 'club', 'outfit_subscription'], true) ? $scope : 'all',
            'q' => trim((string) $request->input('q')),
            'club_query' => trim((string) $request->input('club_query')),
            'partnership_query' => trim((string) $request->input('partnership_query')),
            'partnership_id' => max(0, $request->integer('partnership_id')),
            'sponsor_id' => max(0, $request->integer('sponsor_id')),
        ];
    }

    public function sponsors(Builder $query): LengthAwarePaginator
    {
        if ($this->filters['sponsor_id']) {
            $query->whereKey($this->filters['sponsor_id']);
        }
        if ($this->filters['q'] !== '') {
            AdminListPages::search($query, ['name', 'contact_name', 'email', 'club.name'], $this->filters['q']);
        }
        if ($this->filters['scope'] !== 'all') {
            $this->scope($query, $this->filters['scope']);
        }

        return AdminListPages::paginate($query->latest('id'), 'page', $this->legacy ? 500 : 25);
    }

    public function stats(Builder $query): array
    {
        $stats = ['total' => (clone $query)->count()];
        foreach (['platform', 'outfit_subscription', 'club'] as $scope) {
            $stats[$scope] = $this->scope(clone $query, $scope)->count();
        }

        return $stats;
    }

    private function scope(Builder $query, string $scope): Builder
    {
        return $query->where(function (Builder $group) use ($scope) {
            $group->where('scope', $scope);
            if ($scope === 'platform') {
                $group->orWhere(fn (Builder $q) => $q->whereNull('scope')->whereNull('club_id'));
            } elseif ($scope === 'club') {
                $group->orWhereNotNull('club_id');
            }
        });
    }

    public function clubs(Builder $query): LengthAwarePaginator
    {
        if (preg_match('/^#([1-9][0-9]{0,17})$/D', $this->filters['club_query'], $match)) {
            $query->whereKey((int) $match[1]);
        } elseif ($this->filters['club_query'] !== '') {
            AdminListPages::search($query, ['name'], $this->filters['club_query']);
        }

        return AdminListPages::paginate($query->orderBy('name')->orderBy('id'), 'clubs_page', $this->legacy ? 100 : 25);
    }

    public function partnerships(Builder $query): LengthAwarePaginator
    {
        $query->with(['sponsor:id,name', 'club'])->where('status', SponsorPartnership::STATUS_PENDING);
        if ($this->filters['partnership_query'] !== '') {
            AdminListPages::search($query, ['sponsor.name', 'club.name', 'package_code'], $this->filters['partnership_query']);
        }
        if ($this->filters['partnership_id']) {
            $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$this->filters['partnership_id']]);
        }

        return AdminListPages::paginate($query->latest('id'), 'partnerships_page', $this->legacy ? 100 : 25);
    }
}
