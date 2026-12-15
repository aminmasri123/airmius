<?php

namespace Tests\Feature;

use Database\Seeders\ClubsTeamsUsersSeeder;
use Database\Seeders\FeedChatSeeder;
use Database\Seeders\MarketplaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederEnvironmentTest extends TestCase
{
    public function test_demo_seeders_skip_non_local_environments(): void
    {
        $env = $this->app['env'];
        try {
            DB::enableQueryLog();
            foreach (['staging', 'production'] as $name) {
                $this->app['env'] = $name;
                foreach ([ClubsTeamsUsersSeeder::class, FeedChatSeeder::class, MarketplaceDemoSeeder::class] as $class) {
                    (new $class)->run();
                }
            }
            $this->assertSame([], DB::getQueryLog());
        } finally {
            $this->app['env'] = $env;
            DB::disableQueryLog();
        }
    }
}
