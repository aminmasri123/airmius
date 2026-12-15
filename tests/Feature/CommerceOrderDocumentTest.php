<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CommerceOrderDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_shipping_and_document_views_require_permission_and_match_the_customer_records(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $buyer = User::factory()->create();
        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));
        $order = $this->order($buyer, 2);
        $order->update(['credit_note_number' => 'GS-ZWEI', 'refunded_cents' => 80, 'shipping_status' => 'open']);
        $path = "/commerce/orders/{$order->id}";
        $data = ['shipping_status' => 'shipped', 'tracking_number' => 'QA-TEST', 'shipping_carrier' => 'QA'];
        $this->actingAs($buyer)->putJson('/admin'.$path.'/shipping', $data)->assertForbidden();
        $this->assertSame('open', $order->fresh()->shipping_status);
        $this->actingAs($admin)->put('/admin'.$path.'/shipping', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($buyer)->getJson('/api/v1'.$path)->assertOk()
            ->assertJsonPath('data.shipping_status', 'shipped')->assertJsonPath('data.tracking_number', 'QA-TEST');
        foreach (['invoice', 'credit-note'] as $kind) {
            $document = $path.'/'.$kind;
            $expected = $this->actingAs($buyer)->get($document)->assertOk()->getContent();
            foreach (['/admin', '/api/v1/admin'] as $prefix) {
                $this->actingAs($buyer)->get($prefix.$document)->assertForbidden();
                $this->assertSame($expected, $this->actingAs($admin)->get($prefix.$document)->assertOk()->getContent());
            }
        }
    }

    public function test_all_lines_and_stored_tax_values_survive_page_breaks_and_account_checks(): void
    {
        config(['airmius.billing.invoice_note' => str_repeat('Hinweis ', 9).'Zusatztext']);
        $buyer = User::factory()->create(['email' => 'qa-docs@example.test']);
        $order = $this->order($buyer, 18);
        $path = "/commerce/orders/{$order->id}/invoice";
        $this->actingAs($buyer);
        $pdf = $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertSame($pdf, $this->get('/api/v1'.$path)->assertOk()->getContent());
        $this->assertStringContainsString('/Count 3', $pdf);
        $this->assertSame(3, substr_count($pdf, '(qa-docs@example.test)'));
        $this->assertSame(1, substr_count($pdf, '(Gesamtbetrag)'));
        $this->assertSame(1, substr_count($pdf, 'Zusatztext'));
        $this->assertStringContainsString('(12.12.2026)', $pdf);
        $this->assertStringContainsString('(18,00 EUR)', $pdf);
        $this->assertStringContainsString('(2,34 EUR)', $pdf);
        $this->assertStringContainsString('(20,34 EUR)', $pdf);
        $this->assertSame(9, substr_count($pdf, '(19,00 %)'));
        $this->assertSame(9, substr_count($pdf, '(7,00 %)'));
        $this->assertSame(9, substr_count($pdf, '(1,19 EUR)'));
        $this->assertSame(9, substr_count($pdf, '(1,07 EUR)'));
        for ($i = 1; $i <= 18; $i++) {
            $this->assertSame(1, substr_count($pdf, sprintf('(Produkt %02d)', $i)));
        }
        foreach ([1, 2, 3] as $page) {
            $this->assertSame(1, substr_count($pdf, "(Seite $page / 3)"));
        }
        $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
        $this->get('/api/v1'.$path)->assertForbidden();
    }

    public function test_credit_note_only_lists_the_returned_line_at_its_own_stored_tax_rate(): void
    {
        $buyer = User::factory()->create();
        $order = $this->order($buyer, 2);
        $return = $order->returnRequests()->create([
            'commerce_order_item_id' => $order->items()->where('title', 'Produkt 02')->firstOrFail()->id,
            'user_id' => $buyer->id, 'status' => 'refunded', 'quantity' => 1,
            'requested_amount_cents' => 107, 'currency' => 'EUR', 'reason' => 'QA', 'requested_at' => now(),
        ]);
        $order->refunds()->create([
            'commerce_return_request_id' => $return->id, 'status' => 'succeeded',
            'idempotency_key' => hash('sha256', 'qa-return'), 'provider' => 'bank_transfer',
            'currency' => 'EUR', 'amount_cents' => 107, 'processed_at' => '2026-12-14 08:00:00',
        ]);
        $order->update(['credit_note_number' => 'GS-ZWEI', 'refunded_cents' => 107]);
        $pdf = $this->actingAs($buyer)->get("/commerce/orders/{$order->id}/credit-note")->assertOk()->getContent();
        foreach (['Produkt 02', '14.12.2026', '1,00 EUR', '0,07 EUR', '1,07 EUR', '7,00 %'] as $expected) {
            $this->assertStringContainsString('('.$expected.')', $pdf);
        }
        foreach (['Produkt 01', '19,00 %', '2,26 EUR', '0,26 EUR'] as $other) {
            $this->assertStringNotContainsString('('.$other.')', $pdf);
        }
    }

    public function test_partial_refund_without_an_item_does_not_invent_a_tax_allocation(): void
    {
        $buyer = User::factory()->create();
        $order = $this->order($buyer, 2);
        $order->update(['credit_note_number' => 'GS-ZWEI', 'refunded_cents' => 80]);
        $path = "/commerce/orders/{$order->id}/credit-note";
        $pdf = $this->actingAs($buyer)->get($path)->assertOk()->getContent();
        $this->assertSame($pdf, $this->get('/api/v1'.$path)->assertOk()->getContent());
        $this->assertStringContainsString('(0,80 EUR)', $pdf);
        $this->assertStringContainsString('Zur Rechnung RG-TEST', $pdf);
        $this->assertStringContainsString('Keine eindeutige Steueraufteilung', $pdf);
        foreach (['Produkt 01', 'Produkt 02', '2,26 EUR', '19,00 %', '7,00 %'] as $wrong) {
            $this->assertStringNotContainsString($wrong, $pdf);
        }
        $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
        $this->get('/api/v1'.$path)->assertForbidden();
    }

    private function order(User $buyer, int $count): CommerceOrder
    {
        $order = CommerceOrder::create([
            'user_id' => $buyer->id, 'type' => 'marketplace_cart', 'provider' => 'bank_transfer',
            'item_gross_cents' => $count * 113, 'shipping_cents' => 0, 'net_cents' => $count * 100,
            'tax_cents' => $count * 13, 'amount_cents' => $count * 113, 'currency' => 'EUR',
            'status' => 'completed', 'shipping_status' => 'delivered', 'invoice_number' => 'RG-TEST',
            'completed_at' => '2026-12-12 10:00:00', 'tax_country' => 'DE', 'tax_rate_percent' => 19,
        ]);
        for ($i = 1; $i <= $count; $i++) {
            $tax = $i % 2 ? 19 : 7;
            $order->items()->create([
                'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $i,
                'title' => sprintf('Produkt %02d', $i), 'quantity' => 1,
                'unit_gross_cents' => 100 + $tax, 'shipping_cents' => 0,
                'net_cents' => 100, 'tax_cents' => $tax, 'total_cents' => 100 + $tax,
                'currency' => 'EUR', 'tax_rate_percent' => $tax,
            ]);
        }

        return $order;
    }
}
