<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NutritionFoodLookupService
{
    public function search(string $query, int $limit = 8): array
    {
        try {
            $response = $this->client()->retry(2, 250, fn ($failure) =>
                $failure instanceof ConnectionException
                || ($failure instanceof RequestException && ($failure->response->serverError() || $failure->response->status() === 408)),
                throw: false,
            )->get($this->baseUrl().'/cgi/search.pl', [
            'search_terms' => $query,
            'search_simple' => 1,
            'action' => 'process',
            'json' => 1,
            'page_size' => max(1, min($limit, 20)),
            'fields' => implode(',', $this->fields()),
            ]);
        } catch (ConnectionException) {
            abort(503, __('nutrition.responses.food_search_unavailable'));
        }

        abort_unless($response->ok() && is_array($response->json('products')), 503, __('nutrition.responses.food_search_unavailable'));

        return collect($response->json('products', []))
            ->map(fn (array $product) => $this->normalizeProduct($product))
            ->filter(fn (?array $product) => $product !== null)
            ->values()
            ->all();
    }

    public function barcode(string $barcode): ?array
    {
        $cleanBarcode = preg_replace('/\D+/', '', $barcode);

        if (strlen($cleanBarcode) < 6) {
            throw ValidationException::withMessages([
                'barcode' => __('validation.min.string', ['attribute' => 'Barcode', 'min' => 6]),
            ]);
        }

        try {
            $response = $this->client()->get($this->baseUrl()."/api/v2/product/{$cleanBarcode}.json", [
                'fields' => implode(',', $this->fields()),
            ]);
        } catch (ConnectionException) {
            abort(503, __('nutrition.responses.food_search_unavailable'));
        }

        if ($response->notFound() || ($response->ok() && in_array($response->json('status'), [0, '0'], true))) {
            return null;
        }
        abort_unless($response->ok() && (int) $response->json('status') === 1 && is_array($response->json('product')),
            503, __('nutrition.responses.food_search_unavailable'));

        $code = (string) $response->json('product.code', $response->json('code', ''));
        if (! ctype_digit($code) || ltrim($code, '0') !== ltrim($cleanBarcode, '0')) {
            return null;
        }

        return $this->normalizeProduct((array) $response->json('product', []));
    }

    private function normalizeProduct(array $product): ?array
    {
        $title = trim((string) ($product['product_name'] ?? $product['generic_name'] ?? ''));

        if ($title === '') {
            return null;
        }

        [$quantity, $nutriments] = $this->servingValues($product);

        return [
            'source' => 'open_food_facts',
            'code' => (string) ($product['code'] ?? ''),
            'title' => $title,
            'brand' => trim((string) ($product['brands'] ?? '')),
            'image_url' => $product['image_front_small_url'] ?? null,
            'serving_size' => $product['serving_size'] ?? null,
            'nutriscore_grade' => isset($product['nutriscore_grade']) ? strtoupper((string) $product['nutriscore_grade']) : null,
            'nova_group' => $product['nova_group'] ?? null,
            'calories' => $this->nutrimentValue($nutriments, 'energy-kcal'),
            'protein_g' => $this->nutrimentValue($nutriments, 'proteins'),
            'carbs_g' => $this->nutrimentValue($nutriments, 'carbohydrates'),
            'fat_g' => $this->nutrimentValue($nutriments, 'fat'),
            'fiber_g' => $this->nutrimentValue($nutriments, 'fiber'),
            'sugar_g' => $this->nutrimentValue($nutriments, 'sugars'),
            'micronutrients' => $this->micronutrients($nutriments),
            'quantity_label' => $quantity,
            'attribution' => 'Open Food Facts',
        ];
    }

    private function nutrimentValue(array $nutriments, string $key): int|float
    {
        $value = $nutriments[$key.'_serving'] ?? $nutriments[$key.'_100g'] ?? 0;
        $number = is_numeric($value) ? (float) $value : 0;

        return Str::contains($key, 'energy') ? (int) round($number) : round($number, 1);
    }

    private function micronutrients(array $nutriments): array
    {
        $definitions = [
            'vitamin-a' => ['label' => 'Vitamin A', 'unit' => 'µg', 'factor' => 1000000],
            'vitamin-b1' => ['label' => 'Vitamin B1', 'unit' => 'mg', 'factor' => 1000],
            'vitamin-b2' => ['label' => 'Vitamin B2', 'unit' => 'mg', 'factor' => 1000],
            'vitamin-b6' => ['label' => 'Vitamin B6', 'unit' => 'mg', 'factor' => 1000],
            'vitamin-b9' => ['label' => 'Folat', 'unit' => 'µg', 'factor' => 1000000],
            'vitamin-b12' => ['label' => 'Vitamin B12', 'unit' => 'µg', 'factor' => 1000000],
            'vitamin-c' => ['label' => 'Vitamin C', 'unit' => 'mg', 'factor' => 1000],
            'vitamin-d' => ['label' => 'Vitamin D', 'unit' => 'µg', 'factor' => 1000000],
            'vitamin-e' => ['label' => 'Vitamin E', 'unit' => 'mg', 'factor' => 1000],
            'vitamin-k' => ['label' => 'Vitamin K', 'unit' => 'µg', 'factor' => 1000000],
            'calcium' => ['label' => 'Calcium', 'unit' => 'mg', 'factor' => 1000],
            'iron' => ['label' => 'Eisen', 'unit' => 'mg', 'factor' => 1000],
            'magnesium' => ['label' => 'Magnesium', 'unit' => 'mg', 'factor' => 1000],
            'potassium' => ['label' => 'Kalium', 'unit' => 'mg', 'factor' => 1000],
            'zinc' => ['label' => 'Zink', 'unit' => 'mg', 'factor' => 1000],
        ];

        return collect($definitions)
            ->map(function (array $definition, string $key) use ($nutriments) {
                $value = $nutriments[$key.'_serving'] ?? $nutriments[$key.'_100g'] ?? null;

                if (! is_numeric($value) || (float) $value <= 0) {
                    return null;
                }

                $amount = round((float) $value * (float) $definition['factor'], 2);

                return [
                    'key' => $key,
                    'label' => $definition['label'],
                    'amount' => $amount,
                    'unit' => $definition['unit'],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    private function servingValues(array $product): array
    {
        $serving = trim((string) ($product['serving_size'] ?? ''));
        $nutriments = (array) ($product['nutriments'] ?? []);
        $hasMeasure = preg_match('/(\d+(?:[.,]\d+)?)\s*(ml|cl|l|kg|g)\b/i', $serving, $match);
        $amount = $hasMeasure ? (float) str_replace(',', '.', $match[1]) : 0;
        if ($amount > 0) {
            $unit = strtolower($match[2]);
            $amount *= match ($unit) {
                'kg', 'l' => 1000,
                'cl' => 10,
                default => 1,
            };
            foreach ($nutriments as $name => $value) {
                if (str_ends_with($name, '_100g') && is_numeric($value)) {
                    $nutriments[substr($name, 0, -5).'_serving'] ??= $value * $amount / 100;
                }
            }

            return [$amount.(in_array($unit, ['kg', 'g'], true) ? ' g' : ' ml'), $nutriments];
        }

        // Packaging can hint at the unit but never defines the reference amount.
        $perHundred = array_filter($nutriments, fn ($name) => str_ends_with($name, '_100g'), ARRAY_FILTER_USE_KEY);
        if ($perHundred !== []) {
            $liquid = preg_match('/\d\s*(?:ml|cl|l)\b/i', (string) ($product['quantity'] ?? ''));

            return [$liquid ? '100 ml' : '100 g', $perHundred];
        }

        return [$serving !== '' ? $serving : '1 Portion', $nutriments];
    }

    private function client()
    {
        return Http::acceptJson()
            ->withUserAgent((string) config('nutrition.open_food_facts.user_agent'))
            ->timeout((int) config('nutrition.open_food_facts.timeout_seconds', 5));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('nutrition.open_food_facts.base_url'), '/');
    }

    private function fields(): array
    {
        return [
            'code',
            'product_name',
            'generic_name',
            'brands',
            'quantity',
            'serving_size',
            'nutriments',
            'image_front_small_url',
            'nutriscore_grade',
            'nova_group',
        ];
    }
}
