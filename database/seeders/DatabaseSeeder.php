<?php

namespace Database\Seeders;

use Database\Seeders\ClubsTeamsUsersSeeder;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        /* User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]); */


        $this->call([
              SportsSeeder::class,
              SportSkillSeeder::class,
              GamificationRuleSeeder::class,
              GamificationBadgeSeeder::class,
              RolesPermissionsSeeder::class,
              ClubsTeamsUsersSeeder::class,
              GlobalTrainingExerciseSeeder::class,
              FeedChatSeeder::class,
              MarketplaceDemoSeeder::class,
        ]);
}
}
