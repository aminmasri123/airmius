<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountAccess;
use App\Support\UploadStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProfilePhotoController extends Controller
{
    public function __invoke(Request $request, User $user, string $version, string $size): StreamedResponse
    {
        $path = (string) $user->profile_photo_path;
        abort_unless(str_starts_with($path, UploadStorage::privatePath("profile/avatars/{$user->id}/"))
            && hash_equals($user->privatePhotoVersion(), $version), 404);

        $viewer = $request->user('sanctum') ?? $request->user();
        abort_if($viewer && (AccountAccess::isSuspended($viewer) || $viewer->privacy_status === 'anonymized'), 404);
        abort_unless($user->isProfileVisibleTo($viewer), 404);

        $disk = Storage::disk(UploadStorage::privateDisk());
        $file = $user->profilePhotoFiles($path)[$size === 'thumb' ? 1 : 0] ?? null;
        abort_unless($file && $disk->exists($file), 404);

        return $disk->response($file, 'profile.jpg', [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
