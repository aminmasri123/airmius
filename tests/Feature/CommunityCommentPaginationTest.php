<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunityCommentPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_pages_cover_the_web_list_and_recheck_visibility_on_every_page(): void
    {
        [$author, $viewer] = User::factory()->count(2)->create()->all();
        $post = Post::factory()->create([
            'user_id' => $author->id,
            'visibility' => 'public',
            'moderation_status' => 'approved',
        ]);
        foreach (range(1, 52) as $number) {
            Comment::create([
                'post_id' => $post->id,
                'user_id' => $author->id,
                'content' => "Kommentar $number",
                'moderation_status' => $number === 25 ? 'reported' : 'approved',
            ]);
        }

        $web = $this->actingAs($viewer)->getJson(route('auth.comments.index', $post))
            ->assertOk()->assertJsonCount(51, 'comments')->json('comments');
        $url = "/api/v1/posts/$post->id/comments?per_page=20&page=";
        $ids = [];
        foreach ([1 => 20, 2 => 20, 3 => 11] as $page => $size) {
            $items = $this->getJson($url.$page)->assertOk()
                ->assertJsonPath('meta.current_page', $page)
                ->assertJsonPath('meta.last_page', 3)
                ->assertJsonCount($size, 'data')->json('data');
            array_push($ids, ...array_column($items, 'id'));
        }
        $this->assertSame(array_column($web, 'id'), $ids);
        $this->assertNotContains('Kommentar 25', array_column($web, 'content'));

        $post->update(['visibility' => 'friends']);
        $this->getJson($url.'3')->assertForbidden();
        $this->getJson(route('auth.comments.index', $post))->assertForbidden();
    }
}
