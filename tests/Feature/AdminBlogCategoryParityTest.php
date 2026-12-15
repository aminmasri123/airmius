<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class AdminBlogCategoryParityTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/editorial/categories';
    private const WEB = '/admin/blog-categories';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('blog.manage', 'web'));
        $this->actingAs($manager);
    }

    public function test_a_late_web_category_can_be_edited_on_mobile_with_the_same_limits(): void
    {
        for ($i = 1; $i <= 42; $i++) {
            BlogCategory::create(['name' => "QA $i", 'slug' => "qa-$i", 'sort_order' => 100 + $i]);
        }
        $data = ['name' => 'Spät 🥅', 'slug' => str_repeat('z', 140), 'sort_order' => 999999, 'is_active' => false];
        $this->post(self::WEB, $data)->assertRedirect()->assertSessionHasNoErrors();
        $category = BlogCategory::where('name', $data['name'])->sole();
        $last = (int) ceil(BlogCategory::count() / 20);
        $this->assertGreaterThan(2, $last);
        $this->get(self::WEB.'?page='.$last)->assertInertia(fn ($p) => $p
            ->where('categories.current_page', $last)
            ->where('categories.data', fn ($items) => $items->last()['id'] === $category->id));
        $this->getJson('/api/v1/editorial/posts')->assertJsonFragment(['slug' => $data['slug']]);
        $url = self::API.'/'.$category->id;
        $data['is_active'] = true;
        $this->putJson($url, $data)->assertOk()->assertJsonPath('data.is_active', true);
        $invalid = ['slug' => str_repeat('x', 141), 'sort_order' => 1000000] + $data;
        foreach ([$url, self::WEB.'/'.$category->id] as $path) {
            $this->putJson($path, $invalid)->assertUnprocessable()->assertJsonValidationErrors(['slug', 'sort_order']);
        }
        $this->actingAs(User::factory()->create());
        $this->putJson($url, $data)->assertForbidden();
        $this->get(self::WEB)->assertForbidden();
    }

    public function test_both_channels_respect_the_category_id_and_legacy_posts_without_an_id(): void
    {
        $other = BlogCategory::create(['name' => 'Andere', 'slug' => 'qa-other']);
        foreach ([self::API, self::WEB] as $i => $base) {
            $category = BlogCategory::create(['name' => "Namen $i", 'slug' => "qa-201-$i"]);
            $path = $base.'/'.$category->id;
            $linked = BlogPost::factory()->create(['category' => 'veraltet', 'blog_category_id' => $category->id]);
            $legacy = BlogPost::factory()->create(['category' => $category->name, 'blog_category_id' => null]);
            BlogPost::whereKey($legacy->id)->update(['blog_category_id' => null]);
            $foreign = BlogPost::factory()->create(['category' => $category->name, 'blog_category_id' => $other->id]);
            $data = ['name' => "Neu $i", 'slug' => $category->slug, 'sort_order' => 0, 'is_active' => true];
            $response = $this->putJson($path, $data);
            $i ? $response->assertRedirect() : $response->assertOk();
            $this->assertSame($data['name'], $linked->fresh()->category);
            $this->assertSame($data['name'], $legacy->fresh()->category);
            $this->assertSame($category->name, $foreign->fresh()->category);
            $linked->update(['category' => 'veraltet']);
            $response = $this->deleteJson($path);
            $i ? $response->assertSessionHasErrors('category') : $response->assertUnprocessable();
            $this->assertNotNull($category->fresh());
            if ($i) {
                $legacy->update(['category' => null]);
            } else {
                $linked->update(['blog_category_id' => $other->id]);
            }
            $response = $this->deleteJson($path);
            $i ? $response->assertSessionHasErrors('category') : $response->assertUnprocessable();
            $this->assertNotNull($category->fresh());
        }
    }
}
