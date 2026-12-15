<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class AdminListPages
{
    public array $pages = [];

    public function __construct(private readonly Request $request) {}

    public function items(Builder $query, string $key, array $columns = [], ?string $status = null, int $size = 20)
    {
        $input = $this->request->validate([
            $key.'_page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            $key.'_search' => ['nullable', 'string', 'max:200'],
            $key.'_status' => ['nullable', 'string', 'max:80'],
        ]);
        $search = trim($input[$key.'_search'] ?? '');
        $filter = $input[$key.'_status'] ?? '';
        $statuses = $status
            ? (clone $query)->reorder()->select($status)->whereNotNull($status)->distinct()->orderBy($status)->pluck($status)
            : [];
        if ($search !== '' && $columns) {
            self::search($query, $columns, $search);
        }
        if ($status && $filter !== '') {
            $query->where($status, $filter);
        }
        $page = self::paginate($query->latest('id'), $key.'_page', $size);
        $this->pages[$key] = self::metadata($page) + [
            'searchable' => (bool) $columns, 'search' => $search,
            'status' => $filter, 'statuses' => $statuses,
        ];

        return $page->getCollection();
    }

    public static function search(Builder $query, array $columns, string $search): void
    {
        $query->where(function ($builder) use ($columns, $search) {
            foreach ($columns as $column) {
                if (str_contains($column, '.')) {
                    [$relation, $field] = explode('.', $column, 2);
                    $builder->orWhereHas($relation, fn ($related) => $related->where($field, 'like', '%'.$search.'%'));
                } else {
                    $builder->orWhere($column, 'like', '%'.$search.'%');
                }
            }
        });
    }

    /** A filter change or removal of the final item can make a bookmarked page empty. */
    public static function paginate(Builder $query, string $key, int $size = 20): LengthAwarePaginator
    {
        $page = (clone $query)->paginate($size, ['*'], $key);
        if ($page->currentPage() > $page->lastPage()) {
            return $query->paginate($size, ['*'], $key, $page->lastPage());
        }

        return $page;
    }

    public static function metadata(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
