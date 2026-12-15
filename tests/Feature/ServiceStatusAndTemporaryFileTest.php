<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ServiceStatusAndTemporaryFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_page_only_confirms_availability_to_guests(): void
    {
        config(['app.debug' => false]);
        $this->get('/up')->assertOk()->assertSeeText('Application up')
            ->assertDontSee(config('app.key'))
            ->assertDontSee(base_path(), false)
            ->assertDontSeeText('DB_DATABASE')
            ->assertDontSeeText('Stack trace');
        $this->head('/up')->assertOk()->assertContent('');
    }

    public function test_a_temporary_download_expires_without_removing_the_file(): void
    {
        $this->freezeSecond();
        $disk = Storage::fake('temporary-link-test');
        Storage::set('local', $disk);
        $path = 'verein/zeitplan.txt';
        $body = 'Airmius Termin 07/03';
        $disk->put($path, $body);
        $link = URL::temporarySignedRoute('storage.local', now()->addMinute(), ['path' => $path], absolute: false);

        $this->get('/storage/'.$path)->assertForbidden()->assertDontSee($body);
        $this->travel(59)->seconds();
        $this->head($link)->assertOk();
        $response = $this->get($link)->assertOk()->assertStreamedContent($body);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->travel(2)->seconds();
        $this->get($link)->assertForbidden()->assertDontSee($body);
        $this->head($link)->assertForbidden()->assertHeaderMissing('Location')->assertContent('');
        $disk->assertExists($path);
    }
}
