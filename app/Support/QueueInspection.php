<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class QueueInspection
{
    public function summary(Request $request): array
    {
        $request->validate([
            'queue_name' => ['nullable', 'string', 'max:120'],
            'jobs_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'groups_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'failures_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
        ]);
        $name = trim((string) $request->input('queue_name'));
        $filter = function (Builder $query) use ($name) {
            if ($name !== '') {
                $literal = strtr($name, ['!' => '!!', '%' => '!%', '_' => '!_']);
                $query->whereRaw("queue LIKE ? ESCAPE '!'", ["%{$literal}%"]);
            }
        };
        $jobs = $groups = $failures = null;
        if (Schema::hasTable('jobs')) {
            $query = DB::table('jobs')->tap($filter);
            $groups = $this->jobTypes(clone $query);
            $jobs = $this->page($query->latest('id')
                ->select('id', 'queue', 'payload', 'attempts', 'available_at', 'created_at'), 'jobs_page', 25)
                ->through(fn ($job) => [
                    'id' => $job->id,
                    'queue' => $job->queue,
                    'type' => $this->jobType($job->payload),
                    'attempts' => (int) $job->attempts,
                    'available_at' => $this->timestamp($job->available_at),
                    'created_at' => $this->timestamp($job->created_at),
                ]);
        }
        if (Schema::hasTable('failed_jobs')) {
            // Neither the failed payload nor exception belongs in a client response.
            $failures = $this->page(DB::table('failed_jobs')->tap($filter)
                ->select('id', 'queue', 'failed_at')->latest('failed_at')->latest('id'), 'failures_page', 5)
                ->through(fn ($job) => [
                    'id' => $job->id,
                    'queue' => $job->queue,
                    'failed_at' => $job->failed_at ? Carbon::parse($job->failed_at)->toIso8601String() : null,
                    'error' => __('mail_delivery.job'),
                ]);
        }

        return [
            'queue_name' => $name,
            'pending_jobs' => $jobs?->total() ?? 0,
            'failed_jobs' => $failures?->total() ?? 0,
            'job_types' => $groups?->items() ?? [],
            'recent_jobs' => $jobs?->items() ?? [],
            'recent_failed_jobs' => $failures?->items() ?? [],
            'jobs_pagination' => $jobs ? AdminListPages::metadata($jobs) : null,
            'groups_pagination' => $groups ? AdminListPages::metadata($groups) : null,
            'failures_pagination' => $failures ? AdminListPages::metadata($failures) : null,
        ];
    }

    private function page(Builder $query, string $key, int $size): LengthAwarePaginator
    {
        $page = (clone $query)->paginate($size, ['*'], $key);

        return $page->currentPage() > $page->lastPage()
            ? $query->paginate($size, ['*'], $key, $page->lastPage(), $page->total())
            : $page;
    }

    private function jobTypes(Builder $query): ?LengthAwarePaginator
    {
        try {
            $expression = DB::connection()->getDriverName() === 'sqlite'
                ? "coalesce(json_extract(payload, '$.displayName'), json_extract(payload, '$.job'), 'Unbekannter Job')"
                : "coalesce(json_unquote(json_extract(payload, '$.displayName')), json_unquote(json_extract(payload, '$.job')), 'Unbekannter Job')";
            $expression = "case when json_valid(payload) then {$expression} else 'Unbekannter Job' end";
            $query->select('queue')
                ->selectRaw("{$expression} as job_type")
                ->selectRaw('count(*) as total, min(created_at) as oldest_at, max(created_at) as newest_at, max(attempts) as max_attempts')
                ->groupBy('queue')->groupByRaw($expression)
                ->orderByDesc('total')->orderBy('queue')->orderBy('job_type');

            return $this->page($query, 'groups_page', 50)->through(fn ($row) => [
                'queue' => $row->queue,
                'type' => $this->shortType((string) $row->job_type),
                'total' => (int) $row->total,
                'max_attempts' => (int) $row->max_attempts,
                'oldest_at' => $this->timestamp($row->oldest_at),
                'newest_at' => $this->timestamp($row->newest_at),
            ]);
        } catch (Throwable) {
            // Keep individual jobs available even when the database lacks JSON aggregation.
            return null;
        }
    }

    private function jobType(string $payload): string
    {
        $decoded = json_decode($payload, true);

        return $this->shortType((string) ($decoded['displayName'] ?? $decoded['job'] ?? 'Unbekannter Job'));
    }

    private function shortType(string $type): string
    {
        return str_contains($type, '\\') ? class_basename($type) : $type;
    }

    private function timestamp(mixed $timestamp): ?string
    {
        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp)->toIso8601String() : null;
    }
}
