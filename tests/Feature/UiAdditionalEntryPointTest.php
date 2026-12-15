<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubMemberRemoval;
use App\Models\ContentReport;
use App\Models\Friendship;
use App\Models\MarketplaceProduct;
use App\Models\Post;
use App\Models\User;
use App\Models\UserRoleApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class UiAdditionalEntryPointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
    }

    public function test_removal_notice_is_only_visible_to_the_affected_member(): void
    {
        [$owner, $member] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $notice = ClubMemberRemoval::create([
            'club_id' => $club->id, 'user_id' => $member->id, 'status' => 'pending',
            'reason' => 'Mitgliedschaft prüfen', 'expires_at' => now()->addWeek(),
        ]);
        $path = '/member-removals/'.$notice->id;
        $this->actingAs($owner)->get($path)->assertNotFound();
        $this->actingAs($member)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/ClubMemberships/Removal')
            ->where('removal.id', $notice->id)->where('removal.club_name', $club->name)
            ->where('removal.status', 'pending')->where('removal.reason', $notice->reason));
    }

    public function test_cart_redirects_guests_and_opens_for_the_current_buyer(): void
    {
        $this->get('/card')->assertRedirect();
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->get('/cart')->assertRedirect(route('auth.commerce.cart.index'));
        $this->get('/card')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Commerce/Cart')
            ->where('authUser.id', $buyer->id)->has('cart.items', 0));
    }

    public function test_logistics_opens_for_the_product_owner_and_excludes_another_seller(): void
    {
        [$owner, $other] = User::factory()->count(2)->create();
        $product = MarketplaceProduct::create(['user_id' => $owner->id, 'title' => 'QA Trikot', 'status' => 'draft']);
        MarketplaceProduct::create(['user_id' => $other->id, 'title' => 'QA Socken', 'status' => 'draft']);
        $path = '/commerce/my-products/'.$product->id.'/logistics';
        $this->actingAs($other)->get($path)->assertForbidden();
        $this->actingAs($owner)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Commerce/Logistics')
            ->where('product.id', $product->id)->where('product.title', $product->title)
            ->has('shipments', 0)->has('warehouses', 0));
    }

    public function test_friends_are_scoped_to_the_signed_in_account(): void
    {
        $this->get('/friends')->assertRedirect();
        [$viewer, $friend, $other] = User::factory()->count(3)->create();
        Friendship::create(['user_id' => $viewer->id, 'friend_id' => $friend->id]);
        Friendship::create(['user_id' => $friend->id, 'friend_id' => $viewer->id]);
        $this->actingAs($other)->get('/friends')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Friends/Index')->has('friends', 0));
        $this->actingAs($viewer)->get('/friends')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Friends/Index')
            ->has('friends', 1)->where('friends.0.id', $friend->id)->where('friends.0.name', $friend->name));
    }

    public function test_creator_applicant_and_reviewer_see_different_application_lists(): void
    {
        [$applicant, $other, $reviewer] = User::factory()->count(3)->create();
        foreach ([$applicant, $other] as $user) {
            UserRoleApplication::create([
                'type' => 'course_creator', 'status' => 'pending', 'user_id' => $user->id, 'requested_at' => now(),
            ]);
        }
        $path = '/learning/creator-applications';
        $this->actingAs($applicant)->get($path.'?review=1')->assertForbidden();
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Learning/CreatorApplications')
            ->where('review', false)->where('canReview', false)
            ->where('applications.total', 1)->where('applications.data.0.user.id', $applicant->id));
        $reviewer->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->actingAs($reviewer)->get($path.'?review=1')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Learning/CreatorApplications')
            ->where('review', true)->where('canReview', true)->where('applications.total', 2));
    }

    public function test_media_guidelines_distinguish_read_and_manage_access(): void
    {
        $path = '/admin/media-guidelines';
        $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
        foreach (['blog.view' => false, 'blog.manage' => true] as $permission => $canManage) {
            $editor = User::factory()->create();
            $editor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
            $this->actingAs($editor)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/Dashboard/MediaGuidelines/Index')
                ->where('canManage', $canManage)->has('guidelines')->has('visuals'));
        }
    }

    public function test_report_decision_is_private_to_the_author_of_a_removed_post(): void
    {
        [$author, $reporter] = User::factory()->count(2)->create();
        $post = Post::factory()->create(['user_id' => $author->id]);
        $report = ContentReport::create([
            'reporter_id' => $reporter->id, 'reportable_id' => $post->id, 'reportable_type' => Post::class,
            'reason' => 'other', 'status' => 'actioned', 'action_taken' => 'content_removed',
            'decision_reason' => 'Beitrag ausgeblendet.',
        ]);
        $path = '/reports/'.$report->id.'/decision';
        $this->actingAs($reporter)->get($path)->assertNotFound();
        $this->actingAs($author)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Moderation/ReportDecision')
            ->where('report.id', $report->id)->where('report.post_id', $post->id)
            ->where('report.decision_reason', $report->decision_reason)->where('report.can_appeal', true)
            ->missing('report.reporter_id'));
    }

    public function test_personal_training_plan_creation_requires_login_and_preserves_the_selected_sport(): void
    {
        $path = '/training/plans/create?sport=Laufen';
        $this->get($path)->assertRedirect();
        $athlete = User::factory()->create();
        $this->actingAs($athlete)->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Auth/Dashboard/Training/PlanCreate')
            ->where('auth.user.id', $athlete->id)->where('canCreatePersonalTrainingPlans', true)
            ->where('sport', 'Laufen')->has('sportCatalog'));
    }
}
