<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketplaceReturnSelectionTest extends TestCase
{
    use RefreshDatabase;

    private function delivered(?User $buyer, bool $two = true): CommerceOrder
    {
        $seller = User::factory()->create();
        $order = CommerceOrder::create([
            'user_id' => $buyer?->id, 'guest_email' => $buyer ? null : 'buyer@example.test',
            'access_token' => $buyer ? null : Str::random(64),
            'type' => 'marketplace_cart', 'provider' => 'bank_transfer',
            'amount_cents' => $two ? 5201 : 1200, 'currency' => 'EUR',
            'status' => 'completed', 'shipping_status' => 'delivered', 'completed_at' => now(), 'delivered_at' => now(),
        ]);
        foreach ($two ? [1200, 4001] : [1200] as $i => $total) {
            $product = MarketplaceProduct::create([
                'user_id' => $seller->id, 'title' => 'Test '.$i, 'category' => 'equipment',
                'offer_type' => 'physical_product', 'product_type' => 'single', 'is_shippable' => true,
                'price_cents' => $total, 'currency' => 'EUR', 'status' => 'published',
                'moderation_status' => 'approved', 'return_window_days' => 14,
            ]);
            $order->items()->create([
                'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $product->id,
                'title' => $product->title, 'quantity' => $i + 1, 'is_shippable' => true,
                'unit_gross_cents' => $i ? 2000 : 1200, 'total_cents' => $total,
                'currency' => 'EUR', 'shipping_status' => 'delivered', 'tracking_number' => 'QA'.$i,
            ]);
        }
        return $order->fresh('items');
    }

    public function test_only_lines_within_their_delivery_window_can_be_selected(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $buyer = User::factory()->create();
        $order = $this->delivered($buyer);
        $expired = $order->items->first();
        $eligible = $order->items->last();
        $expired->orderable->update(['return_window_days' => 7]);
        $this->actingAs($buyer);
        $url = '/api/v1/commerce/orders/'.$order->id;

        $this->travel(14)->days();
        $this->getJson($url)->assertOk()
            ->assertJsonCount(1, 'data.support.returnable_items')
            ->assertJsonPath('data.support.returnable_items.0.id', $eligible->id)
            ->assertJsonPath('data.support.return_deadline', now()->toDateString());
        $this->postJson($url.'/returns', [
            'reason' => 'Zu spät', 'commerce_order_item_id' => $expired->id,
        ])->assertUnprocessable();

        $this->travel(1)->day();
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.support.return_blocked_reason', 'return_window_closed');
        $this->postJson($url.'/returns', [
            'reason' => 'Zu spät', 'commerce_order_item_id' => $eligible->id,
        ])->assertUnprocessable();
        $this->assertDatabaseCount('commerce_return_requests', 0);
    }

    public function test_partial_refund_blocks_cancellation_even_when_shipment_status_is_open(): void
    {
        $buyer = User::factory()->create();
        $order = $this->delivered($buyer);
        $order->forceFill(['shipping_status' => 'open', 'delivered_at' => null, 'refunded_cents' => 1200])->save();
        $order->items()->update(['shipping_status' => 'open', 'tracking_number' => null]);
        $this->actingAs($buyer);
        $url = '/api/v1/commerce/orders/'.$order->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.support.can_cancel', false);
        $this->postJson($url.'/cancel')->assertUnprocessable();
        $this->assertDatabaseHas('commerce_orders', [
            'id' => $order->id, 'status' => 'completed', 'refunded_cents' => 1200, 'credit_note_number' => null,
        ]);
    }

    public function test_returns_reject_ambiguous_foreign_and_excess_quantities_before_creating_a_request(): void
    {
        $buyer = User::factory()->create();
        $order = $this->delivered($buyer);
        $foreign = $this->delivered(User::factory()->create());
        $item = $order->items->last();
        $this->actingAs($buyer);
        $url = '/api/v1/commerce/orders/'.$order->id.'/returns';
        foreach ([[], ['commerce_order_item_id' => $foreign->items->first()->id],
            ['commerce_order_item_id' => $item->id, 'quantity' => 3]] as $input) {
            $this->postJson($url, ['reason' => 'Passform', ...$input])->assertUnprocessable();
            $this->assertDatabaseCount('commerce_return_requests', 0);
        }
        $this->postJson($url, [
            'reason' => 'Passform', 'commerce_order_item_id' => $item->id, 'quantity' => 1,
        ])->assertCreated()->assertJsonPath('data.return_requests.0.commerce_order_item_id', $item->id)
            ->assertJsonPath('data.return_requests.0.requested_amount_cents', 2001);
        $this->postJson($url, [
            'reason' => 'Noch offen', 'commerce_order_item_id' => $item->id,
        ])->assertUnprocessable();
        $order->returnRequests()->sole()->update(['status' => 'refunded', 'approved_amount_cents' => 2001]);
        $this->postJson($url, [
            'reason' => 'Zu viele', 'commerce_order_item_id' => $item->id, 'quantity' => 2,
        ])->assertUnprocessable();
        $this->postJson($url, ['reason' => 'Zweiter Teil', 'commerce_order_item_id' => $item->id])->assertCreated();
        $this->assertSame(4001, (int) $order->returnRequests()->sum('requested_amount_cents'));
        $this->assertSame('QA0', $order->items->first()->fresh()->tracking_number);
    }

    public function test_legacy_client_can_omit_the_item_for_a_single_line(): void
    {
        $buyer = User::factory()->create();
        $order = $this->delivered($buyer, false);
        $this->actingAs($buyer)->postJson('/api/v1/commerce/orders/'.$order->id.'/returns', [
            'reason' => 'Defekt',
        ])->assertCreated()->assertJsonPath('data.return_requests.0.commerce_order_item_id', $order->items->sole()->id);
    }

    public function test_guest_return_is_scoped_to_the_same_order_and_quantity(): void
    {
        $order = $this->delivered(null);
        $url = route('commerce-checkout.guest.returns.store', [$order, $order->access_token]);
        $item = $order->items->last();
        $this->postJson($url, ['reason' => 'Passform'])->assertUnprocessable();
        $this->postJson($url, ['reason' => 'Passform', 'commerce_order_item_id' => $item->id, 'quantity' => 3])
            ->assertUnprocessable();
        $this->post($url, ['reason' => 'Passform', 'commerce_order_item_id' => $item->id, 'quantity' => 1])
            ->assertRedirect();
        $this->assertDatabaseHas('commerce_return_requests', [
            'commerce_order_id' => $order->id, 'commerce_order_item_id' => $item->id, 'quantity' => 1,
            'guest_email' => $order->guest_email, 'requested_amount_cents' => 2001,
        ]);
    }
}
