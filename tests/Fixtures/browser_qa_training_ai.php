<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (! $expected || ! app()->environment('browser-qa') || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $expected) {
    throw new RuntimeException('An isolated training database is required.');
}

if (PHP_SAPI === 'cli' && ($argv[1] ?? '') === 'seed-ai-training' && getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    $trainer = DB::transaction(function (): User {
        $trainer = User::factory()->create([
            'email' => 'qa-ai-'.bin2hex(random_bytes(5)).'@airmius.test',
            'name' => 'QA Training', 'first_name' => 'QA', 'last_name' => 'Training',
            'birth_date' => '1990-01-01', 'language' => 'de', 'country' => 'DE',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $trainer->assignRole('coach');
        $plan = SubscriptionPlan::firstOrCreate(['slug' => 'trainer-pro'], [
            'target_actor' => 'trainer', 'name' => 'QA Trainer Pro', 'description' => 'Lokaler Testtarif',
            'features' => [], 'monthly_price_cents' => 1000, 'yearly_price_cents' => 10000,
            'currency' => 'EUR', 'is_active' => true, 'is_public' => false,
        ]);
        UserSubscription::create([
            'user_id' => $trainer->id, 'subscription_plan_id' => $plan->id,
            'payment_provider' => 'bank_transfer', 'billing_interval' => 'monthly', 'status' => 'active',
            'current_period_ends_at' => now()->addMonth(),
        ]);

        return $trainer;
    });
    echo 'BROWSER_QA_AI_TRAINING='.json_encode($trainer->only(['email', 'id']), JSON_THROW_ON_ERROR)."\n";

    return;
}

if (PHP_SAPI !== 'cli-server' || ($_SERVER['HTTP_X_AIRMIUS_QA_TRAINING'] ?? '') !== 'local') {
    throw new RuntimeException('Unexpected AI test invocation.');
}

// Execute the actual job within the isolated request. No worker or provider credentials needed.
config([
    'queue.connections.training_ai.driver' => 'sync',
    'airmius_ai.enabled' => true,
    'airmius_ai.features.training_plan_generation.enabled' => true,
    'airmius_ai.features.training_plan_generation.primary_provider' => 'ionos',
    'airmius_ai.features.training_plan_generation.fallback_provider' => '',
    'airmius_ai.providers.ionos.enabled' => true,
    'airmius_ai.providers.ionos.api_key' => 'local-only',
    'airmius_ai.providers.ionos.model' => 'qa',
    'airmius_ai.providers.ionos.base_url' => 'https://training.invalid/v1',
]);
Http::preventStrayRequests();
Http::fake([
    'training.invalid/*' => Http::response([
        'choices' => [['message' => ['content' => json_encode([
            'compatible' => true, 'duration_percent' => 90,
            'weekly_blocks' => ['steady', 'short', 'short', 'short', 'steady'],
        ], JSON_THROW_ON_ERROR)]]],
    ]),
]);
