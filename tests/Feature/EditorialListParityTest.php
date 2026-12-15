<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class EditorialListParityTest extends TestCase
{
    use RefreshDatabase;

    private function editor(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('blog.view', 'web'));
        $user->givePermissionTo(Permission::findOrCreate('blog.update', 'web'));

        return $user;
    }

    public function test_zero_is_a_search_term_in_both_editors(): void
    {
        $this->actingAs($this->editor());
        foreach (['0 Punkte', 'Drei Punkte'] as $title) {
            BlogPost::factory()->create([
                'title' => $title, 'excerpt' => 'Spielbericht', 'category' => 'Sport',
                'blog_category_id' => null, 'status' => 'draft', 'content_locale' => 'de',
            ]);
        }
        $this->get('/admin/blogs?search=0&content_locale=de&status=draft')->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters.search', '0')
                ->where('posts.total', 1)->where('posts.data.0.title', '0 Punkte'));
        $this->getJson('/api/v1/editorial/posts?q=0&content_locale=de&status=draft')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', '0 Punkte');
    }

    public function test_older_draft_changes_status_and_both_clients_recover_the_last_available_page(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor);
        $fields = [
            'title' => 'Équipe locale', 'status' => 'draft', 'author_id' => $editor->id,
            'content_locale' => 'fr', 'excerpt' => 'Notre histoire', 'content' => '<p>La saison commence.</p>',
        ];
        $oldest = BlogPost::factory()->create($fields);
        BlogPost::factory()->count(60)->create($fields);
        foreach ([['content_locale' => 'de'], ['status' => 'review'], ['title' => 'Autre texte']] as $change) {
            BlogPost::factory()->create(array_replace($fields, $change));
        }
        $web = '/admin/blogs?search=locale&content_locale=fr&status=draft&page=6';
        $api = '/api/v1/editorial/posts?q=locale&content_locale=fr&status=draft&page=3';
        $this->get($web)->assertOk()->assertInertia(fn ($page) => $page->where('posts.total', 61)
            ->where('posts.current_page', 6)->where('posts.data.0.id', $oldest->id));
        $this->getJson($api)->assertOk()->assertJsonPath('meta.total', 61)->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('data.0.id', $oldest->id)->assertJsonPath('can.publish', false);
        $this->putJson('/api/v1/editorial/posts/'.$oldest->id, [
            'title' => 'Équipe locale révisée', 'status' => 'review', 'content_locale' => 'fr',
            'content' => $oldest->content, 'content_format' => 'html',
        ])->assertOk()->assertJsonPath('data.status', 'review');
        $this->get($web)->assertOk()->assertInertia(fn ($page) => $page->where('posts.total', 60)
            ->where('posts.current_page', 5)->has('posts.data', 12));
        $this->getJson($api)->assertOk()->assertJsonPath('meta.total', 60)
            ->assertJsonPath('meta.current_page', 2)->assertJsonCount(30, 'data');
        $this->get('/admin/blogs?search=locale&content_locale=fr&status=review')->assertOk()
            ->assertInertia(fn ($page) => $page->where('posts.total', 2)->has('posts.data', 2));
        $this->assertSame(1, $oldest->revisions()->count());
        $this->actingAs(User::factory()->create());
        $this->get($web)->assertForbidden();
        $this->getJson($api)->assertForbidden();
        $this->putJson('/api/v1/editorial/posts/'.$oldest->id, ['status' => 'draft'])->assertForbidden();
        $this->putJson('/admin/blogs/'.$oldest->id, ['status' => 'draft'])->assertForbidden();
        $this->assertSame('review', $oldest->fresh()->status);
    }
}
