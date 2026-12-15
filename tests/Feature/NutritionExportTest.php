<?php

namespace Tests\Feature;

use App\Models\NutritionMeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class NutritionExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_channels_export_only_own_active_entries_on_an_explicit_request(): void
    {
        [$owner, $other] = User::factory()->count(2)->create();
        $title = str_repeat('Ä', 158).'🍋é';
        $notes = "Tee\nمساء ".str_repeat('é', 1100);
        $row = [
            'user_id' => $owner->id, 'title' => $title, 'eaten_on' => '2026-03-29',
            'meal_type' => 'lunch', 'notes' => $notes, 'calories' => 243,
            'submission_id' => str_repeat('c', 32), 'submission_hash' => str_repeat('d', 64),
            'items' => [['name' => 'Café', 'amount' => '20 g', 'private_marker' => 'omit-extra-data']],
        ];
        NutritionMeal::create($row);
        NutritionMeal::create([
            'user_id' => $owner->id, 'title' => 'Wasser', 'eaten_on' => '2026-03-30',
            'meal_type' => 'drink', 'water_ml' => 300,
        ]);
        NutritionMeal::create(['title' => 'omit-removed', 'submission_id' => null] + $row)->delete();
        NutritionMeal::create(['user_id' => $other->id, 'title' => 'omit-foreign', 'notes' => 'other-user'] + $row);

        $url = route('auth.settings.privacy.export');
        $this->getJson('/api/v1/privacy/export?include_nutrition=1')->assertUnauthorized();
        $this->get($url.'?include_nutrition=1')->assertRedirect();
        $this->actingAs($owner);
        $standard = $this->get($url)->assertOk();
        $this->assertArrayNotHasKey('nutrition', json_decode($standard->streamedContent(), true));
        $download = $this->get($url.'?include_nutrition=1&user_id='.$other->id)->assertOk();
        $this->assertTrue($download->headers->hasCacheControlDirective('no-store'));
        $content = json_decode($download->streamedContent(), true, 512, JSON_THROW_ON_ERROR);
        $entries = $content['nutrition']['entries'];
        $this->assertCount(2, $entries);
        $this->assertSame($title, $entries[0]['title']);
        $this->assertSame($notes, $entries[0]['notes']);
        $this->assertSame('2026-03-29', $entries[0]['eaten_on']);
        $this->assertSame([['name' => 'Café', 'amount' => '20 g']], $entries[0]['items']);
        $this->assertSame(300, $entries[1]['water_ml']);
        foreach (['omit-', 'user_id', 'submission_id', 'submission_hash'] as $keyword) {
            $this->assertStringNotContainsString($keyword, json_encode($entries));
        }
        Auth::forgetGuards();
        Sanctum::actingAs($owner);
        $api = $this->getJson('/api/v1/privacy/export?include_nutrition=1&user_id='.$other->id)->assertOk();
        $this->assertTrue($api->headers->hasCacheControlDirective('no-store'));
        $this->assertEquals($entries, $api->json('data.nutrition.entries'));
        foreach (['', '?include_nutrition=0', '?include_nutrition=yes'] as $suffix) {
            $this->getJson('/api/v1/privacy/export'.$suffix)->assertOk()->assertJsonMissingPath('data.nutrition');
        }
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/privacy/export?include_nutrition=1&user_id='.$owner->id)->assertOk()
            ->assertJsonCount(1, 'data.nutrition.entries')->assertJsonPath('data.nutrition.entries.0.notes', 'other-user');
    }
}
