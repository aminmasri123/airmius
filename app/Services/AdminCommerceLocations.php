<?php

namespace App\Services;

use App\Models\CommerceWarehouse;
use App\Models\MarketplaceProviderLocation;
use App\Models\MarketplaceProviderProfile;
use App\Support\AdminListPages;
use Illuminate\Http\Request;

final class AdminCommerceLocations
{
    /** The admin warehouse list is global. The provider editor is always personal. */
    public function data(Request $request): array
    {
        $input = $request->validate([
            'section' => ['required', 'in:warehouses,provider'],
            'q' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000000'],
        ]);
        $search = trim($input['q'] ?? '');
        $extra = [];

        if ($input['section'] === 'warehouses') {
            $query = CommerceWarehouse::query()
                ->select(['id', 'name', 'country_code', 'city'])
                ->withCount([
                    'inventories',
                    'inventories as active_inventories_count' => fn ($q) => $q->where('is_active', true),
                ])
                ->orderBy('country_code')->orderBy('sort_order')->orderBy('name')->latest('id');
            $columns = ['name', 'city', 'country_code'];
        } else {
            $user = $request->user();
            $profile = MarketplaceProviderProfile::query()
                ->where('user_id', $user->id)->whereNull('club_id')->first();
            $extra['profile'] = [
                'status' => $profile?->status ?: 'draft',
                'display_name' => $profile?->display_name ?: $user->name,
                'provider_type' => $profile?->provider_type ?: 'business',
                'support_email' => $profile?->support_email ?: $user->email,
                'legal_country' => $profile?->legal_country ?: 'DE',
                'show_public_address' => $profile?->show_public_address ?? false,
                'show_support_email' => $profile?->show_support_email ?? true,
                'show_phone' => $profile?->show_phone ?? false,
            ] + ($profile?->only([
                'legal_name', 'phone', 'website', 'logo_url', 'public_description', 'legal_state',
                'legal_postal_code', 'legal_city', 'legal_street', 'legal_house_number',
            ]) ?? []);
            $query = MarketplaceProviderLocation::query()
                ->where('marketplace_provider_profile_id', $profile?->id ?? 0)
                ->select([
                    'id', 'name', 'type', 'country', 'postal_code', 'city', 'street', 'house_number',
                    'opening_hours', 'note', 'phone', 'email', 'image_url', 'pickup_enabled',
                    'returns_enabled', 'is_public',
                ])
                ->orderBy('sort_order')->orderBy('id');
            $columns = ['name', 'city', 'country'];
        }

        if ($search !== '') {
            AdminListPages::search($query, $columns, $search);
        }
        $page = AdminListPages::paginate($query, 'page');

        return $extra + [
            'items' => $page->items(),
            'pagination' => AdminListPages::metadata($page),
        ];
    }
}
