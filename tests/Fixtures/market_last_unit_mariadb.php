<?php

// T30-14. Run manually on a fresh, fully migrated, disposable local MariaDB only.
use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Process\Process;

function verifyCheckout(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

verifyCheckout(PHP_SAPI === 'cli' && getenv('APP_ENV') === 'testing'
    && getenv('DB_CONNECTION') === 'mysql' && getenv('DB_HOST') === '127.0.0.1'
    && (int) getenv('DB_PORT') > 1024 && getenv('DB_DATABASE') === 'airmius_qa_race'
    && ! getenv('DB_URL') && ! getenv('DB_SOCKET') && getenv('MAIL_MAILER') === 'array',
    'This drill requires a disposable, loopback-only airmius_qa_race database.');

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
verifyCheckout(! $app->configurationIsCached(), 'Do not use a cached application configuration.');
$app->useEnvironmentPath($root.'/tmp/empty-race-environment');
$app->make(ConsoleKernel::class)->bootstrap();
verifyCheckout($app->runningUnitTests() && config('database.default') === 'mysql'
    && config('database.connections.mysql.host') === '127.0.0.1'
    && config('database.connections.mysql.database') === 'airmius_qa_race'
    && DB::selectOne('SELECT DATABASE() AS db')->db === 'airmius_qa_race', 'Wrong database.');
Http::preventStrayRequests();
Mail::fake();
Notification::fake();

if (isset($argv[1])) {
    $actor = User::where('email', $argv[1].'@airmius.test')->firstOrFail();
    Auth::guard('web')->setUser($actor);
    $product = MarketplaceProduct::where('title', $argv[2])->firstOrFail();
    $request = Request::create('/commerce/products/'.$product->id, 'POST', [
        'provider' => 'bank_transfer', 'accepted_terms' => true, 'quantity' => 1,
        'shipping_country' => 'DE', 'shipping_city' => 'Berlin', 'shipping_postal_code' => '10115',
        'shipping_street' => 'Testweg', 'shipping_house_number' => '4',
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $response = $app->make(HttpKernel::class)->handle($request);
    echo (int) $response->getStatusCode().PHP_EOL;

    exit;
}

verifyCheckout(! User::query()->exists() && ! MarketplaceProduct::query()->exists()
    && ! CommerceOrder::query()->exists(), 'Use a fresh test schema without any accounts, products or orders.');
Setting::setValue('billing_iban', 'DE00000000000000000000');
$seller = User::factory()->create(['email' => 'qa-seller@airmius.test']);
$names = ['qa-buyer-a', 'qa-buyer-b'];
foreach ($names as $name) {
    User::factory()->create(['country' => 'DE', 'email' => $name.'@airmius.test', 'birth_date' => '1990-01-01']);
}
$php = [PHP_BINARY];
if (getenv('AIRMIUS_QA_LOAD_PDO_MYSQL') === '1') {
    // CLI options are not inherited by a child process.
    array_push($php, '-d', 'extension=pdo_mysql', '-d', 'display_errors=stderr');
}
for ($round = 1; $round <= 3; $round++) {
    $product = MarketplaceProduct::create([
        'user_id' => $seller->id, 'title' => 'QA-Shirt-'.$round, 'description' => 'Vereinsshirt',
        'category' => 'equipment', 'offer_type' => 'physical_product', 'product_type' => 'single',
        'is_shippable' => true, 'manages_stock' => true, 'stock_quantity' => 1, 'price_cents' => 3900,
        'currency' => 'EUR', 'tax_class' => 'standard', 'return_policy_type' => 'standard', 'return_window_days' => 14,
        'status' => 'published', 'moderation_status' => 'approved', 'commission_percent' => 10,
        'payout_status' => 'pending_sales',
    ]);
    $clients = [];
    try {
        $waits = DB::transaction(function () use ($product, $names, $php, &$clients) {
            // Hold the row until BOTH real checkout transactions queue for it.
            MarketplaceProduct::whereKey($product->id)->lockForUpdate()->firstOrFail();
            foreach ($names as $name) {
                $process = new Process([...$php, __FILE__, $name, $product->title], base_path());
                $process->setTimeout(45)->start();
                $clients[] = $process;
            }
            $deadline = microtime(true) + 25;
            do {
                usleep(150000);
                $waiting = (int) DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.innodb_trx t
                    JOIN information_schema.processlist p ON p.id = t.trx_mysql_thread_id
                    WHERE p.db = 'airmius_qa_race' AND t.trx_state = 'LOCK WAIT'")->n;
                foreach ($clients as $client) {
                    verifyCheckout($client->isRunning(), 'Checkout exited before row lock. '.trim($client->getOutput()));
                }
            } while ($waiting < 2 && microtime(true) < $deadline);
            verifyCheckout($waiting === 2, 'The two transactions did not overlap.');

            return $waiting;
        });
        $codes = [];
        foreach ($clients as $client) {
            verifyCheckout($client->wait() === 0, 'Checkout process failed.');
            $codes[] = (int) trim($client->getOutput());
        }
        sort($codes);
        $orders = CommerceOrder::where('status', 'awaiting_transfer')->count();
        $available = $product->fresh()->sellableStockForCountry('DE');
        $stock = $product->fresh()->stock_quantity;
        printf("Round %d: %d waiting, HTTP %s, cumulative orders %d, stock %d, available %d\n",
            $round, $waits, implode('/', $codes), $orders, $stock, $available);
        verifyCheckout($codes === [201, 422] && $orders === $round && CommerceOrder::count() === $round
            && $available === 0 && (int) $stock === 1, 'Inconsistent checkout result.');
    } finally {
        foreach ($clients as $client) {
            if ($client->isRunning()) {
                $client->stop(3);
            }
        }
    }
}
