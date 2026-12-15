<?php

use App\Models\User;
use App\Services\Ai\AirmiusAiService;
use Illuminate\Http\Client\Request as FoodRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'browser-qa'
    || ! app()->environment('browser-qa') || config('database.default') !== 'sqlite'
    || config('airmius_ai.enabled') || ! Http::preventingStrayRequests()) {
    throw new RuntimeException('Expected an isolated browser QA server without external providers.');
}

config(['nutrition.open_food_facts.base_url' => 'https://nutrition.test']);
Http::fake(['https://nutrition.test/*' => function (FoodRequest $request) {
    $item = [
        'code' => '4000000000006', 'product_name' => 'QA Hafer', 'brands' => 'QA Korn',
        'serving_size' => '50 g', 'quantity' => '500 g',
        'nutriments' => ['energy-kcal_serving' => 180, 'proteins_serving' => 6, 'fat_serving' => 3, 'carbohydrates_serving' => 30],
    ];
    if (str_contains($request->url(), '/cgi/search.pl')) {
        return match ($request['search_terms']) {
            'Ausfall' => Http::response([], 503),
            'Hafer' => Http::response(['products' => [$item, [...$item, 'code' => '4000000000044', 'brands' => 'QA Bio']]]),
            default => Http::response(['products' => []]),
        };
    }

    return match (basename(parse_url($request->url(), PHP_URL_PATH))) {
        '4000000000006.json', '4000000000020.json' => Http::response(['status' => 1, 'product' => $item]),
        '4000000000037.json' => Http::response([], 503),
        default => Http::response(['status' => 0], 404),
    };
}]);

app()->instance(AirmiusAiService::class, new class extends AirmiusAiService
{
    public function __construct() {}

    public function capabilities(?User $user = null): array
    {
        return ['nutrition_image_analysis' => [
            'available' => $user?->email === 'sportler@airmius.test', 'primary_provider' => 'local',
        ], 'available_providers' => [['key' => 'local', 'label' => 'Lokaler Test']]];
    }

    public function analyzeNutritionImage(User $user, UploadedFile $image, array $context = []): array
    {
        abort_unless($user->email === 'sportler@airmius.test', 403);

        return [
            'title' => 'QA Schätzung', 'calories' => 420, 'protein_g' => 19, 'fat_g' => 11,
            'items' => [['name' => 'Reis', 'amount' => '150 g']],
            'warnings' => ['Portionsgröße bitte prüfen.'], 'confidence' => 0.7,
            'needs_user_confirmation' => true,
        ];
    }
});
