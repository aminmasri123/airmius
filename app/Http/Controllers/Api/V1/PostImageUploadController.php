<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\PostService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

class PostImageUploadController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private PostService $service) {}

    public function __invoke(Request $request)
    {
        $this->authorize('create', Post::class);

        $data = $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:51200'],
        ]);

        $stored = $this->service->stageImage($request->user(), $data['image']);

        return response()->json([
            'data' => [
                'path' => $stored['path'],
                'url' => null,
                'type' => $stored['type'] ?? null,
                'size' => $stored['size'] ?? null,
            ],
        ], 201);
    }
}
