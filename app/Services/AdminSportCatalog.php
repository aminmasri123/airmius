<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Post;
use App\Models\Sport;
use App\Models\Team;
use App\Models\UserSport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminSportCatalog
{
    // Foreign keys which cascade or lose their sport when it is deleted.
    private const LINKS = [
        'user_sport_skills', 'sport_matchings', 'sport_routes', 'sport_route_tracks',
        'sport_places', 'organization_jobs', 'challenges',
    ];

    public static function listing(): Collection
    {
        $otherCounts = collect();
        foreach (self::LINKS as $table) {
            $counts = DB::table($table)->whereNotNull('sport_id')
                ->selectRaw('sport_id, count(*) as aggregate')->groupBy('sport_id')
                ->pluck('aggregate', 'sport_id');
            foreach ($counts as $id => $count) {
                $otherCounts[$id] = $otherCounts->get($id, 0) + $count;
            }
        }

        $teamCounts = Team::query()
            ->select('sport_type', DB::raw('count(*) as aggregate'))
            ->whereNotNull('sport_type')
            ->groupBy('sport_type')
            ->pluck('aggregate', 'sport_type');

        $clubCounts = Club::query()
            ->select('sport_type', DB::raw('count(*) as aggregate'))
            ->whereNotNull('sport_type')
            ->groupBy('sport_type')
            ->pluck('aggregate', 'sport_type');

        $profileCounts = UserSport::query()
            ->select('sport_id', DB::raw('count(*) as aggregate'))
            ->groupBy('sport_id')
            ->pluck('aggregate', 'sport_id');

        $postCounts = Post::query()
            ->select('sport_id', DB::raw('count(*) as aggregate'))
            ->whereNotNull('sport_id')
            ->groupBy('sport_id')
            ->pluck('aggregate', 'sport_id');

        return Sport::query()
            ->withCount('skills')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function (Sport $sport) use ($teamCounts, $clubCounts, $profileCounts, $postCounts, $otherCounts) {
                $teamsCount = (int) ($teamCounts[$sport->slug] ?? 0) + ($sport->name === $sport->slug ? 0 : (int) ($teamCounts[$sport->name] ?? 0));
                $clubsCount = (int) ($clubCounts[$sport->slug] ?? 0) + ($sport->name === $sport->slug ? 0 : (int) ($clubCounts[$sport->name] ?? 0));
                $profilesCount = (int) ($profileCounts[$sport->id] ?? 0);
                $postsCount = (int) ($postCounts[$sport->id] ?? 0);

                return [
                    'id' => $sport->id,
                    'name' => $sport->name,
                    'slug' => $sport->slug,
                    'category' => $sport->category,
                    'is_active' => $sport->is_active,
                    'sort_order' => $sport->sort_order,
                    'skills_count' => $sport->skills_count,
                    'teams_count' => $teamsCount,
                    'clubs_count' => $clubsCount,
                    'profiles_count' => $profilesCount,
                    'posts_count' => $postsCount,
                    'usage_count' => $teamsCount + $clubsCount + $profilesCount + $postsCount
                        + $sport->skills_count + $otherCounts->get($sport->id, 0),
                ];
            })
            ->values();
    }

    public static function deleteUnused(Sport $sport): void
    {
        DB::transaction(function () use ($sport) {
            $current = Sport::query()->lockForUpdate()->findOrFail($sport->id);
            $keys = [$current->slug, $current->name];
            $used = Team::query()->whereIn('sport_type', $keys)->exists()
                || Club::query()->whereIn('sport_type', $keys)->exists()
                || UserSport::query()->where('sport_id', $current->id)->exists()
                || Post::query()->where('sport_id', $current->id)->exists()
                || $current->skills()->exists()
                || collect(self::LINKS)->contains(
                    fn (string $table) => DB::table($table)->where('sport_id', $current->id)->exists()
                );
            abort_if($used, 422, 'Diese Sportart wird bereits verwendet. Bitte deaktivieren statt löschen.');
            $current->delete();
        });
    }
}
