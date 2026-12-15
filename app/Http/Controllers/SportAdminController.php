<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Sport;
use App\Models\Team;
use App\Services\AdminSportCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SportAdminController extends Controller
{
    public function index()
    {
        $sports = AdminSportCatalog::listing();

        return Inertia::render('Auth/Dashboard/Sports/Index', [
            'sports' => $sports,
            'categories' => $sports->pluck('category')->filter()->unique()->sort()->values(),
            'summary' => [
                'sports_count' => $sports->count(),
                'active_count' => $sports->where('is_active', true)->count(),
                'teams_count' => $sports->sum('teams_count'),
                'clubs_count' => $sports->sum('clubs_count'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $request->merge([
            'slug' => $request->input('slug') ?: Str::slug((string) $request->input('name')),
        ]);

        $data = $this->validatedData($request);

        Sport::create($data);

        return back()->with('success', 'Sportart erstellt.');
    }

    public function update(Request $request, Sport $sport)
    {
        $request->merge([
            'slug' => $request->input('slug') ?: Str::slug((string) $request->input('name')),
        ]);

        $data = $this->validatedData($request, $sport);

        DB::transaction(function () use ($sport, $data) {
            $oldSlug = $sport->slug;
            $oldName = $sport->name;

            $sport->update($data);

            if ($oldSlug !== $sport->slug || $oldName !== $sport->name) {
                Team::query()
                    ->whereIn('sport_type', [$oldSlug, $oldName])
                    ->update(['sport_type' => $sport->slug]);

                Club::query()
                    ->whereIn('sport_type', [$oldSlug, $oldName])
                    ->update(['sport_type' => $sport->slug]);
            }
        });

        return back()->with('success', 'Sportart aktualisiert.');
    }

    public function destroy(Request $request, Sport $sport)
    {
        $request->validate([
            'confirmation' => ['required', 'in:delete'],
        ]);

        AdminSportCatalog::deleteUnused($sport);

        return back()->with('success', 'Sportart gelöscht.');
    }

    private function validatedData(Request $request, ?Sport $sport = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('sports', 'name')->ignore($sport)],
            'slug' => ['nullable', 'string', 'max:140', Rule::unique('sports', 'slug')->ignore($sport)],
            'category' => ['nullable', 'string', 'max:120'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ]);
    }
}
