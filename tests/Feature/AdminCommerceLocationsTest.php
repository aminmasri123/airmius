<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\CommerceWarehouse;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductInventory;
use App\Models\MarketplaceProviderLocation;
use App\Models\MarketplaceProviderProfile;
use App\Models\MarketplaceSellerApplication;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\MarketplaceProviderSummary;
use App\Support\MarketplaceSellerReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class AdminCommerceLocationsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/commerce/locations?section=';

    private const SELLER = '/api/v1/commerce/seller/provider-locations';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
    }

    private function admin(): User
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));

        return $manager;
    }

    public function test_warehouse_search_page_six_and_counts_match_the_web_index(): void
    {
        $manager = $this->admin();
        $this->actingAs($manager);
        foreach (range(0, 100) as $i) {
            $warehouse = CommerceWarehouse::create([
                'name' => 'Depot '.$i, 'country_code' => 'DE', 'sort_order' => $i,
                'city' => $i < 100 ? 'Berlin' : 'München', 'address_line' => 'Private Adresse',
            ]);
        }
        foreach ([true, false] as $active) {
            $product = MarketplaceProduct::create(['user_id' => $manager->id, 'title' => 'QA']);
            MarketplaceProductInventory::create([
                'commerce_warehouse_id' => $warehouse->id, 'marketplace_product_id' => $product->id,
                'country_code' => 'DE', 'is_active' => $active, 'stock_quantity' => 1,
            ]);
        }
        $this->get('/admin/commerce?warehouses_page=6&warehouses_search=Depot')->assertOk()
            ->assertInertia(fn ($page) => $page->where('pagination.warehouses.total', 101)
                ->where('warehouses.0.id', $warehouse->id)->where('warehouses.0.inventories_count', 2)
                ->where('warehouses.0.active_inventories_count', 1));
        $response = $this->getJson(self::API.'warehouses&page=6&q=Depot')->assertOk()
            ->assertJsonPath('data.pagination.total', 101)->assertJsonPath('data.pagination.last_page', 6)
            ->assertJsonPath('data.items.0.id', $warehouse->id)->assertJsonPath('data.items.0.inventories_count', 2)
            ->assertJsonPath('data.items.0.active_inventories_count', 1)
            ->assertJsonMissingPath('data.profile')->assertJsonMissingPath('data.items.0.address_line')
            ->assertJsonMissingPath('data.items.0.user_id');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->getJson(self::API.'warehouses&page=6&q=München')->assertOk()
            ->assertJsonPath('data.pagination.current_page', 1)->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $warehouse->id);
        $this->getJson(self::API.'warehouses&q=absent')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_personal_profile_and_location_changes_round_trip_between_clients(): void
    {
        $manager = $this->admin();
        $this->actingAs($manager);
        $this->getJson(self::API.'provider')->assertOk()->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.profile.display_name', $manager->name)
            ->assertJsonPath('data.profile.show_public_address', false);
        $this->assertDatabaseCount('marketplace_provider_profiles', 0);
        $profile = [
            'display_name' => 'Shop 🏀', 'provider_type' => 'business', 'legal_country' => 'de',
            'legal_city' => 'Köln', 'show_public_address' => false, 'show_phone' => true,
        ];
        $this->post('/commerce/provider-profile', $profile)->assertRedirect();
        $this->getJson(self::API.'provider')->assertOk()->assertJsonPath('data.profile.legal_city', 'Köln')
            ->assertJsonPath('data.profile.show_phone', true)->assertJsonPath('data.profile.status', 'active');
        $profile['display_name'] = 'Süd 🏀';
        $this->putJson('/api/v1/commerce/seller/provider-profile', $profile)->assertOk();
        $values = [
            'name' => 'Abholung', 'type' => 'pickup', 'country' => 'at', 'city' => 'Graz',
            'opening_hours' => 'Mo 8–12', 'pickup_enabled' => true, 'is_public' => false,
        ];
        $this->postJson(self::SELLER, ['name' => '  '] + $values)->assertUnprocessable();
        $id = $this->postJson(self::SELLER, $values)->assertCreated()->json('data.id');
        $this->get('/admin/commerce')->assertOk()->assertInertia(fn ($page) => $page
            ->where('providerProfile.display_name', 'Süd 🏀')->where('providerLocations.0.id', $id)
            ->where('providerLocations.0.is_public', false)->where('providerLocations.0.country', 'AT'));
        $this->put('/commerce/provider-locations/'.$id, ['name' => 'Änderung'] + $values)->assertRedirect();
        $this->getJson(self::API.'provider')->assertOk()->assertJsonPath('data.items.0.name', 'Änderung');
        $this->putJson(self::SELLER.'/'.$id, ['returns_enabled' => true] + $values)->assertOk();
        $this->get('/admin/commerce')->assertOk()->assertInertia(fn ($page) => $page
            ->where('providerLocations.0.returns_enabled', true));
        $this->deleteJson(self::SELLER.'/'.$id)->assertOk();
        $this->getJson(self::API.'provider')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_only_own_locations_can_be_read_edited_or_deleted_even_from_the_last_page(): void
    {
        $admin = $this->admin();
        $own = MarketplaceProviderProfile::create(['user_id' => $admin->id, 'display_name' => 'Eigene']);
        $foreign = MarketplaceProviderProfile::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Andere']);
        $values = ['name' => 'Fremder Standort', 'type' => 'pickup', 'country' => 'CH'];
        $other = $foreign->locations()->create($values);
        foreach (range(1, 21) as $i) {
            $last = $own->locations()->create(['name' => "Depot $i", 'sort_order' => $i] + $values);
        }
        $this->actingAs($admin);
        $this->getJson(self::API.'provider&page=2')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $last->id)->assertJsonPath('data.pagination.total', 21);
        $this->getJson(self::API.'provider&q=Fremder&user_id='.$foreign->user_id)->assertOk()
            ->assertJsonCount(0, 'data.items')->assertJsonPath('data.profile.display_name', 'Eigene');
        $this->putJson(self::SELLER.'/'.$other->id, ['name' => 'X'] + $values)->assertForbidden();
        $this->deleteJson(self::SELLER.'/'.$other->id)->assertForbidden();
        $this->assertSame('Fremder Standort', MarketplaceProviderLocation::findOrFail($other->id)->name);
        $this->deleteJson(self::SELLER.'/'.$last->id)->assertOk();
        $this->getJson(self::API.'provider&page=2')->assertOk()->assertJsonCount(20, 'data.items')
            ->assertJsonPath('data.pagination.current_page', 1);
    }

    public function test_a_legacy_mixed_profile_never_leaks_into_personal_seller_tools(): void
    {
        $manager = $this->admin();
        $club = Club::factory()->create();
        $mixed = MarketplaceProviderProfile::create([
            'user_id' => $manager->id, 'club_id' => $club->id, 'display_name' => 'Vereinsdaten',
            'provider_type' => 'club', 'legal_city' => 'Vereinsheim',
        ]);
        $mixed->locations()->create(['name' => 'Geschäftsstelle', 'is_public' => false]);
        $this->actingAs($manager);
        $this->getJson(self::API.'provider')->assertOk()->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.profile.display_name', $manager->name);
        foreach (['/admin/commerce', '/commerce'] as $path) {
            $this->get($path)->assertOk()->assertInertia(fn ($page) => $page
                ->where('providerProfile.display_name', $manager->name)->has('providerLocations', 0));
        }
        $this->getJson('/api/v1/commerce/seller')->assertOk()
            ->assertJsonPath('data.provider_profile.display_name', $manager->name)
            ->assertJsonCount(0, 'data.provider_locations');
    }

    public function test_personal_writes_never_update_an_ambiguous_club_profile(): void
    {
        $manager = $this->admin();
        $mixed = MarketplaceProviderProfile::create([
            'user_id' => $manager->id, 'club_id' => Club::factory()->create()->id, 'display_name' => 'Vereinsdaten',
        ]);
        $this->actingAs($manager);
        $payload = ['display_name' => 'Ersatz', 'provider_type' => 'business', 'legal_country' => 'DE'];
        $this->putJson('/api/v1/commerce/seller/provider-profile', $payload)
            ->assertForbidden()->assertJsonPath('message', __('commerce.validation.provider_account_conflict'));
        $this->from('/admin/commerce')->post('/commerce/provider-profile', $payload)
            ->assertRedirect('/admin/commerce')
            ->assertSessionHasErrors(['authorization' => __('commerce.validation.provider_account_conflict')]);
        $this->postJson(self::SELLER, ['name' => 'Fremd', 'country' => 'DE', 'type' => 'branch'])->assertForbidden();
        $this->assertSame('Vereinsdaten', $mixed->refresh()->display_name);
        $this->assertSame(0, $mixed->locations()->count());
    }

    public function test_explicit_eligible_club_and_personal_profile_remain_independent(): void
    {
        $owner = $this->admin();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->currentSubscription()->updateOrCreate(['club_id' => $club->id], [
            'subscription_plan_id' => SubscriptionPlan::where('slug', 'verein-komplett')->firstOrFail()->id,
            'status' => 'active',
        ]);
        $this->actingAs($owner);
        $payload = ['display_name' => 'Verein', 'provider_type' => 'club', 'legal_country' => 'DE'];
        $this->putJson('/api/v1/commerce/seller/provider-profile', ['club_id' => $club->id] + $payload)->assertOk();
        $this->postJson(self::SELLER, [
            'club_id' => $club->id, 'name' => 'Geschäftsstelle', 'country' => 'DE', 'type' => 'branch',
        ])->assertCreated();
        $this->putJson('/api/v1/commerce/seller/provider-profile', ['display_name' => 'Privat'] + $payload)->assertOk();
        $this->getJson(self::API.'provider')->assertOk()->assertJsonPath('data.profile.display_name', 'Privat')
            ->assertJsonCount(0, 'data.items');
        $this->assertDatabaseHas('marketplace_provider_profiles', [
            'club_id' => $club->id, 'user_id' => null, 'display_name' => 'Verein',
        ]);
        $this->assertDatabaseHas('marketplace_provider_profiles', [
            'club_id' => null, 'user_id' => $owner->id, 'display_name' => 'Privat',
        ]);
    }

    private function mixedSeller(): array
    {
        $seller = User::factory()->create(['name' => 'Persönlicher Shop']);
        $club = Club::factory()->create();
        $profile = MarketplaceProviderProfile::create([
            'user_id' => $seller->id, 'club_id' => $club->id, 'display_name' => 'Vereinsshop',
            'legal_country' => 'DE', 'legal_city' => 'Nürnberg', 'provider_type' => 'club',
            'support_email' => 'verein@airmius.test', 'show_support_email' => true, 'status' => 'active',
        ]);
        $profile->locations()->create(['name' => 'Vereinsabholung', 'is_public' => true, 'pickup_enabled' => true]);
        $profile->locations()->create(['name' => 'Intern', 'is_public' => false, 'pickup_enabled' => true]);
        $product = MarketplaceProduct::create([
            'user_id' => $seller->id, 'title' => 'Privatangebot', 'category' => 'service',
            'offer_type' => 'service', 'product_type' => 'digital', 'manages_stock' => false,
            'price_cents' => 1000, 'currency' => 'EUR', 'status' => 'published', 'moderation_status' => 'approved',
        ]);

        return [$seller, $club, $product, $profile];
    }

    public function test_public_seller_pages_resolve_the_club_and_person_separately(): void
    {
        [$seller, $club] = $this->mixedSeller();
        $this->get('/marketplace/providers/club/'.$club->id)->assertOk()
            ->assertInertia(fn ($page) => $page->where('provider.name', 'Vereinsshop')
                ->where('provider.support_email', 'verein@airmius.test')->has('provider.locations', 1)
                ->where('provider.locations.0.name', 'Vereinsabholung'));
        $this->get('/marketplace/providers/user/'.$seller->id)->assertOk()
            ->assertInertia(fn ($page) => $page->where('provider.name', $seller->name)
                ->where('provider.support_email', null)->has('provider.locations', 0)
                ->where('products.data.0.provider_profile.name', $seller->name)
                ->where('products.data.0.provider_profile.has_pickup', false));
    }

    public function test_public_product_detail_never_advertises_the_club_for_a_personal_product(): void
    {
        [$seller, , $product] = $this->mixedSeller();
        $this->get('/marketplace/products/'.$product->id)->assertOk()
            ->assertInertia(fn ($page) => $page->where('product.provider_profile.name', $seller->name)
                ->where('product.provider_profile.support_email', null)
                ->has('product.provider_profile.locations', 0));
    }

    public function test_mobile_product_and_fulfillment_do_not_inherit_the_club_contact_or_pickup(): void
    {
        [$seller, , $product] = $this->mixedSeller();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/commerce/products')->assertOk()->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.provider_profile.name', $seller->name)
            ->assertJsonPath('data.0.provider_profile.support_email', null)
            ->assertJsonCount(0, 'data.0.provider_profile.locations')
            ->assertJsonPath('data.0.fulfillment.pickup_available', false);
    }

    public function test_personal_seller_checks_ignore_ambiguous_club_data_even_when_eager_loaded(): void
    {
        [$seller] = $this->mixedSeller();
        $application = MarketplaceSellerApplication::create([
            'user_id' => $seller->id, 'applicant_type' => 'business', 'business_name' => 'Shop',
        ]);
        foreach ([$application->fresh(), $application->fresh()->load('user.marketplaceProviderProfile.locations')] as $candidate) {
            $readiness = MarketplaceSellerReadiness::forApplication($candidate);
            $this->assertNull($readiness['provider_profile_id']);
            $this->assertContains('legal_country_city', $readiness['blocks']);
            $this->assertSame(0, $readiness['pickup_locations_count']);
        }
        $this->actingAs($this->admin());
        $this->get('/admin/commerce')->assertOk()->assertInertia(fn ($page) => $page
            ->where('sellerApplications.0.readiness.provider_profile_id', null)
            ->where('sellerApplications.0.readiness.public_locations_count', 0));
        $this->getJson('/api/v1/admin/commerce/catalog')->assertOk()
            ->assertJsonPath('data.seller_applications.0.id', $application->id)
            ->assertJsonPath('data.seller_applications.0.readiness.provider_profile_id', null)
            ->assertJsonPath('data.seller_applications.0.readiness.public_locations_count', 0);
    }

    public function test_an_unassigned_product_cannot_resolve_to_an_arbitrary_store(): void
    {
        $this->mixedSeller();
        $this->assertNull(MarketplaceProviderSummary::profileFor(null, null));
    }

    public function test_a_separate_personal_profile_still_supplies_product_and_seller_checks(): void
    {
        $seller = User::factory()->create();
        $profile = MarketplaceProviderProfile::create([
            'user_id' => $seller->id, 'display_name' => 'Eigenes Angebot', 'legal_country' => 'AT', 'legal_city' => 'Wien',
        ]);
        $profile->locations()->create(['name' => 'Eigene Abholung', 'is_public' => true, 'pickup_enabled' => true]);
        $application = MarketplaceSellerApplication::create(['user_id' => $seller->id, 'applicant_type' => 'business']);
        $this->assertTrue(MarketplaceProviderSummary::profileFor(null, $seller)->is($profile));
        $this->get('/marketplace/providers/user/'.$seller->id)->assertOk()->assertInertia(fn ($page) => $page
            ->where('provider.name', 'Eigenes Angebot')->where('provider.locations.0.name', 'Eigene Abholung'));
        $readiness = MarketplaceSellerReadiness::forApplication($application->load('user.marketplaceProviderProfile.locations'));
        $this->assertSame($profile->id, $readiness['provider_profile_id']);
        $this->assertNotContains('legal_country_city', $readiness['blocks']);
        $this->assertSame(1, $readiness['pickup_locations_count']);
    }

    public function test_the_admin_lists_keep_the_web_gate_and_validate_requests(): void
    {
        $this->getJson(self::API.'warehouses')->assertUnauthorized();
        $manager = $this->admin();
        $this->actingAs($manager);
        $this->getJson(self::API.'other')->assertUnprocessable();
        $this->getJson(self::API.'provider&page=0&q='.str_repeat('a', 201))->assertUnprocessable()
            ->assertJsonValidationErrors(['page', 'q']);
        $manager->givePermissionTo(Permission::findOrCreate('marketplace.manage', 'web'));
        $manager->revokePermissionTo('subscriptions.manage');
        $this->getJson(self::API.'warehouses')->assertForbidden();
        $this->getJson(self::API.'provider')->assertForbidden();
        $this->get('/admin/commerce')->assertForbidden();
    }
}
