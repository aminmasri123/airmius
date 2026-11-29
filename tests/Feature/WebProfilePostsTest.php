<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WebProfilePostsTest extends TestCase
{
    use RefreshDatabase;

    public function test_posts_tab_partial_reload_returns_only_visible_posts_of_the_profile(): void
    {
        $viewer = User::factory()->create();
        $author = User::factory()->create(['profile_visibility' => 'public']);
        $public = Post::factory()->create(['user_id' => $author->id, 'visibility' => 'public', 'moderation_status' => 'approved']);
        foreach (['private', 'friends', 'team', 'organization'] as $visibility) {
            Post::factory()->create(['user_id' => $author->id, 'visibility' => $visibility, 'moderation_status' => 'approved']);
        }
        foreach (['reported', 'flagged', 'removed'] as $status) {
            Post::factory()->create(['user_id' => $author->id, 'visibility' => 'public', 'moderation_status' => $status]);
        }
        Post::factory()->create(['user_id' => $viewer->id, 'visibility' => 'public', 'moderation_status' => 'approved']);

        $this->actingAs($viewer)->get(route('auth.users.show', $author))
            ->assertInertia(fn (Assert $page) => $page->where('activeTab', 'overview')->has('posts', 0));
        $this->get(route('auth.users.show', [$author, 'tab' => 'posts']), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => \Inertia\Inertia::getVersion(),
            'X-Inertia-Partial-Component' => 'Auth/Dashboard/Users/Profile',
            'X-Inertia-Partial-Data' => 'profileUser,posts,viewer,activeTab',
        ])->assertOk()->assertJsonPath('props.activeTab', 'posts')
            ->assertJsonCount(1, 'props.posts')->assertJsonPath('props.posts.0.id', $public->id);
    }
}
