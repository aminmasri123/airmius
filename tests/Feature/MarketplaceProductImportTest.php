<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceSellerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use ZipArchive;

class MarketplaceProductImportTest extends TestCase
{
    use RefreshDatabase;

    private const TEMPLATE = '/commerce/products/import-template';

    private const IMPORT = '/commerce/products/import';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
    }

    private function seller(): User
    {
        $seller = User::factory()->create(['language' => 'de']);
        MarketplaceSellerApplication::query()->create([
            'user_id' => $seller->id,
            'applicant_type' => 'private',
            'accepted_rules' => ['seller_terms'],
            'status' => 'approved',
        ]);

        return $seller;
    }

    private function csv(string $content): TestResponse
    {
        return $this->from('/commerce?tab=create')->post(self::IMPORT, [
            'import_file' => UploadedFile::fake()->createWithContent('produkte.csv', $content),
        ]);
    }

    public function test_both_endpoints_require_seller_approval_and_never_update_another_sellers_article(): void
    {
        $this->actingAs(User::factory()->create())->get(self::TEMPLATE)->assertForbidden();
        $csv = "Titel;Preis_EUR;Lagerbestand;Artikelnummer\nSchläger;29,99;10;AAA";
        $this->csv($csv)->assertSessionHasErrors('import_file');
        $this->assertDatabaseCount('marketplace_products', 0);

        $first = $this->seller();
        $this->actingAs($first);
        $this->csv($csv)->assertSessionHasNoErrors()->assertRedirect('/commerce?tab=create');
        $second = $this->seller();
        $this->actingAs($second);
        $this->csv(str_replace('29,99', '15.50 EUR', $csv))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('marketplace_products', 2);
        $this->assertDatabaseHas('marketplace_products', ['user_id' => $first->id, 'sku' => 'AAA', 'price_cents' => 2999]);
        $this->assertDatabaseHas('marketplace_products', ['user_id' => $second->id, 'sku' => 'AAA', 'price_cents' => 1550]);
    }

    public function test_downloaded_template_reports_its_real_line_then_imports_a_digital_product_without_stock(): void
    {
        $this->actingAs($this->seller());
        $response = $this->get(self::TEMPLATE)->assertOk()->assertDownload('airmius-marketplace-produkte-import.xlsx');
        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $key = 'xl/worksheets/sheet1.xml';
            $sheet = $zip->getFromName($key);
            $this->assertStringContainsString('<t>Produkttyp</t>', $sheet);
            $sheet = str_replace(['<t>10</t>', '<t>single</t>', '<t>Beispiel Trainingsball</t>'],
                ['<t></t>', '<t>digital</t>', '<t>Übung 🏓</t>'], $sheet);
            // Simulate a recalculated commission on an otherwise empty template row.
            $sheet = preg_replace('/(<c r="F6"[^>]*><f>.*?<\/f><v>)<\/v>/', '$1'.' 10</v>', $sheet);
            $zip->addFromString($key, str_replace('29,99', '9x99', $sheet));
            $zip->close();
            $upload = fn () => $this->post(self::IMPORT, [
                'import_file' => new UploadedFile($path, 'tabelle.xlsx', null, null, true),
            ]);
            $upload()->assertSessionHasErrors('import_file');
            $this->assertStringContainsString('Zeile 5: Preis', session('errors')->first('import_file'));
            $this->assertDatabaseCount('marketplace_products', 0);

            $this->assertTrue($zip->open($path));
            $zip->addFromString($key, $sheet);
            $zip->close();
            $upload()->assertSessionHasNoErrors()->assertRedirect();
            $this->assertDatabaseCount('marketplace_products', 1);
            $this->assertDatabaseHas('marketplace_products', [
                'title' => 'Übung 🏓', 'product_type' => 'digital', 'price_cents' => 2999,
                'stock_quantity' => null, 'manages_stock' => false, 'is_shippable' => false,
            ]);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_invalid_values_reject_the_whole_file_and_a_corrected_utf8_csv_survives(): void
    {
        $this->actingAs($this->seller());
        $prefix = "\u{FEFF}Titel;Preis_EUR;Lagerbestand;Artikelnummer;Beschreibung\n\nBall;12,95;7;B1;\n";
        foreach ([
            ['Ball;-3;7', 'Preis'], ['Ball;1.2345;7', 'Preis'], ['Ball;2x99;7', 'Preis'],
            ['Ball;9;1,5', 'Lagerbestand'], ['Ball;9;3Stk', 'Lagerbestand'],
            ["\u{00a0}\u{2003};4;5", 'Titel'], [str_repeat('Ä', 256).';4;5', 'Titel'],
        ] as [$bad, $field]) {
            $this->csv($prefix.$bad)->assertSessionHasErrors('import_file');
            $this->assertStringContainsString("Zeile 4: {$field}", session('errors')->first('import_file'));
            $this->assertDatabaseCount('marketplace_products', 0);
        }

        $title = str_repeat('Ä', 254).'🥎';
        $this->csv($prefix.$title.";1.234,56 €;12;0;\"Übung; links\n练习\"")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('marketplace_products', 2);
        $this->assertDatabaseHas('marketplace_products', [
            'title' => $title, 'sku' => '0', 'description' => "Übung; links\n练习", 'price_cents' => 123456,
            'stock_quantity' => 12, 'status' => 'published',
        ]);
    }

    public function test_a_foreign_club_is_reported_on_the_upload_and_does_not_import_an_earlier_row(): void
    {
        $seller = $this->seller();
        $this->actingAs($seller);
        $club = Club::factory()->create();
        $prefix = "Titel;Preis_EUR;Lagerbestand;Verein_ID\nBall;8;2;\nSet;12;4;";
        $this->csv($prefix.$club->id)->assertSessionHasErrors('import_file');
        $this->assertStringContainsString('Zeile 3:', session('errors')->first('import_file'));
        $this->assertDatabaseCount('marketplace_products', 0);

        $own = Club::factory()->create(['owner_id' => $seller->id]);
        $this->csv($prefix.$own->id)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('marketplace_products', ['title' => 'Set', 'club_id' => $own->id, 'user_id' => $seller->id]);
        $this->assertDatabaseHas('marketplace_products', ['title' => 'Ball', 'club_id' => null, 'user_id' => $seller->id]);
    }

    public function test_limit_is_explicit_and_never_publishes_only_the_first_hundred(): void
    {
        $this->actingAs($this->seller());
        $rows = "Titel;Preis_EUR;Lagerbestand\n".str_repeat("Übung;0;1\n", 100);
        $this->csv($rows.'Zusatz;1;2')->assertSessionHasErrors('import_file');
        $this->assertStringContainsString('100', session('errors')->first('import_file'));
        $this->assertDatabaseCount('marketplace_products', 0);
        $this->csv($rows)->assertSessionHasNoErrors();
        $this->assertSame(100, MarketplaceProduct::query()->where('price_cents', 0)->count());
    }

    public function test_owner_pages_reach_the_oldest_import_across_web_and_api_without_leaking_other_shops(): void
    {
        $this->withoutVite();
        $owner = $this->seller();
        $other = $this->seller();
        $header = "Titel;Preis_EUR;Lagerbestand\n";
        $this->actingAs($owner);
        $this->csv($header.'Ältester 🏓;7;1')->assertSessionHasNoErrors();
        $this->actingAs($other);
        $this->csv($header.'Fremdartikel;2;3')->assertSessionHasNoErrors();
        $this->actingAs($owner);
        $this->csv($header.str_repeat("Neu;3;2\n", 100))->assertSessionHasNoErrors();

        $this->get('/commerce?tab=create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('myProducts', 20)->where('myProductsMeta.total', 101)->where('myProductsMeta.last_page', 6));
        $this->get('/commerce?tab=create&products_page=6')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('myProducts', 1)->where('myProducts.0.title', 'Ältester 🏓')->where('myProductsMeta.current_page', 6));

        $this->getJson('/api/v1/commerce/seller')->assertOk()
            ->assertJsonCount(100, 'data.products')->assertJsonPath('data.products_meta.last_page', 2);
        $this->getJson('/api/v1/commerce/seller?products_page=6&products_per_page=20')->assertOk()
            ->assertJsonCount(1, 'data.products')->assertJsonPath('data.products.0.title', 'Ältester 🏓')
            ->assertJsonPath('data.products_meta.total', 101)->assertJsonMissing(['title' => 'Fremdartikel']);
        $this->getJson('/api/v1/commerce/seller?products_page=999&products_per_page=999')->assertOk()
            ->assertJsonPath('data.products_meta.current_page', 2)->assertJsonPath('data.products_meta.per_page', 100)
            ->assertJsonPath('data.products.0.title', 'Ältester 🏓');

        $this->actingAs($other);
        $this->getJson('/api/v1/commerce/seller?products_page=6&products_per_page=20')->assertOk()
            ->assertJsonCount(1, 'data.products')->assertJsonPath('data.products.0.title', 'Fremdartikel')
            ->assertJsonPath('data.products_meta.current_page', 1)->assertJsonPath('data.products_meta.total', 1);
        $this->get('/commerce?tab=create&products_page=6')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('myProducts', 1)->where('myProducts.0.title', 'Fremdartikel')->where('myProductsMeta.current_page', 1));
    }
}
