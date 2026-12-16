<?php

namespace App\Services;

use App\Models\Club;
use App\Models\OrganizationJob;
use App\Models\User;
use App\Support\ClubActiveMembership;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class OrganizationJobDirectoryService
{
    /** @return array{club_id: ?int, type: ?string, sport_type: string, address: string, q: string, sort: string} */
    public function filters(array $input): array
    {
        $type = $input['type'] ?? $input['role'] ?? null;
        $sort = $input['sort'] ?? 'newest';

        return [
            'club_id' => isset($input['club_id']) ? (int) $input['club_id'] : null,
            'type' => in_array($type, ['professional', 'volunteer'], true) ? $type : null,
            'sport_type' => trim((string) ($input['sport_type'] ?? '')),
            'address' => trim((string) ($input['address'] ?? '')),
            'q' => trim((string) ($input['q'] ?? '')),
            'sort' => in_array($sort, ['newest', 'oldest'], true) ? $sort : 'newest',
        ];
    }

    public function paginate(array $filters, int $perPage = 12, ?User $viewer = null): LengthAwarePaginator
    {
        $memberClubIds = $viewer ? Club::query()->linkedToUser($viewer)
            ->get(['id', 'owner_id'])
            ->filter(fn (Club $club) => ClubActiveMembership::allows($club, $viewer, allowTeamMembership: false))
            ->modelKeys() : [];
        $jobs = OrganizationJob::query()
            ->when($viewer, function ($query) use ($viewer) {
                $own = \App\Models\OrganizationJobInterest::query()
                    ->whereColumn('organization_job_id', 'organization_jobs.id')
                    ->where('user_id', $viewer->id)->latest('id')->limit(1);
                $query->addSelect([
                    'application_id' => (clone $own)->select('id'),
                    'application_status' => (clone $own)->select('status'),
                ]);
            })
            ->published()
            ->forAudience($memberClubIds)
            ->when(isset($filters['job_id']), fn ($query) => $query->whereKey($filters['job_id']))
            ->when($filters['club_id'] ?? null, fn ($query, $clubId) => $query
                ->where('club_id', $clubId)
                ->where(fn ($dates) => $dates->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', now()->startOfDay())))
            ->with([
                'club:id,name,sport_type,country,postal_code,city',
                'sport:id,name,slug',
            ])
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->when($filters['sport_type'], fn ($query, $sport) => $query
                ->whereHas('club', fn ($clubQuery) => $clubQuery->where('sport_type', $sport)))
            ->when($filters['address'], fn ($query, $address) => $query->where(function ($query) use ($address) {
                $query->where('location', 'like', "%{$address}%")
                    ->orWhereHas('club', fn ($clubQuery) => $clubQuery
                        ->where('city', 'like', "%{$address}%")
                        ->orWhere('postal_code', 'like', "%{$address}%")
                        ->orWhere('state', 'like', "%{$address}%")
                        ->orWhere('country', 'like', "%{$address}%"));
            }))
            ->when($filters['q'], fn ($query, $search) => $query->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('employment_type', 'like', "%{$search}%")
                    ->orWhereHas('club', fn ($clubQuery) => $clubQuery->where('name', 'like', "%{$search}%"));
            }));

        return match ($filters['sort']) {
            'oldest' => $jobs->oldest('published_at')->paginate($perPage),
            default => $jobs->latest('published_at')->paginate($perPage),
        };
    }

    /** @return array<string, mixed> */
    public function publicCard(OrganizationJob $job): array
    {
        return [
            ...$this->publicListing($job),
            'matching_volunteer_profile_count' => $job->matchingVolunteerProfiles()->count(),
        ];
    }

    /** @return array<string, mixed> */
    public function publicListing(OrganizationJob $job): array
    {
        return [
            'id' => $job->id,
            'application_id' => $job->application_id,
            'application_status' => $job->application_status,
            'title' => $job->title,
            'type' => $job->type,
            'audience' => $job->audience,
            'location' => $job->location,
            'workload' => $job->workload,
            'employment_type' => $job->employment_type,
            'sport' => $job->sport?->only(['id', 'name', 'slug']),
            'minimum_experience_level' => $job->minimum_experience_level,
            'required_qualifications' => $job->required_qualifications ?? [],
            'starts_at' => $job->starts_at?->toIso8601String(),
            'ends_at' => $job->ends_at?->toIso8601String(),
            'shift_slots_required' => $job->shift_slots_required,
            'commitment_type' => $job->commitment_type,
            'description' => $job->description,
            'application_url' => $this->safeUrl($job->application_url),
            'contact_available' => filled($job->contact_email),
            'published_at' => $job->published_at?->toIso8601String(),
            'club' => $job->club ? [
                'id' => $job->club->id,
                'name' => $job->club->name,
                'sport_type' => $job->club->sport_type,
                'city' => $job->club->city,
                'postal_code' => $job->club->postal_code,
                'country' => $job->club->country,
            ] : null,
        ];
    }

    private function safeUrl(?string $url): ?string
    {
        if (! filled($url)) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['https', 'http'], true)
            ? $url
            : null;
    }
}
