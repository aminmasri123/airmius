<?php

namespace Tests\Fixtures;

use App\Models\Club;
use App\Models\ClubSubscription;
use App\Models\Sponsor;
use App\Models\SponsorPartnership;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

final class AdminSponsorNavigationSamples
{
    public static function create(string $key): array
    {
        if (! app()->environment(['testing', 'browser-qa']) || DB::connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException('Expected an isolated SQLite test environment.');
        }

        $actor = User::factory()->create(['email' => "qa-sponsor-$key@airmius.test", 'language' => 'de']);
        $actor->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $owner = User::factory()->create();
        $plan = SubscriptionPlan::firstOrCreate(['slug' => 'club'], ['name' => 'Club']);
        foreach (range(0, 100) as $i) {
            $club = Club::factory()->create(['name' => sprintf('Verein Süd %s #%03d', $key, $i), 'owner_id' => $owner->id]);
            if (in_array($i, [0, 100], true)) {
                ClubSubscription::updateOrCreate(['club_id' => $club->id], [
                    'subscription_plan_id' => $plan->id,
                    'status' => 'active', 'current_period_ends_at' => now()->addMonth(),
                ]);
            }
            $sponsor = Sponsor::create([
                'name' => "Partner $key #$i", 'scope' => 'club', 'club_id' => $club->id,
                'verification_status' => 'verified',
            ]);
            $request = SponsorPartnership::create([
                'club_id' => $club->id, 'sponsor_id' => $sponsor->id, 'created_by' => $owner->id,
                'status' => SponsorPartnership::STATUS_PENDING, 'package_code' => "Paket-$key-$i",
                'contract_version' => 'v3', 'individual_offer_terms' => "Bedingung $i 🏀",
            ]);
            if ($i === 0) {
                $target = $sponsor;
                $first = $request;
            }
        }

        return compact('actor', 'key', 'target', 'first', 'club');
    }
}
