<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostPublicationLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_and_web_share_five_publications_in_a_rolling_day(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(23));
        $user = User::factory()->create();
        $this->actingAs($user);
        $data = ['content' => 'Training heute', 'visibility' => 'public', 'post_type' => 'normal', 'content_origin' => 'self'];

        for ($i = 0; $i < 5; $i++) {
            if ($i % 2 === 0) {
                $this->postJson('/api/v1/feed', $data)->assertCreated();
            } else {
                $this->post(route('auth.posts.store'), $data)->assertSessionHasNoErrors();
            }
        }
        $this->assertDatabaseCount('post_publications', 5);
        $this->postJson('/api/v1/feed', $data)->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->post(route('auth.posts.store'), $data)->assertSessionHasErrors('content');

        // Editing and removing posts cannot reset the publication quota.
        $post = Post::where('user_id', $user->id)->firstOrFail();
        $this->putJson('/api/v1/posts/'.$post->id, $data + ['sport_skill_ids' => []])->assertSuccessful();
        $this->deleteJson('/api/v1/posts/'.$post->id)->assertSuccessful();
        $this->postJson('/api/v1/feed', $data)->assertUnprocessable();
        $this->travel(2)->hours();
        $this->postJson('/api/v1/feed', $data)->assertUnprocessable();

        $this->actingAs(User::factory()->create());
        $this->postJson('/api/v1/feed', $data)->assertCreated();
        $this->actingAs($user);
        $this->travel(22)->hours();
        $this->postJson('/api/v1/feed', $data)->assertCreated();
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('post_publications')->where('user_id', $user->id)->count());
    }
}
