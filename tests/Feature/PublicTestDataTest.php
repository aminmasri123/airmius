<?php

namespace Tests\Feature;

use Database\Seeders\ClubsTeamsUsersSeeder;
use Database\Seeders\FeedChatSeeder;
use Database\Seeders\MarketplaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicTestDataTest extends TestCase
{
    public function test_demo_seeders_skip_non_local_environments(): void
    {
        $this->app['env'] = 'staging';
        try {
            DB::enableQueryLog();
            foreach ([ClubsTeamsUsersSeeder::class, FeedChatSeeder::class, MarketplaceDemoSeeder::class] as $class) {
                (new $class)->run();
            }
            $this->assertSame([], DB::getQueryLog());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_only_reviewed_unchanged_matches_are_hidden_atomically(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('CREATE TABLE clubs (id INTEGER, name TEXT, is_listed INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE events (id INTEGER, title TEXT, visibility TEXT, status TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE blog_posts (id INTEGER, title TEXT, status TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE marketplace_products (id INTEGER, user_id INTEGER, club_id INTEGER, learning_course_id INTEGER, title TEXT, category TEXT, price_cents INTEGER, description TEXT, status TEXT, updated_at TEXT)');
        DB::statement("INSERT INTO clubs VALUES (26,'Verein Test',1,NULL),(27,'Teststadt',1,NULL),(28,'Verein Test',1,NULL)");
        DB::statement("INSERT INTO events VALUES (147,'T25-15 testserie','public','scheduled',NULL)");
        DB::statement("INSERT INTO blog_posts VALUES (3,'Test 33-10 Artikel löschen Sport treiben','published',NULL)");
        $footballProduct = null;
        foreach (MarketplaceDemoSeeder::products() as $title => $attributes) {
            if (str_starts_with($title, 'Fußball ')) {
                $footballProduct = [$title, $attributes];
                break;
            }
        }
        $this->assertNotNull($footballProduct);
        [$title, $attributes] = $footballProduct;
        $data = array_intersect_key($attributes, array_flip(['category','price_cents','description','status']));
        foreach ([1 => null, 2 => 55] as $id => $owner) {
            DB::table('marketplace_products')->insert($data + ['id' => $id, 'title' => str_replace('ß', 'ss', $title), 'user_id' => $owner]);
        }
        $command = 'airmius:hide-public-test-data';
        $this->artisan($command)->expectsOutput('Preview: 4. No changes made.')->assertSuccessful();
        $this->artisan($command, ['--apply' => ['clubs/26', 'clubs/27']])->assertFailed();
        $this->assertSame(3, DB::table('clubs')->where('is_listed', true)->count());
        $this->artisan($command, ['--apply' => ['clubs/26', 'events/147', 'blog_posts/3', 'marketplace_products/1']])->assertSuccessful();
        $this->assertSame([27,28], DB::table('clubs')->where('is_listed', true)->orderBy('id')->pluck('id')->all());
        $this->assertSame('private', DB::table('events')->value('visibility'));
        $this->assertSame('draft', DB::table('blog_posts')->value('status'));
        $this->assertSame(['draft','published'], DB::table('marketplace_products')->orderBy('id')->pluck('status')->all());
        $this->artisan($command)->expectsOutput('Preview: 0. No changes made.')->assertSuccessful();
    }
}
