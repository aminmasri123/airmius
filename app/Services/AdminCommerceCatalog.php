<?php

namespace App\Services;

use App\Models\CommerceShippingRate;
use App\Models\CommerceTaxRate;
use App\Models\PublicContactRequest;
use App\Models\SubscriptionAddon;
use App\Models\SubscriptionCoupon;
use App\Support\AdminListPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AdminCommerceCatalog
{
    private const CONTACT_STATUSES = ['new', 'in_progress', 'approved', 'completed'];

    private const CONTACT_FIELDS = [
        'id', 'name', 'email', 'subject', 'category', 'priority', 'platform', 'message',
        'status', 'internal_notes', 'status_changed_at', 'status_changed_by', 'created_at',
    ];

    public static function rules(Request $request, AdminListPages $lists, int $size = 20): array
    {
        $items = [];
        foreach ([
            'coupons' => [SubscriptionCoupon::query(), ['name', 'code']],
            'addons' => [SubscriptionAddon::query()->withCount('purchases'), ['name', 'slug']],
            'tax_rates' => [CommerceTaxRate::query()->orderBy('priority')->orderBy('country_code'), ['name', 'country_code']],
            'shipping_rates' => [CommerceShippingRate::query()->orderBy('priority')->orderBy('country_code'), ['name', 'country_code']],
        ] as $key => [$query, $fields]) {
            $filter = $key.'_status';
            $request->validate([$filter => ['nullable', 'string', Rule::in(['1', '0'])]]);
            if ($request->filled($filter)) {
                $query->where('is_active', $request->input($filter) === '1');
            }
            $items[$key] = $lists->items($query, $key, $fields, null, $size);
            // Boolean model casts would otherwise drop the inactive option in select fields.
            $lists->pages[$key]['statuses'] = ['1', '0'];
        }

        return $items;
    }

    public static function addonData(Request $request, ?SubscriptionAddon $addon = null): array
    {
        return $request->validate([
            'slug' => ['required', 'string', 'max:120', Rule::unique('subscription_addons', 'slug')->ignore($addon)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'monthly_price_cents' => ['required', 'integer', 'min:0'],
            'yearly_price_cents' => ['required', 'integer', 'min:0'],
            'target_actor' => ['required', 'string', 'max:30'],
            'features' => ['nullable', 'array'],
            'is_active' => ['boolean'],
        ]);
    }

    public static function contacts(Request $request, AdminListPages $lists, int $size = 20)
    {
        $key = 'public_contact_requests';
        $request->validate([$key.'_status' => ['nullable', 'string', Rule::in(self::CONTACT_STATUSES)]]);
        $rows = $lists->items(PublicContactRequest::query()->select(self::CONTACT_FIELDS),
            $key, ['name', 'email', 'subject'], 'status', $size);
        $lists->pages[$key]['statuses'] = self::CONTACT_STATUSES;

        return $rows->map(self::contact(...));
    }

    public static function updateContact(Request $request, PublicContactRequest $contact, bool $requireRevision): array
    {
        $values = $request->validate([
            'status' => ['required', Rule::in(self::CONTACT_STATUSES)],
            'internal_notes' => ['nullable', 'string', 'max:2000'],
            'revision' => [$requireRevision ? 'required' : 'sometimes', 'string', 'size:64'],
        ]);

        return DB::transaction(function () use ($request, $contact, $values) {
            $current = PublicContactRequest::query()->lockForUpdate()->findOrFail($contact->id);
            if (isset($values['revision'])) {
                abort_unless(hash_equals(self::contact($current)['revision'], $values['revision']), 409, __('commerce.contact_changed'));
            }
            $current->update([
                'status' => $values['status'],
                'internal_notes' => array_key_exists('internal_notes', $values) ? $values['internal_notes'] : $current->internal_notes,
                'status_changed_at' => now(),
                'status_changed_by' => $request->user()->id,
            ]);

            return self::contact($current->refresh());
        });
    }

    private static function contact(PublicContactRequest $contact): array
    {
        $row = $contact->only(self::CONTACT_FIELDS);
        $row['revision'] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));

        return $row;
    }
}
