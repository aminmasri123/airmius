<?php

namespace Tests\Feature;

use App\Models\OutfitDelivery;
use App\Models\OutfitSubscription;
use App\Models\OutfitSubscriptionPlan;
use App\Models\Permission;
use App\Models\Sponsor;
use App\Models\Sport;
use App\Models\User;
use App\Notifications\OutfitPaymentReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOutfitSelectionTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/outfits';

    private function admin(): User
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('outfit-subscriptions.manage', 'web'));

        return $manager;
    }

    private function plan(string $slug, array $fields = []): OutfitSubscriptionPlan
    {
        return OutfitSubscriptionPlan::create($fields + [
            'slug' => $slug, 'name' => $slug, 'monthly_price_cents' => 999, 'currency' => 'EUR',
            'items_per_box' => 3, 'branding_type' => 'none', 'is_active' => true, 'is_public' => true,
        ]);
    }

    private function fields(?int $sponsor, array $sports): array
    {
        return [
            'sponsor_id' => $sponsor, 'sports' => $sports,
            'name' => 'QA Plus', 'monthly_price_cents' => 1299, 'currency' => 'EUR',
            'items_per_box' => 3, 'branding_type' => 'none', 'is_active' => true, 'is_public' => true,
        ];
    }

    public function test_large_catalog_selects_the_right_sponsor_and_sport_and_retains_retired_choices(): void
    {
        $admin = $this->admin();
        $wrong = Sponsor::create(['scope' => 'platform', 'name' => 'QA Fremd']);
        $control = $this->plan('control', ['sponsor_id' => $wrong->id, 'sports' => ['Historic']]);
        foreach (range(1, 101) as $index) {
            $plan = $this->plan(sprintf('qa-%03d', $index), ['paypal_payload' => ['secret' => 'provider-private']]);
        }
        foreach (range(1, 501) as $index) {
            $name = sprintf('QA %03d', $index);
            $sponsor = Sponsor::create(['scope' => 'outfit_subscription', 'name' => $name, 'email' => 'private@test.invalid']);
            $sport = Sport::create(['name' => $name, 'slug' => 'qa-sport-'.$index, 'is_active' => true, 'sort_order' => $index]);
        }

        $web = $this->actingAs($admin)->get('/admin/outfit-subscriptions?tab=plans')
            ->assertOk()->viewData('page')['props'];
        $this->assertSame('plans', $web['selectedTab']);
        $this->assertCount(102, $web['plans']);
        $this->assertCount(501, $web['sponsors']);
        $this->assertSame($sponsor->id, $web['sponsors'][500]['id']);
        $this->assertContains($sport->slug, collect($web['sports'])->pluck('slug')->all());
        $this->assertStringNotContainsString('provider-private', json_encode($web['plans']));

        $webPlan = route('admin.outfit-subscription-plans.update', $plan);
        $apiPlan = self::API.'/plans/'.$plan->id;
        $update = $this->fields($sponsor->id, [$sport->slug]);
        $this->put($webPlan, $update)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($sponsor->id, $plan->fresh()->sponsor_id);
        $this->assertSame([$sport->slug], $plan->fresh()->sports);
        $sport->update(['is_active' => false]);
        $this->put($webPlan, $this->fields($wrong->id, []))->assertSessionHasErrors('sponsor_id');
        $this->put(route('admin.outfit-subscription-plans.update', $control), $this->fields($wrong->id, ['Historic']))
            ->assertSessionHasNoErrors();

        Sanctum::actingAs($admin);
        $lists = $this->getJson(self::API)->assertOk()->assertJsonCount(501, 'data.sponsors')
            ->assertJsonPath('data.sponsors.500.id', $sponsor->id);
        $this->assertNotContains($sport->slug, collect($lists->json('data.sports'))->pluck('slug')->all());
        $this->assertStringNotContainsString('private@test.invalid', $lists->getContent());
        $this->putJson($apiPlan, $update)->assertOk()->assertJsonPath('data.sports', [$sport->slug]);
        $this->putJson($apiPlan, $this->fields($wrong->id, []))->assertUnprocessable()->assertJsonValidationErrors('sponsor_id');
        $this->putJson($apiPlan, $this->fields(null, []))->assertOk()
            ->assertJsonPath('data.sponsor_id', null)->assertJsonPath('data.sports', []);
        $this->putJson($apiPlan, $update)->assertUnprocessable()->assertJsonValidationErrors('sports');
        $this->assertNull($plan->fresh()->sponsor_id);
        $this->assertSame([], $plan->fresh()->sports);
        $this->assertSame($wrong->id, $control->fresh()->sponsor_id);
        $this->assertSame(['Historic'], $control->fresh()->sports);
        $this->putJson(self::API.'/plans/'.$control->id, $this->fields(null, []))->assertOk();
        $this->assertNull($control->fresh()->sponsor_id);
        Sanctum::actingAs(User::factory()->create());
        $this->putJson($apiPlan, $this->fields($sponsor->id, []))->assertForbidden();
    }

    public function test_late_subscription_reminder_and_issue_update_reopen_both_lists_without_changing_a_neighbour(): void
    {
        Mail::fake();
        Notification::fake();
        $admin = $this->admin();
        $buyer = User::factory()->create();
        $plan = $this->plan('late');
        foreach (range(0, 100) as $index) {
            $subscription = OutfitSubscription::create([
                'user_id' => $buyer->id, 'outfit_subscription_plan_id' => $plan->id,
                'status' => 'pending_payment', 'payment_status' => 'pending', 'payment_provider' => 'bank_transfer',
                'payment_reference' => 'QA-REF-'.$index, 'payment_reminders_sent' => $index ? 0 : 1,
            ]);
            $first ??= $subscription;
        }
        foreach (range(0, 150) as $index) {
            $delivery = OutfitDelivery::create([
                'outfit_subscription_id' => $first->id, 'status' => 'preparing',
                'delivery_month' => today()->startOfMonth()->addMonths($index),
                'issue_type' => 'exchange', 'issue_status' => 'open',
            ]);
            $oldest ??= $delivery;
        }

        $query = '?subscriptions_page=5&deliveries_page=7&per_page=25';
        $web = '/admin/outfit-subscriptions'.$query;
        $remind = route('admin.outfit-subscriptions.payment-reminder', $first);
        $apiReminder = self::API.'/subscriptions/'.$first->id.'/payment-reminder';
        $this->actingAs($admin)->from($web)->post($remind)->assertRedirect($web)->assertSessionHasNoErrors();
        $this->put(route('admin.outfit-deliveries.issue.update', $oldest), [
            'issue_status' => 'reviewing', 'issue_admin_note' => 'QA-Web',
        ])->assertSessionHasNoErrors();

        Sanctum::actingAs($admin);
        $this->getJson(self::API.$query)->assertOk()
            ->assertJsonPath('data.subscriptions.0.payment_reminders_sent', 2)
            ->assertJsonPath('data.deliveries.0.issue.admin_note', 'QA-Web');
        $this->postJson($apiReminder)->assertOk()->assertJsonPath('data.payment_reminders_sent', 3);
        $this->postJson($apiReminder)->assertUnprocessable()->assertJsonValidationErrors('payment_reminder');
        $this->putJson(self::API.'/deliveries/'.$oldest->id.'/issue', [
            'issue_status' => 'resolved', 'issue_admin_note' => 'QA-App',
        ])->assertOk()->assertJsonPath('data.issue.status', 'resolved');

        $this->actingAs($admin, 'web')->post($remind)->assertSessionHasErrors('payment_reminder');
        $state = $this->get($web)->assertOk()->viewData('page')['props'];
        $this->assertSame(3, $state['subscriptions'][0]['payment_reminders_sent']);
        $this->assertFalse($state['subscriptions'][0]['can_send_payment_reminder']);
        $this->assertSame('resolved', $state['deliveries'][0]['issue']['status']);
        $this->assertSame('QA-App', $state['deliveries'][0]['issue']['admin_note']);
        $this->assertSame('open', $delivery->fresh()->issue_status);
        $this->assertSame(0, (int) $subscription->fresh()->payment_reminders_sent);
        Notification::assertSentToTimes($buyer, OutfitPaymentReminder::class, 2);
    }
}
