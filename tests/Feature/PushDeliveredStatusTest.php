<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushDeliveredStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_tray_checks_only_the_requested_ids_without_reading_or_disclosing_other_accounts(): void
    {
        Http::preventStrayRequests();
        [$a, $b] = User::factory()->count(2)->create();
        $create = fn (User $actor, string $type) => $actor->appNotifications()->create([
            'type' => $type, 'data' => ['title' => 'Private'], 'read' => false,
        ])->id;
        $first = $create($a, 'system');
        $chat = $create($a, 'chat.message');
        $other = $create($b, 'system');
        $last = $create($a, 'system');
        $this->actingAs($a);
        $url = '/api/v1/notifications?'.http_build_query([
            'actor_id' => $a->id, 'delivered_ids' => [$first, $chat, $other, $last, 999999],
        ]);
        $response = $this->getJson($url)->assertOk()
            ->assertExactJson(['data' => [
                'actor_id' => $a->id, 'checked_count' => 5, 'remove_ids' => [$other, 999999],
            ]]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->getJson('/api/v1/notifications?per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $last);
        $this->postJson("/api/v1/notifications/{$first}/read")->assertOk();
        $this->getJson($url)->assertOk()->assertExactJson(['data' => [
            'actor_id' => $a->id, 'checked_count' => 5, 'remove_ids' => [$first, $other, 999999],
        ]]);
        $this->assertSame(2, $a->appNotifications()->where('read', false)->count());
        $this->assertSame(1, $b->appNotifications()->where('read', false)->count());
        $this->actingAs($b)->getJson($url)->assertForbidden();
    }

    public function test_tray_requires_an_actor_and_a_bounded_list_of_unique_positive_ids(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $this->getJson('/api/v1/notifications?delivered_ids[]=1')->assertUnprocessable();
        foreach (['bad', [0], [1, 1], ['bad'], [1 => 2], range(1, 101)] as $ids) {
            $this->getJson('/api/v1/notifications?'.http_build_query([
                'actor_id' => $actor->id, 'delivered_ids' => $ids,
            ]))->assertUnprocessable();
        }
        $this->getJson('/api/v1/notifications?'.http_build_query([
            'actor_id' => $actor->id, 'delivered_ids' => range(1, 100),
        ]))->assertOk()->assertJsonCount(100, 'data.remove_ids');
    }
}
