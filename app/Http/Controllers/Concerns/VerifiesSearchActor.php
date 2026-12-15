<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

trait VerifiesSearchActor
{
    private function verifySearchActor(Request $request): void
    {
        // A second tab may have replaced the session cookie. This header can
        // only reject a stale search, never select an account or grant access.
        $actor = $request->header('X-Airmius-Search-Actor');
        if ($actor !== null && $request->routeIs('auth.*') && $actor !== (string) $request->user()->id) {
            abort(response()->json(['code' => 'search_actor_changed'], 409));
        }
    }
}
