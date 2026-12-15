<?php

use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

if (PHP_SAPI !== 'cli-server' || ! app()->environment('browser-qa')
    || getenv('AIRMIUS_BROWSER_QA_SUITE') !== 'social'
    || config('app.url') !== 'http://127.0.0.1:45193'
    || config('database.default') !== 'sqlite') {
    throw new RuntimeException('Run only in the isolated local social login suite.');
}

// Keep redirect, session state, profile completion and token exchange real.
// The simulated consent response always returns to this local server.
foreach (['google', 'microsoft'] as $name) {
    config(["services.$name.client_id" => 'local-only', "services.$name.client_secret" => 'local-only']);
    Socialite::extend($name, static function () use ($name) {
        return new class(request(), 'qa', 'qa', route('social-auth.callback', $name)) extends GoogleProvider {
            protected function getAuthUrl($state)
            {
                $answer = request()->header('X-QA-Social') === 'cancel'
                    ? ['error' => 'access_denied']
                    : ['code' => 'qa-approved'];

                return $this->redirectUrl.'?'.http_build_query(['state' => $state] + $answer);
            }

            public function getAccessTokenResponse($code)
            {
                if ($code !== 'qa-approved') {
                    throw new RuntimeException('No local grant');
                }

                return ['access_token' => 'qa-provider-only'];
            }

            protected function getUserByToken($token)
            {
                return [
                    'sub' => 'qa-social-web-app',
                    'email' => 'social-roundtrip@airmius.test',
                    'name' => 'QA Roundtrip',
                    'email_verified' => true,
                ];
            }
        };
    });
}
