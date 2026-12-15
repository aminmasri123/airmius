<?php

namespace Tests\Feature;

use App\Models\ModerationFlag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommunityMediaRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_reports_are_prioritized_and_cannot_target_another_users_private_post(): void
    {
        $author = User::factory()->create();
        $reporter = User::factory()->create();
        foreach (['sexual' => route('auth.reports.store'), 'violence' => '/api/v1/reports'] as $reason => $url) {
            if ($reason === 'sexual') {
                $this->actingAs($reporter);
            } else {
                Sanctum::actingAs($reporter);
            }
            $post = Post::factory()->create([
                'user_id' => $author->id,
                'moderation_status' => 'approved',
                'visibility' => 'private',
                'content' => 'Training',
            ]);
            $report = ['type' => 'post', 'id' => $post->id, 'reason' => $reason];
            $this->postJson($url, $report)->assertForbidden();
            $this->assertSame('approved', $post->fresh()->moderation_status);
            $post->update(['visibility' => 'public']);
            $this->postJson($url, $report)->assertCreated()->assertJsonPath('data.reason', $reason);
            $flag = ModerationFlag::where('flaggable_type', Post::class)->where('flaggable_id', $post->id)->sole();
            $this->assertSame('high', $flag->severity);
            $this->assertSame([$reason], $flag->categories);
            $this->assertFalse($reporter->can('view', $post->fresh()));
        }
    }
}
