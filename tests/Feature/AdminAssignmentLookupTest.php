<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAssignmentLookupTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/backoffice';
    private const WEB = '/admin/payments';
    private const INVOICES = '/admin/invoices';
    private const CONTRACTS = '/admin/operating-contracts';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
    }

    private function loginAsManager(string ...$permissions): User
    {
        $manager = User::factory()->create();
        foreach ($permissions as $permission) {
            $manager->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($manager);
        Sanctum::actingAs($manager);

        return $manager;
    }

    private function invoice(Club $club, ?User $payer, string $number, string $status = 'open'): Invoice
    {
        return Invoice::create([
            'number' => $number, 'title' => 'Zuordnung', 'club_id' => $club->id, 'user_id' => $payer?->id,
            'amount' => 12, 'status' => $status, 'source' => 'custom', 'due_date' => today()->addWeek(),
        ]);
    }

    public function test_both_pickers_reach_the_eleventh_page_by_name_and_invoice_number(): void
    {
        $admin = $this->loginAsManager('billing.manage', 'finance.edit');
        $payer = User::factory()->create(['name' => 'Zed Client', 'email' => 'remote-user@example.test']);
        $club = Club::factory()->create(['owner_id' => $admin->id, 'name' => 'Zed Club']);
        $invoice = $this->invoice($club, $payer, 'QA-OLD');
        for ($i = 1; $i <= 250; $i++) {
            User::factory()->create(['name' => 'Earlier Client', 'email' => "early-{$i}@example.test"]);
            Club::factory()->create(['owner_id' => $admin->id, 'name' => "Earlier Club {$i}"]);
            $this->invoice($club, $payer, 'QA-'.$i);
        }
        foreach ([
            ['users', 'Client', 'remote-user', $payer->id],
            ['clubs', 'Club', 'Zed', $club->id],
            ['invoices', 'QA-', 'QA-OLD', $invoice->id],
        ] as [$kind, $common, $unique, $id]) {
            $paths = [self::WEB, self::API];
            if ($kind !== 'invoices') {
                $paths[] = self::INVOICES;
            }
            if ($kind === 'users') {
                $paths[] = self::CONTRACTS;
            }
            foreach ($paths as $path) {
                $uri = $path.'?lookup='.$kind.($kind === 'invoices' ? "&club_id={$club->id}&user_id={$payer->id}" : '');
                $this->getJson($uri.'&q='.$common)->assertOk()->assertJsonCount(25, 'data')
                    ->assertJsonPath('meta.total', 251)->assertJsonPath('meta.last_page', 11)
                    ->assertHeaderContains('Cache-Control', 'no-store');
                $this->getJson($uri.'&q='.$common.'&page=11')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
                $this->getJson($uri.'&q='.$unique)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
            }
        }
        $this->actingAs($admin)->get(self::CONTRACTS)->assertOk()->assertDontSee($payer->email);
        $this->get(self::WEB)->assertOk()->assertDontSee($payer->email);
    }

    public function test_viewing_contracts_does_not_grant_the_owner_picker_or_club_and_invoice_search(): void
    {
        $this->loginAsManager('finance.view');
        $target = User::factory()->create(['email' => 'unrelated@example.test']);
        foreach ([self::API, self::WEB, self::INVOICES, self::CONTRACTS] as $path) {
            $this->getJson($path.'?lookup=users')->assertForbidden()->assertDontSee($target->email);
        }
        $this->loginAsManager('finance.edit');
        foreach ([self::API, self::CONTRACTS] as $path) {
            $this->getJson($path.'?lookup=users&q=unrelated')->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', $target->email);
            $this->getJson($path.'?lookup=clubs')->assertForbidden();
            $this->getJson($path.'?lookup=invoices')->assertForbidden();
            $this->getJson($path.'?lookup=users&q='.str_repeat('a', 121))->assertUnprocessable();
            $this->getJson($path.'?lookup=users&page=0')->assertUnprocessable();
        }
    }

    public function test_invoice_choices_are_limited_to_the_selected_club_and_recipient_including_club_only_bills(): void
    {
        $this->loginAsManager('billing.manage');
        [$payer, $other] = User::factory()->count(2)->create();
        [$club, $foreign] = Club::factory()->count(2)->create();
        $own = $this->invoice($club, $payer, 'SELECT-ONE');
        $common = $this->invoice($club, null, 'SELECT-ALL');
        $this->invoice($club, $other, 'SELECT-WRONG');
        $this->invoice($foreign, $payer, 'SELECT-FOREIGN');
        $this->invoice($club, null, 'SELECT-OTHER-MEMBER')->update(['membership_user_id' => $other->id]);
        $this->invoice($club, $payer, 'SELECT-PAID', 'paid');
        foreach ([self::WEB, self::API] as $path) {
            $this->getJson($path."?lookup=invoices&club_id={$club->id}")->assertUnprocessable();
            $this->getJson($path."?lookup=invoices&club_id={$club->id}&user_id={$payer->id}&q=Zuordnung")
                ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2)
                ->assertJsonPath('data.0.id', $common->id)->assertJsonPath('data.1.id', $own->id);
        }
    }

    public function test_manual_invoice_uses_one_recipient_and_notifies_only_that_person_or_club_owner(): void
    {
        $this->loginAsManager('billing.manage');
        [$recipient, $owner] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->get(self::INVOICES)->assertOk()->assertDontSee($recipient->email)->assertDontSee($owner->email);
        $payload = [
            'title' => 'Betrieb', 'status' => 'open', 'source' => 'custom', 'amount' => 77,
            'due_date' => today()->addWeek()->toDateString(),
        ];
        foreach ([self::INVOICES, self::API.'/invoices'] as $path) {
            $this->postJson($path, $payload + ['club_id' => $club->id, 'user_id' => $recipient->id, 'number' => 'AMBIGUOUS'])
                ->assertUnprocessable()->assertJsonValidationErrors('user_id');
            $this->postJson($path, $payload)->assertUnprocessable();
        }
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->post(self::INVOICES, $payload + ['user_id' => $recipient->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['user_id' => $recipient->id, 'club_id' => null]);
        $this->assertDatabaseHas('notifications', ['type' => 'invoice.created', 'user_id' => $recipient->id]);
        $this->postJson(self::API.'/invoices', $payload + ['club_id' => $club->id])->assertCreated();
        $this->assertDatabaseHas('invoices', ['user_id' => null, 'club_id' => $club->id]);
        $this->assertDatabaseHas('notifications', ['type' => 'invoice.created', 'user_id' => $owner->id]);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_a_designated_contribution_payer_takes_precedence_over_the_member(): void
    {
        $admin = $this->loginAsManager('billing.manage');
        [$payer, $member] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $admin->id]);
        $external = ClubExternalMember::create([
            'club_id' => $club->id, 'created_by' => $admin->id, 'name' => 'Linked', 'linked_user_id' => $member->id,
            'email' => 'linked@example.test',
        ]);
        $family = $this->invoice($club, $payer, 'QA-FAMILY');
        $family->update(['membership_user_id' => $member->id]);
        $linked = $this->invoice($club, null, 'QA-LINKED');
        $linked->update(['club_external_member_id' => $external->id]);
        foreach ([self::WEB, self::API] as $path) {
            $base = $path."?lookup=invoices&club_id={$club->id}&user_id=";
            $this->getJson($base.$payer->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $family->id);
            $this->getJson($base.$member->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $linked->id);
        }
    }

    public function test_an_unsettled_payment_does_not_change_the_assigned_overdue_invoice(): void
    {
        $manager = $this->loginAsManager('billing.manage');
        $payer = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $manager->id]);
        $invoice = $this->invoice($club, $payer, 'QA-OVERDUE', 'overdue');
        $invoice->update(['due_date' => today()->subWeek()]);
        $values = [
            'club_id' => $club->id, 'user_id' => $payer->id, 'invoice_id' => $invoice->id,
            'amount' => 12, 'method' => 'manual', 'notes' => 'Prüfung 🧾',
        ];

        foreach (['pending', 'failed', 'cancelled', 'open'] as $index => $status) {
            $endpoint = $index % 2 ? self::WEB : self::API.'/payments';
            $response = $this->postJson($endpoint, $values + ['status' => $status]);
            $index % 2 ? $response->assertRedirect() : $response->assertCreated();
            $payment = $invoice->payments()->sole();
            $this->assertSame($status, $payment->status);
            $this->assertSame($values['notes'], $payment->notes);
            $this->assertNull($payment->paid_at);
            $this->assertSame('overdue', $invoice->fresh()->status);

            $response = $this->deleteJson($endpoint.'/'.$payment->id);
            $index % 2 ? $response->assertRedirect() : $response->assertOk();
            $this->assertSame('overdue', $invoice->fresh()->status);
            $this->assertNull($invoice->fresh()->paid_at);
        }
    }

    public function test_contract_owner_change_preserves_an_unspecified_payment_method_and_permits_zero_cost(): void
    {
        $manager = $this->loginAsManager('finance.edit');
        $owner = User::factory()->create();
        $details = [
            'name' => 'QA Vertrag', 'category' => 'software', 'status' => 'active', 'currency' => 'CHF',
            'billing_interval' => 'monthly', 'payment_method' => null, 'amount' => 0,
            'account_reference' => 'Änderung 🧾', 'cancellation_period_days' => 0,
        ];
        $this->post(self::CONTRACTS, $details)->assertRedirect()->assertSessionHasNoErrors();
        $contract = \App\Models\OperatingContract::sole();
        $url = self::API.'/contracts/'.$contract->id;
        $this->patchJson($url, $details + ['owner_user_id' => $owner->id])
            ->assertOk()->assertJsonPath('data.owner.id', $owner->id)
            ->assertJsonPath('data.payment_method', null)->assertJsonPath('data.cancellation_period_days', 0)
            ->assertJsonPath('data.currency', 'CHF')->assertJsonPath('data.account_reference', 'Änderung 🧾');
        $manager->revokePermissionTo('finance.edit');
        $manager->givePermissionTo(Permission::findOrCreate('finance.view', 'web'));
        $this->patchJson($url, $details + ['owner_user_id' => null])->assertForbidden();
        $this->putJson(self::CONTRACTS.'/'.$contract->id, $details + ['owner_user_id' => null])->assertForbidden();
        $this->assertSame($owner->id, $contract->fresh()->owner_user_id);
    }

    public function test_manual_payment_rechecks_the_current_invoice_in_both_channels_before_booking(): void
    {
        $this->loginAsManager('billing.manage');
        [$payer, $other] = User::factory()->count(2)->create();
        [$club, $foreign] = Club::factory()->count(2)->create();
        $wrong = $this->invoice($foreign, $payer, 'WRONG');
        $otherInvoice = $this->invoice($club, $other, 'OTHER');
        $closed = $this->invoice($club, $payer, 'CLOSED', 'paid');
        $cancelled = $this->invoice($club, null, 'CANCELLED', 'cancelled');
        $payload = ['club_id' => $club->id, 'user_id' => $payer->id, 'amount' => 12, 'method' => 'manual', 'status' => 'paid'];
        foreach ([self::WEB, self::API.'/payments'] as $path) {
            foreach ([$wrong, $otherInvoice, $closed, $cancelled] as $invalid) {
                $this->postJson($path, $payload + ['invoice_id' => $invalid->id])
                    ->assertUnprocessable()->assertJsonValidationErrors('invoice_id');
                $this->assertSame($invalid->status, $invalid->fresh()->status);
            }
        }
        $this->assertDatabaseCount('payments', 0);
        $unassigned = $this->invoice($club, null, 'VALID-CLUB');
        $personal = $this->invoice($club, $payer, 'VALID-PERSONAL');
        $this->postJson(self::API.'/payments', $payload + ['invoice_id' => $unassigned->id])->assertCreated();
        $this->post(self::WEB, $payload + ['invoice_id' => $personal->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 2);
        foreach ([$unassigned, $personal] as $invoice) {
            $this->assertSame('paid', $invoice->fresh()->status);
            $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'club_id' => $club->id, 'user_id' => $payer->id]);
        }
    }
}
