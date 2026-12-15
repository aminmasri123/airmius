<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsIsolationTest extends TestCase
{
    use RefreshDatabase;

    public static function channels(): array
    {
        return ['web' => [false], 'app' => [true]];
    }

    private function save(User $user, bool $mobile, array $fields): void
    {
        if ($mobile) {
            Sanctum::actingAs($user);
            $this->patchJson('/api/v1/settings', $fields)->assertOk();
        } else {
            $this->actingAs($user)->put(route('auth.settings.update'), $fields)
                ->assertRedirect()->assertSessionHasNoErrors();
        }
    }

    #[DataProvider('channels')]
    public function test_new_menu_does_not_change_country_or_apply_defaults(bool $mobile): void
    {
        $user = User::factory()->create([
            'country' => 'FR', 'city' => 'Nancy', 'birth_date' => '1990-04-04',
            'ads_personalization_consent' => true, 'ads_measurement_consent' => false,
            'notification_quiet_time' => 'weekend', 'profile_visibility' => 'private',
            'event_default_filters' => ['date' => 'week', 'radius_km' => 42, 'sport_ids' => [81]],
        ]);
        $keys = ['country', 'city', 'profile_visibility', 'notification_quiet_time',
            'ads_personalization_consent', 'ads_measurement_consent', 'event_radius_km',
            'event_default_sport_ids', 'event_default_filters', 'product_analytics_consent'];
        $original = $user->refresh()->only($keys);
        $menu = ['events', 'profile', 'feed'];
        $this->save($user, $mobile, ['app_footer_navigation' => $menu]);
        $this->assertSame($menu, $user->refresh()->app_footer_navigation);
        $this->assertSame($original, $user->only($keys));
    }

    #[DataProvider('channels')]
    public function test_address_and_partial_event_preferences_do_not_reset_other_values(bool $mobile): void
    {
        $user = User::factory()->create([
            'birth_date' => '1990-05-01', 'country' => 'DE', 'ads_personalization_consent' => true,
            'event_radius_km' => 41, 'event_default_sport_ids' => [99],
            'event_default_filters' => ['date' => 'week', 'radius_km' => 41, 'sport_ids' => [99]],
        ]);
        $this->save($user, $mobile, ['country' => 'fr', 'city' => 'Metz']);
        $this->assertSame('FR', $user->refresh()->country);
        $this->assertTrue($user->ads_personalization_consent);
        $this->assertSame(41, $user->event_radius_km);
        $this->save($user, $mobile, ['event_radius_km' => null]);
        $this->assertNull($user->refresh()->event_radius_km);
        $this->assertSame(['date' => 'week', 'radius_km' => null, 'sport_ids' => [99]], $user->event_default_filters);
        $this->save($user, $mobile, ['event_default_sport_ids' => []]);
        $this->assertSame([], $user->refresh()->event_default_sport_ids);
        $this->assertSame([], $user->event_default_filters['sport_ids']);
    }

    #[DataProvider('channels')]
    public function test_small_changes_keep_an_underage_profile_protected(bool $mobile): void
    {
        $user = User::factory()->create(['birth_date' => today()->subYears(12), 'country' => 'DE']);
        $this->save($user, $mobile, ['theme' => 'dark', 'profile_visibility' => 'public',
            'ads_personalization_consent' => true, 'product_analytics_consent' => true]);
        $this->assertSame('dark', $user->refresh()->theme);
        $this->assertSame('private', $user->profile_visibility);
        $this->assertFalse($user->ads_personalization_consent);
        $this->assertFalse($user->product_analytics_consent);
    }

    public function test_address_keeps_country_validation_when_explicitly_empty(): void
    {
        $user = User::factory()->create(['country' => 'FR']);
        $this->actingAs($user)->put(route('auth.settings.update'), ['country' => ''])
            ->assertSessionHasErrors('country');
        $this->assertSame('FR', $user->fresh()->country);
    }
}
