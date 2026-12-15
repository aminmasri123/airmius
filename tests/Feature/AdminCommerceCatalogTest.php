<?php

namespace Tests\Feature;

use App\Models\CommerceShippingRate;
use App\Models\MarketplaceProduct;
use App\Models\PublicContactRequest;
use App\Models\SubscriptionAddon;
use App\Models\User;
use App\Services\MarketplacePricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\AdminCommerceCatalogSamples;
use Tests\TestCase;

final class AdminCommerceCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const CONTACTS = '/admin/commerce/public-contact-requests';

    private function admin(): User
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));

        return $manager;
    }

    public function test_both_channels_reach_the_same_oldest_rules_and_filter_inactive_entries(): void
    {
        $sample = AdminCommerceCatalogSamples::create('rule07');
        $manager = $this->admin();
        $keys = [
            'coupons' => ['coupons', 'coupon'], 'addons' => ['addons', 'addon'],
            'tax_rates' => ['taxRates', 'tax'], 'shipping_rates' => ['shippingRates', 'shipping'],
        ];
        $params = [];
        foreach ($keys as $key => $_) {
            $params[$key.'_status'] = '1';
            $params[$key.'_search'] = $sample['key'];
            $params[$key.'_page'] = '6';
        }
        $query = '?'.http_build_query($params);
        $this->withoutVite()->actingAs($manager)->get('/admin/commerce'.$query)->assertOk()
            ->assertInertia(function (Assert $page) use ($keys, $sample) {
                foreach ($keys as $key => [$prop, $id]) {
                    $page->where("pagination.$key.total", 101)->where("pagination.$key.current_page", 6)
                        ->has($prop, 1)->where("$prop.0.id", $sample[$id]);
                }
                $page->where('addons.0.purchases_count', 1)->missing('public_contact_requests');
            });

        Sanctum::actingAs($manager);
        $catalog = $this->getJson('/api/v1/admin/commerce/catalog'.$query)->assertOk();
        foreach ($keys as $key => [,$id]) {
            $catalog->assertJsonPath("data.pagination.$key.total", 101)->assertJsonCount(1, "data.$key")
                ->assertJsonPath("data.$key.0.id", $sample[$id]);
        }
        $this->getJson('/api/v1/admin/commerce/catalog?addons_search=0&addons_status=0&addons_page=99')
            ->assertOk()->assertJsonPath('data.pagination.addons.current_page', 1)
            ->assertJsonPath('data.addons.0.name', 'Extra rule07-102')->assertJsonPath('data.addons.0.is_active', false);
        $this->getJson('/api/v1/admin/commerce/catalog?coupons_status=inactive')->assertUnprocessable();
    }

    public function test_duplicate_slug_does_not_replace_a_purchased_addon(): void
    {
        $manager = $this->admin();
        $data = ['name' => 'Extra', 'slug' => 'first', 'monthly_price_cents' => 100, 'yearly_price_cents' => 900, 'target_actor' => 'verein'];
        $addon = SubscriptionAddon::create($data + ['features' => [['code' => 'route']]]);
        $addon->purchases()->create(['status' => 'active']);
        SubscriptionAddon::create(['slug' => 'taken'] + $data);
        $path = '/admin/commerce/addons/'.$addon->id;
        $this->actingAs($manager)->putJson($path, ['slug' => 'taken'] + $data)->assertUnprocessable();
        $this->put($path, ['name' => 'New'] + $data)->assertRedirect()->assertSessionHasNoErrors();
        Sanctum::actingAs($manager);
        $this->patchJson('/api/v1'.$path, ['slug' => 'taken'] + $data)->assertUnprocessable();
        $this->assertSame('New', $addon->refresh()->name);
        $this->assertSame([['code' => 'route']], $addon->features);
        $this->assertSame(1, $addon->purchases()->count());
    }

    public function test_contact_status_and_notes_are_protected_across_clients_and_last_page_is_repaired(): void
    {
        $sample = AdminCommerceCatalogSamples::create('contact07');
        $manager = $this->admin();
        $path = self::CONTACTS.'/'.$sample['lead'];
        $params = '?public_contact_requests_status=new&public_contact_requests_search=contact07&public_contact_requests_page=6';
        $web = $this->actingAs($manager)->getJson(self::CONTACTS.$params)->assertOk()
            ->assertJsonPath('data.0.id', $sample['lead'])->assertJsonCount(1, 'data')
            ->assertDontSee('NOT-FOR-CLIENTS')->assertJsonMissingPath('data.0.email_delivery_error');
        $this->assertStringContainsString('no-store', $web->headers->get('Cache-Control'));
        $this->head(self::CONTACTS)->assertOk()->assertContent('');
        $revision = $web->json('data.0.revision');
        $this->patchJson($path, ['status' => 'approved'])->assertUnprocessable();
        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/admin/commerce/catalog'.$params)->assertOk()
            ->assertJsonPath('data.public_contact_requests.0.revision', $revision)->assertDontSee('NOT-FOR-CLIENTS');
        $next = $this->patchJson('/api/v1'.$path, ['status' => 'in_progress', 'revision' => $revision, 'internal_notes' => 'Check'])
            ->assertOk()->assertJsonPath('data.status_changed_by', $manager->id)->json('data.revision');
        $this->patchJson($path, ['status' => 'completed', 'revision' => $revision])->assertConflict();
        $this->patchJson($path, ['status' => 'approved', 'revision' => $next])->assertOk()->assertJsonPath('data.internal_notes', 'Check');
        $this->patchJson('/api/v1'.$path, ['status' => 'completed', 'revision' => $next])->assertConflict();
        $this->getJson(self::CONTACTS.$params)->assertOk()->assertJsonPath('pagination.current_page', 5)->assertJsonCount(20, 'data');
        $this->assertSame('approved', PublicContactRequest::findOrFail($sample['lead'])->status);
    }

    public function test_contacts_require_management_rights(): void
    {
        $lead = PublicContactRequest::create(['name' => 'QA', 'email' => 'qa@example.test', 'subject' => 'QA', 'message' => 'Private']);
        $user = User::factory()->create();
        $this->actingAs($user)->getJson(self::CONTACTS)->assertForbidden()->assertDontSee('Private');
        $this->patchJson(self::CONTACTS.'/'.$lead->id, ['status' => 'approved'])->assertForbidden();
        Sanctum::actingAs($user);
        $this->patchJson('/api/v1'.self::CONTACTS.'/'.$lead->id, ['status' => 'approved'])->assertForbidden();
    }

    public function test_worldwide_shipping_distinguishes_empty_threshold_from_free_shipping(): void
    {
        $manager = $this->admin();
        CommerceShippingRate::query()->update(['is_active' => false]);
        $data = [
            'name' => 'International', 'currency' => 'EUR', 'amount_cents' => 490, 'free_from_cents' => null,
            'country_code' => null, 'origin_country_code' => null, 'priority' => 1, 'is_active' => true,
        ];
        $rate = CommerceShippingRate::create($data);
        $product = new MarketplaceProduct(['title' => 'Demo', 'category' => 'product', 'is_shippable' => true, 'price_cents' => 1000, 'currency' => 'EUR']);
        $shipping = fn () => app(MarketplacePricingService::class)->quote($product, 'FR', null, ['country' => 'FR'])['shipping_gross_cents'];
        $this->assertSame(490, $shipping());
        $path = '/admin/commerce/shipping-rates/'.$rate->id;
        $this->actingAs($manager)->put($path, ['name' => 'Renamed'] + $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(490, $shipping());
        Sanctum::actingAs($manager);
        $this->patchJson('/api/v1'.$path, ['free_from_cents' => 0] + $data)->assertOk();
        $this->assertSame(0, $shipping());
    }
}
