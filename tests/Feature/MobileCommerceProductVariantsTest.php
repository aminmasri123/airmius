<?php

namespace Tests\Feature;

use App\Models\MarketplaceProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MobileCommerceProductVariantsTest extends TestCase
{
    use RefreshDatabase;

    private function signInAdmin(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('marketplace.manage', 'web'));
        Sanctum::actingAs($user);
    }

    public function test_admin_uploads_image_and_round_trips_48_variants_with_individual_values(): void
    {
        Storage::fake('public');
        config(['filesystems.uploads_disk' => 'public']);
        $this->signInAdmin();
        $imageUrl = $this->post('/api/v1/admin/commerce/product-images', [
            'image' => UploadedFile::fake()->image('red-shirt.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.url');
        $this->assertNotEmpty(Storage::disk('public')->allFiles('marketplace/products'));
        $this->assertStringContainsString('marketplace/products/', $imageUrl);

        $sizes = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
        $colors = ['Rot', 'Blau', 'Grün', 'Weiß', 'Schwarz', 'Gelb', 'Rosa', 'Grau'];
        $variants = [];
        foreach ($sizes as $size) {
            foreach ($colors as $color) {
                $variants[] = [
                    'sku' => $size.'-'.$color,
                    'price_cents' => 1995 + count($variants),
                    'stock_quantity' => count($variants),
                    'image_url' => $imageUrl,
                    'attributes' => [['name' => 'Größe', 'value' => $size], ['name' => 'Farbe', 'value' => $color]],
                ];
            }
        }
        $payload = [
            'title' => 'T-Shirt', 'category' => 'product', 'product_type' => 'variable',
            'price_cents' => 1995, 'currency' => 'EUR', 'status' => 'draft',
            'image_url' => $imageUrl,
            'attribute_options' => [['name' => 'Größe', 'values' => $sizes], ['name' => 'Farbe', 'values' => $colors]],
            'variants' => $variants,
        ];
        $id = $this->postJson('/api/v1/admin/commerce/products', $payload)
            ->assertCreated()->assertJsonCount(48, 'data.variants')
            ->assertJsonPath('data.variants.0.stock_quantity', 0)
            ->assertJsonPath('data.image_url', $imageUrl)->json('data.id');

        $payload['variants'][0]['price_cents'] = 2599;
        $payload['variants'][0]['stock_quantity'] = 12;
        $payload['variants'][0]['image_url'] = 'https://example.test/changed.png';
        $this->putJson('/api/v1/admin/commerce/products/'.$id, $payload)->assertOk()
            ->assertJsonPath('data.variants.0.price_cents', 2599)
            ->assertJsonPath('data.variants.0.stock_quantity', 12)
            ->assertJsonPath('data.variants.0.image_url', 'https://example.test/changed.png')
            ->assertJsonPath('data.variants.47.sku', 'XXL-Grau');
        $storedVariants = MarketplaceProduct::findOrFail($id)->variants;
        $this->assertCount(48, array_unique(array_column($storedVariants, 'key')));
        foreach ($storedVariants as $variant) {
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $variant['key']);
        }
        $this->assertSame($payload['variants'], array_map(function (array $variant): array {
            unset($variant['key']);
            return $variant;
        }, $storedVariants));
    }

    public function test_image_upload_requires_permission_and_valid_small_image(): void
    {
        Storage::fake('public');
        config(['filesystems.uploads_disk' => 'public']);
        $path = '/api/v1/admin/commerce/product-images';
        $this->postJson($path)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($path)->assertForbidden();
        $this->signInAdmin();
        foreach ([
            UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->image('large.jpg')->size(8193),
        ] as $image) {
            $this->post($path, ['image' => $image], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
