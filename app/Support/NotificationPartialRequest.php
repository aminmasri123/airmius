<?php

namespace App\Support;

use Illuminate\Http\Request;

class NotificationPartialRequest
{
    public static function matches(Request $request, string $component): bool
    {
        $keys = array_filter(array_map('trim', explode(',', (string) $request->header('X-Inertia-Partial-Data'))));

        return $request->header('X-Inertia')
            && $request->header('X-Inertia-Partial-Component') === $component
            && $keys !== []
            && array_diff($keys, ['notificationCenter', 'unreadChatsCount', 'friendCenter']) === [];
    }
}
