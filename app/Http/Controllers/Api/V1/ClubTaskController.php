<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\FileResource;
use App\Models\Club;
use App\Models\ClubTask;
use App\Models\ClubTaskComment;
use App\Models\Event;
use App\Models\File;
use App\Models\Team;
use App\Models\User;
use App\Services\FileService;
use App\Support\Api\V1\IdempotentCreation;
use App\Support\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClubTaskController extends Controller
{
    private const STATUSES = ['open', 'read', 'in_progress', 'waiting', 'done'];

    private const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    private const VISIBILITIES = ['personal', 'shared', 'team', 'club'];

    private const ASSIGNMENT_MODES = ['single', 'shared_all', 'open_claim'];

    public function __construct(private FileService $files) {}

    public function mine(Request $request)
    {
        $user = $request->user();
        $clubs = Club::query()
            ->linkedToUser($user)
            ->orderBy('name')
            ->get(['id', 'owner_id', 'name']);
        $tasks = collect();

        foreach ($clubs as $club) {
            $manager = $this->canManageClub($request, $club);
            $teamIds = $this->clubTeamIdsFor($club, $user);
            $clubTasks = ClubTask::query()
                ->where('club_id', $club->id)
                ->visibleInClub($user, $manager, $teamIds)
                ->with(['club:id,name', 'creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
                ->withCount(['comments', 'attachments'])
                ->get()
                ->reject(fn (ClubTask $task) => ($task->assignment_status[(string) $user->id] ?? null) === 'declined');
            $tasks = $tasks->concat($clubTasks);
        }

        $sort = (string) $request->query('sort', 'due');
        $tasks = $tasks
            ->sort(fn (ClubTask $left, ClubTask $right): int => $this->compareTasks($left, $right, $sort))
            ->values()
            ->map(fn (ClubTask $task) => $this->taskPayload($task, $request));

        return response()->json([
            'data' => $tasks,
            'meta' => [
                'clubs' => $clubs->map(fn (Club $club) => [
                    'id' => $club->id,
                    'name' => $club->name,
                ])->values(),
                'statuses' => self::STATUSES,
                'priorities' => self::PRIORITIES,
                'visibilities' => self::VISIBILITIES,
                'assignment_modes' => self::ASSIGNMENT_MODES,
            ],
        ]);
    }

    public function index(Request $request, Club $club)
    {
        $this->authorizeTaskAccess($request, $club);
        $manager = $this->canManageClub($request, $club);
        $user = $request->user();
        $teamIds = $this->clubTeamIdsFor($club, $user);

        $sort = (string) $request->query('sort', 'due');
        $tasks = ClubTask::query()
            ->where('club_id', $club->id)
            ->visibleInClub($user, $manager, $teamIds)
            ->with(['club:id,name', 'creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
            ->withCount(['comments', 'attachments'])
            ->get()
            ->reject(fn (ClubTask $task) => ($task->assignment_status[(string) $user->id] ?? null) === 'declined')
            ->sort(fn (ClubTask $left, ClubTask $right): int => $this->compareTasks($left, $right, $sort))
            ->values()
            ->map(fn (ClubTask $task) => $this->taskPayload($task, $request));

        return response()->json([
            'data' => $tasks,
            'meta' => $this->metaPayload($club, $user, $manager, $request),
        ]);
    }

    public function store(Request $request, Club $club)
    {
        $this->authorizeTaskAccess($request, $club);
        $data = $this->validatedTaskData($request, $club);
        $data = $this->applyMemberTaskDefaults($request, $club, $data);
        $data = $this->normalizeAssignmentData($data);
        $task = IdempotentCreation::run(
            $request,
            fn () => ClubTask::create([
                'club_id' => $club->id,
                'created_by' => $request->user()->id,
                ...$this->taskAttributes($data),
                'assignment_status' => $this->initialAssignmentStatus($request, $data),
                'participant_progress' => $this->initialParticipantProgress($data),
                'activity_log' => [$this->activityEntry('created', $request->user())],
            ]),
            function (int $id) use ($request, $club) {
                $current = ClubTask::query()->where('club_id', $club->id)
                    ->where('created_by', $request->user()->id)->findOrFail($id);
                $this->authorizeTaskAccess($request, $club, $current);

                return $current;
            },
        );
        $task->load(['club:id,name', 'creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
            ->loadCount(['comments', 'attachments']);

        if ($task->wasRecentlyCreated) {
            $this->notifyNewParticipants($task, $club, $request->user(), []);
        }

        $headers = $task->wasRecentlyCreated ? [] : ['X-Idempotent-Replay' => 'true'];

        return response()->json(['data' => $this->taskPayload($task, $request)], 201, $headers);
    }

    public function update(Request $request, Club $club, ClubTask $task)
    {
        $this->authorizeTaskAccess($request, $club, $task, 'update');
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'required', Rule::in(self::STATUSES)],
            'priority' => ['sometimes', 'required', Rule::in(self::PRIORITIES)],
            'visibility' => ['sometimes', 'required', Rule::in(self::VISIBILITIES)],
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('club_id', $club->id)],
            'assigned_to' => ['nullable', 'integer'],
            'participant_ids' => ['nullable', 'array', 'max:50'],
            'participant_ids.*' => ['integer'],
            'assignment_mode' => ['sometimes', 'required', Rule::in(self::ASSIGNMENT_MODES)],
            'checklist' => ['nullable', 'array', 'max:50'],
            'checklist.*.title' => ['required_with:checklist', 'string', 'max:255'],
            'checklist.*.done' => ['nullable', 'boolean'],
            'checklist.*.assigned_to' => ['nullable', 'integer'],
            'checklist.*.description' => ['nullable', 'string', 'max:1000'],
            'checklist.*.due_at' => ['nullable', 'date'],
            'checklist.*.attachment_name' => ['nullable', 'string', 'max:160'],
            'checklist.*.attachment_url' => ['nullable', 'url:http,https', 'max:2048'],
            'checklist.*.attachment_file_id' => ['nullable', 'integer'],
            'attachment_links' => ['nullable', 'array', 'max:20'],
            'attachment_links.*.title' => ['nullable', 'string', 'max:160'],
            'attachment_links.*.url' => ['required_with:attachment_links', 'url:http,https', 'max:2048'],
            'start_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'completed' => ['sometimes', 'required', 'boolean'],
            'updated_at' => ['nullable', 'date'],
            'revision' => ['sometimes', 'string', 'size:64'],
        ]);

        $this->ensureAssignableUsers($request, $club, $data);
        $this->ensureMemberCanSetVisibility($request, $club, $data, $task);
        $task = $this->changeTask($request, $club, $task, 'update', function (ClubTask $task) use ($request, $data, &$previousParticipantIds) {
            $this->ensureNotStale($task, $data['updated_at'] ?? null, $data['revision'] ?? null);
            $changesAssignment = count(array_intersect(['assigned_to', 'participant_ids', 'assignment_mode'], array_keys($data))) > 0;
            if ($changesAssignment) {
                $data = $this->normalizeAssignmentData($data, $task);
            }
            $previousAssignee = $task->assigned_to;
            $previousParticipantIds = $this->taskParticipantIds($task);
            $previousStatus = $task->status;
            if (array_key_exists('due_at', $data) && $data['due_at'] === null) {
                $data['due_time'] = null;
            }
            $task->fill($this->taskAttributes($data, false));
            if ($changesAssignment) {
                $task->assignment_status = $this->mergedAssignmentStatus($task, $request, $data, $previousAssignee);
                $task->participant_progress = $this->mergedParticipantProgress($task, $data);
            }
            if (array_key_exists('completed', $data)) {
                $task->status = $data['completed'] ? 'done' : ($task->status === 'done' ? 'open' : $task->status);
                $task->completed_at = $data['completed'] ? now() : null;
            } elseif (array_key_exists('status', $data)) {
                $task->completed_at = $data['status'] === 'done' ? ($task->completed_at ?? now()) : null;
            }
            $activityType = $previousStatus !== $task->status ? 'status_changed' : 'updated';
            $this->appendActivity($task, $activityType, $request->user(), [
                'from' => $previousStatus,
                'to' => $task->status,
            ]);
            $task->save();
        });
        $task->load(['club:id,name', 'creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
            ->loadCount(['comments', 'attachments']);
        $this->notifyNewParticipants($task, $club, $request->user(), $previousParticipantIds);

        return response()->json(['data' => $this->taskPayload($task, $request)]);
    }

    public function destroy(Request $request, Club $club, ClubTask $task)
    {
        $task = $this->changeTask($request, $club, $task, 'update', function (ClubTask $task) use ($request, $club) {
            abort_unless($this->canDeleteTask($request, $club, $task), 403);
            $this->ensureNotStale($task, null, $request->validate(['revision' => ['sometimes', 'string', 'size:64']])['revision'] ?? null);
            $task->delete();
        });

        return response()->noContent();
    }

    public function updateProgress(Request $request, Club $club, ClubTask $task)
    {
        $task = $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request, &$data) {
            abort_unless($this->isAssignedParticipant($task, $request->user()), 403);
            abort_if(in_array($task->assignment_status[(string) $request->user()->id] ?? null, ['pending', 'declined'], true), 403);

            $data = $request->validate([
                'status' => ['required', Rule::in(self::STATUSES)],
                'expected_status' => ['sometimes', Rule::in(self::STATUSES)],
            ]);
            $userId = (int) $request->user()->id;
            $progress = $task->participant_progress ?? [];
            if (isset($data['expected_status'])) {
                abort_unless(($progress[(string) $userId] ?? 'open') === $data['expected_status'], 409, 'Task progress was changed. Please reload.');
            }
            $progress[(string) $userId] = $data['status'];
            $task->participant_progress = $progress;
            $this->syncTaskStatusFromParticipantProgress($task);
            $this->appendActivity($task, 'progress_changed', $request->user(), ['to' => $data['status']]);
            $task->save();
        });
        $this->notifyProgressRecipients($task, $club, $request->user(), $data['status']);
        $task->load(['club:id,name', 'creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
            ->loadCount(['comments', 'attachments']);

        return response()->json(['data' => $this->taskPayload($task, $request)]);
    }

    public function toggleChecklistItem(Request $request, Club $club, ClubTask $task, int $index)
    {
        $task = $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request, $club, $index) {
            abort_unless($this->canToggleChecklist($request, $club, $task), 403);
            $checklist = array_values($task->checklist ?? []);
            abort_unless(array_key_exists($index, $checklist), 404);
            $checklist[$index]['done'] = ! (bool) ($checklist[$index]['done'] ?? false);
            $task->checklist = $checklist;
            $this->appendActivity($task, 'checklist_updated', $request->user(), [
                'item' => $checklist[$index]['title'] ?? '',
                'done' => $checklist[$index]['done'],
            ]);
            $task->save();
        });
        $task->load(['club:id,name', 'creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
            ->loadCount(['comments', 'attachments']);

        return response()->json(['data' => $this->taskPayload($task, $request)]);
    }

    public function comment(Request $request, Club $club, ClubTask $task)
    {
        $task = $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request, &$comment) {
            $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
            $comment = IdempotentCreation::run(
                $request,
                fn () => $task->comments()->create([
                    'user_id' => $request->user()->id,
                    'body' => trim($data['body']),
                ]),
                fn (int $id) => $task->comments()->where('user_id', $request->user()->id)->findOrFail($id),
            );
            $comment->load('user:id,name,profile_photo_path');
            if ($comment->wasRecentlyCreated) {
                $this->appendActivity($task, 'commented', $request->user());
                $task->save();
            }
        });
        if ($comment->wasRecentlyCreated) {
            $this->notifyCommentRecipients($task, $club, $request->user(), $comment);
        }

        $headers = $comment->wasRecentlyCreated ? [] : ['X-Idempotent-Replay' => 'true'];

        return response()->json(['data' => $this->commentPayload($comment, $request, $club, $task)], 201, $headers);
    }

    public function updateComment(Request $request, Club $club, ClubTask $task, ClubTaskComment $comment)
    {
        $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request, &$comment) {
            abort_unless((int) $comment->club_task_id === (int) $task->id, 404);
            abort_unless((int) $comment->user_id === (int) $request->user()->id, 403);
            $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
            $comment->body = trim($data['body']);
            $comment->save();
            $comment->load('user:id,name,profile_photo_path');
        });

        return response()->json(['data' => $this->commentPayload($comment, $request, $club, $task)]);
    }

    public function deleteComment(Request $request, Club $club, ClubTask $task, ClubTaskComment $comment)
    {
        $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request, $club, $comment) {
            abort_unless((int) $comment->club_task_id === (int) $task->id, 404);
            $canDelete = (int) $comment->user_id === (int) $request->user()->id
                || ($this->canManageClub($request, $club) && in_array($task->visibility, ['club', 'team'], true));
            abort_unless($canDelete, 403);
            $comment->delete();
        });

        return response()->noContent();
    }

    public function attach(Request $request, Club $club, ClubTask $task)
    {
        $this->authorizeTaskAccess($request, $club, $task, 'comment');
        $request->validate([
            'attachments' => ['required', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm,ogg,pdf,doc,docx,xls,xlsx,csv,txt,zip', 'max:51200'],
        ]);

        // Optimize the files outside the task lock. Only bind them once the
        // latest task and the uploader's current membership have been checked.
        $files = [];
        try {
            foreach ($request->file('attachments', []) as $upload) {
                $files[] = $this->files->upload($request->user(), $upload, [
                    'audience' => File::TASK_ATTACHMENT,
                    'club_id' => $club->id,
                    'team_id' => $task->team_id,
                ]);
            }

            $this->changeTask($request, $club, $task, 'comment', function (ClubTask $current) use ($request, $task, $files) {
                abort_if((int) $current->team_id !== (int) $task->team_id, 409);
                $current->attachments()->syncWithoutDetaching(
                    collect($files)->mapWithKeys(fn (File $file) => [
                        $file->id => ['uploaded_by' => $request->user()->id],
                    ])->all()
                );
                $this->appendActivity($current, 'attachments_added', $request->user(), ['count' => count($files)]);
                $current->save();
            });
        } catch (\Throwable $error) {
            $this->files->deleteMany($files);
            throw $error;
        }

        $this->notifyAttachmentRecipients($task, $club, $request->user(), count($files));

        return response()->json(['data' => array_map(
            fn (File $file) => [
                ...(new FileResource($file))->resolve($request),
                'uploaded_by' => $request->user()->id,
                'can_detach' => true,
            ],
            $files,
        )], 201);
    }

    public function detach(Request $request, Club $club, ClubTask $task, int $file)
    {
        $task = $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request, $club, $file) {
            $attachment = $task->attachments()->where('files.id', $file)->first();
            abort_unless($attachment !== null, 404);
            $isUploader = (int) ($attachment->pivot->uploaded_by ?? 0) === (int) $request->user()->id;
            abort_unless($isUploader || $this->canMutateTask($task, $request->user(), $this->canManageClub($request, $club)), 403);
            $task->attachments()->detach($file);
            $this->appendActivity($task, 'attachment_removed', $request->user());
            $task->save();
        });

        return response()->noContent();
    }

    public function acceptAssignment(Request $request, Club $club, ClubTask $task)
    {
        $task = $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request) {
            abort_unless($this->isAssignedParticipant($task, $request->user()), 403);

            $status = $task->assignment_status ?? [];
            $userId = (int) $request->user()->id;
            $status[(string) $userId] = 'accepted';
            if ($this->effectiveAssignmentMode($task) === 'open_claim' && ! $task->assigned_to) {
                foreach ($status as $id => $value) {
                    if ((int) $id !== $userId && $value === 'pending') {
                        $status[$id] = 'declined';
                    }
                }
                $task->assigned_to = $userId;
                $task->participant_ids = [$userId];
            }
            $task->assignment_status = $status;
            $progress = $this->effectiveAssignmentMode($task) === 'open_claim'
                ? [(string) $userId => ($task->participant_progress[(string) $userId] ?? 'open')]
                : ($task->participant_progress ?? []);
            $progress[(string) $userId] ??= 'open';
            $task->participant_progress = $progress;
            $this->appendActivity($task, 'assignment_accepted', $request->user());
            $task->save();
        });
        $this->notifyAssignmentResponse($task, $club, $request->user(), 'accepted');
        $task->load(['creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
            ->loadCount(['comments', 'attachments']);

        return response()->json(['data' => $this->taskPayload($task, $request)]);
    }

    public function declineAssignment(Request $request, Club $club, ClubTask $task)
    {
        $task = $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request) {
            abort_unless($this->isAssignedParticipant($task, $request->user()), 403);

            $this->removeParticipantFromTask($task, $request->user(), 'assignment_declined');
        });
        $this->notifyAssignmentResponse($task, $club, $request->user(), 'declined');
        $task->load(['creator:id,name,profile_photo_path', 'assignee:id,name,profile_photo_path', 'team:id,name', 'comments.user:id,name,profile_photo_path', 'attachments'])
            ->loadCount(['comments', 'attachments']);

        return response()->json(['data' => $this->taskPayload($task, $request)]);
    }

    public function leave(Request $request, Club $club, ClubTask $task)
    {
        $task = $this->changeTask($request, $club, $task, 'comment', function (ClubTask $task) use ($request) {
            abort_unless($this->canLeaveTask($task, $request->user()), 403);

            $this->removeParticipantFromTask($task, $request->user(), 'left');
        });

        return response()->noContent();
    }

    private function validatedTaskData(Request $request, Club $club): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'priority' => ['nullable', Rule::in(self::PRIORITIES)],
            'visibility' => ['nullable', Rule::in(self::VISIBILITIES)],
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('club_id', $club->id)],
            'assigned_to' => ['nullable', 'integer'],
            'participant_ids' => ['nullable', 'array', 'max:50'],
            'participant_ids.*' => ['integer'],
            'assignment_mode' => ['nullable', Rule::in(self::ASSIGNMENT_MODES)],
            'checklist' => ['nullable', 'array', 'max:50'],
            'checklist.*.title' => ['required_with:checklist', 'string', 'max:255'],
            'checklist.*.done' => ['nullable', 'boolean'],
            'checklist.*.assigned_to' => ['nullable', 'integer'],
            'checklist.*.description' => ['nullable', 'string', 'max:1000'],
            'checklist.*.due_at' => ['nullable', 'date'],
            'checklist.*.attachment_name' => ['nullable', 'string', 'max:160'],
            'checklist.*.attachment_url' => ['nullable', 'url:http,https', 'max:2048'],
            'checklist.*.attachment_file_id' => ['nullable', 'integer'],
            'attachment_links' => ['nullable', 'array', 'max:20'],
            'attachment_links.*.title' => ['nullable', 'string', 'max:160'],
            'attachment_links.*.url' => ['required_with:attachment_links', 'url:http,https', 'max:2048'],
            'start_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date'],
            'due_time' => ['nullable', 'date_format:H:i'],
        ]);
        $this->ensureAssignableUsers($request, $club, $data);
        $this->ensureMemberCanSetVisibility($request, $club, $data);

        return $data;
    }

    private function authorizeTaskAccess(Request $request, Club $club, ?ClubTask $task = null, string $ability = 'read'): void
    {
        $user = $request->user();
        $canUseClubTasks = $this->canManageClub($request, $club)
            || (int) $club->owner_id === (int) $user->id
            || Club::query()
                ->linkedToUser($user)
                ->whereKey($club->id)
                ->exists();

        abort_unless($canUseClubTasks, 403);

        if (! $task) {
            return;
        }

        $managesClub = $this->canManageClub($request, $club) && (int) $task->club_id === (int) $club->id;
        if ($ability === 'update') {
            abort_unless($this->canMutateTask($task, $user, $managesClub), 403);
        }
        abort_unless((int) $task->club_id === (int) $club->id, 404);
        abort_unless($task->visibleToMember($user, $managesClub), 403);
    }

    private function canManageClub(Request $request, Club $club): bool
    {
        return Gate::forUser($request->user())->allows('update', $club);
    }

    private function canMutateTask(ClubTask $task, User $user, bool $managesClub = false): bool
    {
        if ((int) $task->created_by === (int) $user->id) {
            return true;
        }

        return $managesClub && in_array($task->visibility, ['club', 'team'], true);
    }

    private function canDeleteTask(Request $request, Club $club, ClubTask $task): bool
    {
        return $this->canMutateTask($task, $request->user(), $this->canManageClub($request, $club));
    }

    private function canToggleChecklist(Request $request, Club $club, ClubTask $task): bool
    {
        $user = $request->user();
        if ($this->canMutateTask($task, $user, $this->canManageClub($request, $club))) {
            return true;
        }

        return $this->isAssignedParticipant($task, $user)
            && ! in_array($task->assignment_status[(string) $user->id] ?? null, ['pending', 'declined'], true);
    }

    private function compareTasks(ClubTask $left, ClubTask $right, string $sort): int
    {
        $leftDone = $left->completed_at !== null;
        $rightDone = $right->completed_at !== null;
        if ($leftDone !== $rightDone) {
            return $leftDone <=> $rightDone;
        }

        if ($sort === 'priority') {
            $prioDiff = $this->priorityWeight((string) $right->priority) <=> $this->priorityWeight((string) $left->priority);
            if ($prioDiff !== 0) {
                return $prioDiff;
            }
        } elseif ($sort === 'newest') {
            return $right->id <=> $left->id;
        }

        $leftDue = $left->due_at?->format('Y-m-d');
        $rightDue = $right->due_at?->format('Y-m-d');
        if ($leftDue !== $rightDue) {
            if ($leftDue === null) {
                return 1;
            }
            if ($rightDue === null) {
                return -1;
            }

            return $leftDue <=> $rightDue;
        }

        return $right->id <=> $left->id;
    }

    private function priorityWeight(string $priority): int
    {
        return match ($priority) {
            'urgent' => 4,
            'high' => 3,
            'normal' => 2,
            'low' => 1,
            default => 0,
        };
    }

    private function canLeaveTask(ClubTask $task, User $user): bool
    {
        return (int) $task->created_by !== (int) $user->id
            && $this->isAssignedParticipant($task, $user);
    }

    private function isAssignedParticipant(ClubTask $task, User $user): bool
    {
        return (int) $task->assigned_to === (int) $user->id
            || in_array((int) $user->id, array_map('intval', $task->participant_ids ?? []), true);
    }

    private function removeParticipantFromTask(ClubTask $task, User $user, string $activityType): void
    {
        $userId = (int) $user->id;
        $status = $task->assignment_status ?? [];
        $status[(string) $userId] = 'declined';
        $task->assignment_status = $status;
        if ((int) $task->assigned_to === $userId) {
            $task->assigned_to = null;
        }
        $task->participant_ids = collect($task->participant_ids ?? [])
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $userId)
            ->values()
            ->all();
        $progress = $task->participant_progress ?? [];
        unset($progress[(string) $userId]);
        $task->participant_progress = $progress;
        $this->appendActivity($task, $activityType, $user);
        $task->save();
    }

    private function initialAssignmentStatus(Request $request, array $data): array
    {
        $actorId = (int) $request->user()->id;

        return collect($data['participant_ids'] ?? [])
            ->push($data['assigned_to'] ?? null)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->mapWithKeys(fn (int $id) => [(string) $id => $id === $actorId ? 'accepted' : 'pending'])
            ->all();
    }

    private function initialParticipantProgress(array $data): array
    {
        return $this->participantIdsFromData($data)
            ->mapWithKeys(fn (int $id) => [(string) $id => 'open'])
            ->all();
    }

    private function mergedParticipantProgress(ClubTask $task, array $data): array
    {
        $ids = $this->participantIdsFromData([
            'participant_ids' => $data['participant_ids'] ?? $task->participant_ids,
            'assigned_to' => array_key_exists('assigned_to', $data) ? $data['assigned_to'] : $task->assigned_to,
        ]);
        $progress = $task->participant_progress ?? [];

        return $ids->mapWithKeys(fn (int $id) => [
            (string) $id => $progress[(string) $id] ?? 'open',
        ])->all();
    }

    private function mergedAssignmentStatus(ClubTask $task, Request $request, array $data, ?int $previousAssignee): array
    {
        $status = $task->assignment_status ?? [];
        $actorId = (int) $request->user()->id;
        $currentIds = collect($data['participant_ids'] ?? $task->participant_ids ?? [])
            ->push(array_key_exists('assigned_to', $data) ? $data['assigned_to'] : $task->assigned_to)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        foreach ($currentIds as $id) {
            if ($id === $actorId) {
                $status[(string) $id] = 'accepted';

                continue;
            }

            $newPrimaryAssignee = array_key_exists('assigned_to', $data)
                && (int) ($data['assigned_to'] ?? 0) === $id
                && (int) $previousAssignee !== $id;
            if (! array_key_exists((string) $id, $status) || $newPrimaryAssignee) {
                $status[(string) $id] = 'pending';
            }
        }

        return collect($status)
            ->only($currentIds->map(fn (int $id) => (string) $id)->all())
            ->all();
    }

    private function clubTeamIdsFor(Club $club, User $user)
    {
        return Team::query()
            ->where('club_id', $club->id)
            ->whereHas('users', fn ($query) => $query->where('users.id', $user->id))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    // A route-bound task may already be stale by the time the request runs.
    // Read the latest row under the lock before checking access and merging
    // JSON fields. Notifications and file uploads stay outside the transaction.
    private function changeTask(Request $request, Club $club, ClubTask $task, string $ability, \Closure $change): ClubTask
    {
        return DB::transaction(function () use ($request, $club, $task, $ability, $change) {
            $current = ClubTask::query()->where('club_id', $club->id)->lockForUpdate()->findOrFail($task->id);
            $this->authorizeTaskAccess($request, $club, $current, $ability);
            $change($current);

            return $current;
        });
    }

    // SQL timestamps only resolve to seconds. Hash the editable state, not
    // comments or the activity feed, and normalize SQL TIME to the UI's H:i.
    private function revision(ClubTask $task): string
    {
        $state = $task->only([
            'id', 'title', 'description', 'priority', 'status', 'visibility',
            'team_id', 'assigned_to', 'assignment_mode', 'participant_ids',
            'assignment_status', 'participant_progress', 'checklist', 'attachment_links',
        ]);
        $state['start_at'] = $task->start_at?->format('Y-m-d');
        $state['due_at'] = $task->due_at?->format('Y-m-d');
        $state['due_time'] = substr((string) $task->due_time, 0, 5);

        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
    }

    private function ensureNotStale(ClubTask $task, ?string $updatedAt, ?string $revision): void
    {
        if ($revision !== null) {
            abort_unless(hash_equals($this->revision($task), $revision), 409, 'Task was changed by someone else. Please reload and try again.');

            return;
        }

        if (! $updatedAt) {
            return;
        }

        $clientTimestamp = Carbon::parse($updatedAt)->utc();
        $serverTimestamp = $task->updated_at?->utc();
        abort_if($serverTimestamp && $clientTimestamp->lt($serverTimestamp), 409, 'Task was changed by someone else. Please reload and try again.');
    }

    private function taskAttributes(array $data, bool $withDefaults = true): array
    {
        $attributes = [];
        foreach (['title', 'description', 'status', 'priority', 'visibility', 'team_id', 'assigned_to', 'assignment_mode', 'start_at', 'due_at', 'due_time'] as $key) {
            if (array_key_exists($key, $data)) {
                $attributes[$key] = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
            }
        }
        if ($withDefaults) {
            $attributes['status'] ??= 'open';
            $attributes['priority'] ??= 'normal';
            $attributes['visibility'] ??= 'club';
            $attributes['assignment_mode'] ??= $this->assignmentModeFromData($data);
        }
        if (array_key_exists('participant_ids', $data)) {
            $attributes['participant_ids'] = array_values(array_unique(array_map('intval', $data['participant_ids'] ?? [])));
        }
        if (array_key_exists('checklist', $data)) {
            $attributes['checklist'] = collect($data['checklist'] ?? [])
                ->map(function (array $item): array {
                    $description = trim((string) ($item['description'] ?? ''));
                    $dueAt = trim((string) ($item['due_at'] ?? ''));
                    $attachmentUrl = trim((string) ($item['attachment_url'] ?? ''));
                    $attachmentName = trim((string) ($item['attachment_name'] ?? ''));
                    $attachmentFileId = isset($item['attachment_file_id']) && $item['attachment_file_id'] !== '' ? (int) $item['attachment_file_id'] : null;

                    return [
                        'title' => trim((string) $item['title']),
                        'done' => (bool) ($item['done'] ?? false),
                        'assigned_to' => isset($item['assigned_to']) && $item['assigned_to'] !== '' ? (int) $item['assigned_to'] : null,
                        'description' => $description !== '' ? $description : null,
                        'due_at' => $dueAt !== '' ? $dueAt : null,
                        'attachment_name' => $attachmentUrl !== '' ? ($attachmentName !== '' ? $attachmentName : (parse_url($attachmentUrl, PHP_URL_HOST) ?: $attachmentUrl)) : null,
                        'attachment_url' => $attachmentUrl !== '' ? $attachmentUrl : null,
                        'attachment_file_id' => $attachmentUrl !== '' ? $attachmentFileId : null,
                    ];
                })
                ->filter(fn (array $item) => $item['title'] !== '')
                ->values()
                ->all();
        }
        if (array_key_exists('attachment_links', $data)) {
            $attributes['attachment_links'] = collect($data['attachment_links'] ?? [])
                ->map(function (array $item): array {
                    $url = trim((string) $item['url']);
                    $title = trim((string) ($item['title'] ?? ''));

                    return [
                        'title' => $title !== '' ? $title : (parse_url($url, PHP_URL_HOST) ?: $url),
                        'url' => $url,
                    ];
                })
                ->filter(fn (array $item) => $item['url'] !== '')
                ->values()
                ->all();
        }
        if (($attributes['status'] ?? null) === 'done') {
            $attributes['completed_at'] = now();
        }

        return $attributes;
    }

    private function normalizeAssignmentData(array $data, ?ClubTask $task = null): array
    {
        $replacingSingleAssignee = $task
            && array_key_exists('assigned_to', $data)
            && ! array_key_exists('participant_ids', $data)
            && ($data['assignment_mode'] ?? $this->effectiveAssignmentMode($task)) === 'single';
        $participantIds = collect($replacingSingleAssignee ? [] : ($data['participant_ids'] ?? $task?->participant_ids ?? []))
            ->push(array_key_exists('assigned_to', $data) ? $data['assigned_to'] : $task?->assigned_to)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $mode = $data['assignment_mode'] ?? ($task ? $this->effectiveAssignmentMode($task) : $this->assignmentModeFromData($data));

        abort_if($mode === 'single' && $participantIds->count() > 1, 422, 'Direct assignment supports only one responsible person.');
        $data['assignment_mode'] = $mode;
        $data['participant_ids'] = $participantIds->all();
        $data['assigned_to'] = $mode === 'single' ? $participantIds->first() : null;

        return $data;
    }

    private function assignmentModeFromData(array $data): string
    {
        $ids = $this->participantIdsFromData($data);

        return $ids->count() > 1 || (! ($data['assigned_to'] ?? null) && $ids->isNotEmpty())
            ? 'open_claim'
            : 'single';
    }

    private function effectiveAssignmentMode(ClubTask $task): string
    {
        if (in_array($task->assignment_mode, self::ASSIGNMENT_MODES, true)) {
            return $task->assignment_mode;
        }

        return $this->assignmentModeFromData([
            'participant_ids' => $task->participant_ids,
            'assigned_to' => $task->assigned_to,
        ]);
    }

    private function participantIdsFromData(array $data)
    {
        return collect($data['participant_ids'] ?? [])
            ->push($data['assigned_to'] ?? null)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    private function taskParticipantIds(ClubTask $task): array
    {
        return $this->participantIdsFromData([
            'participant_ids' => $task->participant_ids,
            'assigned_to' => $task->assigned_to,
        ])->all();
    }

    private function syncTaskStatusFromParticipantProgress(ClubTask $task): void
    {
        $progress = collect($task->participant_progress ?? []);
        $activeIds = collect($this->taskParticipantIds($task))
            ->reject(fn (int $id) => ($task->assignment_status[(string) $id] ?? null) === 'declined');
        $statuses = $activeIds->map(fn (int $id) => $progress[(string) $id] ?? 'open');

        if ($this->effectiveAssignmentMode($task) !== 'shared_all') {
            $task->status = (string) ($statuses->first() ?? 'open');
        } elseif ($statuses->isNotEmpty() && $statuses->every(fn (string $status) => $status === 'done')) {
            $task->status = 'done';
        } elseif ($statuses->contains('in_progress')) {
            $task->status = 'in_progress';
        } elseif ($statuses->contains('waiting')) {
            $task->status = 'waiting';
        } elseif ($statuses->contains('read')) {
            $task->status = 'read';
        } else {
            $task->status = 'open';
        }
        $task->completed_at = $task->status === 'done' ? ($task->completed_at ?? now()) : null;
    }

    private function participantProgressPayload(ClubTask $task, $participants)
    {
        $assignmentStatus = $task->assignment_status ?? [];
        $progress = $task->participant_progress ?? [];

        return $participants->map(fn (array $participant) => [
            ...$participant,
            'status' => $progress[(string) $participant['id']] ?? 'open',
            'assignment_status' => $assignmentStatus[(string) $participant['id']] ?? '',
        ])->values();
    }

    private function activityEntry(string $type, User $actor, array $data = []): array
    {
        return [
            'type' => $type,
            'user' => ['id' => $actor->id, 'name' => $actor->name],
            'data' => $data,
            'created_at' => now()->toJSON(),
        ];
    }

    private function appendActivity(ClubTask $task, string $type, User $actor, array $data = []): void
    {
        $activity = collect($task->activity_log ?? [])
            ->push($this->activityEntry($type, $actor, $data))
            ->take(-100)
            ->values()
            ->all();
        $task->activity_log = $activity;
    }

    private function ensureAssignableUsers(Request $request, Club $club, array $data): void
    {
        $ids = collect($data['participant_ids'] ?? [])
            ->push($data['assigned_to'] ?? null)
            ->merge(collect($data['checklist'] ?? [])->pluck('assigned_to'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        if ($ids->isEmpty()) {
            return;
        }

        $allowed = $this->canManageClub($request, $club)
            ? $this->linkedUserIds($club)
            : $this->memberAssignableIds($club, $request->user());
        if ($ids->diff($allowed)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'participant_ids' => [__('Selected users must belong to this club and be assignable for you.')],
            ]);
        }
    }

    private function ensureMemberCanSetVisibility(Request $request, Club $club, array $data, ?ClubTask $task = null): void
    {
        $effectiveVisibility = $data['visibility'] ?? $task?->visibility;
        $effectiveTeamId = array_key_exists('team_id', $data) ? $data['team_id'] : $task?->team_id;
        if ($effectiveVisibility === 'team' && empty($effectiveTeamId)) {
            throw ValidationException::withMessages([
                'team_id' => [__('Select a team for team tasks.')],
            ]);
        }

        if ($this->canManageClub($request, $club)) {
            return;
        }

        $memberTeamIds = $this->clubTeamIdsFor($club, $request->user());
        if (isset($data['team_id']) && ! $memberTeamIds->contains((int) $data['team_id'])) {
            throw ValidationException::withMessages([
                'team_id' => [__('Select one of your teams.')],
            ]);
        }
        if (! array_key_exists('visibility', $data)) {
            return;
        }

        $allowedVisibilities = $memberTeamIds->isNotEmpty() ? ['personal', 'shared', 'team'] : ['personal', 'shared'];
        if (! in_array($data['visibility'], $allowedVisibilities, true)) {
            throw ValidationException::withMessages([
                'visibility' => [__('Members can only create personal, shared or own team tasks.')],
            ]);
        }
    }

    private function applyMemberTaskDefaults(Request $request, Club $club, array $data): array
    {
        if ($this->canManageClub($request, $club)) {
            return $data;
        }

        $assigneeIds = collect($data['participant_ids'] ?? [])
            ->push($data['assigned_to'] ?? null)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique();
        $hasOtherAssignee = $assigneeIds->contains(fn (int $id) => $id !== (int) $request->user()->id);
        if (! array_key_exists('visibility', $data) || ! in_array($data['visibility'], ['personal', 'shared', 'team'], true)) {
            $data['visibility'] = $hasOtherAssignee ? 'shared' : 'personal';
        }

        return $data;
    }

    private function memberAssignableIds(Club $club, User $user)
    {
        $clubMemberIds = $this->linkedUserIds($club);
        $friendIds = $user->friendships()
            ->pluck('friend_id')
            ->map(fn ($id) => (int) $id);
        $myTeamIds = $this->clubTeamIdsFor($club, $user);
        $teammateIds = $myTeamIds->isNotEmpty()
            ? Team::query()
                ->whereIn('id', $myTeamIds)
                ->with('users:id')
                ->get()
                ->flatMap(fn (Team $team) => $team->users->pluck('id'))
                ->map(fn ($id) => (int) $id)
            : collect();

        return $friendIds
            ->merge($teammateIds)
            ->push($user->id)
            ->unique()
            ->intersect($clubMemberIds)
            ->values();
    }

    private function clubMemberIds(Club $club)
    {
        return $club->users()->pluck('users.id')
            ->push($club->owner_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    private function linkedUserIds(Club $club)
    {
        $teamUserIds = Team::query()
            ->where('club_id', $club->id)
            ->with('users:id')
            ->get()
            ->flatMap(fn (Team $team) => $team->users->pluck('id'));

        return $this->clubMemberIds($club)
            ->merge($teamUserIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    private function metaPayload(Club $club, User $user, bool $manager, ?Request $request = null): array
    {
        $memberIds = $manager ? $this->linkedUserIds($club) : $this->memberAssignableIds($club, $user);
        $teamIds = $manager
            ? Team::query()->where('club_id', $club->id)->pluck('id')
            : $this->clubTeamIdsFor($club, $user);

        $hasExplicitWindow = $request && ($request->filled('calendar_from') || $request->filled('calendar_to'));
        $calendarFrom = $request && $request->filled('calendar_from')
            ? Carbon::parse((string) $request->query('calendar_from'))->startOfDay()
            : now()->subYear();
        $calendarTo = $request && $request->filled('calendar_to')
            ? Carbon::parse((string) $request->query('calendar_to'))->endOfDay()
            : now()->addYear();
        if ($calendarTo->lt($calendarFrom)) {
            [$calendarFrom, $calendarTo] = [$calendarTo->copy()->startOfDay(), $calendarFrom->copy()->endOfDay()];
        }
        $calendarLimit = $hasExplicitWindow ? 2000 : 500;
        $calendarEventsRaw = Event::query()
            ->visibleTo($user)
            ->where('status', 'scheduled')
            ->whereBetween('start_time', [$calendarFrom, $calendarTo])
            ->where(function ($query) use ($club, $teamIds) {
                $query->where('club_id', $club->id)
                    ->when($teamIds->isNotEmpty(), fn ($query) => $query->orWhere(fn ($team) => $team->whereNull('club_id')->whereIn('team_id', $teamIds)));
            })
            ->orderBy('start_time')
            ->limit($calendarLimit + 1)
            ->get(['id', 'club_id', 'team_id', 'title', 'type', 'start_time', 'end_time', 'location_name', 'location_city']);
        $calendarHasMore = $calendarEventsRaw->count() > $calendarLimit;

        return [
            'members' => User::query()
                ->whereIn('id', $memberIds)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
                ->values(),
            'teams' => Team::query()
                ->whereIn('id', $teamIds)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Team $team) => ['id' => $team->id, 'name' => $team->name])
                ->values(),
            'statuses' => self::STATUSES,
            'priorities' => self::PRIORITIES,
            'visibilities' => $manager
                ? self::VISIBILITIES
                : ($teamIds->isNotEmpty() ? ['personal', 'shared', 'team'] : ['personal', 'shared']),
            'assignment_modes' => self::ASSIGNMENT_MODES,
            'calendar_window' => [
                'from' => $calendarFrom->toJSON(),
                'to' => $calendarTo->toJSON(),
                'has_more' => $calendarHasMore,
            ],
            'calendar_events' => $calendarEventsRaw
                ->take($calendarLimit)
                ->map(fn (Event $event) => [
                    'id' => $event->id,
                    'club_id' => $event->club_id,
                    'team_id' => $event->team_id,
                    'title' => $event->title,
                    'type' => $event->type,
                    'start_time' => $event->start_time?->toJSON(),
                    'end_time' => $event->end_time?->toJSON(),
                    'location' => trim(collect([$event->location_name, $event->location_city])->filter()->implode(', ')),
                ])
                ->values(),
        ];
    }

    private function taskPayload(ClubTask $task, Request $request): array
    {
        $checklistAssignees = User::query()
            ->whereIn('id', collect($task->checklist ?? [])->pluck('assigned_to')->filter()->unique())
            ->get(['id', 'name'])
            ->keyBy('id');
        $participants = User::query()
            ->whereIn('id', $this->taskParticipantIds($task))
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->values();

        return [
            'id' => $task->id,
            'club_id' => $task->club_id,
            'club' => $task->club ? ['id' => $task->club->id, 'name' => $task->club->name] : null,
            'team_id' => $task->team_id,
            'team' => $task->team ? ['id' => $task->team->id, 'name' => $task->team->name] : null,
            'created_by' => $task->created_by,
            'creator' => $task->creator ? ['id' => $task->creator->id, 'name' => $task->creator->name] : null,
            'assigned_to' => $task->assigned_to,
            'assignee' => $task->assignee ? ['id' => $task->assignee->id, 'name' => $task->assignee->name] : null,
            'assignment_status' => $task->assignment_status ?? [],
            'assignment_mode' => $this->effectiveAssignmentMode($task),
            'my_assignment_status' => (string) ($task->assignment_status[(string) $request->user()->id] ?? ''),
            'participant_ids' => $task->participant_ids ?? [],
            'participants' => $participants,
            'participant_progress' => $this->participantProgressPayload($task, $participants),
            'my_progress' => (string) ($task->participant_progress[(string) $request->user()->id] ?? ''),
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status,
            'priority' => $task->priority,
            'visibility' => $task->visibility,
            'relationship' => $this->taskRelationship($task, $request->user()),
            'is_creator' => (int) $task->created_by === (int) $request->user()->id,
            'is_assigned_to_me' => (int) $task->assigned_to === (int) $request->user()->id,
            'is_shared_with_me' => in_array((int) $request->user()->id, array_map('intval', $task->participant_ids ?? []), true),
            'requires_response' => ($task->assignment_status[(string) $request->user()->id] ?? null) === 'pending',
            'sport_year_period_id' => $task->sport_year_period_id,
            'start_at' => $task->start_at?->format('Y-m-d'),
            'due_at' => $task->due_at?->format('Y-m-d'),
            'due_time' => $task->due_time,
            'checklist' => collect($task->checklist ?? [])->map(function (array $item) use ($checklistAssignees): array {
                $assignedTo = $item['assigned_to'] ?? null;
                $assignee = $assignedTo ? $checklistAssignees->get((int) $assignedTo) : null;

                return [
                    ...$item,
                    'assigned_name' => $assignee?->name,
                ];
            })->values()->all(),
            'attachment_links' => $task->attachment_links ?? [],
            'comments_count' => (int) ($task->comments_count ?? $task->comments()->count()),
            'attachments_count' => (int) ($task->attachments_count ?? $task->attachments()->count()),
            'comments' => $task->relationLoaded('comments')
                ? $task->comments->sortBy('created_at')->map(fn (ClubTaskComment $comment) => $this->commentPayload($comment, $request, $task->club, $task))->values()
                : [],
            'attachments' => $task->relationLoaded('attachments')
                ? $task->attachments->map(function (File $file) use ($request, $task): array {
                    $uploadedBy = (int) ($file->pivot->uploaded_by ?? 0);
                    $managesClub = $task->club ? $this->canManageClub($request, $task->club) : false;

                    return [
                        ...(new FileResource($file))->resolve($request),
                        'uploaded_by' => $uploadedBy ?: null,
                        'can_detach' => $uploadedBy === (int) $request->user()->id
                            || $this->canMutateTask($task, $request->user(), $managesClub),
                    ];
                })->values()->all()
                : [],
            'completed_at' => $task->completed_at?->toJSON(),
            'created_at' => $task->created_at?->toJSON(),
            'updated_at' => $task->updated_at?->toJSON(),
            'revision' => $this->revision($task),
            'activity' => $task->activity_log ?? [],
            'can_update_progress' => $this->isAssignedParticipant($task, $request->user())
                && ! in_array($task->assignment_status[(string) $request->user()->id] ?? null, ['pending', 'declined'], true),
            'can_toggle_checklist' => $task->club ? $this->canToggleChecklist($request, $task->club, $task) : $this->canMutateTask($task, $request->user()),
            'can_update' => $this->canMutateTask($task, $request->user(), $task->club ? $this->canManageClub($request, $task->club) : false),
            'can_delete' => $task->club ? $this->canDeleteTask($request, $task->club, $task) : $this->canMutateTask($task, $request->user()),
            'can_leave' => $this->canLeaveTask($task, $request->user()),
        ];
    }

    private function taskRelationship(ClubTask $task, User $user): string
    {
        if ((int) $task->created_by === (int) $user->id) {
            return 'creator';
        }
        if ((int) $task->assigned_to === (int) $user->id) {
            return 'assigned';
        }
        if (in_array((int) $user->id, array_map('intval', $task->participant_ids ?? []), true)) {
            return 'shared';
        }

        return $task->visibility === 'team' ? 'team' : 'club';
    }

    private function notifyNewParticipants(ClubTask $task, Club $club, User $actor, array $previousParticipantIds): void
    {
        collect($this->taskParticipantIds($task))
            ->diff($previousParticipantIds)
            ->reject(fn (int $recipientId) => $recipientId === (int) $actor->id)
            ->each(fn (int $recipientId) => AppNotification::sendLocalized(
                $recipientId,
                'club.task.assigned',
                'organization.notifications.task_assigned_title',
                'organization.notifications.task_assigned_body',
                [
                    'club' => $club->name,
                    'task' => $task->title,
                    'user' => $actor->name,
                ],
                [
                    'club_id' => $club->id,
                    'task_id' => $task->id,
                    'assigned_by' => $actor->id,
                    'url' => '/club-cockpit?panel=tasks&club_id='.$club->id,
                    'mobile_url' => 'airmius://clubs/'.$club->id.'/tasks/'.$task->id,
                    'deep_link' => 'airmius://clubs/'.$club->id.'/tasks/'.$task->id,
                ],
                [
                    'category' => 'club',
                    'priority' => 'normal',
                    'dedupe_key' => 'club-task-assigned:'.$task->id.':'.$recipientId.':'.$task->updated_at?->timestamp,
                ],
            ));
    }

    private function notifyCommentRecipients(ClubTask $task, Club $club, User $actor, ClubTaskComment $comment): void
    {
        collect($task->participant_ids ?? [])
            ->push($task->assigned_to)
            ->push($task->created_by)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->reject(fn (int $id) => $id === (int) $actor->id)
            ->each(fn (int $recipientId) => AppNotification::sendLocalized(
                $recipientId,
                'club.task.comment',
                'organization.notifications.task_comment_title',
                'organization.notifications.task_comment_body',
                [
                    'club' => $club->name,
                    'task' => $task->title,
                    'user' => $actor->name,
                ],
                [
                    'club_id' => $club->id,
                    'task_id' => $task->id,
                    'comment_id' => $comment->id,
                    'commented_by' => $actor->id,
                    'url' => '/club-cockpit?panel=tasks&club_id='.$club->id,
                    'mobile_url' => 'airmius://clubs/'.$club->id.'/tasks/'.$task->id,
                    'deep_link' => 'airmius://clubs/'.$club->id.'/tasks/'.$task->id,
                ],
                [
                    'category' => 'club',
                    'priority' => 'normal',
                    'dedupe_key' => 'club-task-comment:'.$task->id.':'.$comment->id.':'.$recipientId,
                ],
            ));
    }

    private function notifyProgressRecipients(ClubTask $task, Club $club, User $actor, string $status): void
    {
        if (! in_array($status, ['in_progress', 'waiting', 'done'], true)) {
            return;
        }

        collect($this->taskParticipantIds($task))
            ->push($task->created_by)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->reject(fn (int $id) => $id === (int) $actor->id)
            ->each(fn (int $recipientId) => AppNotification::sendLocalized(
                $recipientId,
                'club.task.progress',
                'organization.notifications.task_progress_title',
                'organization.notifications.task_progress_body',
                [
                    'club' => $club->name,
                    'task' => $task->title,
                    'user' => $actor->name,
                    'status' => AppNotification::translatedReplacement(
                        'organization.notifications.task_status_'.$status,
                        $status,
                    ),
                ],
                $this->taskNotificationData($task, $club, ['changed_by' => $actor->id]),
                [
                    'category' => 'club',
                    'priority' => $status === 'done' ? 'normal' : 'low',
                    'dedupe_key' => 'club-task-progress:'.$task->id.':'.$recipientId.':'.$status.':'.$task->updated_at?->timestamp,
                ],
            ));
    }

    private function notifyAssignmentResponse(ClubTask $task, Club $club, User $actor, string $response): void
    {
        $creatorId = (int) $task->created_by;
        if (! $creatorId || $creatorId === (int) $actor->id) {
            return;
        }

        AppNotification::sendLocalized(
            $creatorId,
            'club.task.assignment_response',
            'organization.notifications.task_assignment_response_title',
            'organization.notifications.task_assignment_response_body',
            [
                'club' => $club->name,
                'task' => $task->title,
                'user' => $actor->name,
                'response' => AppNotification::translatedReplacement(
                    'organization.notifications.task_response_'.$response,
                    $response,
                ),
            ],
            $this->taskNotificationData($task, $club, ['responded_by' => $actor->id]),
            [
                'category' => 'club',
                'priority' => 'normal',
                'dedupe_key' => 'club-task-assignment-response:'.$task->id.':'.$actor->id.':'.$response,
            ],
        );
    }

    private function taskNotificationData(ClubTask $task, Club $club, array $extra = []): array
    {
        return [
            'club_id' => $club->id,
            'task_id' => $task->id,
            'url' => '/club-cockpit?panel=tasks&club_id='.$club->id,
            'mobile_url' => 'airmius://clubs/'.$club->id.'/tasks/'.$task->id,
            'deep_link' => 'airmius://clubs/'.$club->id.'/tasks/'.$task->id,
            ...$extra,
        ];
    }

    private function notifyAttachmentRecipients(ClubTask $task, Club $club, User $actor, int $count): void
    {
        collect($task->participant_ids ?? [])
            ->push($task->assigned_to)
            ->push($task->created_by)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->reject(fn (int $id) => $id === (int) $actor->id)
            ->each(fn (int $recipientId) => AppNotification::sendLocalized(
                $recipientId,
                'club.task.attachment',
                'organization.notifications.task_comment_title',
                'organization.notifications.task_comment_body',
                [
                    'club' => $club->name,
                    'task' => $task->title,
                    'user' => $actor->name,
                    'count' => $count,
                ],
                $this->taskNotificationData($task, $club, ['attached_by' => $actor->id, 'count' => $count]),
                [
                    'category' => 'club',
                    'priority' => 'low',
                    'dedupe_key' => 'club-task-attachment:'.$task->id.':'.$recipientId.':'.$task->updated_at?->timestamp,
                ],
            ));
    }

    private function commentPayload(ClubTaskComment $comment, ?Request $request = null, ?Club $club = null, ?ClubTask $task = null): array
    {
        $userId = (int) ($request?->user()?->id ?? 0);
        $isAuthor = $userId > 0 && (int) $comment->user_id === $userId;
        $canManage = $request && $club && $task
            && $this->canManageClub($request, $club)
            && in_array($task->visibility, ['club', 'team'], true);

        return [
            'id' => $comment->id,
            'body' => $comment->body,
            'user' => $comment->user ? ['id' => $comment->user->id, 'name' => $comment->user->name] : null,
            'created_at' => $comment->created_at?->toJSON(),
            'updated_at' => $comment->updated_at?->toJSON(),
            'can_edit' => $isAuthor,
            'can_delete' => $isAuthor || $canManage,
        ];
    }
}
