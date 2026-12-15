<?php

namespace Tests\Feature;

use App\Models\AccountWarning;
use App\Models\ContentReport;
use App\Models\ModerationFlag;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class ModerationListsParityTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/platform';

    private const WEB = '/admin/moderation';

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->freezeTime();
        $this->actor = User::factory()->create();
        $this->actor->givePermissionTo(Permission::findOrCreate('moderation.manage', 'web'));
    }

    private function cases(): array
    {
        $post = Post::factory()->create(['user_id' => User::factory()->create()->id]);
        foreach (range(0, 54) as $i) {
            $flag = ModerationFlag::create([
                'flaggable_type' => Post::class, 'flaggable_id' => $post->id, 'user_id' => $post->user_id,
                'status' => 'open', 'severity' => $i === 52 ? 'low' : 'high',
                'categories' => [$i === 53 ? 'other' : 'older'],
            ]);
            $report = ContentReport::create([
                'reportable_type' => Post::class, 'reportable_id' => $post->id,
                'reporter_id' => $this->actor->id, 'reason' => 'spam', 'status' => $i === 52 ? 'open' : 'dismissed',
                'appeal_status' => $i === 53 ? 'accepted' : 'pending',
                'appeal_reason' => "Appeal {$i}",
            ]);
            $warning = AccountWarning::create([
                'user_id' => $post->user_id, 'moderation_flag_id' => $flag->id, 'points' => 3,
                'reason' => $i === 54 ? 'Other' : str_repeat('Q', 255),
                'severity' => $i === 52 ? 'low' : 'high',
            ]);
            $first ??= [$flag, $report, $warning];
        }

        return $first;
    }

    private function both(array $query): array
    {
        $params = '?'.http_build_query($query);
        $web = $this->actingAs($this->actor, 'web')->get(self::WEB.$params)
            ->assertOk()->viewData('page')['props'];
        Sanctum::actingAs($this->actor);
        $api = $this->getJson(self::API.$params)->assertOk()->json('data.moderation');
        foreach (['flags', 'reports', 'warnings'] as $list) {
            $this->assertSame(array_column($api[$list], 'id'), array_column($web[$list], 'id'), $list);
            foreach (['total', 'current_page', 'last_page'] as $field) {
                $this->assertSame($api[$list.'_meta'][$field], $web['pagination'][$list][$field], "$list $field");
            }
        }

        return $web;
    }

    public function test_combined_filters_return_identical_ids_including_last_page_and_empty_results(): void
    {
        [$flag, $report, $warning] = $this->cases();
        $query = [
            'flags_status' => 'open', 'flags_severity' => 'high', 'flags_category' => 'older',
            'reports_status' => 'dismissed', 'reports_appeal' => 'pending',
            'warnings_severity' => 'high', 'warnings_category' => 'older', 'warnings_q' => str_repeat('Q', 255),
        ];
        $first = $this->both($query);
        $this->assertSame(['older', 'other'], $first['flagCategories']);
        $this->assertSame(52, $first['pagination']['warnings']['total']);
        $end = $this->both($query + ['flags_page' => 3, 'reports_page' => 3, 'warnings_page' => 3]);
        foreach (['flags' => $flag, 'reports' => $report, 'warnings' => $warning] as $list => $row) {
            $this->assertSame($row->id, collect($end[$list])->last()['id']);
        }
        $this->assertSame($flag->id, collect($end['warnings'])->last()['flag']['id']);
        $this->assertSame(55, $end['warningSummary']['open_flags']);
        $this->assertSame(55, $end['warningSummary']['warnings_90_days']);
        $empty = $this->both([
            'flags_category' => 'missing', 'warnings_category' => 'missing', 'reports_appeal' => 'rejected',
            'flags_page' => 2, 'reports_page' => 2, 'warnings_page' => 2,
        ]);
        foreach (['flags', 'reports', 'warnings'] as $list) {
            $this->assertEmpty($empty[$list]);
        }
        $this->both(['flags_status' => 'all', 'reports_status' => 'all', 'warnings_severity' => 'all']);
        $this->actingAs($this->actor, 'web')->get(self::WEB.'?warnings_search=Other')
            ->assertOk()->assertInertia(fn ($page) => $page->where('pagination.warnings.total', 1));
    }

    public function test_web_and_mobile_decisions_affect_the_same_late_cases(): void
    {
        [$flag, $report] = $this->cases();
        $reason = 'QA Kontext und Sachverhalt geprüft.';
        $this->actingAs($this->actor, 'web')->put(self::WEB."/flags/{$flag->id}", [
            'status' => 'dismissed', 'decision_reason' => $reason,
        ])->assertRedirect();
        Sanctum::actingAs($this->actor);
        $this->getJson(self::API.'?flags_status=dismissed')->assertOk()
            ->assertJsonPath('data.moderation.flags.0.id', $flag->id)
            ->assertJsonPath('data.moderation.flags.0.decision_reason', $reason);
        $appeal = self::API."/moderation/reports/{$report->id}/appeal";
        $this->patchJson($appeal, ['appeal_status' => 'accepted', 'appeal_decision' => 'short'])->assertUnprocessable();
        $this->patchJson($appeal, ['appeal_status' => 'accepted', 'appeal_decision' => $reason])->assertOk();
        $this->patchJson($appeal, ['appeal_status' => 'rejected', 'appeal_decision' => $reason])->assertUnprocessable();
        $web = $this->both(['reports_status' => 'open', 'reports_appeal' => 'accepted']);
        $this->assertCount(1, $web['reports']);
        $this->assertSame($report->id, $web['reports'][0]['id']);
        $this->assertSame($reason, $web['reports'][0]['appeal_decision']);
        $this->actingAs($this->actor, 'web')->put(self::WEB."/reports/{$report->id}", [
            'status' => 'actioned', 'decision_reason' => $reason,
        ])->assertRedirect();
        $this->both(['reports_status' => 'actioned', 'reports_appeal' => 'accepted']);
        $this->assertSame('actioned', $report->fresh()->status);
    }

    public function test_validation_and_permission_checks_apply_before_exposing_cases(): void
    {
        $bad = ['flags_category' => ['x'], 'flags_severity' => 'invalid',
            'reports_appeal' => 'unknown', 'warnings_severity' => 'critical', 'warnings_q' => str_repeat('Q', 256)];
        $this->actingAs($this->actor, 'web')->getJson(self::WEB.'?'.http_build_query($bad))
            ->assertUnprocessable()->assertJsonValidationErrors(array_keys($bad));
        Sanctum::actingAs($this->actor);
        $this->getJson(self::API.'?'.http_build_query($bad))->assertUnprocessable()->assertJsonValidationErrors(array_keys($bad));
        [$flag, $report] = $this->cases();
        $visitor = User::factory()->create();
        // Both route groups use auth:sanctum. Drop the mocked API guard before a fresh web login.
        auth()->forgetGuards();
        $this->actingAs($visitor, 'web')->get(self::WEB.'?reports_appeal=pending')->assertForbidden();
        $this->putJson(self::WEB."/flags/{$flag->id}", ['status' => 'actioned'])->assertForbidden();
        Sanctum::actingAs($visitor);
        $this->getJson(self::API.'?warnings_severity=high')->assertForbidden();
        $this->patchJson(self::API."/moderation/reports/{$report->id}/appeal", [
            'appeal_status' => 'accepted', 'appeal_decision' => 'Invalid actor',
        ])->assertForbidden();
        $this->assertSame('pending', $report->fresh()->appeal_status);
        $this->assertSame('open', $flag->fresh()->status);
    }
}
