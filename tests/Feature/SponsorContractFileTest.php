<?php

namespace Tests\Feature;

use App\Models\Sponsor;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SponsorContractFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesPermissionsSeeder::class);
        Storage::fake('local');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $user->forceFill(['two_factor_secret' => encrypt('test-secret'), 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    private function data(): array
    {
        return ['name' => 'Platform partner', 'scope' => 'platform', 'verification_status' => 'pending_review'];
    }

    public function test_web_editor_and_contract_upload_with_failed_update_preserving_contract(): void
    {
        $this->actingAs($this->admin())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get('/admin/sponsors/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Dashboard/Sponsors/Edit'));
        $this->post('/admin/sponsors', $this->data() + ['contract_file' => UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf')])->assertRedirect(route('sponsors.index'));
        $sponsor = Sponsor::where('name', 'Platform partner')->firstOrFail();
        Storage::disk('local')->assertExists($sponsor->contract_file_path);
        $this->get('/admin/sponsors/'.$sponsor->id.'/contract')->assertOk()->assertDownload('contract.pdf');
        $this->from('/admin/sponsors/'.$sponsor->id.'/edit')->post('/admin/sponsors/'.$sponsor->id, [
            '_method' => 'PUT', 'scope' => 'platform', 'name' => '',
            'contract_file' => UploadedFile::fake()->create('replacement.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('name')->assertRedirect('/admin/sponsors/'.$sponsor->id.'/edit');
        $this->assertSame('contract.pdf', $sponsor->fresh()->contract_file_name);
        $this->assertCount(1, Storage::disk('local')->allFiles('sponsor-contracts'));
    }

    public function test_api_upload_replace_and_authorized_download(): void
    {
        Sanctum::actingAs($this->admin());
        $created = $this->post('/api/v1/sponsor-management', $this->data() + [
            'contract_file' => UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.contract_file_name', 'contract.pdf');
        $id = $created->json('data.id');
        $oldPath = Sponsor::findOrFail($id)->contract_file_path;
        $this->post('/api/v1/sponsor-management/'.$id, $this->data() + [
            '_method' => 'PUT', 'contract_file' => UploadedFile::fake()->create('new.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.contract_file_name', 'new.pdf');
        Storage::disk('local')->assertMissing($oldPath);
        $this->get('/api/v1/sponsor-management/'.$id.'/contract')->assertOk()->assertDownload('new.pdf');
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/sponsor-management/'.$id.'/contract')->assertForbidden();
    }

    public function test_invalid_and_oversized_uploads_create_no_records_or_files(): void
    {
        Sanctum::actingAs($this->admin());
        foreach ([UploadedFile::fake()->create('bad.exe', 10, 'application/octet-stream'), UploadedFile::fake()->create('huge.pdf', 20481, 'application/pdf')] as $file) {
            $this->post('/api/v1/sponsor-management', $this->data() + ['contract_file' => $file], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('contract_file');
        }
        $this->assertDatabaseMissing('sponsors', ['name' => 'Platform partner']);
        $this->assertEmpty(Storage::disk('local')->allFiles('sponsor-contracts'));
    }
}
