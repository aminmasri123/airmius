<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\FileResource;
use App\Models\Club;
use App\Models\ClubPolicyDocument;
use App\Models\Event;
use App\Models\File;
use App\Models\FileShare;
use App\Models\Folder;
use App\Models\Team;
use App\Models\User;
use App\Services\FileService;
use App\Services\PlanFeatureService;
use App\Support\Api\V1\ApiPagination;
use App\Support\AppNotification;
use App\Support\ClubActiveMembership;
use App\Support\ClubFileAudience;
use App\Support\ClubPermissions;
use App\Support\FileWorkspaceQuery;
use App\Support\UploadStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UploadController extends Controller
{
    private const MAX_FILE_SIZE_KB = 51200;

    private const FILE_NAME_MAX_LENGTH = 180;

    private const DISALLOWED_FILE_EXTENSIONS = [
        'asp', 'aspx', 'bat', 'cmd', 'cpl', 'com', 'exe', 'jar', 'jsp', 'jspx',
        'js', 'jse', 'msc', 'msi', 'php', 'phtml', 'pif', 'pl', 'ps1', 'py',
        'scr', 'sh', 'vbs',
    ];

    private const DISALLOWED_MIME_TYPES = [
        'application/x-msdownload',
        'application/x-msdos-program',
        'application/x-bat',
        'application/x-msdos',
        'application/vnd.microsoft.portable-executable',
        'application/x-dosexec',
        'application/x-sh',
        'application/x-perl',
        'text/x-perl',
        'application/x-python-code',
        'text/x-python',
        'application/x-php',
        'text/x-php',
        'application/octet-stream',
        'application/x-executable',
    ];

    public function __construct(
        private readonly FileService $files,
        private readonly PlanFeatureService $planFeatures,
    ) {}

    public function index(Request $request)
    {
        $scope = $this->authorizeScope($request, [
            'scope' => $request->input('scope', 'user'),
            'club_id' => $request->input('club_id'),
            'team_id' => $request->input('team_id'),
            'event_id' => $request->input('event_id'),
        ]);

        $filesQuery = File::query()
            ->outsideClubTasks()
            ->with(['club', 'team', 'event'])
            ->where($scope)
            ->whereDoesntHave('messages')
            ->when($request->filled('folder_id'), fn (Builder $query) => $query->where('folder_id', $request->integer('folder_id')))
            ->latest();

        if (! empty($scope['club_id'])) {
            $club = Club::find($scope['club_id']);
            if ($club && ! ClubFileAudience::isBoardMember($club, $request->user())) {
                $filesQuery->where(fn (Builder $query) => $query
                    ->whereNull('audience')
                    ->orWhere('audience', ClubFileAudience::MEMBERS));
            }
        }

        $files = $filesQuery->paginate($this->perPage($request));

        return FileResource::collection($files);
    }

    public function workspace(Request $request)
    {
        $scope = $this->authorizeScope($request, [
            'scope' => $request->input('scope', 'user'),
            'club_id' => $request->input('club_id'),
            'team_id' => $request->input('team_id'),
            'event_id' => $request->input('event_id'),
        ]);

        $currentFolder = null;

        if ($request->filled('folder_id')) {
            $currentFolder = Folder::query()
                ->with('parent:id,name,parent_id')
                ->where($scope)
                ->findOrFail($request->integer('folder_id'));
        }

        $search = FileWorkspaceQuery::normalize((string) $request->input('search', ''));
        $sort = $this->sort($request);
        $perPage = $this->perPage($request);

        $folders = Folder::query()
            ->withCount('files')
            ->where($scope)
            ->where('parent_id', $currentFolder?->id)
            ->when($search !== '', fn (Builder $query) => $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [FileWorkspaceQuery::literalPattern($search)]));

        $files = File::query()
            ->outsideClubTasks()
            ->with(['club', 'team', 'event', 'folder:id,name'])
            ->withExists([
                'externalShares as has_public_shares' => fn (Builder $query) => $query
                    ->where('email', 'public-link')
                    ->where('shared_by_user_id', $request->user()->id)
                    ->where(fn (Builder $query) => $query
                        ->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now())),
            ])
            ->where($scope)
            ->where('folder_id', $currentFolder?->id)
            ->whereDoesntHave('messages')
            ->when($search !== '', fn (Builder $query) => $query->whereRaw("LOWER(display_name) LIKE ? ESCAPE '!'", [FileWorkspaceQuery::literalPattern($search)]));

        if (! empty($scope['club_id'])) {
            $club = Club::find($scope['club_id']);
            if ($club && ! ClubFileAudience::isBoardMember($club, $request->user())) {
                $files->where(fn (Builder $query) => $query
                    ->whereNull('audience')
                    ->orWhere('audience', ClubFileAudience::MEMBERS));
            }
        }

        $this->applyFolderSort($folders, $sort);
        $this->applyFileSort($files, $sort);

        $folderPage = $folders->paginate($perPage, ['*'], 'folders_page', max(1, $request->integer('folders_page', 1)));
        $filePage = $files->paginate($perPage, ['*'], 'files_page', max(1, $request->integer('files_page', 1)));

        return response()->json([
            'data' => [
                'scope' => [
                    'type' => $request->input('scope', 'user'),
                    'club_id' => $scope['club_id'] ?? null,
                    'team_id' => $scope['team_id'] ?? null,
                    'event_id' => $scope['event_id'] ?? null,
                    'folder_id' => $currentFolder?->id,
                ],
                'capabilities' => [
                    'upload' => $this->isPersonalScope($request, $scope)
                        || ($request->user()->can('upload', File::class)
                            && ! $this->explicitlyDeniesScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT))
                        || $this->allowsScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT),
                    'create_folder' => $this->isPersonalScope($request, $scope)
                        || ($request->user()->can('create', Folder::class)
                            && ! $this->explicitlyDeniesScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT))
                        || $this->allowsScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT),
                ],
                'current_folder' => $currentFolder ? $this->folderPayload($currentFolder) : null,
                'folders' => $folderPage->getCollection()->map(fn (Folder $folder) => $this->folderPayload($folder))->values(),
                'files' => FileResource::collection($filePage->getCollection())->resolve(),
                'folders_pagination' => $this->paginationPayload($folderPage),
                'files_pagination' => $this->paginationPayload($filePage),
                'storage_usage' => $this->planFeatures->userStorageSummary($request->user()),
                'available_teams' => $this->availableFileTeams($request->user())
                    ->map(fn (Team $team) => [
                        'id' => $team->id,
                        'name' => $team->name,
                        'club_id' => $team->club_id,
                        'description' => $team->club->name,
                    ])
                    ->values(),
                'search' => $search,
                'sort' => $sort,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function preview(Request $request, File $file)
    {
        Gate::authorize('view', $file);

        $path = $request->boolean('thumbnail') && $file->thumbnail_path
            ? $file->thumbnail_path
            : $file->path;

        abort_unless($path && Storage::disk(UploadStorage::disk($path))->exists($path), 404);

        return Storage::disk(UploadStorage::disk($path))->response($path, $file->display_name, [
            'Content-Disposition' => 'inline; filename="'.addcslashes($file->display_name, '\\"').'"',
            'Cache-Control' => 'private, no-store, no-cache, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadIntent(Request $request)
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['user', 'team', 'club', 'event'])],
            'club_id' => ['nullable', 'required_if:scope,club', 'exists:clubs,id'],
            'team_id' => ['nullable', 'required_if:scope,team', 'exists:teams,id'],
            'event_id' => ['nullable', 'required_if:scope,event', 'exists:events,id'],
            'folder_id' => ['nullable', 'exists:folders,id'],
            'file_name' => ['required', 'string', 'max:'.self::FILE_NAME_MAX_LENGTH, 'not_regex:#[\\\\/]#', 'not_regex:/[\x00-\x1F\x7F]/', 'not_regex:/^\.{1,2}$/'],
            'mime_type' => ['required', 'string', 'max:160'],
            'size_bytes' => ['nullable', 'integer', 'min:1', 'max:'.(self::MAX_FILE_SIZE_KB * 1024)],
            'audience' => ['nullable', Rule::in(ClubFileAudience::ALL)],
        ]);

        $scope = $this->authorizeScope($request, $data);
        $this->authorizeUploadToScope($request, $scope);
        $this->assertSafeUploadIntent($data['file_name'], $data['mime_type']);

        if (! empty($data['folder_id'])) {
            $folder = Folder::findOrFail($data['folder_id']);
            $this->authorizeFolderAccess($request, $folder);
            $this->assertFolderScope($folder, $scope);
        }

        return response()->json([
            'data' => [
                'id' => 'intent_'.Str::uuid()->toString(),
                'status' => 'ready',
                'upload' => [
                    'method' => 'POST',
                    'endpoint' => '/api/v1/uploads',
                    'field_name' => 'file',
                    'content_type' => 'multipart/form-data',
                    'headers' => [
                        'Accept' => 'application/json',
                    ],
                    'form_fields' => array_filter([
                        'scope' => $data['scope'],
                        'club_id' => $scope['club_id'] ?? null,
                        'team_id' => $scope['team_id'] ?? null,
                        'event_id' => $scope['event_id'] ?? null,
                        'folder_id' => $data['folder_id'] ?? null,
                        'audience' => ! empty($scope['club_id'])
                            ? ($data['audience'] ?? ClubFileAudience::MEMBERS)
                            : null,
                    ], fn ($value) => $value !== null),
                ],
                'file' => [
                    'file_name' => $this->normalizeSafeDisplayName($data['file_name']),
                    'mime_type' => strtolower($data['mime_type']),
                    'size_bytes' => $data['size_bytes'] ?? null,
                    'max_size_bytes' => self::MAX_FILE_SIZE_KB * 1024,
                    'max_size_kb' => self::MAX_FILE_SIZE_KB,
                ],
                'expires_at' => now()->addMinutes(15)->toJSON(),
            ],
        ], 201);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['user', 'team', 'club', 'event'])],
            'club_id' => ['nullable', 'required_if:scope,club', 'exists:clubs,id'],
            'team_id' => ['nullable', 'required_if:scope,team', 'exists:teams,id'],
            'event_id' => ['nullable', 'required_if:scope,event', 'exists:events,id'],
            'folder_id' => ['nullable', 'exists:folders,id'],
            'policy_document_type' => ['nullable', 'prohibited_unless:scope,club', Rule::in(ClubPolicyDocument::TYPES)],
            'audience' => ['nullable', Rule::in(ClubFileAudience::ALL)],
            'file' => ['required', 'file', 'max:'.self::MAX_FILE_SIZE_KB],
        ]);

        $scope = $this->authorizeScope($request, $data);
        $this->authorizeUploadToScope($request, $scope);
        $upload = $request->file('file');
        $this->assertSafeUpload($upload);
        if (! empty($data['policy_document_type'])) {
            $club = Club::findOrFail($scope['club_id']);
            abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::POLICY_DOCUMENTS_EDIT), 403);
        }

        if (! empty($scope['club_id'])) {
            $this->planFeatures->ensureCanStoreFile(Club::findOrFail($scope['club_id']), $upload);
        } elseif (($scope['user_id'] ?? null) === $request->user()->id) {
            $this->planFeatures->ensureCanStoreUserFile($request->user(), $upload);
        }

        if (! empty($data['folder_id'])) {
            $folder = Folder::findOrFail($data['folder_id']);

            $this->assertFolderScope($folder, $scope);
        }

        if (! empty($data['policy_document_type'])) {
            $data['folder_id'] = DB::transaction(function () use ($scope, $data) {
                Club::whereKey($scope['club_id'])->lockForUpdate()->firstOrFail();
                $root = Folder::firstOrCreate([...$scope, 'parent_id' => null, 'name' => 'Satzungen und Ordnungen']);
                return Folder::firstOrCreate([...$scope, 'parent_id' => $root->id, 'name' => match ($data['policy_document_type']) {
                    'statutes' => 'Satzungen', 'regulation' => 'Ordnungen', 'contribution_model' => 'Beitragsordnungen',
                }])->id;
            });
        }
        $file = $this->files->upload($request->user(), $upload, array_merge($scope, [
            'folder_id' => $data['folder_id'] ?? null,
            'audience' => ! empty($scope['club_id'])
                ? ($data['audience'] ?? ClubFileAudience::MEMBERS)
                : ClubFileAudience::MEMBERS,
        ]));

        $resource = new FileResource($file->loadMissing(['club', 'team', 'event']));
        if ($data['scope'] === 'user') {
            $resource->additional(['meta' => [
                'storage_usage' => $this->planFeatures->userStorageSummary($request->user()),
            ]]);
        }

        return $resource->response()->setStatusCode(201);
    }

    public function update(Request $request, File $file)
    {
        Gate::authorize('update', $file);

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:'.self::FILE_NAME_MAX_LENGTH],
            'audience' => ['nullable', Rule::in(ClubFileAudience::ALL)],
        ]);

        $file->update([
            'display_name' => $this->normalizeSafeDisplayName($data['display_name']),
            'audience' => $file->club_id
                ? ($data['audience'] ?? $file->audience ?? ClubFileAudience::MEMBERS)
                : ClubFileAudience::MEMBERS,
        ]);

        return new FileResource($file->refresh()->loadMissing(['club', 'team', 'event']));
    }

    public function destroy(Request $request, File $file)
    {
        Gate::authorize('delete', $file);

        $this->files->delete($file);

        return response()->json([
            'data' => [
                'deleted' => true,
            ],
        ]);
    }

    /** Share a file with an existing Airmius friend. */
    public function share(Request $request, File $file)
    {
        Gate::authorize('share', $file);

        $data = $request->validate([
            'target_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $targetUser = User::findOrFail((int) $data['target_user_id']);
        abort_unless(
            $request->user()->friendships()->where('friend_id', $targetUser->id)->exists(),
            403,
            __('file_manager.file_friends_only')
        );

        $sharedFile = File::firstOrCreate(
            [
                'user_id' => $targetUser->id,
                'club_id' => null,
                'team_id' => null,
                'event_id' => null,
                'folder_id' => null,
                'path' => $file->path,
            ],
            [
                'display_name' => $file->display_name,
                'type' => $file->type,
                'size' => $file->size,
            ],
        );

        AppNotification::sendLocalized(
            $targetUser,
            'file.shared',
            'file_manager.file_shared_title',
            'file_manager.file_shared_body',
            ['user' => $request->user()->name, 'file' => $file->display_name],
            [
                'url' => '/files',
                'actor_id' => $request->user()->id,
                'actor_name' => $request->user()->name,
                'file_id' => $sharedFile->id,
                'target_file_id' => $sharedFile->id,
                'file_name' => $file->display_name,
            ],
        );

        return response()->json([
            'data' => [
                'shared' => true,
                'file_id' => $file->id,
                'target_user_id' => $targetUser->id,
                'target_file_id' => $sharedFile->id,
            ],
        ], 201);
    }

    /** Create a revocable public preview link for logged-out recipients. */
    public function publicShare(Request $request, File $file)
    {
        $this->checkShareActor($request);
        Gate::authorize('share', $file);

        $data = $request->validate([
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        $token = Str::random(64);
        $expiresAt = now()->addDays((int) ($data['expires_in_days'] ?? 7));

        FileShare::create([
            'file_id' => $file->id,
            'shared_by_user_id' => $request->user()->id,
            'email' => 'public-link',
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expiresAt,
        ]);

        return response()->json([
            'data' => [
                'public' => true,
                'file_id' => $file->id,
                'url' => route('files.shared-preview', ['token' => $token]),
                'download_url' => route('files.shared-download', ['token' => $token]),
                'token' => $token,
                'expires_at' => $expiresAt->toJSON(),
            ],
        ], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function revokePublicShares(Request $request, File $file)
    {
        $this->checkShareActor($request);
        Gate::authorize('share', $file);

        $deleted = FileShare::query()
            ->where('file_id', $file->id)
            ->where('shared_by_user_id', $request->user()->id)
            ->where('email', 'public-link')
            ->delete();

        return response()->json([
            'data' => [
                'revoked' => true,
                'file_id' => $file->id,
                'count' => $deleted,
            ],
        ]);
    }

    private function checkShareActor(Request $request): void
    {
        // A web tab can still show the previous account after another tab signs in.
        if ($request->hasHeader('X-Airmius-File-Actor')) {
            abort_unless($request->header('X-Airmius-File-Actor') === (string) $request->user()->id, 403);
        }
    }

    public function storeFolder(Request $request)
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['user', 'team', 'club', 'event'])],
            'club_id' => ['nullable', 'required_if:scope,club', 'exists:clubs,id'],
            'team_id' => ['nullable', 'required_if:scope,team', 'exists:teams,id'],
            'event_id' => ['nullable', 'required_if:scope,event', 'exists:events,id'],
            'parent_id' => ['nullable', 'exists:folders,id'],
            'name' => ['required', 'string', 'max:120', 'not_regex:#[\\\\/]#', 'not_regex:/[\\x00-\\x1F\\x7F]/', 'not_regex:/^\\.{1,2}$/'],
        ]);

        $scope = $this->authorizeScope($request, $data);
        $this->authorizeFolderCreateToScope($request, $scope);
        $name = $this->normalizeFolderName($data['name']);

        if (! empty($data['parent_id'])) {
            $parent = Folder::findOrFail($data['parent_id']);
            $this->authorizeFolderAccess($request, $parent);
            $this->assertFolderScope($parent, $scope, 'parent_id');
        }

        $folder = Folder::create(array_merge($scope, [
            'name' => $name,
            'parent_id' => $data['parent_id'] ?? null,
        ]));

        return response()->json(['data' => $this->folderPayload($folder)], 201);
    }

    public function updateFolder(Request $request, Folder $folder)
    {
        Gate::authorize('update', $folder);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'not_regex:#[\\\\/]#', 'not_regex:/[\\x00-\\x1F\\x7F]/', 'not_regex:/^\\.{1,2}$/'],
        ]);

        $folder->update(['name' => $this->normalizeFolderName($data['name'])]);

        return response()->json(['data' => $this->folderPayload($folder->refresh())]);
    }

    public function destroyFolder(Request $request, Folder $folder)
    {
        Gate::authorize('delete', $folder);
        $this->deleteFolderTree($folder);

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function authorizeScope(Request $request, array $data): array
    {
        $scope = match ($data['scope'] ?? 'user') {
            'club' => $this->clubScope($request, $data['club_id'] ?? null),
            'team' => $this->teamScope($request, $data['team_id'] ?? null),
            'event' => $this->eventScope($request, $data['event_id'] ?? null),
            default => ['user_id' => $request->user()->id, 'club_id' => null, 'team_id' => null, 'event_id' => null],
        };

        return FileWorkspaceQuery::checkParents($data, $scope);
    }

    private function clubScope(Request $request, $clubId = null): array
    {
        $club = Club::findOrFail($clubId);
        abort_unless(ClubActiveMembership::allows($club, $request->user()), 404);
        abort_if(ClubPermissions::explicitlyDeniesForFileScope(
            $request->user(), ClubPermissions::FILES_VIEW, (int) $club->id,
        ), 404);

        return ['club_id' => $club->id, 'team_id' => null, 'event_id' => null];
    }

    private function teamScope(Request $request, $teamId = null): array
    {
        $team = Team::query()->with('club')->findOrFail($teamId);

        abort_unless($this->canAccessTeamScope($request->user(), $team), 404);

        return ['club_id' => $team->club_id, 'team_id' => $team->id, 'event_id' => null];
    }

    private function eventScope(Request $request, $eventId = null): array
    {
        $event = Event::query()->findOrFail($eventId);
        abort_if(ClubPermissions::explicitlyDeniesForFileScope(
            $request->user(),
            ClubPermissions::FILES_VIEW,
            $event->resolvedClub()?->id,
            $event->team_id,
            (int) $event->id,
        ), 404);
        abort_unless(
            Event::query()->visibleTo($request->user())->whereKey($event->id)->exists()
                || $this->canAccessFileScope($request->user(), $event->resolvedClub()?->id, $event->team_id, $event->id),
            404,
        );

        return [
            'club_id' => $event->resolvedClub()?->id,
            'team_id' => $event->team_id,
            'event_id' => $event->id,
        ];
    }

    private function authorizeUploadToScope(Request $request, array $scope): void
    {
        if ($this->isPersonalScope($request, $scope)) {
            return;
        }

        abort_unless(
            (Gate::forUser($request->user())->allows('upload', File::class)
                && ! $this->explicitlyDeniesScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT))
                || $this->allowsScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT),
            403,
        );
    }

    private function authorizeFolderCreateToScope(Request $request, array $scope): void
    {
        if ($this->isPersonalScope($request, $scope)) {
            return;
        }

        abort_unless(
            (Gate::forUser($request->user())->allows('create', Folder::class)
                && ! $this->explicitlyDeniesScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT))
                || $this->allowsScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT),
            403,
        );
    }

    private function isPersonalScope(Request $request, array $scope): bool
    {
        return (int) ($scope['user_id'] ?? 0) === (int) $request->user()->id
            && empty($scope['club_id'])
            && empty($scope['team_id'])
            && empty($scope['event_id']);
    }

    private function authorizeFolderAccess(Request $request, Folder $folder): void
    {
        abort_unless(
            $folder->user_id === $request->user()->id
            || Gate::forUser($request->user())->allows('view', $folder)
            || ($folder->club_id && Club::query()->whereKey($folder->club_id)->whereHas('users', fn ($query) => $query->where('users.id', $request->user()->id))->exists())
            || ($folder->team && $this->canAccessTeamScope($request->user(), $folder->team))
            || ($folder->event_id && Event::query()->visibleTo($request->user())->whereKey($folder->event_id)->exists()),
            403
        );
    }

    private function canAccessTeamScope(User $user, Team $team): bool
    {
        if (ClubPermissions::explicitlyDeniesForFileScope(
            $user, ClubPermissions::FILES_VIEW, (int) $team->club_id, (int) $team->id,
        )) {
            return false;
        }

        return ClubActiveMembership::allows($team->club, $user)
            && ($team->users()->where('users.id', $user->id)->exists()
                || Gate::forUser($user)->allows('update', $team)
                || $this->canAccessFileScope($user, $team->club_id, $team->id));
    }

    private function canAccessFileScope(User $user, ?int $clubId = null, ?int $teamId = null, ?int $eventId = null): bool
    {
        return collect([
            ClubPermissions::FILES_VIEW,
            ClubPermissions::FILES_EDIT,
            ClubPermissions::FILES_DELETE,
            ClubPermissions::FILES_EXPORT,
            ClubPermissions::FILES_SHARE,
        ])->contains(fn (string $permission) => ClubPermissions::allowsForFileScope(
            $user, $permission, $clubId, $teamId, $eventId,
        ));
    }

    private function allowsScopedFileAction(User $user, array $scope, string $permission): bool
    {
        return ClubPermissions::allowsForFileScope(
            $user,
            $permission,
            isset($scope['club_id']) ? (int) $scope['club_id'] : null,
            isset($scope['team_id']) ? (int) $scope['team_id'] : null,
            isset($scope['event_id']) ? (int) $scope['event_id'] : null,
        );
    }

    private function explicitlyDeniesScopedFileAction(User $user, array $scope, string $permission): bool
    {
        return ClubPermissions::explicitlyDeniesForFileScope(
            $user,
            $permission,
            isset($scope['club_id']) ? (int) $scope['club_id'] : null,
            isset($scope['team_id']) ? (int) $scope['team_id'] : null,
            isset($scope['event_id']) ? (int) $scope['event_id'] : null,
        );
    }

    private function availableFileTeams(User $user)
    {
        return Team::query()
            ->with('club')
            ->visibleTo($user)
            ->orderBy('name')
            ->get()
            ->filter(fn (Team $team) => $this->canAccessTeamScope($user, $team));
    }

    private function assertFolderScope(Folder $folder, array $scope, string $field = 'folder_id'): void
    {
        if ($folder->user_id !== ($scope['user_id'] ?? null)
            || $folder->club_id !== ($scope['club_id'] ?? null)
            || $folder->team_id !== ($scope['team_id'] ?? null)
            || $folder->event_id !== ($scope['event_id'] ?? null)) {
            throw ValidationException::withMessages([
                $field => __('file_manager.folder_scope_mismatch'),
            ]);
        }
    }

    private function assertSafeUploadIntent(string $fileName, string $mimeType): void
    {
        $extension = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
        $dispositionParts = array_filter(
            preg_split('/\./', strtolower($fileName), -1, PREG_SPLIT_NO_EMPTY),
            static fn (string $part): bool => $part !== '',
        );

        foreach ($dispositionParts as $part) {
            if (in_array($part, self::DISALLOWED_FILE_EXTENSIONS, true)) {
                throw ValidationException::withMessages(['file_name' => __('file_manager.blocked_type')]);
            }
        }

        if ($extension !== '' && in_array($extension, self::DISALLOWED_FILE_EXTENSIONS, true)) {
            throw ValidationException::withMessages(['file_name' => __('file_manager.blocked_type')]);
        }

        if (in_array(strtolower($mimeType), self::DISALLOWED_MIME_TYPES, true)) {
            throw ValidationException::withMessages(['mime_type' => __('file_manager.blocked_type')]);
        }
    }

    private function assertSafeUpload(UploadedFile $file): void
    {
        if (! $file->isValid() || (int) $file->getSize() <= 0) {
            throw ValidationException::withMessages([
                'file' => 'Die Datei ist ungültig oder wurde fehlerhaft Übertragen.',
            ]);
        }

        $originalName = (string) $file->getClientOriginalName();
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $dispositionParts = array_filter(
            preg_split('/\./', strtolower($originalName), -1, PREG_SPLIT_NO_EMPTY),
            static fn (string $part): bool => $part !== '',
        );

        foreach ($dispositionParts as $part) {
            if (in_array($part, self::DISALLOWED_FILE_EXTENSIONS, true)) {
                throw ValidationException::withMessages(['file' => __('file_manager.blocked_type')]);
            }
        }

        if ($extension !== '' && in_array($extension, self::DISALLOWED_FILE_EXTENSIONS, true)) {
            throw ValidationException::withMessages(['file' => __('file_manager.blocked_type')]);
        }

        $mimes = array_filter([
            strtolower((string) $file->getClientMimeType()),
            strtolower((string) $file->getMimeType()),
        ]);

        foreach ($mimes as $mime) {
            if (in_array($mime, self::DISALLOWED_MIME_TYPES, true)) {
                throw ValidationException::withMessages(['file' => __('file_manager.blocked_type')]);
            }
        }

        if (! $this->isSafeFileName($originalName)) {
            throw ValidationException::withMessages(['file' => 'Der Dateiname enthält ungültige Zeichen.']);
        }
    }

    private function normalizeSafeDisplayName(string $name): string
    {
        $trimmed = trim($name);

        if ($trimmed === '' || ! $this->isSafeFileName($trimmed)) {
            throw ValidationException::withMessages(['display_name' => 'Der Dateiname enthält ungültige Zeichen.']);
        }

        return $trimmed;
    }

    private function normalizeFolderName(string $name): string
    {
        $trimmed = trim($name);

        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'name' => 'Der Ordnername darf nicht leer sein.',
            ]);
        }

        if (in_array(strtolower($trimmed), ['con', 'prn', 'aux', 'nul'], true)) {
            throw ValidationException::withMessages([
                'name' => 'Dieser Ordnername ist reserviert.',
            ]);
        }

        return $trimmed;
    }

    private function isSafeFileName(string $name): bool
    {
        $trimmed = trim($name);

        return $trimmed !== ''
            && strlen($trimmed) <= 255
            && ! preg_match('/[\x00-\x1F\x7F\\\\]/', $trimmed)
            && ! str_starts_with($trimmed, '.')
            && ! str_contains($trimmed, '..')
            && ! str_starts_with(strtolower($trimmed), 'desktop.ini');
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->integer('per_page', 24), 1), 100);
    }

    private function deleteFolderTree(Folder $folder): void
    {
        $folder->loadMissing(['children', 'files']);

        foreach ($folder->children as $child) {
            $this->deleteFolderTree($child);
        }

        foreach ($folder->files as $file) {
            $this->files->delete($file);
        }

        $folder->delete();
    }

    private function sort(Request $request): string
    {
        $sort = (string) $request->input('sort', 'name-asc');

        return in_array($sort, ['name-asc', 'name-desc', 'newest', 'oldest', 'size-asc', 'size-desc'], true)
            ? $sort
            : 'name-asc';
    }

    private function applyFolderSort(Builder $query, string $sort): void
    {
        match ($sort) {
            'name-desc' => $query->orderByDesc('name'),
            'newest' => $query->latest(),
            'oldest' => $query->oldest(),
            default => $query->orderBy('name'),
        };
    }

    private function applyFileSort(Builder $query, string $sort): void
    {
        match ($sort) {
            'name-desc' => $query->orderByDesc('display_name')->orderByDesc('path'),
            'newest' => $query->latest(),
            'oldest' => $query->oldest(),
            'size-asc' => $query->orderBy('size')->orderBy('display_name'),
            'size-desc' => $query->orderByDesc('size')->orderBy('display_name'),
            default => $query->orderBy('display_name')->orderBy('path'),
        };
    }

    private function folderPayload(Folder $folder): array
    {
        return [
            'id' => $folder->id,
            'user_id' => $folder->user_id,
            'club_id' => $folder->club_id,
            'team_id' => $folder->team_id,
            'event_id' => $folder->event_id,
            'parent_id' => $folder->parent_id,
            'name' => $folder->name,
            'files_count' => $folder->files_count ?? $folder->files()->count(),
            'created_at' => $folder->created_at?->toJSON(),
            'updated_at' => $folder->updated_at?->toJSON(),
        ];
    }

    private function paginationPayload($page): array
    {
        return array_merge(ApiPagination::meta($page), [
            'links' => ApiPagination::links($page),
        ]);
    }
}
