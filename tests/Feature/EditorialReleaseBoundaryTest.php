<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\GamificationRule;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class EditorialReleaseBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function editor(bool $publisher = false): User
    {
        $editor = User::factory()->create();
        foreach (['blog.view', 'blog.create', 'blog.update', ...($publisher ? ['blog.publish', 'blog.manage', 'system.manage'] : [])] as $permission) {
            $editor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $editor;
    }

    public function test_editor_without_release_permission_cannot_withdraw_a_public_or_scheduled_version(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor);
        foreach (['web', 'api'] as $entry) {
            foreach ([now()->subMinute(), now()->addDay()] as $when) {
                $post = BlogPost::factory()->published()->create(['published_at' => $when, 'slug' => 'published-'.$entry.'-'.$when->timestamp]);
                $url = $entry === 'web' ? route('blogs.update', $post) : '/api/v1/editorial/posts/'.$post->id;
                $this->putJson($url, ['title' => 'Changed', 'slug' => $post->slug, 'content' => 'Text', 'status' => 'review'])
                    ->assertForbidden();
                $this->assertSame('published', $post->fresh()->status);
                $this->assertSame($post->title, $post->fresh()->title);
                $this->assertSame(0, $post->revisions()->count());
            }
        }
        $this->assertDatabaseCount('blog_post_revisions', 0);
    }

    public function test_preview_links_stay_in_the_editor_when_a_translation_is_still_a_draft(): void
    {
        $de = BlogPost::factory()->published()->create(['published_at' => now()->subMinute()]);
        $en = BlogPost::factory()->create(['translation_group' => $de->translation_group, 'content_locale' => 'en', 'status' => 'draft']);
        $this->get(route('guest.blog.show', $de->slug))->assertOk()->assertDontSee($en->slug);
        $this->get(route('guest.blog.show', $en->slug))->assertNotFound();
        $this->actingAs($this->editor())->get(route('blogs.preview', $de))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('isPreview', true)
                ->where('translations.1.url', route('blogs.preview', $en)));
    }

    public function test_empty_translation_source_does_not_block_edits_but_relinking_is_rejected(): void
    {
        $this->actingAs($this->editor());
        $source = BlogPost::factory()->create(['status' => 'draft']);
        foreach (['web', 'api'] as $entry) {
            $post = BlogPost::factory()->create(['status' => 'draft']);
            $url = $entry === 'web' ? route('blogs.update', $post) : '/api/v1/editorial/posts/'.$post->id;
            $payload = ['title' => 'Updated', 'slug' => 'updated-'.$entry, 'content' => 'Content', 'status' => 'review'];
            $result = $this->putJson($url, $payload + ['translation_of_id' => '']);
            $entry === 'web' ? $result->assertRedirect() : $result->assertOk();
            $this->assertSame('review', $post->fresh()->status);
            $this->putJson($url, $payload + ['translation_of_id' => $source->id])
                ->assertUnprocessable()->assertJsonValidationErrors('translation_of_id');
            $this->assertSame($post->translation_group, $post->fresh()->translation_group);
            $this->assertSame(1, $post->revisions()->count());
        }
    }

    public function test_web_rejects_empty_rich_text_and_accepts_an_omitted_slug(): void
    {
        $this->actingAs($this->editor());
        $payload = ['title' => 'Interne Notiz', 'status' => 'draft'];
        $this->postJson(route('blogs.store'), $payload + ['slug' => null, 'content' => '<p><br></p>'])
            ->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->post(route('blogs.store'), $payload + ['content' => '<p>Beispiel</p>'])->assertRedirect();
        $this->assertDatabaseHas('blog_posts', ['slug' => 'interne-notiz']);
    }

    public function test_partial_media_updates_preserve_other_sources_and_unchanged_login_images(): void
    {
        $this->actingAs($this->editor(true));
        Setting::setValue('login_visual_slider', '["/img/first.png"]');
        Setting::setValue('marketplace_visual_side_banner', '/img/side.png');
        $this->postJson('/api/v1/admin/media-guidelines/visuals', [
            'sources' => ['marketplace_hero_banner' => '/img/hero.png'],
        ])->assertOk();
        $this->assertSame('/img/side.png', Setting::valueFor('marketplace_visual_side_banner'));
        $this->assertSame('["/img/first.png"]', Setting::valueFor('login_visual_slider'));
        $this->postJson(route('admin.media-guidelines.visuals.update'), [
            'sources' => ['marketplace_hero_banner' => '/img/second.png'],
            'uploads' => ['marketplace_side_banner' => UploadedFile::fake()->create('bad.txt', 2, 'text/plain')],
        ])->assertUnprocessable();
        $this->assertSame('/img/hero.png', Setting::valueFor('marketplace_visual_hero_banner'));
        $this->actingAs($this->editor())->postJson(route('admin.media-guidelines.visuals.update'), [
            'sources' => ['marketplace_hero_banner' => '/img/denied.png'],
        ])->assertForbidden();
        $this->assertSame('/img/hero.png', Setting::valueFor('marketplace_visual_hero_banner'));
    }

    public function test_withdrawal_updates_warm_rss_and_sitemap_before_the_next_guest_request(): void
    {
        $rss = route('guest.blog.rss');
        $sitemap = route('sitemap');
        $urls = [$rss, $rss.'?locale=en', $sitemap];
        BlogPost::factory()->published()->create(['slug' => 'older-feed-entry', 'published_at' => now()->subDay()]);
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertDontSee('withdrawn-feed-entry');
        }
        $post = BlogPost::factory()->published()->create([
            'title' => 'Freigabe im Test', 'slug' => 'withdrawn-feed-entry', 'published_at' => now()->subMinute(),
        ]);
        foreach ($urls as $url) {
            $published = $this->get($url)->assertOk()->assertSee($post->slug);
            $etags[$url] = $published->headers->get('ETag');
            $modified[$url] = $published->headers->get('Last-Modified');
        }
        $this->actingAs($this->editor(true))->putJson('/api/v1/editorial/posts/'.$post->id, [
            'title' => $post->title, 'slug' => $post->slug, 'content' => 'Retrieved from review', 'status' => 'archived',
        ])->assertOk();
        $this->assertNull($post->fresh()->published_by);
        $this->assertNull($post->fresh()->published_at);
        auth('web')->logout();
        auth()->forgetGuards();
        auth()->shouldUse('web');
        foreach ($urls as $url) {
            $fresh = $this->get($url, ['If-None-Match' => $etags[$url]])->assertOk()->assertDontSee($post->slug);
            $this->assertTrue($fresh->headers->hasCacheControlDirective('no-cache'));
            $this->assertTrue($fresh->headers->hasCacheControlDirective('must-revalidate'));
            $newEtag = $fresh->headers->get('ETag');
            $this->assertNotEmpty($newEtag);
            $this->assertNotSame($etags[$url], $newEtag);
            $this->get($url, ['If-None-Match' => $newEtag])->assertNotModified();
            if ($url !== $sitemap) {
                $this->assertNotEmpty($modified[$url]);
                $this->get($url, ['If-Modified-Since' => $modified[$url]])->assertOk()->assertDontSee($post->slug);
            }
        }
    }

    public function test_invalid_rule_in_a_batch_does_not_save_other_changes(): void
    {
        $rules = [];
        foreach (['A', 'B'] as $key) {
            $rules[] = GamificationRule::create([
                'key' => 'qa_'.$key, 'actor_type' => 'sportler', 'category' => 'test',
                'label' => $key, 'xp_amount' => 3, 'daily_limit' => 2, 'trust_delta' => 1,
                'is_penalty' => false, 'is_active' => true,
            ])->toArray();
        }
        $rules[0]['is_active'] = false;
        $rules[1]['actor_type'] = 'trainer';
        $this->actingAs($this->editor(true))->putJson(route('gamification-rules.update'), ['rules' => $rules])
            ->assertUnprocessable();
        $this->assertDatabaseHas('gamification_rules', ['key' => 'qa_A', 'is_active' => true]);
    }
}
