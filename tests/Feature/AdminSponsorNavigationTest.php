<?php

namespace Tests\Feature;

use App\Models\SponsorPartnership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\AdminSponsorNavigationSamples;
use Tests\TestCase;

final class AdminSponsorNavigationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/sponsor-management';
    private const WEB = '/admin/sponsors';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Storage::fake('local');
    }

    public function test_identical_club_names_last_page_contract_replacement_and_revocation(): void
    {
        ['actor' => $actor, 'target' => $target, 'club' => $club] = AdminSponsorNavigationSamples::create('nav49');
        $this->actingAs($actor);
        $api = self::API.'/'.$target->id;
        $web = self::WEB.'/'.$target->id;
        $query = ['q' => 'Partner nav49', 'page' => '5', 'scope' => 'club', 'partnership_query' => 'Paket-nav49', 'partnerships_page' => '5'];
        $input = '?'.http_build_query($query + ['clubs_page' => '5', 'club_query' => 'nav49', 'next' => 'https://other.invalid']);
        $this->getJson(self::API.$input)->assertOk()
            ->assertJsonPath('clubs.0.id', $club->id)->assertJsonPath('data.0.id', $target->id);
        $this->get($web.'/edit'.$input)->assertOk()->assertInertia(fn ($p) => $p
            ->where('clubs.0.id', $club->id)->where('selectedClub.id', $target->club_id)
            ->where('listQuery', $query));
        $byId = '?club_picker=1&club_query=%23'.$club->id;
        $this->getJson(self::API.$byId)->assertOk()->assertJsonCount(1, 'clubs')->assertJsonPath('clubs.0.id', $club->id);
        $this->get($web.'/edit'.$byId)->assertOk()->assertInertia(fn ($p) => $p->has('clubs', 1)->where('clubs.0.id', $club->id));

        $body = ['scope' => 'club', 'club_id' => $club->id, 'name' => $target->name, '_method' => 'PUT'];
        $file = fn (string $name) => UploadedFile::fake()->createWithContent("$name.pdf", "%PDF-1.4\n$name\n%%EOF");
        $this->post($web.$input, $body + ['contract_file' => $file('alt')])->assertRedirect(route('sponsors.index', $query));
        $old = $target->refresh()->contract_file_path;
        $this->assertSame($club->id, $target->club_id);
        $this->getJson($api.'/contract')->assertDownload('alt.pdf');
        $this->post($api, $body + ['contract_file' => UploadedFile::fake()->create('wrong.txt', 2, 'text/plain')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        Storage::disk('local')->assertExists($old);
        $this->post($api, $body + ['contract_file' => $file('neu')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.contract_file_name', 'neu.pdf');
        Storage::disk('local')->assertMissing($old);
        foreach ([$web, $api] as $path) {
            $download = $this->get($path.'/contract')->assertDownload('neu.pdf');
            $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
            $this->assertSame("%PDF-1.4\nneu\n%%EOF", $download->streamedContent());
        }
        $actor->revokePermissionTo('system.manage');
        foreach ([$web, $api] as $path) {
            $this->getJson($path.'/contract')->assertForbidden();
            $this->postJson($path, $body)->assertForbidden();
        }
        $this->get($web.'/edit')->assertForbidden();
        $this->getJson(self::API.$byId)->assertForbidden();
        $this->assertSame('neu.pdf', $target->refresh()->contract_file_name);
    }

    public function test_last_filtered_request_returns_to_an_existing_page_without_changing_the_other_list(): void
    {
        ['actor' => $actor, 'first' => $first, 'target' => $target] = AdminSponsorNavigationSamples::create('nav49');
        $this->actingAs($actor);
        $query = '?page=5&q=nav49&partnership_query=Paket-nav49&partnerships_page=5';
        $this->getJson(self::API.$query)->assertOk()
            ->assertJsonPath('partnership_requests.0.id', $first->id)->assertJsonPath('partnership_requests.0.contract_version', 'v3');
        $this->get(self::WEB.$query)->assertOk()->assertInertia(fn ($p) => $p
            ->where('partnershipRequests.0.id', $first->id)->where('partnershipRequests.0.contract_version', 'v3'));
        $path = '/admin/sponsor-partnerships/'.$first->id.'/decision';
        $this->from(self::WEB.$query)->post($path, ['decision' => 'reject', 'note' => 'Später 🏀'])->assertRedirect(self::WEB.$query);
        $this->assertSame('Später 🏀', $first->fresh()->response_note);
        $this->getJson(self::API.$query)->assertOk()
            ->assertJsonPath('pagination.partnership_requests.current_page', 4)
            ->assertJsonPath('pagination.partnership_requests.total', 100)
            ->assertJsonPath('data.0.id', $target->id);
        $this->postJson(self::API.'/partnerships/'.$first->id.'/decision', ['decision' => 'approve'])->assertConflict();
        $next = SponsorPartnership::where('status', SponsorPartnership::STATUS_PENDING)->firstOrFail();
        $actor->revokePermissionTo('system.manage');
        $this->postJson(self::API.'/partnerships/'.$next->id.'/decision', ['decision' => 'approve'])->assertForbidden();
        $this->postJson('/admin/sponsor-partnerships/'.$next->id.'/decision', ['decision' => 'approve'])->assertForbidden();
        $this->assertSame(SponsorPartnership::STATUS_PENDING, $next->refresh()->status);
    }
}
