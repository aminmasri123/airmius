<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NotificationResource;
use App\Models\Notification;
use App\Support\Api\V1\ApiPagination;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        if ($request->has('delivered_ids')) {
            $data = $request->validate([
                'actor_id' => ['required', 'integer', 'min:1'],
                'delivered_ids' => ['required', 'array', 'list', 'min:1', 'max:100'],
                'delivered_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            ]);
            $actor = $request->user();
            abort_unless((int) $data['actor_id'] === $actor->id, 403);
            $ids = array_map('intval', $data['delivered_ids']);
            // The tray can also contain unread chats or older pages. A foreign
            // id has exactly the same disposition as an unknown one.
            $unread = $actor->appNotifications()->whereKey($ids)
                ->where('read', false)->pluck('id')->all();

            return response()->json(['data' => [
                'actor_id' => $actor->id,
                'checked_count' => count($ids),
                'remove_ids' => array_values(array_diff($ids, $unread)),
            ]])->header('Cache-Control', 'private, no-store');
        }

        $query = $request->user()
            ->appNotifications()
            ->where('type', '!=', 'chat.message')
            ->latest()
            ->latest('id');

        if ($request->boolean('unread_only')) {
            $query->where('read', false);
        }

        $notifications = $query->paginate($this->perPage($request));

        return response()->json(ApiPagination::payload(
            $notifications,
            NotificationResource::collection($notifications)->resolve($request),
            [
                'unread_count' => $request->user()
                    ->appNotifications()
                    ->where('type', '!=', 'chat.message')
                    ->where('read', false)
                    ->count(),
            ],
        ));
    }

    public function show(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        return response()->json([
            'data' => (new NotificationResource($notification))->resolve($request),
        ]);
    }

    public function markAsRead(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        $notification->update(['read' => true]);

        return response()->json([
            'data' => (new NotificationResource($notification->fresh()))->resolve($request),
        ]);
    }

    public function markAsUnread(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        $notification->update(['read' => false]);

        return response()->json([
            'data' => (new NotificationResource($notification->fresh()))->resolve($request),
        ]);
    }

    public function markAllAsRead(Request $request)
    {
        $request->user()
            ->appNotifications()
            ->where('type', '!=', 'chat.message')
            ->where('read', false)
            ->update(['read' => true]);

        return response()->json([
            'data' => [
                'read' => true,
                'unread_count' => 0,
            ],
        ]);
    }

    public function destroy(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        $notification->delete();

        return response()->json([
            'data' => [
                'deleted' => true,
            ],
        ]);
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->integer('per_page', 20), 1), 50);
    }
}
