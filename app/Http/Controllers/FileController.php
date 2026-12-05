<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Event;
use App\Models\File;
use App\Models\FileShare;
use App\Models\Folder;
use App\Models\Team;
use App\Models\User;
use App\Services\FileService;
use App\Services\PlanFeatureService;
use App\Support\AppNotification;
use App\Support\ClubActiveMembership;
use App\Support\ClubFileAudience;
use App\Support\ClubPermissions;
use App\Support\FileAccessSummary;
use App\Support\UploadStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class FileController extends Controller
{
    use AuthorizesRequests;

    private const DEFAULT_FILES_PER_PAGE = 24;

    private const MAX_FILES_PER_PAGE = 100;

    private const DEFAULT_FOLDERS_PER_PAGE = 24;

    private const MAX_FOLDERS_PER_PAGE = 100;

    private const PAGE_SIZE_OPTIONS = [12, 24, 36, 48, 72, 100];

    private const MAX_FILE_SIZE_KB = 51200;

    private const FILE_NAME_MAX_LENGTH = 180;

    private const SEARCH_QUERY_MAX_LENGTH = 200;

    private const VALID_ITEM_SORT_OPTIONS = ['name-asc', 'name-desc', 'newest', 'oldest'];

    private const VALID_FILE_SORT_OPTIONS = ['name-asc', 'name-desc', 'newest', 'oldest', 'size-asc', 'size-desc'];

    private const VALID_FOLDER_SORT_OPTIONS = ['name-asc', 'name-desc', 'newest', 'oldest'];

    private const DISALLOWED_FILE_EXTENSIONS = [
        'asp',
        'aspx',
        'bat',
        'cmd',
        'cpl',
        'com',
        'exe',
        'jar',
        'jsp',
        'jspx',
        'js',
        'jse',
        'msc',
        'msi',
        'php',
        'phtml',
        'pif',
        'pl',
        'ps1',
        'py',
        'scr',
        'sh',
        'vbs',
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
        private FileService $service,
        private PlanFeatureService $planFeatures,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', File::class);

        $scope = $this->scopeData($request);
        $currentFolder = null;
        $search = $this->normalizeSearchQuery((string) $request->input('search', ''));
        $itemSort = $this->sanitizeItemSort((string) $request->input(
            'sort',
            $request->input('file_sort', $request->input('folder_sort', 'name-asc'))
        ));
        $fileSort = $request->filled('sort')
            ? $itemSort
            : $this->sanitizeFileSort((string) $request->input('file_sort', $itemSort));
        $folderSort = $request->filled('sort')
            ? $itemSort
            : $this->sanitizeFolderSort((string) $request->input('folder_sort', $itemSort));
        $filesPerPage = $this->sanitizePerPage(
            (int) $request->integer('per_page', self::DEFAULT_FILES_PER_PAGE),
            self::DEFAULT_FILES_PER_PAGE,
            self::MAX_FILES_PER_PAGE,
            self::PAGE_SIZE_OPTIONS,
        );
        $filesPage = max(1, (int) $request->integer('files_page', 1));
        $foldersPage = max(1, (int) $request->integer('folders_page', 1));
        $foldersPerPage = $this->sanitizePerPage(
            (int) $request->integer('folders_per_page', $filesPerPage),
            $filesPerPage,
            self::MAX_FOLDERS_PER_PAGE,
            self::PAGE_SIZE_OPTIONS,
        );

        if ($request->filled('folder_id')) {
            $currentFolder = Folder::query()
                ->with('parent:id,name,parent_id')
                ->where($scope)
                ->findOrFail($request->integer('folder_id'));
        }

        $fileQuery = File::query()
            ->with(['user:id,name', 'club:id,name', 'team:id,name', 'event:id,title', 'folder:id,name'])
            ->withExists([
                'externalShares as has_public_shares' => fn (Builder $query) => $query
                    ->where('email', 'public-link')
                    ->where(fn (Builder $query) => $query
                        ->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now())),
            ])
            ->where($scope)
            ->where('folder_id', $currentFolder?->id)
            ->whereDoesntHave('messages');

        if (! empty($scope['club_id'])) {
            $club = Club::find($scope['club_id']);
            if ($club && ! ClubFileAudience::isBoardMember($club, $request->user())) {
                $fileQuery->where(fn (Builder $query) => $query
                    ->whereNull('audience')
                    ->orWhere('audience', ClubFileAudience::MEMBERS));
            }
        }

        if ($search !== '') {
            $this->applyDisplayNameSearch($fileQuery, $search);
        }

        $this->applyFileSort($fileQuery, $fileSort);

        $folderQuery = Folder::query()
            ->with('parent:id,name')
            ->withCount('files')
            ->where($scope)
            ->where('parent_id', $currentFolder?->id);

        if ($search !== '') {
            $this->applyFolderNameSearch($folderQuery, $search);
        }

        $this->applyFolderSort($folderQuery, $folderSort);

        $files = $fileQuery
            ->paginate($filesPerPage, ['*'], 'files_page', $filesPage)
            ->withQueryString();

        $files->getCollection()->transform(
            fn (File $file) => $file->setAttribute(
                'access_rights',
                FileAccessSummary::for($file, $request->user()),
            )
        );

        $folders = $folderQuery
            ->paginate($foldersPerPage, ['*'], 'folders_page', $foldersPage)
            ->withQueryString();

        return Inertia::render('Auth/Dashboard/Files/Index', [
            'files' => $files,
            'folders' => $folders,
            'currentFolder' => $currentFolder,
            'scope' => [
                'type' => $request->input('scope', 'user'),
                'club_id' => $scope['club_id'] ?? null,
                'team_id' => $scope['team_id'] ?? null,
                'event_id' => $scope['event_id'] ?? null,
                'folder_id' => $currentFolder?->id,
            ],
            'capabilities' => [
                'upload' => ($scope['user_id'] ?? null) === $request->user()->id
                    || ($request->user()->can('upload', File::class)
                        && ! $this->explicitlyDeniesScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT))
                    || $this->allowsScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT),
                'create_folder' => ($request->user()->can('create', Folder::class)
                    && ! $this->explicitlyDeniesScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT))
                    || $this->allowsScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT),
            ],
            'file_sort' => $fileSort,
            'folder_sort' => $folderSort,
            'sort' => $itemSort,
            'search' => $search,
            'per_page' => $filesPerPage,
            'folders_per_page' => $foldersPerPage,
            'clubs' => Club::query()
                ->whereHas('users', fn ($query) => $query->where('users.id', $request->user()->id))
                ->select(['id', 'name'])
                ->orderBy('name')
                ->get(),
            'teams' => $this->availableFileTeams($request->user()),
            'users' => $request->user()
                ->friendships()
                ->with('friend:id,name')
                ->get()
                ->map(fn ($friendship) => [
                    'id' => $friendship->friend->id,
                    'name' => $friendship->friend->name,
                ])
                ->sortBy('name')
                ->values(),
            'events' => Event::query()
                ->visibleTo($request->user())
                ->select(['id', 'club_id', 'team_id', 'title'])
                ->orderBy('title')
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['user', 'team', 'club', 'event'])],
            'club_id' => ['nullable', 'required_if:scope,club', 'exists:clubs,id'],
            'team_id' => ['nullable', 'required_if:scope,team', 'exists:teams,id'],
            'event_id' => ['nullable', 'required_if:scope,event', 'exists:events,id'],
            'folder_id' => ['nullable', 'exists:folders,id'],
            'audience' => ['nullable', Rule::in(ClubFileAudience::ALL)],
            'file' => ['required', 'file', 'max:'.self::MAX_FILE_SIZE_KB],
        ]);

        $scope = $this->authorizeScope($data);
        $isPersonalScope = ($scope['user_id'] ?? null) === $request->user()->id
            && empty($scope['club_id'])
            && empty($scope['team_id'])
            && empty($scope['event_id']);

        if (! $isPersonalScope) {
            abort_unless(
                ($request->user()->can('upload', File::class)
                    && ! $this->explicitlyDeniesScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT))
                    || $this->allowsScopedFileAction($request->user(), $scope, ClubPermissions::FILES_EDIT),
                403,
            );
        }

        if (! empty($scope['club_id'])) {
            $club = Club::findOrFail($scope['club_id']);
            $this->planFeatures->ensureCanStoreFile($club, $request->file('file'));
        }

        if ($isPersonalScope) {
            $this->planFeatures->ensureCanStoreUserFile($request->user(), $request->file('file'));
        }

        if (! empty($data['folder_id'])) {
            $folder = Folder::findOrFail($data['folder_id']);
            abort_unless($folder->user_id === ($scope['user_id'] ?? null)
                && $folder->club_id === ($scope['club_id'] ?? null)
                && $folder->team_id === ($scope['team_id'] ?? null)
                && $folder->event_id === ($scope['event_id'] ?? null), 422);
        }

        $uploadFile = $request->file('file');
        $this->assertSafeUpload($uploadFile);

        $this->service->upload(auth()->user(), $uploadFile, array_merge($scope, [
            'folder_id' => $data['folder_id'] ?? null,
            'audience' => ! empty($scope['club_id'])
                ? ($data['audience'] ?? ClubFileAudience::MEMBERS)
                : ClubFileAudience::MEMBERS,
        ]));

        return back();
    }

    public function download(File $file)
    {
        $this->authorize('download', $file);

        abort_unless(Storage::disk(UploadStorage::disk($file->path))->exists($file->path), 404);

        $downloadName = $this->downloadName($file);

        return Storage::disk(UploadStorage::disk($file->path))->download($file->path, $downloadName, [
            'Content-Disposition' => $this->downloadDisposition($downloadName, false),
            'Cache-Control' => 'private, no-store, no-cache, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request, File $file)
    {
        $this->authorize('view', $file);

        $path = $request->boolean('thumbnail') && $file->thumbnail_path
            ? $file->thumbnail_path
            : $file->path;

        abort_unless($path && Storage::disk(UploadStorage::disk($path))->exists($path), 404);

        $headers = [
            'Content-Disposition' => $this->downloadDisposition($this->downloadName($file), true),
            'Cache-Control' => 'private, no-store, no-cache, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ];

        return Storage::disk(UploadStorage::disk($path))->response($path, $file->display_name, $headers);
    }

    public function destroy(File $file)
    {
        $this->authorize('delete', $file);

        $this->service->delete($file);

        return back()->with('success', 'Datei gelöscht.');
    }

    public function update(Request $request, File $file)
    {
        $this->authorize('update', $file);

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:'.self::FILE_NAME_MAX_LENGTH],
            'audience' => ['nullable', Rule::in(ClubFileAudience::ALL)],
        ]);

        $safeName = $this->normalizeSafeDisplayName((string) $data['display_name']);

        $file->update([
            'display_name' => $safeName,
            'audience' => $file->club_id
                ? ($data['audience'] ?? $file->audience ?? ClubFileAudience::MEMBERS)
                : ClubFileAudience::MEMBERS,
        ]);

        return back()->with('success', 'Datei umbenannt.');
    }

    public function share(Request $request, File $file)
    {
        $this->authorize('share', $file);

        $data = $request->validate([
            'target_type' => ['required', Rule::in(['user'])],
            'target_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $targetUser = User::findOrFail((int) $data['target_id']);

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
                'url' => route('auth.files.index'),
                'actor_id' => $request->user()->id,
                'actor_name' => $request->user()->name,
                'file_id' => $sharedFile->id,
            ],
        );

        return back()->with('success', __('file_manager.file_shared'));
    }

    public function sharedPreview(string $token)
    {
        $share = $this->publicShareForToken($token);
        $file = $share->file;

        return view('files.shared-preview', [
            'file' => $file,
            'previewKind' => $this->publicPreviewKind($file->type),
            'contentUrl' => route('files.shared-content', ['token' => $token]),
            'downloadUrl' => route('files.shared-download', ['token' => $token]),
            'expiresAt' => $share->expires_at,
        ]);
    }

    public function sharedContent(string $token)
    {
        $share = $this->publicShareForToken($token);
        $file = $share->file;

        abort_if($this->publicPreviewKind($file->type) === null, 415, 'Für diesen Dateityp ist keine Vorschau verfügbar.');

        $downloadName = $this->downloadName($file);

        return Storage::disk(UploadStorage::disk($file->path))->response($file->path, $downloadName, [
            'Content-Disposition' => $this->downloadDisposition($downloadName, true),
            'Cache-Control' => 'private, no-store, no-cache, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function sharedDownload(string $token)
    {
        $share = $this->publicShareForToken($token);
        $file = $share->file;

        $share->forceFill(['downloaded_at' => now()])->save();

        $downloadName = $this->downloadName($file);

        return Storage::disk(UploadStorage::disk($file->path))->download($file->path, $downloadName, [
            'Content-Disposition' => $this->downloadDisposition($downloadName, false),
            'Cache-Control' => 'private, no-store, no-cache, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function publicShareForToken(string $token): FileShare
    {
        $share = FileShare::query()
            ->with('file')
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();

        abort_if($share->expires_at && $share->expires_at->isPast(), 410, 'Dieser Freigabe-Link ist abgelaufen.');
        abort_unless($share->file, 404);
        $disk = Storage::disk(UploadStorage::disk($share->file->path));
        abort_unless($disk->exists($share->file->path), 404);

        return $share;
    }

    private function publicPreviewKind(?string $mimeType): ?string
    {
        return match (true) {
            in_array($mimeType, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true) => 'image',
            $mimeType === 'application/pdf' => 'document',
            in_array($mimeType, ['video/mp4', 'video/webm', 'video/ogg'], true) => 'video',
            in_array($mimeType, ['audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav', 'audio/webm'], true) => 'audio',
            $mimeType === 'text/plain' => 'document',
            default => null,
        };
    }

    private function scopeData(Request $request): array
    {
        return $this->authorizeScope($request->validate([
            'scope' => ['nullable', Rule::in(['user', 'team', 'club', 'event'])],
            'club_id' => ['nullable', 'exists:clubs,id'],
            'team_id' => ['nullable', 'exists:teams,id'],
            'event_id' => ['nullable', 'exists:events,id'],
            'folder_id' => ['nullable', 'exists:folders,id'],
        ]) + ['scope' => 'user']);
    }

    private function authorizeScope(array $data): array
    {
        return match ($data['scope'] ?? 'user') {
            'club' => $this->clubScope($data['club_id']),
            'team' => $this->teamScope($data['team_id']),
            'event' => $this->eventScope($data['event_id']),
            default => ['user_id' => auth()->id(), 'club_id' => null, 'team_id' => null, 'event_id' => null],
        };
    }

    private function clubScope($clubId = null): array
    {
        $club = $clubId
            ? Club::findOrFail($clubId)
            : Club::query()->linkedToUser(auth()->user())->orderBy('name')->firstOrFail();
        abort_unless(ClubActiveMembership::allows($club, auth()->user()), 404);
        abort_if(ClubPermissions::explicitlyDeniesForFileScope(
            auth()->user(), ClubPermissions::FILES_VIEW, (int) $club->id,
        ), 404);

        return ['club_id' => $club->id, 'team_id' => null, 'event_id' => null];
    }

    private function teamScope($teamId = null): array
    {
        $query = Team::query()->with('club');
        $team = $teamId ? $query->findOrFail($teamId) : $query->orderBy('name')->firstOrFail();

        abort_unless($this->canAccessTeamScope(auth()->user(), $team), 404);

        return ['club_id' => $team->club_id, 'team_id' => $team->id, 'event_id' => null];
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

    private function availableFileTeams(User $user)
    {
        return Team::query()
            ->with('club')
            ->visibleTo($user)
            ->select(['id', 'club_id', 'name'])
            ->orderBy('name')
            ->get()
            ->filter(fn (Team $team) => $this->canAccessTeamScope($user, $team))
            ->values();
    }

    private function eventScope($eventId = null): array
    {
        $event = $eventId
            ? Event::query()->findOrFail($eventId)
            : Event::query()->visibleTo(auth()->user())->orderBy('title')->firstOrFail();
        abort_if(ClubPermissions::explicitlyDeniesForFileScope(
            auth()->user(),
            ClubPermissions::FILES_VIEW,
            $event->resolvedClub()?->id,
            $event->team_id,
            (int) $event->id,
        ), 404);
        abort_unless(
            Event::query()->visibleTo(auth()->user())->whereKey($event->id)->exists()
                || $this->canAccessFileScope(auth()->user(), $event->resolvedClub()?->id, $event->team_id, $event->id),
            404,
        );

        return [
            'club_id' => $event->resolvedClub()?->id,
            'team_id' => $event->team_id,
            'event_id' => $event->id,
        ];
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

    private function sanitizeFileSort(string $sort): string
    {
        return in_array($sort, self::VALID_FILE_SORT_OPTIONS, true) ? $sort : 'name-asc';
    }

    private function sanitizeItemSort(string $sort): string
    {
        return in_array($sort, self::VALID_ITEM_SORT_OPTIONS, true) ? $sort : 'name-asc';
    }

    private function sanitizeFolderSort(string $sort): string
    {
        return in_array($sort, self::VALID_FOLDER_SORT_OPTIONS, true) ? $sort : 'name-asc';
    }

    private function sanitizePerPage(int $perPage, int $default, int $max, array $allowedSizes): int
    {
        if ($perPage < 1 || $perPage > $max || ! in_array($perPage, $allowedSizes, true)) {
            return $default;
        }

        return $perPage;
    }

    private function applyFileSort(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'name-desc' => $query->orderByRaw('LOWER(display_name) DESC'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'size-asc' => $query->orderBy('size')->orderBy('id'),
            'size-desc' => $query->orderByDesc('size')->orderByDesc('id'),
            default => $query->orderByRaw('LOWER(display_name) ASC')->orderBy('id'),
        };
    }

    private function applyFolderSort(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'name-desc' => $query->orderByRaw('LOWER(name) DESC'),
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            default => $query->orderByRaw('LOWER(name) ASC')->orderBy('id'),
        };
    }

    private function applyDisplayNameSearch(Builder $query, string $search): void
    {
        $needle = '%'.$this->escapeLike($search).'%';

        $query->whereRaw("LOWER(display_name) LIKE ? ESCAPE '!'", [Str::lower($needle)]);
    }

    private function applyFolderNameSearch(Builder $query, string $search): void
    {
        $needle = '%'.$this->escapeLike($search).'%';

        $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [Str::lower($needle)]);
    }

    private function normalizeSearchQuery(string $search): string
    {
        $trimmed = trim((string) preg_replace('/[\\x00-\\x1F\\x7F]/', '', $search));

        return trim((string) Str::limit($trimmed, self::SEARCH_QUERY_MAX_LENGTH, ''));
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            ['!', '%', '_'],
            ['!!', '!%', '!_'],
            $value,
        );
    }

    private function targetScope(string $targetType, int $targetId): array
    {
        if ($targetType === 'team') {
            $team = Team::query()
                ->whereHas('users', fn ($query) => $query->where('users.id', auth()->id()))
                ->findOrFail($targetId);

            return [
                'user_id' => auth()->id(),
                'club_id' => $team->club_id,
                'team_id' => $team->id,
                'event_id' => null,
            ];
        }

        if ($targetType === 'club') {
            $club = Club::query()
                ->whereHas('users', fn ($query) => $query->where('users.id', auth()->id()))
                ->findOrFail($targetId);

            return [
                'user_id' => auth()->id(),
                'club_id' => $club->id,
                'team_id' => null,
                'event_id' => null,
            ];
        }

        return [
            'user_id' => User::findOrFail($targetId)->id,
            'club_id' => null,
            'team_id' => null,
            'event_id' => null,
        ];
    }

    private function assertSafeUpload(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'file' => 'Die Datei ist ungültig oder wurde fehlerhaft Übertragen.',
            ]);
        }

        if ((int) $file->getSize() <= 0) {
            throw ValidationException::withMessages([
                'file' => 'Die Datei ist leer oder wurde falsch Übertragen.',
            ]);
        }

        $originalName = (string) $file->getClientOriginalName();
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $dispositionParts = array_filter(
            preg_split('/\./', strtolower((string) $originalName), -1, PREG_SPLIT_NO_EMPTY),
            static fn (string $part): bool => $part !== '',
        );

        if (count($dispositionParts) > 1) {
            foreach ($dispositionParts as $part) {
                if (in_array($part, self::DISALLOWED_FILE_EXTENSIONS, true)) {
                    throw ValidationException::withMessages([
                        'file' => 'Dieser Dateityp ist aus Sicherheitsgründen nicht erlaubt.',
                    ]);
                }
            }
        }

        if ($extension !== '' && in_array($extension, self::DISALLOWED_FILE_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'Dieser Dateityp ist aus Sicherheitsgründen nicht erlaubt.',
            ]);
        }

        $dangerousMimeTypes = array_filter([
            strtolower((string) $file->getClientMimeType()),
            strtolower((string) $file->getMimeType()),
        ]);

        if ($this->containsDisallowedMimeType($dangerousMimeTypes)) {
            throw ValidationException::withMessages([
                'file' => 'Dieser Dateityp ist aus Sicherheitsgründen nicht erlaubt.',
            ]);
        }

        if (! $this->isSafeFileName($originalName)) {
            throw ValidationException::withMessages([
                'file' => 'Der Dateiname enthält ungültige Zeichen.',
            ]);
        }
    }

    private function normalizeSafeDisplayName(string $name): string
    {
        $trimmed = trim((string) $name);

        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'display_name' => 'Der Dateiname darf nicht leer sein.',
            ]);
        }

        if (! $this->isSafeFileName($trimmed)) {
            throw ValidationException::withMessages([
                'display_name' => 'Der Dateiname enthält ungültige Zeichen.',
            ]);
        }

        return $trimmed;
    }

    private function containsDisallowedMimeType(array $mimes): bool
    {
        foreach ($mimes as $mime) {
            if (in_array($mime, self::DISALLOWED_MIME_TYPES, true)) {
                return true;
            }
        }

        return false;
    }

    private function isSafeFileName(string $name): bool
    {
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $name)) {
            return false;
        }

        $trimmed = trim((string) $name);

        if ($trimmed === '') {
            return false;
        }

        if (str_starts_with($trimmed, '.') || str_contains($trimmed, '..')) {
            return false;
        }

        if (str_starts_with(strtolower((string) $trimmed), 'desktop.ini')) {
            return false;
        }

        return strlen($trimmed) <= 255;
    }

    private function downloadDisposition(string $filename, bool $inline): string
    {
        $safeName = $this->sanitizeFileName($filename);
        $encodedName = rawurlencode($filename);

        return ($inline ? 'inline' : 'attachment').'; filename="'.$safeName.'"; filename*=UTF-8\'\''.$encodedName;
    }

    private function downloadName(File $file): string
    {
        $name = $file->display_name;
        $extension = match (strtolower((string) $file->type)) {
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'application/pdf' => 'pdf',
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'audio/mpeg' => 'mp3',
            'audio/ogg' => 'ogg',
            'audio/wav' => 'wav',
            'text/plain' => 'txt',
            default => pathinfo($name, PATHINFO_EXTENSION),
        };

        if ($extension === '') {
            return $name;
        }

        $currentExtension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if ($currentExtension === strtolower($extension)) {
            return $name;
        }

        return ($currentExtension !== '' ? pathinfo($name, PATHINFO_FILENAME) : $name).'.'.$extension;
    }

    private function sanitizeFileName(string $filename): string
    {
        $filtered = preg_replace('/[\\x00-\\x1F\\x7F"]/', '', (string) $filename);
        $filtered = preg_replace('/\\\\/', '', $filtered);
        $filtered = trim((string) $filtered);

        if ($filtered === '') {
            return 'datei';
        }

        if (strlen($filtered) > self::FILE_NAME_MAX_LENGTH) {
            $filtered = mb_substr($filtered, 0, self::FILE_NAME_MAX_LENGTH);
        }

        if (preg_match('/[^ -~]/', $filtered)) {
            return 'datei';
        }

        return $filtered;
    }
}
