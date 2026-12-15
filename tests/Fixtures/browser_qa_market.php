<?php

use App\Models\Club;
use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProviderProfile;
use App\Models\MarketplaceSellerApplication;
use App\Models\Setting;
use App\Models\SubscriptionCoupon;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD') || ($argv[1] ?? null) !== 'seed-market') {
    throw new RuntimeException('An isolated marketplace test database is required.');
}

$bulkPages = ($argv[2] ?? '') === 'bulk-pages';
$market = DB::transaction(function () use ($bulkPages): array {
    $suffix = bin2hex(random_bytes(5));
    foreach (['billing_iban' => 'DE00000000000000000000', 'billing_bank_account_holder' => 'QA Test',
        'billing_bank_name' => 'QA Nicht überweisen', 'billing_bic' => 'TESTDE00'] as $key => $value) {
        Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
    }
    $accounts = [];
    foreach (['buyer' => 'player', 'other' => 'player', 'applicant' => 'player',
        'seller' => 'player', 'reviewer' => 'super_admin', 'manager' => 'club_admin'] as $name => $role) {
        $accounts[$name] = User::factory()->create([
            'email' => "market-$name-$suffix@airmius.test", 'name' => "QA $name $suffix", 'language' => 'de',
            'first_name' => 'QA', 'last_name' => $name, 'country' => 'DE', 'birth_date' => '1990-01-01',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $accounts[$name]->assignRole($role);
    }
    $admin = $accounts['reviewer'];
    app(EnableTwoFactorAuthentication::class)($admin);
    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $seller = $accounts['seller'];
    MarketplaceSellerApplication::create([
        'user_id' => $seller->id, 'applicant_type' => 'private',
        'accepted_rules' => ['seller_terms'], 'status' => 'approved',
    ]);
    $profile = MarketplaceProviderProfile::create([
        'user_id' => $seller->id, 'display_name' => 'Sportladen '.$suffix, 'provider_type' => 'private',
        'legal_country' => 'DE', 'legal_city' => 'Berlin', 'support_email' => $seller->email,
        'show_public_address' => false, 'status' => 'active',
    ]);
    $products = [];
    foreach (['Ball' => 3200, 'Tasche' => 1800, 'Rest' => 1400, 'Privat' => 3000] as $name => $price) {
        $products[$name] = MarketplaceProduct::create([
            'user_id' => $seller->id, 'title' => "QA $name $suffix", 'category' => 'equipment',
            'offer_type' => 'physical_product', 'product_type' => 'single', 'is_shippable' => true,
            'manages_stock' => true, 'stock_quantity' => $name === 'Rest' ? 1 : 8,
            'price_cents' => $price, 'currency' => 'EUR', 'tax_class' => 'standard',
            'return_policy_type' => 'standard', 'return_window_days' => 14,
            'status' => $name === 'Privat' ? 'draft' : 'published',
            'moderation_status' => $name === 'Privat' ? 'pending' : 'approved',
            'commission_percent' => 10, 'payout_status' => 'pending_sales',
        ])->only('id', 'title', 'price_cents');
    }
    // Keep the historical payout sample separate from the live shipment rows.
    $previous = MarketplaceProduct::create([
        'user_id' => $seller->id, 'title' => 'Vorjahresmodell '.$suffix, 'category' => 'equipment',
        'offer_type' => 'physical_product', 'product_type' => 'single', 'is_shippable' => true,
        'price_cents' => 3200, 'currency' => 'EUR', 'tax_class' => 'standard',
        'status' => 'archived', 'moderation_status' => 'approved', 'commission_percent' => 10,
    ]);
    $sale = CommerceOrder::create([
        'user_id' => User::factory()->create(['email' => "past-$suffix@airmius.test"])->id,
        'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $previous->id,
        'type' => 'marketplace_product', 'provider' => 'bank_transfer', 'amount_cents' => 3200,
        'commission_cents' => 320, 'currency' => 'EUR', 'status' => 'completed',
        'shipping_status' => 'delivered', 'payout_status' => 'pending', 'issue_status' => 'none',
        'completed_at' => now()->subDays(20), 'delivered_at' => now()->subDays(18),
    ]);
    $sale->items()->create([
        'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $previous->id,
        'title' => $previous->title, 'quantity' => 1, 'is_shippable' => true,
        'shipping_status' => 'delivered', 'currency' => 'EUR', 'unit_gross_cents' => 3200, 'total_cents' => 3200,
    ]);
    $coupon = SubscriptionCoupon::create([
        'code' => 'MARKT'.strtoupper($suffix), 'name' => 'Gutschein '.$suffix, 'scope' => 'marketplace',
        'type' => 'fixed', 'value_cents' => 400, 'max_redemptions' => 1, 'is_active' => true,
    ]);
    $club = Club::factory()->create(['owner_id' => $accounts['manager']->id, 'name' => 'Verein '.$suffix]);
    $team = Team::factory()->create(['club_id' => $club->id, 'name' => 'Team '.$suffix]);
    $memberId = $accounts['buyer']->id;
    $club->users()->syncWithoutDetaching([$memberId => ['role' => 'member', 'membership_status' => 'active']]);
    $team->users()->syncWithoutDetaching([$memberId => ['role' => 'player']]);
    $kit = MarketplaceProduct::create([
        'user_id' => $accounts['manager']->id, 'club_id' => $club->id, 'title' => 'Trikot '.$suffix,
        'category' => 'equipment', 'offer_type' => 'physical_product', 'product_type' => 'teamwear',
        'sku' => 'KIT-'.$suffix, 'teamwear_supplier' => 'Teamshop '.$suffix, 'teamwear_funded_share_cents' => 1000,
        'teamwear_personalization_rules' => ['number' => true, 'name' => true, 'size' => true],
        'price_cents' => 4999, 'currency' => 'EUR', 'status' => 'published', 'moderation_status' => 'approved',
    ]);
    if ($bulkPages) {
        // Put the actual order choices on page 2 and add a full page of older orders.
        foreach (range(1, 50) as $i) {
            Club::factory()->create(['owner_id' => $accounts['manager']->id, 'name' => 'A Verein '.$suffix.' '.$i]);
            Team::factory()->create(['club_id' => $club->id, 'name' => 'A Team '.$suffix.' '.$i]);
            $otherKit = $kit->replicate();
            $otherKit->forceFill(['title' => 'A Trikot '.$i, 'sku' => 'A-'.$suffix.'-'.$i])->save();
            if ($i <= 25) {
                \App\Models\TeamBulkOrder::create([
                    'club_id' => $club->id, 'team_id' => $team->id, 'marketplace_product_id' => $otherKit->id,
                    'created_by' => $accounts['manager']->id, 'title' => 'Bestand '.$i, 'status' => 'open',
                    'order_window_starts_at' => now(), 'order_deadline_at' => now()->addDay()->addMinutes($i),
                    'unit_price_cents' => 4999, 'funded_share_cents' => 1000, 'currency' => 'EUR',
                    'price_snapshot' => ['price_cents' => 4999],
                ]);
            }
        }
    }
    return [
        ...array_map(fn (User $u) => $u->email, $accounts), 'suffix' => $suffix,
        'recovery_code' => $admin->recoveryCodes()[0], 'products' => $products, 'shop' => $profile->display_name,
        'sellerId' => $seller->id, 'coupon' => $coupon->code, 'memberId' => $memberId,
        'club' => $club->only('id', 'name'), 'team' => $team->only('id', 'name'), 'kit' => $kit->only('id', 'title'),
    ];
});
echo 'BROWSER_QA_MARKET='.json_encode($market, JSON_THROW_ON_ERROR)."\n";
