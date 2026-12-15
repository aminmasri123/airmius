<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WebHistoryContext
{
    // Opaque comparison value only. Never accept it as proof of identity.
    public static function for(Request $request): ?string
    {
        $user = $request->user();
        if (! $user || ! $request->hasSession()) {
            return null;
        }

        $session = hash_hmac('sha256', implode('|', [
            'web-history',
            $request->session()->getId(),
            $user->getAuthIdentifier(),
        ]), (string) config('app.key'));
        $club = (int) $request->session()->get('club_id', 0);
        $context = '';
        if ($club > 0) {
            $actor = (int) $user->getAuthIdentifier();
            $key = "airmius.history.{$club}.{$actor}";
            // Inertia reads the context before dispatch and again when resolving
            // shared props. Reuse this request's digest, never the next request's.
            if (! $request->attributes->has($key)) {
                $membership = DB::table('clubs')
                    ->leftJoin('club_user', fn ($join) => $join
                        ->on('club_user.club_id', '=', 'clubs.id')
                        ->where('club_user.user_id', '=', $actor))
                    ->where('clubs.id', $club)
                    ->first([
                        'clubs.owner_id', 'club_user.membership_status', 'club_user.role',
                        'club_user.roles', 'club_user.permission_overrides',
                    ]);
                $request->attributes->set($key, hash('sha256', serialize([$club, $membership])));
            }
            $context = $request->attributes->get($key);
        }
        $workspace = hash_hmac('sha256', $context, $session);

        return substr($session, 0, 32).'.'.substr($workspace, 0, 32);
    }
}
