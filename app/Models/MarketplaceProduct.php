<?php

namespace App\Models;

use App\Services\PlanFeatureService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class MarketplaceProduct extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'club_id',
        'is_club_shop_product',
        'learning_course_id',
        'title',
        'description',
        'features',
        'product_attributes',
        'attribute_options',
        'variants',
        'shipping_rules',
        'teamwear_supplier',
        'teamwear_funded_share_cents',
        'teamwear_personalization_rules',
        'image_url',
        'gallery_images',
        'category',
        'catalog_group',
        'catalog_subcategory',
        'sports',
        'offer_type',
        'product_type',
        'sku',
        'is_shippable',
        'manages_stock',
        'stock_quantity',
        'low_stock_threshold',
        'tax_class',
        'return_policy_type',
        'return_window_days',
        'digital_delivery_note',
        'course_outline',
        'learning_goals',
        'coaching_enabled',
        'coach_feedback_instructions',
        'price_cents',
        'currency',
        'available_countries',
        'status',
        'moderation_status',
        'rejection_reason',
        'commission_percent',
        'payout_status',
    ];

    protected function casts(): array
    {
        return [
            'is_club_shop_product' => 'boolean',
            'sports' => 'array',
            'is_shippable' => 'boolean',
            'features' => 'array',
            'product_attributes' => 'array',
            'attribute_options' => 'array',
            'variants' => 'array',
            'shipping_rules' => 'array',
            'teamwear_funded_share_cents' => 'integer',
            'teamwear_personalization_rules' => 'array',
            'gallery_images' => 'array',
            'course_outline' => 'array',
            'learning_goals' => 'array',
            'learning_course_id' => 'integer',
            'coaching_enabled' => 'boolean',
            'manages_stock' => 'boolean',
            'stock_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'return_window_days' => 'integer',
            'price_cents' => 'integer',
            'available_countries' => 'array',
            'commission_percent' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $product) {
            if ($product->exists && $product->shipping_rules !== null && ! $product->isDigitalDelivery()) {
                $product->manages_stock = true;
                $product->stock_quantity = $product->inventories()->where('is_active', true)->sum('stock_quantity');
                $product->available_countries = null;
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shopAcceptsOrders(): bool
    {
        return ! $this->is_club_shop_product || ($this->club
            && app(PlanFeatureService::class)->allows($this->club, 'club_commerce'));
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function learningCourse()
    {
        return $this->belongsTo(LearningCourse::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(CommerceStockMovement::class);
    }

    public function inventories()
    {
        return $this->hasMany(MarketplaceProductInventory::class);
    }

    public function reviews()
    {
        return $this->hasMany(MarketplaceProductReview::class);
    }

    public function publishedReviews()
    {
        return $this->reviews()->where('status', 'published');
    }

    public function wishlists()
    {
        return $this->hasMany(MarketplaceProductWishlist::class);
    }

    public function getVariantsAttribute($value): array
    {
        if ($this->product_type !== 'variable') {
            return json_decode($value ?: '[]', true) ?: [];
        }

        return array_map(function ($variant) {
            $attributes = collect($variant['attributes'] ?? [])->sortBy('name')->values()->all();
            $variant['key'] = hash('sha256', json_encode($attributes));

            return $variant;
        }, json_decode($value ?: '[]', true) ?: []);
    }

    public function variantsForCountry(?string $country = null): array
    {
        if ($this->product_type !== 'variable' || ! $this->manages_stock || ! $this->inventories()->exists()) {
            return $this->variants;
        }

        return array_map(fn ($variant) => [...$variant, 'stock_quantity' => $this->forVariant($variant['key'])->sellableStockForCountry($country)], $this->variants);
    }

    public function forVariant(?string $key): self
    {
        $copy = clone $this;
        $key = (string) $key;
        if ($this->getAttribute('selected_variant_key') === $key) {
            return $copy;
        }
        if ($this->product_type === 'variable' && $this->variants !== []) {
            $variant = collect($this->variants)->firstWhere('key', $key);
            if (! $variant) {
                throw ValidationException::withMessages(['variant_key' => 'Bitte eine gültige Variante auswählen.']);
            }
            $copy->price_cents = $variant['price_cents'] ?? $this->price_cents;
            $copy->sku = $variant['sku'] ?? $this->sku;
            $copy->title = $this->title.' – '.collect($variant['attributes'])->pluck('value')->implode(' / ');
            $copy->stock_quantity = $variant['stock_quantity'] ?? 0;
        } elseif ($key !== '') {
            throw ValidationException::withMessages(['variant_key' => 'Ungültige Variante.']);
        }
        $copy->setAttribute('selected_variant_key', $key);

        return $copy;
    }

    public function adjustLegacyVariantStock(string $key, int $delta): void
    {
        $variants = $this->variants;
        $index = array_search($key, array_column($variants, 'key'), true);
        abort_if($index === false || (int) ($variants[$index]['stock_quantity'] ?? 0) + $delta < 0, 422, 'Variante nicht ausreichend auf Lager.');
        $variants[$index]['stock_quantity'] = (int) ($variants[$index]['stock_quantity'] ?? 0) + $delta;
        $this->forceFill(['variants' => $variants, 'stock_quantity' => array_sum(array_column($variants, 'stock_quantity'))])->save();
    }

    public function isDigitalDelivery(): bool
    {
        return in_array($this->offer_type, ['online_course', 'training_plan'], true)
            || $this->product_type === 'digital';
    }

    public function sellableStockForCountry(?string $country = null): int
    {
        $country = strtoupper((string) $country);

        if (! (bool) $this->manages_stock) {
            return PHP_INT_MAX;
        }

        if ($this->inventories()->exists()) {
            $query = $this->inventories()->where('is_active', true)->whereHas('warehouse', fn ($q) => $q->where('is_active', true));
            if ($country !== '') {
                $query->servingCountry($country);
            }
            if ($this->getAttribute('selected_variant_key') !== null) {
                $query->where('variant_key', $this->getAttribute('selected_variant_key'));
            }

            return $query->get()->sum(fn ($inventory) => $inventory->availableQuantity());
        }

        return $this->availableDirectStock();
    }

    public function availableDirectStock(bool $forUpdate = false): int
    {
        if (! $this->manages_stock) {
            return PHP_INT_MAX;
        }

        $variant = $this->getAttribute('selected_variant_key');
        $held = CommerceOrderItem::query()
            ->where('orderable_type', self::class)->where('orderable_id', $this->id)
            ->whereNull('marketplace_product_inventory_id')->where('stock_reserved', true)
            ->when($variant !== null, fn ($query) => $query->where('variant_key', $variant));
        $quantity = $forUpdate
            ? $held->lockForUpdate()->get(['quantity'])->sum('quantity')
            : $held->sum('quantity');

        return max(0, (int) $this->stock_quantity - $quantity);
    }

    public function isAvailableForCountry(?string $country = null): bool
    {
        if ($this->isDigitalDelivery()) {
            return true;
        }

        $country = strtoupper((string) $country);
        if ($country !== '' && $this->shipping_rules && ! collect($this->shipping_rules)->contains(fn ($rule) => in_array($country, $rule['countries'], true))) {
            return false;
        }
        $countries = collect($this->available_countries ?: [])
            ->map(fn ($value) => strtoupper((string) $value))
            ->filter()
            ->values();

        if (! $this->inventories()->exists() && $country !== '' && $countries->isNotEmpty() && ! $countries->contains($country)) {
            return false;
        }

        return $this->sellableStockForCountry($country) > 0;
    }
}
