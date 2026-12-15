<?php

namespace Tests\Fixtures;

use App\Models\AccountWarning;
use App\Models\ModerationFlag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

final class AdminMemberNavigationSamples
{
    public static function create(string $key): array
    {
        if (! app()->environment(['testing', 'browser-qa']) || DB::connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException('Expected an isolated SQLite test environment.');
        }
        $actor = User::factory()->create(['email' => "qa-review-$key@airmius.test", 'language' => 'de']);
        foreach (['users.view', 'users.edit', 'system.manage'] as $permission) {
            $actor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        foreach (range(0, 25) as $i) {
            $entry = User::factory()->create([
                'name' => sprintf('QA %s %02d', $key, $i), 'email' => "case-$key-$i@airmius.test",
                'first_name' => null, 'last_name' => null, 'birth_date' => '1990-01-01',
                'account_status' => 'active', 'profile_visibility' => 'private',
                'last_login_at' => now()->subMonths(14)->subDays($i),
            ]);
            $target ??= $entry;
        }
        $post = Post::factory()->create(['user_id' => $target->id]);
        $flag = ModerationFlag::create([
            'flaggable_type' => Post::class, 'flaggable_id' => $post->id, 'user_id' => $target->id,
            'status' => 'open', 'severity' => 'high', 'categories' => ["sample-$key"],
        ]);
        foreach (range(0, 100) as $i) {
            AccountWarning::create([
                'user_id' => $i ? $entry->id : $target->id, 'moderation_flag_id' => $flag->id,
                'severity' => 'high', 'points' => 3, 'reason' => "Hinweis $key ".($i ?: 'Spät 🏀'),
            ]);
        }

        return compact('actor', 'target', 'key');
    }
}
