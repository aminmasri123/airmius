<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubPayoutAccount;
use App\Models\CommerceOrder;
use App\Models\CommerceOrderItem;
use App\Models\MarketplaceProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class MobileClubPayoutsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/commerce/club-payouts';

    private User $admin;
    private Club $club;
    private CommerceOrder $order;
    private MarketplaceProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));
        $this->club = Club::factory()->create();
        $this->order = CommerceOrder::create([
            'type' => 'marketplace_cart', 'status' => 'completed', 'provider' => 'bank_transfer',
            'amount_cents' => 51000, 'currency' => 'EUR', 'payout_status' => 'pending', 'completed_at' => now()->subDays(30),
        ]);
        $this->product = MarketplaceProduct::create(['title' => 'QA', 'user_id' => $this->club->owner_id]);
    }

    private function account(string $label, string $status = 'pending', ?Club $club = null, ?User $actor = null): ClubPayoutAccount
    {
        $club ??= $this->club;

        return ClubPayoutAccount::create([
            'club_id' => $club->id, 'holder' => "QA-holder-$label", 'iban' => "QA-iban-$label",
            'last_four' => '0000', 'status' => $status, 'submitted_by' => $actor?->id ?? $club->owner_id,
        ]);
    }

    private function item(): CommerceOrderItem
    {
        return $this->order->items()->create([
            'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $this->product->id,
            'quantity' => 1, 'currency' => 'EUR', 'is_shippable' => false, 'title' => 'QA Artikel',
            'shop_club_id' => $this->club->id, 'total_cents' => 1000, 'club_commission_cents' => 100,
        ]);
    }

    public function test_marketplace_access_and_self_review_do_not_grant_bank_data_or_payout_rights(): void
    {
        $own = $this->account('own', actor: $this->admin);
        $review = self::API."/accounts/{$own->id}";
        $item = $this->item();
        $this->getJson(self::API)->assertUnauthorized();
        $owner = $this->club->owner;
        $owner->givePermissionTo(Permission::findOrCreate('marketplace.manage', 'web'));
        Sanctum::actingAs($owner);
        $this->getJson(self::API)->assertForbidden()->assertDontSee('QA-iban-');
        $this->putJson($review, ['status' => 'verified'])->assertForbidden();
        $this->postJson(self::API."/items/{$item->id}", ['action' => 'prepare', 'account_id' => $own->id])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.accounts.0.can_review', false)
            ->assertDontSee('QA-iban-')->assertDontSee('QA-holder-');
        $this->putJson($review, ['status' => 'verified'])->assertForbidden();
        $this->putJson($review, ['status' => 'rejected'])->assertForbidden();
        $this->assertSame('pending', $own->fresh()->status);
        $this->assertNull($item->fresh()->club_payout_account_id);
    }

    public function test_same_booking_survives_switches_between_web_and_app_and_cannot_be_recorded_twice(): void
    {
        $account = $this->account('primary');
        $other = $this->account('other', 'verified', Club::factory()->create());
        $item = $this->item();
        $review = self::API."/accounts/{$account->id}";
        $url = self::API."/items/{$item->id}";
        $target = ['account_id' => $account->id];
        $paid = $target + ['action' => 'paid'];
        Sanctum::actingAs($this->admin);
        $page = $this->getJson(self::API)->assertOk()->assertJsonPath('data.accounts.0.iban', $account->iban)
            ->assertJsonPath('data.accounts.0.can_review', true)->assertDontSee($other->iban);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->putJson($review, ['status' => 'pending'])->assertUnprocessable();
        $this->postJson($url, $target + ['action' => 'prepare'])->assertUnprocessable();
        $this->putJson($review, ['status' => 'verified'])->assertExactJson(['data' => ['ok' => true]]);
        $this->putJson($review, ['status' => 'rejected'])->assertConflict();
        $this->assertEquals($this->admin->id, $account->fresh()->reviewed_by);
        $this->getJson(self::API)->assertOk()->assertDontSee('QA-iban-')->assertDontSee('QA-holder-');
        $this->postJson($url, ['action' => 'prepare', 'account_id' => $other->id])->assertConflict();
        $this->postJson($url, $paid + ['reference' => 'QA'])->assertConflict();
        $this->postJson($url, $target + ['action' => 'prepare'])->assertExactJson(['data' => ['ok' => true]]);
        $this->postJson($url, $target + ['action' => 'prepare'])->assertConflict();
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.accounts.0.iban', $account->iban)
            ->assertJsonPath('data.items.data.0.club_payout_cents', 900)->assertDontSee($other->iban);
        $this->postJson($url, ['action' => 'release', 'account_id' => $other->id])->assertConflict();
        $this->postJson($url, $target + ['action' => 'release'])->assertJsonPath('data.ok', true);
        $this->getJson(self::API)->assertOk()->assertDontSee($account->iban);

        $this->actingAs($this->admin, 'web')->post(route('admin.club-payouts.transfer', $item), $target + ['action' => 'prepare'])->assertRedirect();
        Sanctum::actingAs($this->admin);
        $this->postJson($url, $paid)->assertJsonValidationErrors('reference');
        $this->postJson($url, $paid + ['reference' => str_repeat('x', 161)])->assertJsonValidationErrors('reference');
        $this->postJson($url, $paid + ['reference' => 'QA-001'])->assertExactJson(['data' => ['ok' => true]]);
        $this->postJson($url, $paid + ['reference' => 'QA-002'])->assertConflict();
        $this->assertSame('QA-001', $item->fresh()->club_bank_reference);
        $this->getJson(self::API)->assertOk()->assertJsonCount(0, 'data.items.data')->assertDontSee('QA-001')->assertDontSee($account->iban);
        $this->actingAs($this->admin, 'web')->get('/admin/commerce/club-payouts')->assertOk()->assertDontSee($account->iban);
    }

    public function test_pages_are_independent_and_only_matching_prepared_destinations_are_disclosed(): void
    {
        foreach (range(1, 21) as $index) {
            $pending = $this->account("pending-$index", 'pending', Club::factory()->create());
        }
        $account = $this->account('exact', 'verified');
        $other = $this->account('other', 'verified', Club::factory()->create());
        $this->item()->forceFill(['club_payout_account_id' => $other->id, 'club_payout_cents' => 900])->save();
        foreach (range(2, 50) as $unused) {
            $this->item();
        }
        $last = $this->item();
        $last->forceFill(['club_payout_account_id' => $account->id, 'club_payout_cents' => 900])->save();
        Sanctum::actingAs($this->admin);
        $this->getJson(self::API.'?page=-1')->assertJsonValidationErrors('page');
        $this->getJson(self::API.'?review_page=0')->assertJsonValidationErrors('review_page');
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.reviewPage.total', 21)
            ->assertJsonCount(50, 'data.items.data')->assertDontSee($pending->iban)
            ->assertDontSee($other->iban)->assertDontSee($account->iban);
        $this->getJson(self::API.'?page=2&review_page=9')->assertOk()->assertJsonPath('data.reviewPage.current_page', 2)
            ->assertJsonPath('data.items.data.0.id', $last->id)->assertJsonCount(2, 'data.accounts')
            ->assertSee($pending->iban)->assertSee($account->iban)->assertDontSee($other->iban);
        $this->putJson(self::API."/accounts/{$pending->id}", ['status' => 'rejected'])->assertJsonPath('data.ok', true);
        $this->getJson(self::API.'?page=2&review_page=2')->assertOk()->assertJsonPath('data.reviewPage.current_page', 1)
            ->assertJsonPath('data.items.current_page', 2)->assertDontSee($pending->iban);
    }
}
