<?php

use App\Http\Controllers\CommerceCheckoutController;
use App\Models\CommerceOrder;
use App\Models\CommerceTaxRate;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// Included only after the browser fixture has validated its isolated Laravel environment.
$shopState = dirname(__DIR__, 2).'/tmp/browser-qa-shop';
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'browser-qa'
    || realpath(getenv('AIRMIUS_BROWSER_QA_DIR')) !== realpath($shopState)
    || ! is_file($shopState.'/ready') || ! is_file($shopState.'/airmius.sqlite')
    || ! in_array($argv[1] ?? null, ['seed-shop', 'confirm-shop'], true)
    || ! app()->environment('browser-qa') || config('database.default') !== 'sqlite'
    || realpath(config('database.connections.sqlite.database')) !== realpath($shopState.'/airmius.sqlite')) {
    throw new RuntimeException('Expected the dedicated shop browser fixture.');
}

if ($argv[1] === 'seed-shop') {
    $seller = User::where('email', 'verein@airmius.test')->sole();
    $suffix = bin2hex(random_bytes(5));
    $login = 'qa-shop-'.$suffix;
    $buyer = User::factory()->create([
        'email' => $login.'@airmius.test', 'name' => 'QA Test', 'country' => 'DE', 'language' => 'de',
        'first_name' => 'QA', 'last_name' => 'Test', 'birth_date' => now()->subYears(32),
        'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $buyer->assignRole('player');
    CommerceTaxRate::firstOrCreate(['country_code' => 'FR', 'tax_class' => 'standard'], [
        'name' => 'QA FR', 'tax_label' => 'TVA', 'rate_percent' => 20, 'currency' => 'EUR',
        'is_default' => false, 'is_active' => true, 'priority' => 3,
    ]);
    $product = MarketplaceProduct::create([
        'user_id' => $seller->id, 'title' => 'QA Trikot '.$suffix, 'category' => 'equipment',
        'offer_type' => 'physical_product', 'product_type' => 'variable', 'is_shippable' => true,
        'manages_stock' => true, 'stock_quantity' => 0, 'price_cents' => 2000, 'currency' => 'EUR',
        'status' => 'published', 'moderation_status' => 'approved',
        'variants' => array_map(fn ($size, $price) => [
            'sku' => 'QA-'.$size, 'price_cents' => $price, 'attributes' => [['name' => 'Größe', 'value' => $size]],
        ], ['S', 'M', 'L'], [2000, 2500, 3000]),
    ])->refresh();

    Setting::setValue('billing_bank_account_holder', 'QA Test');
    Setting::setValue('billing_bank_name', 'QA Nicht überweisen');
    Setting::setValue('billing_iban', 'DE00000000000000000000');
    Setting::setValue('billing_bic', 'TESTDE00');
    Setting::setValue('billing_payment_terms_days', 10);
    echo 'QA_SHOP='.json_encode([
        'id' => $product->id, 'title' => $product->title, 'variants' => array_column($product->variants, 'key'),
        'login' => $login, 'suffix' => $suffix,
    ], JSON_THROW_ON_ERROR)."\n";

    return;
}

$order = CommerceOrder::where('type', 'marketplace_cart')->where('provider', 'bank_transfer')
    ->where('status', 'awaiting_transfer')->findOrFail((int) ($argv[2] ?? 0));
if (! preg_match('/^qa-shop-([0-9a-f]{10})@airmius\.test$/', $order->user->email, $match)
    || $order->items->count() !== 2
    || ! $order->items->every(fn ($item) => $item->orderable_type === MarketplaceProduct::class
        && $item->orderable->title === 'QA Trikot '.$match[1])) {
    throw new RuntimeException('Expected a two-line order for its own synthetic buyer.');
}

DB::transaction(fn () => app(CommerceCheckoutController::class)->activate($order));
echo 'QA_SHOP='.json_encode(['id' => $order->id, 'status' => $order->fresh()->status], JSON_THROW_ON_ERROR)."\n";
