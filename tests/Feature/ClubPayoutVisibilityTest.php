<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubPayoutAccount;
use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class ClubPayoutVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX = '/admin/commerce/club-payouts';

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->viewer = User::factory()->create();
        $this->viewer->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));
    }

    private function account(string $key, string $status = 'verified', ?Club $club = null, ?User $submittedBy = null): ClubPayoutAccount
    {
        $club ??= Club::factory()->create();

        return ClubPayoutAccount::create([
            'club_id' => $club->id, 'holder' => "QA-holder-$key-end", 'iban' => "QA-iban-$key-end",
            'last_four' => '9999', 'status' => $status, 'submitted_by' => $submittedBy?->id ?? $club->owner_id,
        ]);
    }

    public function test_index_hides_unneeded_verified_accounts_and_preserves_independent_pending_reviews(): void
    {
        $pending = $this->account('open', 'pending');
        $own = $this->account('own', 'pending', submittedBy: $this->viewer);
        $verified = $this->account('unused');
        $this->account('rejected', 'rejected');
        $this->account('past', 'superseded');

        $this->actingAs(User::factory()->create())->get(self::INDEX)->assertForbidden()
            ->assertDontSee('QA-iban-')->assertDontSee('QA-holder-');
        $response = $this->actingAs($this->viewer)->get(self::INDEX)->assertOk();
        $response->assertDontSee($verified->iban)->assertDontSee($verified->holder)
            ->assertDontSee($own->iban)->assertDontSee($own->holder)
            ->assertDontSee('QA-iban-rejected-end')->assertDontSee('QA-iban-past-end');
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Admin/Commerce/ClubPayouts')
            ->has('items.data', 0)->has('accounts', 2)
            ->where('accounts.0.id', $pending->id)->where('accounts.0.iban', $pending->iban)
            ->where('accounts.0.holder', $pending->holder)->where('accounts.0.can_review', true)
            ->where('accounts.1.id', $own->id)->where('accounts.1.status', 'pending')
            ->where('accounts.1.can_review', false)->missing('accounts.1.iban')->missing('accounts.1.holder'));
    }

    public function test_a_visible_transfer_requires_the_exact_verified_club_account_and_current_page(): void
    {
        $club = Club::factory()->create();
        $old = $this->account('other-same-club', club: $club);
        $prepared = $this->account('prepared', club: $club);
        $ready = $this->account('ready');
        $different = $this->account('different');
        $next = $this->account('next-page');
        $paid = $this->account('paid');
        $superseded = $this->account('superseded', 'superseded');
        $order = CommerceOrder::create([
            'type' => 'marketplace_cart', 'status' => 'completed', 'provider' => 'bank_transfer',
            'amount_cents' => 52000, 'currency' => 'EUR', 'payout_status' => 'pending', 'completed_at' => now()->subDays(30),
        ]);
        $product = MarketplaceProduct::create(['title' => 'QA Verein', 'user_id' => $club->owner_id]);
        $line = function (int $clubId, ?int $accountId = null, bool $isPaid = false) use ($order, $product) {
            $order->items()->create([
                'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $product->id, 'quantity' => 1,
                'currency' => 'EUR', 'title' => 'QA Artikel', 'shop_club_id' => $clubId, 'total_cents' => 1000,
            ])->forceFill([
                'club_payout_account_id' => $accountId, 'club_payout_cents' => $accountId ? 900 : null,
                'club_paid_at' => $isPaid ? now() : null,
            ])->save();
        };
        $line($paid->club_id, $paid->id, true);
        $line($club->id, $prepared->id);
        $line($ready->club_id, $different->id);
        $line($different->club_id);
        $line($superseded->club_id, $superseded->id);
        foreach (range(1, 46) as $unused) {
            $line($ready->club_id);
        }
        $line($next->club_id, $next->id);

        $first = $this->actingAs($this->viewer)->get(self::INDEX)->assertOk();
        foreach ([$old, $next, $paid, $ready, $different, $superseded] as $hidden) {
            $first->assertDontSee($hidden->iban)->assertDontSee($hidden->holder);
        }
        $first->assertInertia(fn (AssertableInertia $page) => $page
            ->where('items.total', 51)->where('items.data.0.club_payout_account_id', $prepared->id)
            ->where('accounts', function ($accounts) use ($ready, $prepared) {
                $byId = $accounts->keyBy('id');

                return $byId[$ready->id]['status'] === 'verified'
                    && $byId[$ready->id]['club_id'] === $ready->club_id
                    && ! array_key_exists('iban', $byId[$ready->id])
                    && ! array_key_exists('holder', $byId[$ready->id])
                    && $byId[$prepared->id]['iban'] === $prepared->iban
                    && $byId[$prepared->id]['holder'] === $prepared->holder;
            }));
        $this->get(self::INDEX.'?page=2')->assertOk()->assertDontSee($prepared->iban)->assertDontSee($prepared->holder)
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 1)
                ->where('accounts.0.id', $next->id)->where('accounts.0.iban', $next->iban));

        foreach (range(1, 21) as $i) {
            $this->account("check-$i", 'pending');
        }
        $this->get(self::INDEX.'?page=3&review_page=3')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.current_page', 2)->where('reviewPage.current_page', 2)
                ->where('items.prev_page_url', fn ($url) => str_contains($url, 'review_page=2'))
                ->where('reviewPage.prev_page_url', fn ($url) => str_contains($url, 'page=2')));
        $this->get(self::INDEX.'?page=2&review_page=1')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('reviewPage.next_page_url', fn ($url) => str_contains($url, '?page=2&')));
        $this->get(self::INDEX.'?page=1&review_page=2')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.next_page_url', fn ($url) => str_contains($url, 'review_page=2')));
    }

    public function test_open_account_checks_are_paginated_without_serializing_other_pages(): void
    {
        foreach (range(1, 21) as $i) {
            $this->account("pending-$i", 'pending');
        }
        $this->actingAs($this->viewer)->get(self::INDEX)->assertOk()->assertDontSee('QA-iban-pending-21-end')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 20)
                ->where('reviewPage.current_page', 1)->where('reviewPage.last_page', 2));
        $this->get(self::INDEX.'?review_page=2')->assertOk()->assertDontSee('QA-iban-pending-1-end')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 1)
                ->where('reviewPage.current_page', 2)->where('accounts.0.iban', 'QA-iban-pending-21-end'));
        ClubPayoutAccount::where('holder', 'QA-holder-pending-21-end')->update(['status' => 'rejected']);
        $this->get(self::INDEX.'?review_page=2')->assertOk()->assertDontSee('QA-iban-pending-21-end')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 20)
                ->where('reviewPage.current_page', 1)->where('reviewPage.last_page', 1));
    }
}
