<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemDesignSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_selection_round_trips_between_web_and_api_without_resolving_the_device_theme(): void
    {
        $owner = User::factory()->create(['theme' => 'dark', 'language' => 'de', 'profile_visibility' => 'private']);
        $other = User::factory()->create(['theme' => 'arena', 'language' => 'fr']);

        $this->actingAs($owner)->post(route('user.language.update'), ['language' => 'en'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->put(route('auth.settings.update'), ['theme' => 'system'])
            ->assertRedirect()->assertSessionHasNoErrors();

        Sanctum::actingAs($owner->refresh());
        $this->getJson('/api/v1/settings')->assertOk()
            ->assertJsonPath('data.user.theme', 'system')
            ->assertJsonPath('data.user.language', 'en');
        $this->patchJson('/api/v1/settings', ['theme' => 'air'])->assertOk();
        $this->assertSame('air', $owner->refresh()->theme);
        $this->patchJson('/api/v1/settings', ['theme' => 'system'])->assertOk();
        $this->assertSame('system', $owner->refresh()->theme);
        $this->patchJson('/api/v1/settings', ['theme' => 'unknown'])->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
        $this->actingAs($owner, 'web')->put(route('auth.settings.update'), ['theme' => 'unknown'])
            ->assertSessionHasErrors('theme');

        $this->assertSame('system', $owner->refresh()->theme);
        $this->assertSame('private', $owner->profile_visibility);
        Sanctum::actingAs($other->refresh());
        $this->getJson('/api/v1/settings')->assertOk()
            ->assertJsonPath('data.user.theme', 'arena')
            ->assertJsonPath('data.user.language', 'fr');
    }
}
