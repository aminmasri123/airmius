<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\User;
use App\Models\UserRoleApplication;
use App\Support\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LearningCreatorApplicationController extends Controller
{
    public const TYPE = 'course_creator';

    public function index(Request $request)
    {
        $review = $request->boolean('review');
        if ($review) {
            abort_unless($request->user()->can('system.manage'), 403);
        }
        $applications = UserRoleApplication::query()->where('type', self::TYPE)
            ->when(! $review, fn ($query) => $query->where('user_id', $request->user()->id))
            ->when($request->filled('application'), fn ($query) => $query->orderByRaw('user_role_applications.id = ? desc', [$request->integer('application')]))
            ->with('user:id,name')->latest('updated_at')->paginate(20)->withQueryString();
        $clubs = Club::query()->where(function ($query) use ($request) {
            $query->where('owner_id', $request->user()->id)
                ->orWhereHas('users', fn ($members) => $members->where('users.id', $request->user()->id));
        })->get()->filter(fn ($club) => $request->user()->can('update', $club))
            ->map(fn ($club) => ['id' => $club->id, 'name' => $club->name])->values();
        $payload = [
            'applications' => $applications,
            'clubs' => $clubs,
            'review' => $review,
            'canReview' => $request->user()->can('system.manage'),
            'labels' => __('creator'),
        ];

        return $request->expectsJson() ? response()->json(['data' => $payload])
            : Inertia::render('Auth/Dashboard/Learning/CreatorApplications', $payload);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['athlete', 'trainer', 'club'])],
            'club_id' => ['nullable', 'required_if:kind,club', 'integer', 'exists:clubs,id'],
            'topic' => ['required', 'string', 'max:200'],
            'experience' => ['required', 'string', 'max:2000'],
            'message' => ['required', 'string', 'max:4000'],
        ]);
        if ($data['kind'] === 'club') {
            $club = Club::findOrFail($data['club_id']);
            \Illuminate\Support\Facades\Gate::authorize('update', $club);
        }
        $application = DB::transaction(function () use ($request, $data) {
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $clubId = $data['kind'] === 'club' ? (int) $data['club_id'] : null;
            $existing = UserRoleApplication::where('type', self::TYPE)
                ->where('user_id', $request->user()->id)->whereIn('status', ['pending', 'approved'])
                ->get()->contains(fn ($item) => ($item->application_data['club_id'] ?? null) === $clubId);
            if ($existing) {
                throw ValidationException::withMessages(['message' => __('creator.duplicate')]);
            }
            return UserRoleApplication::create([
                'user_id' => $request->user()->id, 'type' => self::TYPE,
                'status' => 'pending', 'message' => $data['message'], 'requested_at' => now(),
                'application_data' => [
                    'kind' => $data['kind'], 'club_id' => $clubId,
                    'club_name' => isset($clubId) ? Club::findOrFail($clubId)->name : null,
                    'topic' => $data['topic'], 'experience' => $data['experience'], 'replies' => [],
                ],
            ]);
        });
        foreach (User::permission('system.manage')->get() as $admin) {
            AppNotification::sendLocalized($admin, 'learning.creator_requested', 'creator.new_request', 'creator.new_request_body',
                ['name' => $request->user()->name], ['application_id' => $application->id,
                    'url' => route('auth.learning.creator.index', ['review' => 1, 'application' => $application->id])]);
        }

        return $request->expectsJson() ? response()->json(['message' => __('creator.submitted')], 201)
            : back()->with('success', __('creator.submitted'));
    }

    public function reply(Request $request, UserRoleApplication $application)
    {
        abort_unless($request->user()->can('system.manage'), 403);
        abort_unless($application->type === self::TYPE, 404);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
        ]);
        DB::transaction(function () use ($request, $application, $data) {
            $locked = UserRoleApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $details = $locked->application_data;
            $details['replies'][] = ['message' => $data['message'], 'status' => $data['status'],
                'author' => $request->user()->name, 'created_at' => now()->toIso8601String()];
            $locked->update(['application_data' => $details, 'status' => $data['status'],
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        });
        AppNotification::sendLocalized($application->user_id, 'learning.creator_response', 'creator.response_title', 'creator.response_body',
            [], ['application_id' => $application->id,
                'url' => route('auth.learning.creator.index', ['application' => $application->id])]);

        return $request->expectsJson() ? response()->json(['message' => __('creator.sent')])
            : back()->with('success', __('creator.sent'));
    }
}
