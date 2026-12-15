<?php

use Illuminate\Support\Facades\Http;

// Loaded only by the isolated browser test server. No real providers.
config([
    'airmius_ai.enabled' => true,
    'airmius_ai.features.communication_drafts.enabled' => true,
    'airmius_ai.features.communication_drafts.primary_provider' => 'openai',
    'airmius_ai.features.communication_drafts.fallback_provider' => '',
    'airmius_ai.providers.openai.enabled' => true,
    'airmius_ai.providers.openai.api_key' => 'local-only',
    'airmius_ai.providers.openai.model' => 'qa',
    'airmius_ai.providers.openai.base_url' => 'https://draft.invalid',
]);
Http::fake([
    'draft.invalid/*' => Http::response([
        'output' => [[
            'content' => [[
                'type' => 'output_text',
                'text' => json_encode([
                    'subject' => 'Laufgruppe am Freitag',
                    'body' => "Treffen um 18 Uhr.\n[Vereinsname]",
                    'warnings' => ['Treffpunkt prüfen.'],
                ], JSON_THROW_ON_ERROR),
            ]],
        ]],
    ]),
]);
