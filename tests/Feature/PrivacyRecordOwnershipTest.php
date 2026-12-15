<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\CommerceOrder;
use App\Models\GuardianChildRelationship;
use App\Models\OrganizationJob;
use App\Models\OrganizationJobInterest;
use App\Models\User;
use App\Models\WebsiteRequest;
use App\Services\UserDataErasureService;
use App\Services\UserPrivacyExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrivacyRecordOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_exports_respect_the_owner_even_if_somebody_uses_the_same_contact_address(): void
    {
        [$user, $records] = $this->sample();
        foreach ($this->exports($user) as $payload) {
            foreach ($records as $path => $ids) {
                $this->assertEqualsCanonicalizing([$ids['mine'], $ids['guest']], collect(data_get($payload, $path))->pluck('id')->all(), $path);
            }
            $this->assertStringNotContainsString('other-private', json_encode($payload));
        }
    }

    public function test_notification_text_is_portable_but_live_invitation_links_stay_in_the_inbox(): void
    {
        $user = User::factory()->create();
        $notification = $user->appNotifications()->create([
            'type' => 'club.membership_invitation',
            'data' => [
                'title' => 'Einladung 🏀', 'body' => 'Sportverein Köln', 'locale' => 'de',
                'invitation_token' => 'private-test-token',
                'url' => '/club-member-invitations/private-test-token',
                'action_url' => '/club-member-invitations/private-test-token',
                'mobile_url' => 'airmius://club-member-invitations/private-test-token',
                'deep_link' => 'airmius://club-member-invitations/private-test-token',
                'i18n' => ['replace' => ['nested' => 'private-test-token']],
            ],
        ]);
        foreach ($this->exports($user) as $payload) {
            $this->assertSame('Einladung 🏀', data_get($payload, 'notifications.0.data.title'));
            $this->assertSame('Sportverein Köln', data_get($payload, 'notifications.0.data.body'));
            $this->assertStringNotContainsString('private-test-token', json_encode($payload));
        }
        $this->assertSame('private-test-token', $notification->fresh()->data['invitation_token']);
    }

    public function test_erasure_preserves_other_accounts_records_while_covering_own_and_verified_guest_data(): void
    {
        [$user, $records] = $this->sample();
        app(UserDataErasureService::class)->erase($user, ['social_and_integrations', 'commerce']);
        foreach (['recruiting.applications' => 'organization_job_interests', 'agency.requests' => 'website_requests'] as $path => $table) {
            $this->assertDatabaseHas($table, ['id' => $records[$path]['other']]);
            $this->assertDatabaseMissing($table, ['id' => $records[$path]['mine']]);
            $this->assertDatabaseMissing($table, ['id' => $records[$path]['guest']]);
        }
    }

    public function test_unverified_address_alone_cannot_claim_guest_records_or_erase_them(): void
    {
        [$user, $records] = $this->sample();
        $user->forceFill(['email_verified_at' => null])->save();
        $payload = app(UserPrivacyExportService::class)->export($user);
        foreach ($records as $path => $ids) {
            $this->assertSame([$ids['mine']], collect(data_get($payload, $path))->pluck('id')->all(), $path);
        }
        app(UserDataErasureService::class)->erase($user, ['social_and_integrations', 'commerce', 'profile']);
        $this->assertDatabaseHas('organization_job_interests', ['id' => $records['recruiting.applications']['guest']]);
        $this->assertDatabaseHas('website_requests', ['id' => $records['agency.requests']['guest']]);
        $this->assertDatabaseHas('guardian_child_relationships', ['id' => $records['guardian.relationships']['guest'], 'guardian_email' => $user->email]);
    }

    public function test_preloaded_payment_attributes_do_not_bypass_the_export_projection(): void
    {
        $user = User::factory()->create();
        $payment = $user->payments()->create([
            'club_id' => Club::factory()->create(['owner_id' => $user->id])->id,
            'method' => 'cash', 'status' => 'paid', 'amount' => 7, 'reference' => 'Local payment',
        ]);
        $payment->setAttribute('provider_token', 'private-test-token');
        $user->setRelation('payments', collect([$payment]));
        $export = app(UserPrivacyExportService::class)->export($user);
        $this->assertSame('Local payment', data_get($export, 'billing.payments.0.reference'));
        $this->assertStringNotContainsString('private-test-token', json_encode($export));
    }

    private function exports(User $user): array
    {
        Sanctum::actingAs($user);
        $api = $this->getJson('/api/v1/privacy/export')->assertOk();
        $web = $this->actingAs($user)->get(route('auth.settings.privacy.export'))->assertOk();
        foreach ([$web, $api] as $response) {
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }

        return [$api->json('data'), json_decode($web->streamedContent(), true, 512, JSON_THROW_ON_ERROR)];
    }

    private function sample(): array
    {
        [$user, $other] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $other->id]);
        $job = OrganizationJob::create(['club_id' => $club->id, 'created_by' => $other->id, 'title' => 'Trainer', 'description' => 'Team']);
        $ids = [];
        foreach (['mine' => $user->id, 'guest' => null, 'other' => $other->id] as $key => $account) {
            $email = $key === 'mine' ? 'former@example.test' : $user->email;
            $ids['commerce.orders'][$key] = CommerceOrder::create([
                'user_id' => $account, 'guest_email' => $email, 'provider' => 'manual', 'type' => 'marketplace_product',
                'invoice_number' => $key.'-private', 'status' => 'completed',
            ])->id;
            $ids['recruiting.applications'][$key] = OrganizationJobInterest::create([
                'user_id' => $account, 'organization_job_id' => $job->id, 'email' => $email, 'name' => $key.'-private',
            ])->id;
            $ids['agency.requests'][$key] = WebsiteRequest::create([
                'user_id' => $account, 'guest_email' => $email, 'project_title' => $key.'-private',
            ])->id;
            $ids['guardian.relationships'][$key] = GuardianChildRelationship::create([
                'club_id' => $club->id, 'child_user_id' => User::factory()->create()->id, 'guardian_user_id' => $account,
                'guardian_email' => $email, 'status' => $account ? 'accepted' : 'invited', 'relationship_type' => 'guardian',
            ])->id;
        }

        return [$user, $ids];
    }
}
