<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FinanceNoStore
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        $existingVary = (string) $response->headers->get('Vary', '');
        $varyParts = array_filter(array_map('trim', explode(',', $existingVary)));
        foreach (['Cookie', 'Authorization', 'X-Club-Id'] as $header) {
            if (! in_array($header, $varyParts, true)) {
                $varyParts[] = $header;
            }
        }
        $response->headers->set('Vary', implode(', ', $varyParts));

        return $response;
    }
}
