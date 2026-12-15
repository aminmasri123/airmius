<?php

namespace Tests\Feature;

use App\Models\SportRoute;
use App\Models\Club;
use App\Models\SportRouteTrack;
use App\Models\Team;
use App\Models\User;
use App\Services\SportRouteRoutingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SportMapGpxImportTest extends TestCase
{
    use RefreshDatabase;

    private const GPX = '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1"><metadata><name>GPX Runde</name></metadata><trk><trkseg><trkpt lat="49.1" lon="7.1"><ele>120</ele><time>2026-11-01T10:00:00Z</time></trkpt><trkpt lat="49.11" lon="7.12"><ele>135</ele><time>2026-11-01T10:10:00Z</time></trkpt></trkseg></trk></gpx>';

    public static function endpoints(): array
    {
        return [
            'web route' => [false, false], 'web track' => [false, true],
            'api route' => [true, false], 'api track' => [true, true],
        ];
    }

    private function endpoint(bool $api, bool $track): string
    {
        return ($api ? '/api/v1' : '').($track ? '/sport-tracks' : '/sport-routes').'/import-gpx';
    }

    private function upload(string $contents = self::GPX): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('route.gpx', $contents)->mimeType('application/gpx+xml');
    }

    private function signIn(bool $api): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        if ($api) {
            Sanctum::actingAs($user);
        }
        Http::fake();
        $this->mock(SportRouteRoutingService::class)->shouldNotReceive('summarizeRoute');

        return $user;
    }

    #[DataProvider('endpoints')]
    public function test_segmented_gpx_keeps_breaks_and_never_routes_over_missing_data(bool $api, bool $track): void
    {
        $this->signIn($api);
        $gpx = str_replace('</trkseg>', '</trkseg><trkseg><trkpt lat="50" lon="8"/><trkpt lat="50.001" lon="8"/></trkseg>', self::GPX);
        $response = $this->from('/sport-map')->post($this->endpoint($api, $track), [
            'gpx_file' => $this->upload($gpx), 'sport_type' => 'running',
        ], $api ? ['Accept' => 'application/json'] : []);
        if (! $track) {
            $api ? $response->assertUnprocessable()->assertJsonValidationErrors('gpx_file')
                : $response->assertSessionHasErrors('gpx_file');
            $this->assertSame(0, SportRoute::count());

            return;
        }
        $api ? $response->assertCreated() : $response->assertSessionHasNoErrors();
        $record = SportRouteTrack::sole();
        $this->assertTrue($record->track_points[2]['segment_start']);
        $this->assertSame('MultiLineString', $record->track_geometry['type']);
        $this->assertLessThan(3000, $record->distance_meters);
    }

    #[DataProvider('endpoints')]
    public function test_import_preserves_file_coordinates_and_ownership_without_external_routing(bool $api, bool $track): void
    {
        $user = $this->signIn($api);
        $other = User::factory()->create();
        $response = $this->from('/sport-map')->post($this->endpoint($api, $track), [
            'gpx_file' => $this->upload(), 'sport_type' => 'running',
            'user_id' => $other->id, 'distance_meters' => 1,
            'waypoints' => [['latitude' => 0, 'longitude' => 0]],
            'track_points' => [['latitude' => 0, 'longitude' => 0]],
            'route_geometry' => ['type' => 'LineString', 'coordinates' => [[0, 0], [1, 1]]],
        ], $api ? ['Accept' => 'application/json'] : []);
        if ($api) {
            $response->assertCreated()->assertJsonPath('data.title', 'GPX Runde');
        } else {
            $response->assertRedirect('/sport-map')->assertSessionHas('success')->assertSessionHasNoErrors();
        }
        $record = $track ? SportRouteTrack::sole() : SportRoute::sole();
        $this->assertSame($user->id, $record->user_id);
        $this->assertNull($record->team_id);
        $points = $track ? $record->track_points : $record->waypoints;
        $this->assertCount(2, $points);
        $this->assertEquals(49.1, $points[0]['latitude']);
        $this->assertEquals(7.12, $points[1]['longitude']);
        $this->assertEquals(135, $points[1]['elevation_m']);
        $this->assertGreaterThan(1000, $record->distance_meters);
        if ($track) {
            $this->assertSame('completed', $record->status);
            $this->assertSame(600, $record->duration_seconds);
        } else {
            $this->assertSame('private', $record->visibility);
            $this->assertSame('gpx', $record->metrics['imported_from']);
            $this->assertEquals([[7.1, 49.1, 120], [7.12, 49.11, 135]], $record->route_geometry['coordinates']);
        }
        Http::assertNothingSent();
    }

    #[DataProvider('endpoints')]
    public function test_guest_import_is_rejected(bool $api, bool $track): void
    {
        $this->postJson($this->endpoint($api, $track))->assertUnauthorized();
        $this->assertDatabaseCount('sport_routes', 0);
        $this->assertDatabaseCount('sport_route_tracks', 0);
    }

    #[DataProvider('endpoints')]
    public function test_invalid_files_and_metadata_do_not_create_records(bool $api, bool $track): void
    {
        $this->signIn($api);
        $endpoint = $this->endpoint($api, $track);
        $this->postJson($endpoint)->assertUnprocessable()->assertJsonValidationErrors('gpx_file');
        foreach (['broken xml', '<root><trkpt lat="49" lon="7"/></root>', '<gpx/>', '<!DOCTYPE gpx [<!ENTITY x "content">]><gpx/>', str_replace('lat="49.1"', 'lat="invalid"', self::GPX)] as $xml) {
            $this->post($endpoint, ['gpx_file' => $this->upload($xml)], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('gpx_file');
        }
        $this->post($endpoint, ['gpx_file' => UploadedFile::fake()->createWithContent('route.txt', self::GPX)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('gpx_file');
        $this->post($endpoint, ['gpx_file' => UploadedFile::fake()->create('large.gpx', 5121, 'application/gpx+xml')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('gpx_file');
        $this->post($endpoint, ['gpx_file' => $this->upload(), 'sport_type' => 'not-a-sport'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('sport_type');
        $this->post($endpoint, ['gpx_file' => $this->upload(str_replace('lat="49.1"', 'lat="91"', self::GPX))], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors($track ? 'track_points.0.latitude' : 'waypoints.0.latitude');
        $this->assertDatabaseCount('sport_routes', 0);
        $this->assertDatabaseCount('sport_route_tracks', 0);
        Http::assertNothingSent();
    }

    #[DataProvider('endpoints')]
    public function test_team_import_requires_membership_and_preserves_valid_team_scope(bool $api, bool $track): void
    {
        $user = $this->signIn($api);
        $team = Team::factory()->create(['club_id' => Club::factory()->create()->id]);
        $payload = ['team_id' => $team->id, 'visibility' => 'team'];
        if ($track) {
            $payload['sport_route_id'] = SportRoute::create([
                'user_id' => $user->id, 'team_id' => $team->id, 'title' => 'Team route',
                'visibility' => 'team', 'status' => 'planned', 'waypoints' => [],
            ])->id;
        }
        $this->post($this->endpoint($api, $track), $payload + ['gpx_file' => $this->upload()], ['Accept' => 'application/json'])->assertForbidden();
        $team->users()->attach($user->id, ['role' => 'player']);
        $response = $this->post($this->endpoint($api, $track), $payload + ['gpx_file' => $this->upload()], ['Accept' => 'application/json']);
        $api ? $response->assertCreated() : $response->assertRedirect();
        $record = $track ? SportRouteTrack::sole() : SportRoute::sole();
        $this->assertSame($team->id, $record->team_id);
        $this->assertSame($user->id, $record->user_id);
    }

    public function test_track_import_cannot_attach_a_foreign_private_route_on_web_or_api(): void
    {
        $user = $this->signIn(true);
        $route = SportRoute::create(['user_id' => User::factory()->create()->id, 'title' => 'Private', 'visibility' => 'private', 'status' => 'planned', 'waypoints' => []]);
        foreach ([true, false] as $api) {
            $this->post($this->endpoint($api, true), ['sport_route_id' => $route->id, 'gpx_file' => $this->upload()], ['Accept' => 'application/json'])->assertNotFound();
        }
        $this->assertDatabaseCount('sport_route_tracks', 0);
        $route->update(['user_id' => $user->id]);
        $this->post($this->endpoint(true, true), ['sport_route_id' => $route->id, 'gpx_file' => $this->upload()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.sport_route_id', $route->id);
    }

    public function test_advertised_import_contract_and_web_names_resolve_to_validated_handlers(): void
    {
        $this->signIn(true);
        $contract = $this->getJson('/api/v1/sport-integrations')->assertOk()->json('data.gpx');
        foreach (['route_import_endpoint', 'track_import_endpoint'] as $key) {
            $this->postJson($contract[$key])->assertUnprocessable()->assertJsonValidationErrors('gpx_file');
        }
        foreach (['auth.sport-routes.import-gpx', 'auth.sport-tracks.import-gpx'] as $name) {
            $this->postJson(route($name))->assertUnprocessable()->assertJsonValidationErrors('gpx_file');
        }
    }

    public function test_real_xml_mime_detection_and_advertised_export_templates_work(): void
    {
        $this->signIn(true);
        $contract = $this->getJson('/api/v1/sport-integrations')->assertOk()->json('data.gpx');
        foreach ([false, true] as $track) {
            // Keep the backing temporary file alive while exercising Symfony's
            // actual MIME detection, rather than the fake file's declared MIME.
            $backingFile = UploadedFile::fake()->createWithContent('route.gpx', self::GPX);
            $file = new UploadedFile($backingFile->getPathname(), 'route.gpx', null, null, true);
            $response = $this->post($this->endpoint(true, $track), ['gpx_file' => $file], ['Accept' => 'application/json'])
                ->assertCreated();
            $template = $contract[$track ? 'track_export_template' : 'route_export_template'];
            $url = str_replace($track ? '{sportRouteTrack}' : '{sportRoute}', (string) $response->json('data.id'), $template);
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/gpx+xml; charset=UTF-8');
        }
        Http::assertNothingSent();
    }

    #[DataProvider('endpoints')]
    public function test_export_preserves_geometry_and_respects_object_visibility(bool $api, bool $track): void
    {
        $owner = $this->signIn(true);
        $this->post($this->endpoint(true, $track), ['gpx_file' => $this->upload(), 'title' => 'Runde & Strecke'], ['Accept' => 'application/json'])->assertCreated();
        $record = $track ? SportRouteTrack::sole() : SportRoute::sole();
        $name = ($api ? 'api.v1.' : 'auth.').($track ? 'sport-tracks.gpx' : 'sport-routes.gpx');
        $url = route($name, $record->id);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/gpx+xml; charset=UTF-8');
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        $xml = simplexml_load_string($response->getContent());
        $this->assertSame('gpx', $xml->getName());
        $this->assertSame('Runde & Strecke', (string) $xml->xpath('//*[local-name()="name"]')[0]);
        $points = $xml->xpath($track ? '//*[local-name()="trkpt"]' : '//*[local-name()="rtept"]');
        $this->assertCount(2, $points);
        $this->assertSame('49.1', (string) $points[0]['lat']);
        $this->assertSame('135', (string) $points[1]->ele);
        if ($track) {
            $this->assertSame('2026-11-01T10:10:00Z', (string) $points[1]->time);
        }

        $outsider = User::factory()->create();
        $this->actingAs($outsider);
        Sanctum::actingAs($outsider);
        $this->getJson($url)->assertNotFound();

        $team = Team::factory()->create(['club_id' => Club::factory()->create()->id]);
        $record->update($track ? ['team_id' => $team->id] : ['team_id' => $team->id, 'visibility' => 'team']);
        $this->getJson($url)->assertNotFound();
        $team->users()->attach($outsider->id, ['role' => 'player']);
        $this->get($url)->assertOk();
        $team->users()->detach($outsider->id);
        $this->getJson($url)->assertNotFound();
        if (! $track) {
            $record->update(['visibility' => 'public']);
            $this->get($url)->assertOk();
        }
        $this->actingAs($owner);
        Sanctum::actingAs($owner);
        $record->delete();
        $this->getJson($url)->assertNotFound();
        Http::assertNothingSent();
    }

    #[DataProvider('endpoints')]
    public function test_exports_require_authentication(bool $api, bool $track): void
    {
        $this->getJson(($api ? '/api/v1' : '').($track ? '/sport-tracks' : '/sport-routes').'/999/gpx')->assertUnauthorized();
    }

    #[DataProvider('endpoints')]
    public function test_import_enforces_existing_point_limits(bool $api, bool $track): void
    {
        $this->signIn($api);
        $xml = '<gpx><rte>'.str_repeat('<rtept lat="49.1" lon="7.1"/>', $track ? 5001 : 201).'</rte></gpx>';
        $this->post($this->endpoint($api, $track), ['gpx_file' => $this->upload($xml)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors($track ? 'track_points' : 'waypoints');
        $this->assertDatabaseCount('sport_routes', 0);
        $this->assertDatabaseCount('sport_route_tracks', 0);
    }
}
