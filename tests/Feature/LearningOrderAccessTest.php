<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\MarketplaceProduct;
use App\Models\User;
use App\Services\CommerceRefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LearningOrderAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function cancellationPaths(): array
    {
        return [
            ['web', 'pending'],
            ['app', 'awaiting_transfer'],
            ['admin', 'pending'],
            ['web', 'completed'],
            ['app', 'completed'],
            ['admin', 'completed'],
            ['refund', 'completed'],
        ];
    }

    #[DataProvider('cancellationPaths')]
    public function test_cancellation_only_ends_access_funded_by_that_order(string $path, string $status): void
    {
        $buyer = User::factory()->create();
        [$membership, $product] = $this->course($buyer);
        $order = $this->purchase($buyer, $product, $status);
        if ($status === 'completed') {
            // A different listing for the same course was paid via a separate cart.
            $sameCourse = $product->replicate();
            $sameCourse->title = 'Second offer';
            $sameCourse->save();
            $other = $this->purchase($buyer, $sameCourse, 'completed', true);
            [$otherCourse, $otherProduct] = $this->course($buyer);
            $this->line($order, $otherProduct);
            $order->update(['amount_cents' => 9800, 'type' => 'marketplace_cart', 'orderable_id' => null, 'orderable_type' => null]);
            $this->purchase(User::factory()->create(), $otherProduct, 'completed');
        }
        if ($path === 'web') {
            $this->actingAs($buyer)->post(route('auth.commerce.orders.cancel', $order))
                ->assertRedirect()->assertSessionHasNoErrors();
        } elseif ($path === 'app') {
            Sanctum::actingAs($buyer);
            $this->postJson("/api/v1/commerce/orders/{$order->id}/cancel")->assertOk();
        } elseif ($path === 'admin') {
            $admin = User::factory()->create();
            $admin->givePermissionTo(Permission::findOrCreate('marketplace.manage'));
            Sanctum::actingAs($admin);
            $this->patchJson("/api/v1/admin/commerce/orders/{$order->id}/issue", [
                'issue_status' => 'cancelled', 'order_status' => 'cancelled',
            ])->assertOk();
        } else {
            app(CommerceRefundService::class)->refund($order, 9800, 'QA course return');
        }

        $expected = $path === 'refund' ? 'refunded' : 'cancelled';
        $this->assertSame($expected, $order->fresh()->status);
        $this->assertSame('active', $membership->fresh()->status);
        $this->assertNotNull($membership->fresh()->completed_at);
        if ($status === 'completed') {
            $this->assertSame($expected, $otherCourse->fresh()->status);
            $this->assertNull($otherCourse->fresh()->completed_at);
            // Returning the last valid order must still end access.
            app(CommerceRefundService::class)->refund($other, 4900, 'QA final purchase');
            $this->assertSame('refunded', $membership->fresh()->status);
        }
    }

    public function test_a_later_refund_of_a_cancelled_order_does_not_remove_new_access(): void
    {
        $buyer = User::factory()->create();
        [$membership, $product] = $this->course($buyer);
        $old = $this->purchase($buyer, $product, 'cancelled');
        app(CommerceRefundService::class)->refund($old, 4900, 'QA old purchase');
        $this->assertSame('refunded', $old->fresh()->status);
        $this->assertSame('active', $membership->fresh()->status);
    }

    private function course(User $buyer): array
    {
        $course = LearningCourse::create([
            'user_id' => User::factory()->create()->id, 'title' => 'Course '.fake()->uuid(),
            'category' => 'training', 'level' => 'beginner', 'status' => 'published',
            'is_public' => true, 'published_at' => now(), 'is_free' => false, 'price_cents' => 4900,
        ]);
        $product = MarketplaceProduct::create([
            'user_id' => $course->user_id, 'learning_course_id' => $course->id, 'title' => $course->title,
            'category' => 'course', 'offer_type' => 'online_course', 'product_type' => 'digital',
            'price_cents' => 4900, 'currency' => 'EUR', 'status' => 'published', 'moderation_status' => 'approved',
        ]);
        $membership = LearningEnrollment::create([
            'user_id' => $buyer->id, 'learning_course_id' => $course->id, 'status' => 'active',
            'started_at' => now()->subDays(7), 'progress_percent' => 100, 'completed_at' => now(),
        ]);

        return [$membership, $product];
    }

    private function purchase(User $buyer, MarketplaceProduct $product, string $status, bool $cart = false): CommerceOrder
    {
        $order = CommerceOrder::create([
            'user_id' => $buyer->id, 'orderable_type' => $cart ? null : MarketplaceProduct::class,
            'orderable_id' => $cart ? null : $product->id, 'type' => $cart ? 'marketplace_cart' : 'marketplace_product',
            'amount_cents' => 4900, 'currency' => 'EUR', 'provider' => 'bank_transfer', 'status' => $status,
        ]);
        $this->line($order, $product);

        return $order;
    }

    private function line(CommerceOrder $order, MarketplaceProduct $product): void
    {
        $order->items()->create([
            'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $product->id,
            'title' => $product->title, 'quantity' => 1, 'is_shippable' => false,
            'unit_gross_cents' => 4900, 'total_cents' => 4900, 'currency' => 'EUR',
        ]);
    }
}
