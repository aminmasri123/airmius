<?php

namespace App\Http\Middleware;

use App\Support\AdminTwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class HardenAdminArea
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->email_verified_at) {
            if ($request->expectsJson()) {
                abort(403, 'Bitte bestätige zuerst deine E-Mail-Adresse, bevor du den Adminbereich nutzt.');
            }

            return response('Bitte bestätige zuerst deine E-Mail-Adresse, bevor du den Adminbereich nutzt.', 403);
        }

        if (AdminTwoFactor::missingFor($request->user())) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => AdminTwoFactor::MESSAGE,
                    'code' => AdminTwoFactor::ERROR_CODE,
                ], 403);
            }

            return redirect()
                ->route('auth.settings', ['tab' => 'security'])
                ->with('error', AdminTwoFactor::MESSAGE);
        }

        if (! $request->isMethodSafe()
            && ! $request->routeIs('admin.commerce.products.store', '*.admin.commerce.products.store')
            && AdminTwoFactor::requiredFor($request->user())
            && ! AdminTwoFactor::freshWebStepUp($request->session()->get('auth.password_confirmed_at'))
        ) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => AdminTwoFactor::STEP_UP_MESSAGE,
                    'code' => AdminTwoFactor::STEP_UP_ERROR_CODE,
                ], 403);
            }

            if ($intendedUrl = $this->resolveIntendedUrl($request)) {
                redirect()->setIntendedUrl($intendedUrl);
            }

            return redirect()
                ->route('password.confirm')
                ->with('error', AdminTwoFactor::STEP_UP_MESSAGE);
        }

        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        if (! $request->isMethodSafe()) {
            Log::info('admin.action', [
                'user_id' => $request->user()?->id,
                'method' => $request->method(),
                'path' => $request->path(),
                'route' => $request->route()?->getName(),
                'status' => $response->getStatusCode(),
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);
        }

        return $response;
    }

    private function resolveIntendedUrl(Request $request): ?string
    {
        $candidate = $request->headers->get('referer') ?: $request->session()->previousUrl();

        if (! is_string($candidate) || trim($candidate) === '') {
            return null;
        }

        $candidate = trim($candidate);
        $confirmPath = parse_url(route('password.confirm'), PHP_URL_PATH);

        if (str_starts_with($candidate, '/')) {
            if (str_starts_with($candidate, '//')) {
                return null;
            }

            return parse_url($candidate, PHP_URL_PATH) === $confirmPath ? null : $candidate;
        }

        $parsed = parse_url($candidate);

        if (! is_array($parsed)) {
            return null;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host !== strtolower($request->getHost())) {
            return null;
        }

        if (($parsed['path'] ?? null) === $confirmPath) {
            return null;
        }

        return $candidate;
    }
}
