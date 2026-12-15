<?php

namespace Tests\Fixtures;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AdminInvoiceWindow
{
    public static function insert(User $user, int $groups): void
    {
        if (! app()->environment(['testing', 'browser-qa']) || DB::connection()->getDriverName() !== 'sqlite') {
            throw new \LogicException('The billing fixture requires an isolated local SQLite test.');
        }
        $plan = SubscriptionPlan::create([
            'slug' => 'invoice-window', 'name' => 'Window Plan', 'target_actor' => 'sportler', 'monthly_price_cents' => 1000,
        ]);
        $batch = [];
        for ($i = 1; $i <= $groups; $i++) {
            $time = '2026-03-'.sprintf('%02d', 1 + $i % 25).' 12:05:00';
            $base = ['user_id' => $user->id, 'created_at' => $time, 'updated_at' => $time];
            $batch['invoices'][] = $base + [
                'number' => 'INV-'.$i, 'title' => 'Window '.$i, 'source' => 'custom', 'due_date' => $time,
                'status' => $i % 2 ? 'paid' : 'overdue', 'issued_at' => $time, 'amount' => '12.34',
            ];
            $batch['subscription_invoices'][] = $base + [
                'subscription_plan_id' => $plan->id, 'number' => 'SUB-'.$i, 'title' => 'Window '.$i,
                'status' => 'open', 'issued_at' => $time, 'amount_cents' => 905,
            ];
            $batch['commerce_orders'][] = $base + [
                'type' => 'marketplace_cart', 'provider' => 'manual', 'invoice_number' => 'COM-'.$i,
                'amount_cents' => 103, 'status' => 'completed', 'completed_at' => $time,
            ];
            $batch['outfit_subscriptions'][] = $base + [
                'payment_reference' => 'OUT-'.$i, 'monthly_price_cents' => 199,
                'payment_status' => 'awaiting_transfer', 'payment_due_at' => $time,
            ];
            if ($i % 50 === 0 || $i === $groups) {
                foreach ($batch as $table => $rows) {
                    DB::table($table)->insert($rows);
                }
                $batch = [];
            }
        }
    }
}
