<?php

namespace Tests\Fixtures;

use App\Models\Club;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

final class AdminClubNavigationSamples
{
    public static function create(string $key): array
    {
        if (! app()->environment(['testing', 'browser-qa']) || DB::connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException('Only isolated SQLite tests may seed this sample.');
        }
        $admin = User::factory()->create(['email' => "qa-clubs-$key@airmius.test", 'language' => 'de']);
        foreach (['system.manage', 'subscriptions.manage'] as $ability) {
            $admin->givePermissionTo(Permission::findOrCreate($ability, 'web'));
        }
        $owner = User::factory()->create(['name' => 'A Owner']);
        foreach (range(1, 26) as $i) {
            $club = Club::factory()->create([
                'name' => sprintf('Club %s %02d', $key, $i), 'owner_id' => $owner->id,
                'verification_status' => 'pending_verification',
                'registry_number' => "REG-$key-$i", 'city' => 'München',
                'verification_requested_at' => now()->subDays($i),
            ]);
        }
        $plan = SubscriptionPlan::free();
        foreach (range(1, 26) as $i) {
            $member = User::factory()->create(['name' => sprintf('Member %s %02d', $key, $i)]);
            $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
            Team::factory()->create(['club_id' => $club->id, 'name' => sprintf('Team %s %02d', $key, $i)]);
            $invoice = SubscriptionInvoice::create([
                'user_id' => $owner->id, 'club_id' => $club->id, 'subscription_plan_id' => $plan->id,
                'number' => "SUB-$key-$i", 'title' => 'QA Verein', 'amount_cents' => 999,
                'currency' => 'EUR', 'issued_at' => now(),
            ]);
            $first ??= $invoice;
        }

        return ['key' => $key, 'admin' => $admin, 'club' => $club, 'invoice' => $first];
    }
}
