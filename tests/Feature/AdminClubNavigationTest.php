<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Fixtures\AdminClubNavigationSamples;
use Tests\TestCase;

final class AdminClubNavigationTest extends TestCase
{
    use RefreshDatabase;

    private array $sample;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        $this->sample = AdminClubNavigationSamples::create('nav47');
        $this->actingAs($this->sample['admin']);
    }

    public function test_both_verification_lists_find_registry_numbers_and_clamp_after_a_decision(): void
    {
        $club = $this->sample['club'];
        $this->get('/admin/club-verifications?query=REG-nav47-26&verification=pending_verification')->assertOk()
            ->assertInertia(fn ($p) => $p->where('clubs.data.0.id', $club->id)->where('clubs.total', 1));
        $this->getJson('/api/v1/admin/platform?clubs_q=REG-nav47-26&clubs_status=pending')->assertOk()
            ->assertJsonPath('data.clubs.0.id', $club->id)->assertJsonPath('data.clubs.0.registry_number', 'REG-nav47-26');
        $filter = '?query=nav47&verification=pending_verification&page=2';
        foreach (['/admin/club-verifications', '/admin/clubs'] as $path) {
            $this->get($path.$filter)->assertOk()->assertInertia(fn ($p) => $p
                ->where('clubs.total', 26)->where('clubs.data.0.id', $club->id));
        }
        $this->getJson('/api/v1/admin/clubs'.$filter)->assertOk()->assertJsonPath('data.clubs.data.0.id', $club->id);
        $this->getJson('/api/v1/admin/platform?clubs_q=nav47&clubs_status=pending&clubs_page=2')->assertOk()
            ->assertJsonPath('data.clubs.0.id', $club->id);
        $this->put('/admin/club-verifications/'.$club->id.'/reject', ['verification_notes' => 'Nachweis fehlt'])->assertRedirect();
        foreach (['/admin/club-verifications', '/admin/clubs'] as $path) {
            $this->get($path.$filter)->assertOk()->assertInertia(fn ($p) => $p
                ->where('clubs.total', 25)->where('clubs.current_page', 1)->has('clubs.data', 25));
        }
        $this->getJson('/api/v1/admin/clubs'.$filter)->assertOk()->assertJsonPath('data.clubs.current_page', 1);
        $this->getJson('/api/v1/admin/platform?clubs_q=REG-nav47-26&clubs_status=rejected')->assertOk()
            ->assertJsonPath('data.clubs.0.verification_notes', 'Nachweis fehlt');
    }

    public function test_three_independent_pages_and_documents_follow_current_permissions(): void
    {
        $club = $this->sample['club'];
        $invoice = $this->sample['invoice'];
        $admin = $this->sample['admin'];
        $base = '/admin/clubs/'.$club->id.'?page=2&teams_page=2&invoices_page=2';
        $this->get($base)->assertOk()->assertInertia(fn ($p) => $p
            ->where('members.data.1.name', 'Member nav47 26')->where('teams.data.0.name', 'Team nav47 26')
            ->where('invoices.data.0.id', $invoice->id));
        $this->getJson('/api/v1'.$base)->assertOk()->assertJsonPath('data.members.total', 27)
            ->assertJsonPath('data.teams.total', 26)->assertJsonPath('data.invoices.total', 26)
            ->assertJsonPath('data.invoices.data.0.id', $invoice->id);
        $web = '/admin/subscription-invoices/'.$invoice->id.'/download';
        $api = '/api/v1/admin/backoffice?document_type=subscription&document_id='.$invoice->id;
        $pdf = $this->get($web)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $file = $this->getJson($api)->assertOk()->assertJsonPath('data.filename', $invoice->number.'.pdf');
        $this->assertStringStartsWith('%PDF-', base64_decode($file->json('data.content_base64'), true));
        $this->assertTrue($file->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($pdf->headers->hasCacheControlDirective('no-store'));
        $admin->revokePermissionTo('subscriptions.manage');
        $this->get($base)->assertOk()->assertInertia(fn ($p) => $p
            ->where('invoices', null)->where('canManageSubscription', false)->where('teams.current_page', 2));
        $this->getJson('/api/v1'.$base)->assertOk()->assertJsonPath('data.invoices', null);
        $this->get($web)->assertForbidden();
        $this->getJson($api)->assertForbidden();
        $admin->revokePermissionTo('system.manage');
        $this->get($base)->assertForbidden();
        $this->getJson('/api/v1'.$base)->assertForbidden();
        $this->get('/admin/club-verifications')->assertForbidden();
        $this->getJson('/api/v1/admin/clubs')->assertForbidden();
    }
}
