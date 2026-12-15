<?php

namespace Tests\Feature;

use App\Models\AccountWarning;
use App\Models\ModerationFlag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class AdminMemberWarningsTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_member_views_reach_the_oldest_warning_and_filter_before_pagination(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        $reader = User::factory()->create();
        $reader->givePermissionTo(Permission::findOrCreate('users.view', 'web'));
        $this->actingAs($reader);
        $member = User::factory()->create(['email' => 'late-warning@airmius.test']);
        $post = Post::factory()->create(['user_id' => $member->id]);
        $this->freezeTime();
        foreach (range(0, 100) as $i) {
            $flag = ModerationFlag::create([
                'flaggable_type' => Post::class, 'flaggable_id' => $post->id, 'user_id' => $member->id,
                'status' => 'open', 'severity' => 'high', 'categories' => [$i ? 'general' : 'older'],
            ]);
            $warning = AccountWarning::create([
                'user_id' => $i ? $reader->id : $member->id, 'moderation_flag_id' => $flag->id,
                'severity' => 'high', 'points' => 3, 'reason' => $i ? 'Aktuell' : 'Spät 🏀',
            ]);
            $oldest ??= $warning->id;
        }
        foreach (['/admin/members', '/admin/users'] as $path) {
            $this->get($path.'?tab=warnings&warnings_page=5')->assertOk()->assertInertia(fn ($p) => $p
                ->where('warningsMeta.total', 101)->where('warningsMeta.current_page', 5)
                ->where('warningCategories', ['general', 'older'])->has('warnings', 1)->where('warnings.0.id', $oldest));
            $this->get($path.'?tab=warnings&warnings_category=older&warnings_page=5')->assertInertia(fn ($p) => $p
                ->where('warningsMeta.total', 1)->where('warningsMeta.current_page', 1)->where('warnings.0.id', $oldest));
        }
        $api = '/api/v1/admin/members';
        $this->getJson($api)->assertOk()->assertJsonCount(100, 'data.warnings');
        $this->getJson($api.'?warnings_page=1')->assertOk()->assertJsonCount(25, 'data.warnings')
            ->assertJsonPath('data.warningCategories', ['general', 'older']);
        foreach (['', '&warnings_q=late-warning', '&warnings_q=Sp%C3%A4t', '&warnings_category=older'] as $filter) {
            $this->getJson($api.'?warnings_page=5'.$filter)->assertOk()->assertJsonPath('data.warnings.0.id', $oldest)
                ->assertJsonPath('data.warningsMeta.current_page', $filter === '' ? 5 : 1);
        }
        $this->getJson($api.'?warnings_page=2&warnings_q=late-warning&warnings_category=general')
            ->assertJsonCount(0, 'data.warnings')->assertJsonPath('data.warningsMeta.total', 0);
        $this->getJson($api.'?warnings_page=0')->assertUnprocessable();
        $this->actingAs($member);
        $this->getJson($api.'?warnings_page=5')->assertForbidden();
        $this->get('/admin/members?tab=warnings')->assertForbidden();
    }
}
