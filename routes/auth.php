<?php

use App\Http\Controllers\AccountRoleApplicationController;
use App\Http\Controllers\Api\V1\EventCompetitivenessController;
use App\Http\Controllers\Api\V1\SponsorDeliverableManagementController;
use App\Http\Controllers\Api\V1\TeamPenaltyController;
use App\Http\Controllers\Api\V1\TrainingExerciseController;
use App\Http\Controllers\Api\V1\WebsiteProjectController;
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\ClubCockpitController;
use App\Http\Controllers\ClubController;
use App\Http\Controllers\ClubDeletionController;
use App\Http\Controllers\ClubInventoryPageController;
use App\Http\Controllers\ClubMemberRemovalController;
use App\Http\Controllers\ClubMembershipController;
use App\Http\Controllers\ClubNameClaimController;
use App\Http\Controllers\ClubMemberTimelineController;
use App\Http\Controllers\ClubCommunicationPageController;
use App\Http\Controllers\ClubNewsletterPageController;
use App\Http\Controllers\ClubPayoutController;
use App\Http\Controllers\ClubSponsorPartnershipController;
use App\Http\Controllers\ClubStaffSchedulingPageController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CommerceCheckoutController;
use App\Http\Controllers\ContentReportController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\LearningStudioController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\MemberBillingInvoiceController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NutritionController;
use App\Http\Controllers\OrganizationJobController;
use App\Http\Controllers\OutfitSubscriptionController;
use App\Http\Controllers\PlanningPageController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostHelpfulController;
use App\Http\Controllers\ProfileCompletionController;
use App\Http\Controllers\ProfileGamificationController;
use App\Http\Controllers\PublicLearningController;
use App\Http\Controllers\PublicMarketplaceController;
use App\Http\Controllers\RecruitingPipelineController;
use App\Http\Controllers\RideController;
use App\Http\Controllers\RideLocationController;
use App\Http\Controllers\RoleHomeController;
use App\Http\Controllers\RoleWorkspaceController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\SponsorInquiryController;
use App\Http\Controllers\SponsorTeamController;
use App\Http\Controllers\SponsorWorkspaceController;
use App\Http\Controllers\SportIntegrationController;
use App\Http\Controllers\SportMapController;
use App\Http\Controllers\SportMatchingController;
use App\Http\Controllers\StoryController;
use App\Http\Controllers\SubscriptionInvoiceController;
use App\Http\Controllers\SubscriptionPlanController;
use App\Http\Controllers\SupportCenterController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamRoleOfferController;
use App\Http\Controllers\TrainerCockpitController;
use App\Http\Controllers\TrainerResignationController;
use App\Http\Controllers\TrainingAiGenerationController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingExercisePageController;
use App\Http\Controllers\TrainingPlanEvaluationController;
use App\Http\Controllers\UserBadgeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserDataErasureController;
use App\Http\Controllers\UserPrivacyController;
use App\Http\Controllers\UserSettingsController;
use App\Http\Controllers\UserStatusController;
use App\Http\Controllers\WorkAutomationPageController;
use App\Http\Controllers\WorkspaceContextController;
use App\Http\Middleware\EnsureApiCorsHeaders;
use App\Http\Middleware\EnsureIdempotentApiRequest;
use App\Http\Middleware\HardenAdminArea;
use Illuminate\Support\Facades\Route;

Route::options('/team-join-requests/{joinRequest}/approve', fn () => response('', 204))
    ->middleware(EnsureApiCorsHeaders::class)
    ->name('auth.team-join-requests.approve.options');
Route::options('/team-join-requests/{joinRequest}/decline', fn () => response('', 204))
    ->middleware(EnsureApiCorsHeaders::class)
    ->name('auth.team-join-requests.decline.options');
Route::options('/teams', fn () => response('', 204))
    ->middleware(EnsureApiCorsHeaders::class)
    ->name('auth.teams.store.options');
Route::options('/teams/{team}/members/{user}', fn () => response('', 204))
    ->middleware(EnsureApiCorsHeaders::class)
    ->name('auth.teams.members.update.options');
Route::options('/clubs/{club}/members/{user}', fn () => response('', 204))
    ->middleware(EnsureApiCorsHeaders::class)
    ->name('auth.clubs.members.update.options');

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {

    // DASHBOARD

    Route::get('/home', RoleHomeController::class)->name('auth.home');
    Route::get('/profile-completion', [ProfileCompletionController::class, 'edit'])->name('auth.profile-completion.edit');
    Route::put('/profile-completion', [ProfileCompletionController::class, 'update'])->name('auth.profile-completion.update');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('auth.dashboard');
    Route::get('/support', [SupportCenterController::class, 'index'])->name('auth.support.index');
    Route::get('/trainer-resignation', [TrainerResignationController::class, 'index'])->name('auth.trainer-resignation.index');
    Route::post('/trainer-resignation', [TrainerResignationController::class, 'store'])->name('auth.trainer-resignation.store');
    Route::post('/role-applications', [AccountRoleApplicationController::class, 'store'])->name('auth.role-applications.store');
    Route::delete('/role-applications/{application}', [AccountRoleApplicationController::class, 'withdraw'])->name('auth.role-applications.withdraw');
    Route::get('/sponsor-werden', [AccountRoleApplicationController::class, 'createSponsor'])->name('auth.sponsor-applications.create');
    Route::get('/dashboard/maturity', [DashboardController::class, 'maturity'])->name('auth.maturity.index');
    Route::patch('/dashboard/preferences', [DashboardController::class, 'updatePreferences'])->name('auth.dashboard.preferences.update');
    Route::get('/workspaces', [RoleWorkspaceController::class, 'index'])->name('auth.workspaces.index');
    Route::post('/workspaces/clubs/{club}', [WorkspaceContextController::class, 'selectClub'])
        ->middleware('purpose:organization')
        ->name('auth.workspaces.club.select');
    Route::delete('/workspaces/clubs/current', [WorkspaceContextController::class, 'clear'])
        ->middleware('purpose:organization')
        ->name('auth.workspaces.club.clear');
    Route::get('/club-cockpit', [ClubCockpitController::class, 'index'])->middleware('rollout:club_operating_system')->name('auth.club-cockpit.index');
    Route::get('/club-work-automation', [WorkAutomationPageController::class, 'index'])->name('auth.work-automation.index');
    Route::get('/trainer-cockpit', [TrainerCockpitController::class, 'index'])->middleware('rollout:coach_daily_control')->name('auth.trainer-cockpit.index');
    Route::get('/trainer-cockpit/plan-evaluation', [TrainingPlanEvaluationController::class, 'index'])->middleware('rollout:coach_daily_control')->name('auth.trainer-cockpit.plan-evaluation');
    Route::post('/trainer-cockpit/plan-evaluation/logs/{trainingLog}/feedback', [TrainingPlanEvaluationController::class, 'feedback'])->middleware(['rollout:coach_daily_control', 'throttle:content-comments'])->name('auth.trainer-cockpit.plan-evaluation.feedback');
    Route::middleware('rollout:growth_workspaces')->group(function () {
        Route::get('/sponsor-cockpit', [SponsorWorkspaceController::class, 'index'])->name('auth.sponsor-workspace.index');
        Route::put('/sponsor-cockpit/profile', [SponsorWorkspaceController::class, 'updateProfile'])->name('auth.sponsor-workspace.profile.update');
        Route::post('/sponsor-cockpit/profile/logo', [SponsorWorkspaceController::class, 'uploadLogo'])->name('auth.sponsor-workspace.profile.logo');
        Route::post('/sponsor-cockpit/partnerships', [SponsorWorkspaceController::class, 'storePartnership'])->name('auth.sponsor-workspace.partnerships.store');
        Route::post('/sponsor-cockpit/inquiries/{inquiry}/respond', [SponsorInquiryController::class, 'respond'])->name('auth.sponsor-workspace.inquiries.respond');
        Route::delete('/sponsor-cockpit/inquiries/{inquiry}', [SponsorInquiryController::class, 'destroyForSponsor'])->name('auth.sponsor-workspace.inquiries.destroy');
        Route::delete('/sponsor-cockpit/partnerships/{partnership}', [SponsorWorkspaceController::class, 'withdrawPartnership'])->name('auth.sponsor-workspace.partnerships.withdraw');
        Route::post('/sponsor-cockpit/sponsors/{sponsor}/deliverables', [SponsorDeliverableManagementController::class, 'store'])->name('auth.sponsor-workspace.deliverables.store');
        Route::put('/sponsor-cockpit/sponsors/{sponsor}/deliverables/{deliverable}', [SponsorDeliverableManagementController::class, 'update'])->name('auth.sponsor-workspace.deliverables.update');
        Route::post('/sponsor-cockpit/sponsors/{sponsor}/deliverables/{deliverable}/notify', [SponsorDeliverableManagementController::class, 'notifySponsor'])->middleware('throttle:10,1')->name('auth.sponsor-workspace.deliverables.notify');
        Route::delete('/sponsor-cockpit/sponsors/{sponsor}/deliverables/{deliverable}', [SponsorDeliverableManagementController::class, 'destroy'])->name('auth.sponsor-workspace.deliverables.destroy');
        Route::post('/sponsor-cockpit/team', [SponsorTeamController::class, 'invite'])->name('auth.sponsor-workspace.team.invite');
        Route::post('/sponsor-cockpit/team/{membership}/accept', [SponsorTeamController::class, 'accept'])->name('auth.sponsor-workspace.team.accept');
        Route::post('/sponsor-cockpit/team/{membership}/decline', [SponsorTeamController::class, 'decline'])->name('auth.sponsor-workspace.team.decline');
        Route::patch('/sponsor-cockpit/team/{membership}', [SponsorTeamController::class, 'update'])->name('auth.sponsor-workspace.team.update');
        Route::post('/sponsor-cockpit/team/{membership}/transfer-ownership', [SponsorTeamController::class, 'transferOwnership'])->name('auth.sponsor-workspace.team.transfer-ownership');
        Route::delete('/sponsor-cockpit/team/{membership}', [SponsorTeamController::class, 'destroy'])->name('auth.sponsor-workspace.team.destroy');
        Route::get('/recruiting-pipeline', [RecruitingPipelineController::class, 'index'])->name('auth.recruiting-pipeline.index');
        Route::put('/recruiting-pipeline/applications/{interest}', [RecruitingPipelineController::class, 'update'])->name('auth.recruiting-pipeline.applications.update');
        Route::post('/recruiting-pipeline/applications/{interest}/chat', [RecruitingPipelineController::class, 'chat'])->name('auth.recruiting-pipeline.applications.chat');
        Route::delete('/recruiting-pipeline/applications/{interest}', [RecruitingPipelineController::class, 'destroy'])->name('auth.recruiting-pipeline.applications.destroy');
    });
    Route::get('/training', [TrainingController::class, 'index'])->name('auth.training.index');
    Route::get('/training/availability', [TrainingController::class, 'availability'])->name('auth.training.availability');
    Route::get('/training/availability/statuses', [\App\Http\Controllers\Api\V1\TrainingAvailabilityController::class, 'index'])->name('auth.training.availability.statuses.index');
    Route::post('/training/availability/statuses', [\App\Http\Controllers\Api\V1\TrainingAvailabilityController::class, 'store'])->name('auth.training.availability.statuses.store');
    Route::put('/training/availability/statuses/{trainingAvailabilityStatus}', [\App\Http\Controllers\Api\V1\TrainingAvailabilityController::class, 'update'])->name('auth.training.availability.statuses.update');
    Route::delete('/training/availability/statuses/{trainingAvailabilityStatus}', [\App\Http\Controllers\Api\V1\TrainingAvailabilityController::class, 'destroy'])->name('auth.training.availability.statuses.destroy');
    Route::post('/training/activities', [TrainingController::class, 'storeActivity'])->name('auth.training.activities.store');
    Route::get('/training/exercises/{trainingExercise}/images/{imageId}', [TrainingExerciseController::class, 'explanationImage'])->name('auth.training.exercises.images.show');
    Route::get('/training/items/{trainingPlanItem}/images/{imageId}', [App\Http\Controllers\Api\V1\TrainingController::class, 'explanationImage'])->name('auth.training.items.images.show');
    Route::get('/training/logs/create', [TrainingController::class, 'createLog'])->name('auth.training.logs.create');
    Route::post('/training/logs', [TrainingController::class, 'storeLog'])->name('auth.training.logs.store');
    Route::put('/training/logs/{log}/draft', [TrainingController::class, 'updateDraftLog'])->name('auth.training.logs.draft.update');
    Route::delete('/training/logs/{log}/draft', [TrainingController::class, 'destroyDraftLog'])->name('auth.training.logs.draft.destroy');
    Route::get('/training/logs/{log}', [TrainingController::class, 'showLog'])->name('auth.training.logs.show');
    Route::patch('/training/logs/{log}', [TrainingController::class, 'updateLog'])->name('auth.training.logs.update');
    Route::delete('/training/logs/{log}', [TrainingController::class, 'destroyLog'])->name('auth.training.logs.destroy');
    Route::post('/training/logs/{log}/feedback', [TrainingController::class, 'storeLogFeedback'])->name('auth.training.logs.feedback.store');
    Route::post('/training/ai/plans/preview', [TrainingController::class, 'previewAiTrainingPlan'])->name('auth.training.ai.plans.preview');
    Route::get('/training/ai/generations/{generation?}', [TrainingAiGenerationController::class, 'show'])->name('auth.training.ai.generations.show');
    Route::post('/training/ai/plans', [TrainingController::class, 'storeAiTrainingPlan'])->name('auth.training.ai.plans.store');
    Route::post('/training/plans', [TrainingController::class, 'storePlan'])->name('auth.training.plans.store');
    Route::get('/training/plans/ai/create', [TrainingController::class, 'index'])->name('auth.training.plans.ai.create');
    Route::get('/training/plans/create', [TrainingController::class, 'index'])->name('auth.training.plans.create');
    Route::put('/training/plans/{plan}', [TrainingController::class, 'updatePlan'])->name('auth.training.plans.update');
    Route::post('/training/plans/{plan}/publish', [TrainingController::class, 'publishPlan'])->name('auth.training.plans.publish');
    Route::post('/training/plans/{plan}/duplicate', [TrainingController::class, 'duplicatePlan'])->name('auth.training.plans.duplicate');
    Route::delete('/training/plans/{plan}', [TrainingController::class, 'destroyPlan'])->name('auth.training.plans.destroy');
    Route::post('/training/plans/{plan}/items', [TrainingController::class, 'storePlanItem'])->name('auth.training.plans.items.store');
    Route::get('/training/exercises', [TrainingExercisePageController::class, 'index'])->name('auth.training.exercises.index');
    Route::get('/training/exercises/create', [TrainingExercisePageController::class, 'create'])->name('auth.training.exercises.create');
    Route::post('/training/exercises', [TrainingExercisePageController::class, 'store'])->name('auth.training.exercises.store');
    Route::get('/training/exercises/{trainingExercise}/edit', [TrainingExercisePageController::class, 'edit'])->name('auth.training.exercises.edit');
    Route::put('/training/exercises/{trainingExercise}', [TrainingExercisePageController::class, 'update'])->name('auth.training.exercises.update');
    Route::delete('/training/exercises/{trainingExercise}', [TrainingExercisePageController::class, 'destroy'])->name('auth.training.exercises.destroy');
    Route::post('/training/exercises/{trainingExercise}/add-to-plan', [TrainingExercisePageController::class, 'addToPlan'])->name('auth.training.exercises.add-to-plan');
    Route::get('/training/plans/{plan}/items/create', [TrainingController::class, 'createPlanItem'])->name('auth.training.plans.items.create');
    Route::get('/training/plans/{plan}/items/{item}/edit', [TrainingController::class, 'editPlanItem'])->name('auth.training.plans.items.edit');
    Route::post('/training/plans/{plan}/items/{item}/missed', [TrainingController::class, 'markPlanItemMissed'])->name('auth.training.plans.items.missed');
    Route::get('/training/plans/{plan}/items/{item}', [TrainingController::class, 'showPlanItem'])->name('auth.training.plans.items.show');
    Route::put('/training/plans/{plan}/items/{item}', [TrainingController::class, 'updatePlanItem'])->name('auth.training.plans.items.update');
    Route::post('/training/plans/{plan}/items/{item}/duplicate', [TrainingController::class, 'duplicatePlanItem'])->name('auth.training.plans.items.duplicate');
    Route::delete('/training/plans/{plan}/items/{item}', [TrainingController::class, 'destroyPlanItem'])->name('auth.training.plans.items.destroy');
    Route::get('/nutrition', [NutritionController::class, 'index'])->name('auth.nutrition.index');
    Route::patch('/nutrition/goal', [NutritionController::class, 'updateGoal'])->name('auth.nutrition.goal.update');
    Route::get('/nutrition/foods/search', [NutritionController::class, 'searchFoods'])->name('auth.nutrition.foods.search');
    Route::get('/nutrition/foods/barcode', [NutritionController::class, 'lookupBarcode'])->name('auth.nutrition.foods.barcode');
    Route::post('/nutrition/ai/meal-image', [NutritionController::class, 'analyzeMealImage'])->name('auth.nutrition.ai.meal-image');
    Route::post('/nutrition/meals', [NutritionController::class, 'storeMeal'])->name('auth.nutrition.meals.store');
    Route::post('/nutrition/water', [NutritionController::class, 'storeWater'])->name('auth.nutrition.water.store');
    Route::patch('/nutrition/meals/{nutritionMeal}', [NutritionController::class, 'updateMeal'])->name('auth.nutrition.meals.update');
    Route::delete('/nutrition/meals/{nutritionMeal}', [NutritionController::class, 'destroyMeal'])->name('auth.nutrition.meals.destroy');
    Route::get('/sport-map', [SportMapController::class, 'index'])->name('auth.sport-map.index');
    Route::get('/challenges', ChallengeController::class)->name('auth.challenges.index');
    Route::get('/sport-matching', [SportMatchingController::class, 'index'])->name('auth.sport-matching.index');
    Route::get('/sport-matching/create', [SportMatchingController::class, 'create'])->name('auth.sport-matching.create');
    Route::post('/sport-matching', [SportMatchingController::class, 'store'])->name('auth.sport-matching.store');
    Route::put('/sport-matching/{sportMatching}', [SportMatchingController::class, 'update'])->name('auth.sport-matching.update');
    Route::delete('/sport-matching/{sportMatching}', [SportMatchingController::class, 'destroy'])->name('auth.sport-matching.destroy');
    Route::post('/sport-matching/{sportMatching}/apply', [SportMatchingController::class, 'apply'])->name('auth.sport-matching.apply');
    Route::post('/sport-matching/{sportMatching}/withdraw', [SportMatchingController::class, 'withdraw'])->name('auth.sport-matching.withdraw');
    Route::post('/sport-matching/{sportMatching}/dismiss', [SportMatchingController::class, 'dismiss'])->name('auth.sport-matching.dismiss');
    Route::put('/sport-matching/{sportMatching}/applications/{application}', [SportMatchingController::class, 'decide'])->name('auth.sport-matching.applications.update');
    Route::post('/sport-matching/{sportMatching}/cancel', [SportMatchingController::class, 'cancel'])->name('auth.sport-matching.cancel');
    Route::put('/sport-matching/{sportMatching}/attendance', [SportMatchingController::class, 'updateAttendance'])->name('auth.sport-matching.attendance.update');
    Route::post('/sport-matching/{sportMatching}/attendance/no-show', [SportMatchingController::class, 'reportNoShow'])->name('auth.sport-matching.attendance.no-show');
    Route::post('/sport-route-proposals', [SportMapController::class, 'generateRouteProposal'])->name('auth.sport-route-proposals.store');
    Route::post('/sport-routes', [SportMapController::class, 'storeRoute'])->name('auth.sport-routes.store');
    Route::post('/sport-routes/import-gpx', [SportMapController::class, 'importRouteGpx'])->name('auth.sport-routes.import-gpx');
    Route::get('/sport-routes/{sportRoute}/gpx', [\App\Http\Controllers\SportMapGpxExportController::class, 'route'])->name('auth.sport-routes.gpx');
    Route::put('/sport-routes/{sportRoute}', [SportMapController::class, 'updateRoute'])->name('auth.sport-routes.update');
    Route::delete('/sport-routes/{sportRoute}', [SportMapController::class, 'destroyRoute'])->name('auth.sport-routes.destroy');
    Route::post('/sport-tracks', [SportMapController::class, 'storeTrack'])->name('auth.sport-tracks.store');
    Route::post('/sport-tracks/import-gpx', [SportMapController::class, 'importTrackGpx'])->name('auth.sport-tracks.import-gpx');
    Route::get('/sport-tracks/{sportRouteTrack}/gpx', [\App\Http\Controllers\SportMapGpxExportController::class, 'track'])->name('auth.sport-tracks.gpx');
    Route::put('/sport-tracks/{sportRouteTrack}', [SportMapController::class, 'updateTrack'])->name('auth.sport-tracks.update');
    Route::delete('/sport-tracks/{sportRouteTrack}', [SportMapController::class, 'destroyTrack'])->name('auth.sport-tracks.destroy');
    Route::post('/sport-places', [SportMapController::class, 'storePlace'])->name('auth.sport-places.store');
    Route::put('/sport-places/{sportPlace}', [SportMapController::class, 'updatePlace'])->name('auth.sport-places.update');
    Route::delete('/sport-places/{sportPlace}', [SportMapController::class, 'destroyPlace'])->name('auth.sport-places.destroy');

    // PROFILE
    Route::get('/users/{user}', [UserController::class, 'show'])->name('auth.users.show');
    Route::post('/users/{user}/follow', [FollowController::class, 'store'])->name('auth.users.follow');
    Route::delete('/users/{user}/follow', [FollowController::class, 'destroy'])->name('auth.users.unfollow');
    Route::post('/users/{user}/block', [UserController::class, 'block'])->name('auth.users.block');
    Route::delete('/users/{user}/block', [UserController::class, 'unblock'])->name('auth.users.unblock');
    Route::post('/profile/sports', [ProfileGamificationController::class, 'storeSport'])->name('auth.profile.sports.store');
    Route::put('/profile/skills/{userSportSkill}', [ProfileGamificationController::class, 'updateSkill'])->name('auth.profile.skills.update');
    Route::post('/users/{user}/skills/{userSportSkill}/endorse', [ProfileGamificationController::class, 'endorse'])->name('auth.users.skills.endorse');
    Route::post('/users/{user}/recommendations', [ProfileGamificationController::class, 'recommend'])->name('auth.users.recommendations.store');
    Route::put('/profile/recommendations/{profileRecommendation}/approve', [ProfileGamificationController::class, 'approveRecommendation'])->name('auth.profile.recommendations.approve');
    Route::put('/profile/recommendations/{profileRecommendation}/reject', [ProfileGamificationController::class, 'rejectRecommendation'])->name('auth.profile.recommendations.reject');

    // SETTINGS
    Route::get('/settings', [UserSettingsController::class, 'index'])->name('auth.settings');
    Route::get('/settings/roles/trainer-application', [UserSettingsController::class, 'trainerApplication'])->name('auth.trainer-applications.create');
    Route::put('/settings', [UserSettingsController::class, 'update'])->name('auth.settings.update');
    Route::get('/settings/privacy/export', [UserPrivacyController::class, 'export'])->name('auth.settings.privacy.export');
    Route::patch('/settings/privacy/correction', [UserPrivacyController::class, 'correct'])->name('auth.settings.privacy.correct');
    Route::post('/settings/privacy/withdraw-consents', [UserPrivacyController::class, 'withdrawConsents'])->name('auth.settings.privacy.withdraw-consents');
    Route::get('/settings/daten-loeschen', [UserDataErasureController::class, 'edit'])->name('auth.settings.privacy.erasure');
    Route::post('/settings/daten-loeschen/code', [UserDataErasureController::class, 'sendCode'])
        ->middleware('throttle:5,1')
        ->name('auth.settings.privacy.erasure.code');
    Route::post('/settings/daten-loeschen', [UserDataErasureController::class, 'destroy'])
        ->middleware('throttle:3,1')
        ->name('auth.settings.privacy.erasure.destroy');
    Route::put('/settings/sport-profiles/{sport}', [UserSettingsController::class, 'updateSportProfile'])->name('auth.settings.sport-profiles.update');
    Route::delete('/settings/sport-profiles/{sport}', [UserSettingsController::class, 'destroySportProfile'])->name('auth.settings.sport-profiles.destroy');
    Route::post('/settings/subscription-invoices/{subscriptionInvoice}/cancel-open-payment', [UserSettingsController::class, 'cancelOpenPayment'])->name('auth.settings.subscription-invoices.cancel-open-payment');
    Route::delete('/settings/subscription-invoices/{subscriptionInvoice}/open-payment', [UserSettingsController::class, 'destroyOpenPayment'])->name('auth.settings.subscription-invoices.destroy-open-payment');
    Route::get('/badges', [UserBadgeController::class, 'index'])->name('auth.badges.index');
    Route::get('/badges/{userBadge}', [UserBadgeController::class, 'show'])->name('auth.badges.show');
    Route::get('/subscription-invoices/{subscriptionInvoice}/download', [SubscriptionInvoiceController::class, 'download'])->name('auth.subscription-invoices.download');
    Route::get('/billing/invoices/{kind}/{invoice}/download', [MemberBillingInvoiceController::class, 'download'])->whereNumber('invoice')->name('auth.billing.invoices.download');
    Route::post('/billing/invoices/{kind}/{invoice}/question', [MemberBillingInvoiceController::class, 'question'])->whereNumber('invoice')->middleware('throttle:5,1')->name('auth.billing.invoices.question');
    Route::post('/user-subscriptions/{subscription}/cancel', [SubscriptionPlanController::class, 'cancelOwnUserSubscription'])->name('auth.user-subscriptions.cancel');
    Route::post('/user-subscriptions/{subscription}/provider-portal', [SubscriptionPlanController::class, 'providerPortal'])->name('auth.user-subscriptions.provider-portal');
    Route::put('/user/status', [UserStatusController::class, 'update'])->name('auth.user.status.update');
    Route::get('/commerce', [CommerceCheckoutController::class, 'index'])->name('auth.commerce.index');
    Route::get('/learning/creator-applications', [\App\Http\Controllers\LearningCreatorApplicationController::class, 'index'])->name('auth.learning.creator.index');
    Route::post('/learning/creator-applications', [\App\Http\Controllers\LearningCreatorApplicationController::class, 'store'])->middleware('throttle:10,1')->name('auth.learning.creator.store');
    Route::post('/learning/creator-applications/{application}/reply', [\App\Http\Controllers\LearningCreatorApplicationController::class, 'reply'])->middleware('can:system.manage')->name('auth.learning.creator.reply');
    Route::get('/learning/my-courses', [PublicLearningController::class, 'myCourses'])->name('auth.learning.my-courses.index');
    Route::get('/learning/certificates/{certificate}', [PublicLearningController::class, 'downloadCertificate'])->name('auth.learning.certificates.show');
    Route::get('/learning/studio', [LearningStudioController::class, 'index'])->name('auth.learning.studio.index');
    Route::get('/learning/studio/create', [LearningStudioController::class, 'create'])->name('auth.learning.studio.create');
    Route::post('/learning/studio/courses/{course}/duplicate', [LearningStudioController::class, 'duplicate'])->name('auth.learning.studio.courses.duplicate');
    Route::post('/learning/studio/courses', [LearningStudioController::class, 'storeCourse'])->name('auth.learning.studio.courses.store');
    Route::put('/learning/studio/courses/{course}', [LearningStudioController::class, 'updateCourse'])->name('auth.learning.studio.courses.update');
    Route::delete('/learning/studio/courses/{course}', [LearningStudioController::class, 'destroyCourse'])->name('auth.learning.studio.courses.destroy');
    Route::delete('/learning/studio/courses/{course}/sections/{section}', [LearningStudioController::class, 'destroySection'])->name('auth.learning.studio.sections.destroy');
    Route::post('/learning/studio/courses/{course}/uploads', [LearningStudioController::class, 'uploadAsset'])->name('auth.learning.studio.uploads.store');
    Route::post('/learning/studio/certificate-logo', [LearningStudioController::class, 'uploadCertificateLogo'])->name('auth.learning.studio.certificate-logo.store');
    Route::get('/learning/studio/courses/{course}/report.csv', [LearningStudioController::class, 'exportReport'])->name('auth.learning.studio.courses.report');
    Route::get('/learning/studio/courses/{course}/offer-evaluation', [LearningStudioController::class, 'offerEvaluation'])->name('auth.learning.studio.courses.offer-evaluation');
    Route::get('/learning/studio/courses/{course}/offer-evaluation.csv', [LearningStudioController::class, 'exportOfferEvaluation'])->name('auth.learning.studio.courses.offer-evaluation.export');
    Route::post('/learning/studio/courses/{course}/coupons', [LearningStudioController::class, 'storeCoupon'])->name('auth.learning.studio.coupons.store');
    Route::post('/learning/studio/courses/{course}/assignments', [LearningStudioController::class, 'storeAssignment'])->name('auth.learning.studio.assignments.store');
    Route::put('/learning/studio/courses/{course}/assignments/{assignment}', [LearningStudioController::class, 'updateAssignment'])->name('auth.learning.studio.assignments.update');
    Route::put('/learning/studio/courses/{course}/assignment-submissions/{submission}', [LearningStudioController::class, 'gradeAssignment'])->name('auth.learning.studio.assignment-submissions.update');
    Route::post('/learning/studio/courses/{course}/enrollments', [LearningStudioController::class, 'grantEnrollment'])->name('auth.learning.studio.enrollments.store');
    Route::get('/learning/studio/courses/{course}/enrollments/{enrollment}/participation-confirmation', [LearningStudioController::class, 'participationConfirmation'])->name('auth.learning.studio.enrollments.participation-confirmation');
    Route::put('/learning/studio/courses/{course}/enrollments/{enrollment}/revoke', [LearningStudioController::class, 'revokeEnrollment'])->name('auth.learning.studio.enrollments.revoke');
    Route::post('/learning/studio/courses/{course}/sections', [LearningStudioController::class, 'storeSection'])->name('auth.learning.studio.sections.store');
    Route::post('/learning/studio/courses/{course}/lessons', [LearningStudioController::class, 'storeLesson'])->name('auth.learning.studio.lessons.store');
    Route::put('/learning/studio/courses/{course}/lessons/reorder', [LearningStudioController::class, 'reorderLessons'])->name('auth.learning.studio.lessons.reorder');
    Route::put('/learning/studio/courses/{course}/lessons/{lesson}', [LearningStudioController::class, 'updateLesson'])->name('auth.learning.studio.lessons.update');
    Route::delete('/learning/studio/courses/{course}/lessons/{lesson}', [LearningStudioController::class, 'destroyLesson'])->name('auth.learning.studio.lessons.destroy');
    Route::post('/learning/studio/courses/{course}/quizzes', [LearningStudioController::class, 'storeQuiz'])->name('auth.learning.studio.quizzes.store');
    Route::put('/learning/studio/courses/{course}/quizzes/{quiz}', [LearningStudioController::class, 'updateQuiz'])->name('auth.learning.studio.quizzes.update');
    Route::put('/learning/studio/courses/{course}/quizzes/{quiz}/attempts/{attempt}', [LearningStudioController::class, 'gradeQuizAttempt'])->name('auth.learning.studio.quiz-attempts.update');
    Route::delete('/learning/studio/courses/{course}/quizzes/{quiz}', [LearningStudioController::class, 'destroyQuiz'])->name('auth.learning.studio.quizzes.destroy');
    Route::put('/learning/studio/courses/{course}/comments/{comment}', [LearningStudioController::class, 'resolveComment'])->name('auth.learning.studio.comments.update');
    Route::post('/learning/studio/courses/{course}/comments/{comment}/replies', [LearningStudioController::class, 'replyComment'])->name('auth.learning.studio.comments.replies.store');
    Route::post('/learning/courses/{course}/enroll', [PublicLearningController::class, 'enroll'])->name('auth.learning.courses.enroll');
    Route::put('/learning/enrollments/{enrollment}/participation', [PublicLearningController::class, 'updateParticipation'])->name('auth.learning.enrollments.participation');
    Route::put('/learning/courses/{course}/lessons/{lesson}/complete', [PublicLearningController::class, 'completeLesson'])->name('auth.learning.lessons.complete');
    Route::get('/learning/courses/{course}/lessons/{lesson}/video', [PublicLearningController::class, 'streamLessonVideo'])->name('auth.learning.lessons.video');
    Route::put('/learning/courses/{course}/lessons/{lesson}/progress', [PublicLearningController::class, 'trackLessonProgress'])->name('auth.learning.lessons.progress.update');
    Route::post('/learning/courses/{course}/lessons/{lesson}/notes', [PublicLearningController::class, 'storeNote'])->name('auth.learning.lessons.notes.store');
    Route::post('/learning/courses/{course}/lessons/{lesson}/comments', [PublicLearningController::class, 'storeComment'])->name('auth.learning.lessons.comments.store');
    Route::post('/learning/courses/{course}/assignments/{assignment}/submissions', [PublicLearningController::class, 'submitAssignment'])->name('auth.learning.assignments.submissions.store');
    Route::post('/learning/courses/{course}/quizzes/{quiz}/attempts', [PublicLearningController::class, 'submitQuiz'])->name('auth.learning.quizzes.attempts.store');
    Route::post('/learning/courses/{course}/reviews', [PublicLearningController::class, 'storeReview'])->name('auth.learning.reviews.store');
    Route::get('/card', [CommerceCheckoutController::class, 'cart'])->name('auth.commerce.cart.index');
    Route::get('/cart', fn () => redirect()->route('auth.commerce.cart.index'))->name('auth.commerce.cart.redirect');
    Route::get('/commerce/products/import-template', [CommerceCheckoutController::class, 'downloadProductImportTemplate'])->name('auth.commerce.products.import-template');
    Route::post('/commerce/products/import', [CommerceCheckoutController::class, 'importOwnProducts'])->name('auth.commerce.products.import');
    Route::get('/commerce/products/{product}', [CommerceCheckoutController::class, 'showProduct'])->name('auth.commerce.products.show');
    Route::get('/marketplace/wishlist', [PublicMarketplaceController::class, 'wishlist'])->name('auth.commerce.wishlist.index');
    Route::post('/marketplace/products/{product}/wishlist', [PublicMarketplaceController::class, 'storeWishlist'])->name('auth.commerce.products.wishlist.store');
    Route::delete('/marketplace/products/{product}/wishlist', [PublicMarketplaceController::class, 'destroyWishlist'])->name('auth.commerce.products.wishlist.destroy');
    Route::post('/commerce/addons/{addon}', [CommerceCheckoutController::class, 'storeAddon'])->middleware(['throttle:payment-actions', EnsureIdempotentApiRequest::class])->name('auth.commerce.addons.checkout');
    Route::post('/commerce/products/{product}', [CommerceCheckoutController::class, 'storeProduct'])->middleware(['throttle:payment-actions', EnsureIdempotentApiRequest::class])->name('auth.commerce.products.checkout');
    Route::post('/commerce/cart/items/{product}', [CommerceCheckoutController::class, 'addCartItem'])->name('auth.commerce.cart.items.store');
    Route::put('/commerce/cart/items/{item}', [CommerceCheckoutController::class, 'updateCartItem'])->name('auth.commerce.cart.items.update');
    Route::delete('/commerce/cart/items/{item}', [CommerceCheckoutController::class, 'removeCartItem'])->name('auth.commerce.cart.items.destroy');
    Route::post('/commerce/cart/checkout', [CommerceCheckoutController::class, 'checkoutCart'])->middleware(['throttle:payment-actions', EnsureIdempotentApiRequest::class])->name('auth.commerce.cart.checkout');
    Route::post('/commerce/orders/{order}/cancel', [CommerceCheckoutController::class, 'cancelOrder'])->name('auth.commerce.orders.cancel');
    Route::post('/commerce/orders/{order}/issue', [CommerceCheckoutController::class, 'reportOrderIssue'])->name('auth.commerce.orders.issue');
    Route::post('/commerce/orders/{order}/returns', [CommerceCheckoutController::class, 'requestReturn'])->name('auth.commerce.orders.returns.store');
    Route::get('/commerce/orders/{order}/invoice', [CommerceCheckoutController::class, 'downloadInvoice'])->name('auth.commerce.orders.invoice');
    Route::get('/commerce/orders/{order}/credit-note', [CommerceCheckoutController::class, 'downloadCreditNote'])->name('auth.commerce.orders.credit-note');
    Route::post('/commerce/seller-application', [CommerceCheckoutController::class, 'storeSellerApplication'])->name('auth.commerce.seller-application.store');
    Route::post('/commerce/provider-profile', [CommerceCheckoutController::class, 'storeProviderProfile'])->name('auth.commerce.provider-profile.store');
    Route::get('/clubs/{club}/shop', [CommerceCheckoutController::class, 'clubShop'])->name('auth.club-shop');
    Route::put('/clubs/{club}/shop/payout-account', [ClubPayoutController::class, 'store'])->middleware('throttle:payment-actions')->name('auth.club-shop.account');
    Route::patch('/clubs/{club}/shop/items/{item}', [CommerceCheckoutController::class, 'fulfillClubShopItem'])->name('auth.club-shop.fulfill');
    Route::post('/commerce/provider-locations', [CommerceCheckoutController::class, 'storeProviderLocation'])->name('auth.commerce.provider-locations.store');
    Route::put('/commerce/provider-locations/{location}', [CommerceCheckoutController::class, 'updateProviderLocation'])->name('auth.commerce.provider-locations.update');
    Route::delete('/commerce/provider-locations/{location}', [CommerceCheckoutController::class, 'destroyProviderLocation'])->name('auth.commerce.provider-locations.destroy');
    Route::post('/commerce/products', [CommerceCheckoutController::class, 'storeOwnProduct'])->name('auth.commerce.products.store');
    Route::patch('/commerce/my-products/{product}/shipments/{item}', [CommerceCheckoutController::class, 'shipProductItem'])->name('auth.commerce.my-products.shipments');
    Route::get('/commerce/my-products/{product}/logistics', [CommerceCheckoutController::class, 'productLogistics'])->name('auth.commerce.my-products.logistics');
    Route::put('/commerce/my-products/{product}/logistics', [CommerceCheckoutController::class, 'updateProductLogistics'])->name('auth.commerce.my-products.logistics.update');
    Route::post('/commerce/my-products/{product}', [CommerceCheckoutController::class, 'updateOwnProduct'])->name('auth.commerce.my-products.update');
    Route::put('/commerce/my-products/{product}/status', [CommerceCheckoutController::class, 'updateOwnProductStatus'])->name('auth.commerce.my-products.status.update');
    Route::delete('/commerce/my-products/{product}', [CommerceCheckoutController::class, 'destroyOwnProduct'])->name('auth.commerce.my-products.destroy');
    Route::post('/commerce/campaigns', [CommerceCheckoutController::class, 'storeOwnCampaign'])->name('auth.commerce.campaigns.store');
    Route::post('/commerce/campaigns/{campaign}/payment', [CommerceCheckoutController::class, 'startOwnCampaignPayment'])->name('auth.commerce.campaigns.payment');
    Route::post('/commerce/campaigns/{campaign}/groups', [CommerceCheckoutController::class, 'storeOwnCampaignGroup'])->name('auth.commerce.campaigns.groups.store');
    Route::post('/commerce/campaigns/{campaign}/groups/{group}/creatives', [CommerceCheckoutController::class, 'storeOwnCampaignGroupCreatives'])->name('auth.commerce.campaigns.groups.creatives.store');
    Route::post('/commerce/campaigns/{campaign}', [CommerceCheckoutController::class, 'updateOwnCampaign'])->name('auth.commerce.campaigns.update');
    Route::put('/commerce/campaigns/{campaign}/status', [CommerceCheckoutController::class, 'updateOwnCampaignStatus'])->name('auth.commerce.campaigns.status.update');
    Route::delete('/commerce/campaigns/{campaign}', [CommerceCheckoutController::class, 'destroyOwnCampaign'])->name('auth.commerce.campaigns.destroy');
    Route::post('/commerce/website-requests', [CommerceCheckoutController::class, 'storeWebsiteRequest'])->name('auth.commerce.website-requests.store');
    Route::get('/commerce/website-requests/{websiteRequest}/project', [WebsiteProjectController::class, 'show'])->middleware(HardenAdminArea::class)->name('auth.commerce.website-project.show');
    Route::get('/commerce/website-projects/{websiteRequest}', [WebsiteProjectController::class, 'page'])->middleware(HardenAdminArea::class)->name('auth.commerce.website-project.page');
    Route::patch('/commerce/website-requests/{websiteRequest}', [WebsiteProjectController::class, 'update'])->middleware(HardenAdminArea::class)->name('auth.commerce.website-project.update');
    Route::post('/commerce/website-requests/{websiteRequest}/withdraw', [WebsiteProjectController::class, 'withdraw'])->middleware(HardenAdminArea::class)->name('auth.commerce.website-project.withdraw');
    Route::delete('/commerce/website-requests/{websiteRequest}/draft-attachments/{attachment}', [WebsiteProjectController::class, 'destroyDraftAttachment'])->middleware([HardenAdminArea::class, 'throttle:content-comments'])->name('auth.commerce.website-project.draft-attachments.destroy');
    Route::post('/commerce/website-requests/{websiteRequest}/messages', [WebsiteProjectController::class, 'storeMessage'])->middleware([HardenAdminArea::class, 'throttle:content-comments'])->name('auth.commerce.website-project.messages');
    Route::post('/commerce/payout-profile', [CommerceCheckoutController::class, 'storePayoutProfile'])->name('auth.commerce.payout-profile.store');
    Route::post('/commerce/payouts/request', [CommerceCheckoutController::class, 'requestPayout'])->name('auth.commerce.payouts.request');
    Route::get('/outfit-subscriptions', [OutfitSubscriptionController::class, 'index'])->name('auth.outfit-subscriptions.index');
    Route::put('/outfit-subscriptions/style-profile', [OutfitSubscriptionController::class, 'updateProfile'])->name('auth.outfit-subscriptions.profile.update');
    Route::post('/outfit-subscriptions/plans/{plan}', [OutfitSubscriptionController::class, 'store'])->middleware(['throttle:payment-actions', EnsureIdempotentApiRequest::class])->name('auth.outfit-subscriptions.store');
    Route::post('/outfit-subscriptions/{subscription}/pause', [OutfitSubscriptionController::class, 'pause'])->name('auth.outfit-subscriptions.pause');
    Route::post('/outfit-subscriptions/{subscription}/resume', [OutfitSubscriptionController::class, 'resume'])->name('auth.outfit-subscriptions.resume');
    Route::post('/outfit-subscriptions/{subscription}/cancel', [OutfitSubscriptionController::class, 'cancel'])->name('auth.outfit-subscriptions.cancel');
    Route::post('/outfit-deliveries/{delivery}/issue', [OutfitSubscriptionController::class, 'requestDeliveryIssue'])->name('auth.outfit-deliveries.issue.request');
    Route::get('/settings/sport-integrations/{provider}/connect', [SportIntegrationController::class, 'redirect'])
        ->name('auth.sport-integrations.connect');
    Route::get('/settings/sport-integrations/{provider}/callback', [SportIntegrationController::class, 'callback'])
        ->name('auth.sport-integrations.callback');
    Route::post('/settings/sport-integrations/{account}/sync', [SportIntegrationController::class, 'sync'])
        ->name('auth.sport-integrations.sync');
    Route::delete('/settings/sport-integrations/{account}', [SportIntegrationController::class, 'destroy'])
        ->name('auth.sport-integrations.destroy');
    Route::post('/settings/sport-activities', [SportIntegrationController::class, 'storeActivity'])
        ->name('auth.sport-activities.store');
    Route::delete('/settings/sport-activities', [SportIntegrationController::class, 'destroyActivities'])
        ->name('auth.sport-activities.destroy-all');
    Route::put('/settings/sport-activities/{activity}', [SportIntegrationController::class, 'updateActivity'])
        ->name('auth.sport-activities.update');
    Route::delete('/settings/sport-activities/{activity}', [SportIntegrationController::class, 'destroyActivity'])
        ->name('auth.sport-activities.destroy');
    Route::get('/search', GlobalSearchController::class)->middleware('throttle:global-search')->name('auth.search');
    Route::get('/saved-views', [SavedViewController::class, 'index'])->name('auth.saved-views.index');
    Route::post('/saved-views', [SavedViewController::class, 'store'])->name('auth.saved-views.store');
    Route::put('/saved-views/{savedView}', [SavedViewController::class, 'update'])->whereNumber('savedView')->name('auth.saved-views.update');
    Route::delete('/saved-views/{savedView}', [SavedViewController::class, 'destroy'])->whereNumber('savedView')->name('auth.saved-views.destroy');

    // CLUBS
    Route::get('/clubs', [ClubController::class, 'index'])->middleware('club');
    Route::get('/clubs/{club}', [ClubController::class, 'show'])->name('auth.clubs.show');
    Route::get('/clubs/{club}/administration', [ClubController::class, 'administration'])->name('auth.clubs.administration');
    Route::get('/clubs/{club}/communication', ClubCommunicationPageController::class)->name('auth.clubs.communication');
    Route::get('/clubs/{club}/newsletter', [ClubNewsletterPageController::class, 'show'])->name('auth.clubs.newsletter.show');
    Route::post('/clubs/{club}/newsletter', [ClubNewsletterPageController::class, 'send'])
        ->middleware('throttle:5,1')
        ->name('auth.clubs.newsletter.send');
    Route::post('/clubs', [ClubController::class, 'store'])->name('auth.clubs.store');
    Route::post('/club-name-claims', [ClubNameClaimController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('auth.club-name-claims.store');
    Route::get('/club-name-claims/{claim}/proof', [ClubNameClaimController::class, 'proof'])
        ->name('auth.club-name-claims.proof');
    Route::put('/clubs/{club}', [ClubController::class, 'update'])->middleware('club')->name('auth.clubs.update');
    Route::post('/clubs/{club}/sponsors', [ClubController::class, 'storeSponsor'])->middleware('club')->name('auth.clubs.sponsors.store');
    Route::put('/clubs/{club}/sponsors/{sponsor}', [ClubController::class, 'updateSponsor'])->middleware('club')->name('auth.clubs.sponsors.update');
    Route::delete('/clubs/{club}/sponsors/{sponsor}', [ClubController::class, 'destroySponsor'])->middleware('club')->name('auth.clubs.sponsors.destroy');
    Route::put('/clubs/{club}/members/{user}', [ClubController::class, 'updateMember'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.clubs.members.update');
    Route::post('/clubs/{club}/images', [ClubController::class, 'updateImages'])->name('auth.clubs.images.update');
    Route::post('/clubs/{club}/jobs', [OrganizationJobController::class, 'store'])->name('auth.clubs.jobs.store');
    Route::delete('/clubs/{club}', [ClubController::class, 'destroy'])->middleware(['club', 'throttle:club-deletion-request'])->name('auth.clubs.destroy');
    Route::get('/clubs/{club}/deletion', [ClubDeletionController::class, 'show'])->name('auth.clubs.deletion.show');
    Route::get('/clubs/{club}/settings/deletion', [ClubDeletionController::class, 'settings'])->name('auth.clubs.settings.deletion');
    Route::get('/clubs/{club}/settings/deletion/financial-export', [ClubDeletionController::class, 'export'])->middleware('throttle:club-deletion-financial-export')->name('auth.clubs.deletion.financial-export');
    Route::post('/clubs/{club}/deletion-code', [ClubDeletionController::class, 'sendCode'])->middleware('throttle:club-deletion-code')->name('auth.clubs.deletion.code');
    Route::post('/clubs/{club}/deletion-review', [ClubDeletionController::class, 'requestReview'])->middleware('throttle:club-deletion-review')->name('auth.clubs.deletion.review');
    Route::post('/clubs/{club}/deletion-archive-confirmation', [ClubDeletionController::class, 'confirmArchive'])->middleware('throttle:club-deletion-archive-confirmation')->name('auth.clubs.deletion.archive-confirmation');
    Route::post('/clubs/{club}/deletion', [ClubDeletionController::class, 'requestDeletion'])->middleware('throttle:club-deletion-request')->name('auth.clubs.deletion.request');
    Route::delete('/clubs/{club}/deletion', [ClubDeletionController::class, 'destroy'])->name('auth.clubs.deletion.cancel');
    Route::put('/organization-jobs/{organizationJob}', [OrganizationJobController::class, 'update'])->name('auth.organization-jobs.update');
    Route::delete('/organization-jobs/{organizationJob}', [OrganizationJobController::class, 'destroy'])->name('auth.organization-jobs.destroy');
    Route::get('/club-memberships', [ClubMembershipController::class, 'index'])->name('auth.club-memberships.index');
    Route::get('/club-finance', [ClubMembershipController::class, 'finance'])->name('auth.club-finance.index');
    Route::get('/club-inventory', [ClubInventoryPageController::class, 'index'])->name('auth.club-inventory.index');
    Route::get('/club-staff-scheduling', [ClubStaffSchedulingPageController::class, 'index'])->name('auth.club-staff-scheduling.index');
    Route::get('/planning', [PlanningPageController::class, 'index'])->name('auth.planning.index');
    Route::get('/family-calendar', [PlanningPageController::class, 'family'])->name('auth.family-calendar.index');
    Route::get('/club-memberships/import-template', [ClubMembershipController::class, 'downloadImportTemplate'])->name('auth.club-memberships.import-template');
    Route::post('/clubs/{club}/membership/email-members', [ClubMembershipController::class, 'storeEmailMember'])->name('auth.club-memberships.email-members.store');
    Route::post('/clubs/{club}/membership/email-members/import', [ClubMembershipController::class, 'importEmailMembers'])->name('auth.club-memberships.email-members.import');
    Route::put('/clubs/{club}/membership/sepa-settings', [ClubMembershipController::class, 'updateSepaSettings'])->name('auth.club-memberships.sepa-settings.update');
    Route::put('/clubs/{club}/membership/settings', [ClubMembershipController::class, 'updateMembershipSettings'])->name('auth.club-memberships.settings.update');
    Route::post('/clubs/{club}/membership/types', [ClubMembershipController::class, 'storeMembershipType'])->name('auth.club-memberships.types.store');
    Route::put('/clubs/{club}/membership/types/{membershipType}', [ClubMembershipController::class, 'updateMembershipType'])->name('auth.club-memberships.types.update');
    Route::post('/clubs/{club}/membership/contribution-rules', [ClubMembershipController::class, 'storeContributionRule'])->name('auth.club-memberships.contribution-rules.store');
    Route::put('/clubs/{club}/membership/contribution-rules/{contributionRule}', [ClubMembershipController::class, 'updateContributionRule'])->name('auth.club-memberships.contribution-rules.update');
    Route::delete('/clubs/{club}/membership/contribution-rules/{contributionRule}', [ClubMembershipController::class, 'destroyContributionRule'])->name('auth.club-memberships.contribution-rules.destroy');
    Route::post('/clubs/{club}/membership/dunning-rules', [ClubMembershipController::class, 'storeDunningRule'])->name('auth.club-memberships.dunning-rules.store');
    Route::put('/clubs/{club}/membership/dunning-rules/{dunningRule}', [ClubMembershipController::class, 'updateDunningRule'])->name('auth.club-memberships.dunning-rules.update');
    Route::delete('/clubs/{club}/membership/dunning-rules/{dunningRule}', [ClubMembershipController::class, 'destroyDunningRule'])->name('auth.club-memberships.dunning-rules.destroy');
    Route::post('/clubs/{club}/membership-requests', [ClubMembershipController::class, 'storeMembershipRequest'])->name('auth.club-membership-requests.store');
    Route::delete('/clubs/{club}/membership-requests', [ClubMembershipController::class, 'withdrawMembershipRequest'])->name('auth.club-membership-requests.destroy');
    Route::post('/clubs/{club}/membership-pause-requests', [ClubMembershipController::class, 'storePauseRequest'])->name('auth.club-membership-pause-requests.store');
    Route::post('/clubs/{club}/membership-change-requests', [ClubMembershipController::class, 'storeMembershipChangeRequest'])->name('auth.club-membership-change-requests.store');
    Route::post('/clubs/{club}/membership-termination-requests', [ClubMembershipController::class, 'storeTerminationRequest'])->name('auth.club-membership-termination-requests.store');
    Route::post('/clubs/{club}/membership/leave', [ClubMembershipController::class, 'leaveClub'])->name('auth.club-memberships.leave');
    Route::get('/member-removals/{removal}', [ClubMemberRemovalController::class, 'show'])->name('auth.member-removals.show');
    Route::post('/member-removals/{removal}', [ClubMemberRemovalController::class, 'respond'])->name('auth.member-removals.respond');
    Route::post('/clubs/{club}/membership/removal-objection', [ClubMembershipController::class, 'objectToRemoval'])->name('auth.club-memberships.removal-objection');
    Route::post('/club-membership-requests/{membershipRequest}/approve', [ClubMembershipController::class, 'approveClubRequest'])->name('auth.club-membership-requests.approve');
    Route::post('/club-membership-requests/{membershipRequest}/decline', [ClubMembershipController::class, 'declineClubRequest'])->name('auth.club-membership-requests.decline');
    Route::post('/club-membership-requests/{membershipRequest}/request-information', [ClubMembershipController::class, 'requestClubRequestInformation'])->name('auth.club-membership-requests.request-information');
    Route::post('/club-membership-requests/{membershipRequest}/respond', [ClubMembershipController::class, 'respondToClubRequestInformation'])->name('auth.club-membership-requests.respond');
    Route::post('/club-membership-requests/{membershipRequest}/waitlist', [ClubMembershipController::class, 'waitlistClubRequest'])->name('auth.club-membership-requests.waitlist');
    Route::get('/clubs/{club}/membership/sepa-export', [ClubMembershipController::class, 'exportSepaDebit'])->name('auth.club-memberships.sepa-export');
    Route::post('/club-external-members/{externalMember}/invite', [ClubMembershipController::class, 'inviteEmailMember'])->name('auth.club-memberships.email-members.invite');
    Route::post('/clubs/{club}/club-external-members/{externalMember}/merge/{user}', [ClubMembershipController::class, 'mergeExternalMember'])->name('auth.club-memberships.external-members.merge');
    Route::post('/clubs/{club}/member-timeline', [ClubMemberTimelineController::class, 'store'])->name('auth.club-memberships.timeline.store');
    Route::delete('/clubs/{club}/member-timeline/{timelineEntry}', [ClubMemberTimelineController::class, 'destroy'])->name('auth.club-memberships.timeline.destroy');
    Route::get('/club-member-invitations/token/{token}', [ClubMembershipController::class, 'showExternalInvitation'])->name('auth.club-member-invitations.show');
    Route::get('/club-member-invitations/token/{token}/accept', [ClubMembershipController::class, 'acceptExternalInvitation'])->name('auth.club-member-invitations.accept');
    Route::post('/club-member-invitations/token/{token}/accept', [ClubMembershipController::class, 'acceptExternalInvitation'])->name('auth.club-member-invitations.accept.store');
    Route::post('/club-member-invitations/token/{token}/decline', [ClubMembershipController::class, 'declineExternalInvitation'])->name('auth.club-member-invitations.decline');
    Route::put('/clubs/{club}/membership/{user}', [ClubMembershipController::class, 'updateMember'])->name('auth.club-memberships.members.update');
    Route::delete('/clubs/{club}/membership/{user}', [ClubMembershipController::class, 'removeMember'])->name('auth.club-memberships.members.destroy');
    Route::post('/clubs/{club}/membership/{user}/member-number', [ClubMembershipController::class, 'generateMemberNumber'])->name('auth.club-memberships.members.member-number');
    Route::post('/clubs/{club}/external-members/{externalMember}/member-number', [ClubMembershipController::class, 'generateExternalMemberNumber'])->name('auth.club-memberships.external-members.member-number');
    Route::post('/clubs/{club}/membership/{user}/invoices', [ClubMembershipController::class, 'storeInvoice'])->name('auth.club-memberships.invoices.store');
    Route::put('/membership-invoices/{invoice}', [ClubMembershipController::class, 'updateInvoiceStatus'])->name('auth.club-memberships.invoices.update');
    Route::post('/membership-invoices/{invoice}/replacement', [ClubMembershipController::class, 'replaceCancelledInvoice'])->name('auth.club-memberships.invoices.replacement.store');
    Route::post('/membership-invoices/{invoice}/payments', [ClubMembershipController::class, 'recordPayment'])->name('auth.club-memberships.invoices.payments.store');
    Route::post('/membership-invoices/{invoice}/reminder', [ClubMembershipController::class, 'sendReminder'])->name('auth.club-memberships.invoices.reminder');
    Route::post('/clubs/{club}/membership/finance-entries', [ClubMembershipController::class, 'storeFinanceEntry'])->name('auth.club-memberships.finance-entries.store');
    Route::put('/clubs/{club}/membership/finance-entries/{financeEntry}', [ClubMembershipController::class, 'updateFinanceEntry'])->name('auth.club-memberships.finance-entries.update');
    Route::post('/clubs/{club}/membership/bank-transactions/import', [ClubMembershipController::class, 'importBankTransactions'])->name('auth.club-memberships.bank-transactions.import');
    Route::post('/clubs/{club}/membership/bank-transactions/bulk-confirm', [ClubMembershipController::class, 'bulkConfirmBankTransactions'])->name('auth.club-memberships.bank-transactions.bulk-confirm');
    Route::post('/membership-bank-transactions/{bankTransaction}/confirm', [ClubMembershipController::class, 'confirmBankTransaction'])->name('auth.club-memberships.bank-transactions.confirm');
    Route::post('/membership-bank-transactions/{bankTransaction}/allocate', [ClubMembershipController::class, 'allocateBankTransaction'])->name('auth.club-memberships.bank-transactions.allocate');
    Route::post('/membership-bank-transactions/{bankTransaction}/finance-entry', [ClubMembershipController::class, 'bookBankTransactionAsFinanceEntry'])->name('auth.club-memberships.bank-transactions.finance-entry');
    Route::post('/membership-bank-transactions/{bankTransaction}/sepa-batch', [ClubMembershipController::class, 'settleBankTransactionSepaBatch'])->name('auth.club-memberships.bank-transactions.sepa-batch');
    Route::get('/membership-bank-transactions/{bankTransaction}/donation-receipt', [ClubMembershipController::class, 'downloadBankTransactionDonationReceipt'])->name('auth.club-memberships.bank-transactions.donation-receipt');
    Route::post('/membership-bank-transactions/{bankTransaction}/chargeback', [ClubMembershipController::class, 'bookBankTransactionChargeback'])->name('auth.club-memberships.bank-transactions.chargeback');
    Route::post('/membership-bank-transactions/{bankTransaction}/ignore', [ClubMembershipController::class, 'ignoreBankTransaction'])->name('auth.club-memberships.bank-transactions.ignore');
    Route::post('/membership-bank-transactions/{bankTransaction}/reverse', [ClubMembershipController::class, 'reverseBankTransaction'])->name('auth.club-memberships.bank-transactions.reverse');
    Route::put('/clubs/{club}/membership/datev-settings', [ClubMembershipController::class, 'updateDatevSettings'])->name('auth.club-memberships.datev-settings.update');
    Route::get('/clubs/{club}/membership/datev-export', [ClubMembershipController::class, 'exportDatev'])->name('auth.club-memberships.datev-export');

    // TEAMS
    Route::get('/clubs/{club}/sponsor-partnerships', [ClubSponsorPartnershipController::class, 'index'])->name('auth.club-sponsor-partnerships.index');
    Route::get('/clubs/{club}/sponsor-partnerships/{partnership}', [ClubSponsorPartnershipController::class, 'show'])->name('auth.club-sponsor-partnerships.show');
    Route::post('/clubs/{club}/sponsor-partnerships/{partnership}/decision', [ClubSponsorPartnershipController::class, 'decide'])->name('auth.club-sponsor-partnerships.decide');
    Route::get('/teams', [TeamController::class, 'index'])->name('auth.teams.index');
    Route::get('/teams/{team}', [TeamController::class, 'show'])->name('auth.teams.show');
    Route::get('/teams/{team}/attendance-stats', [TeamController::class, 'attendanceStats'])->name('auth.teams.attendance-stats');
    Route::get('/teams/{team}/penalties', [TeamPenaltyController::class, 'index'])->name('auth.teams.penalties.index');
    Route::post('/teams/{team}/penalty-rules', [TeamPenaltyController::class, 'storeRule'])->name('auth.teams.penalty-rules.store');
    Route::put('/teams/{team}/penalty-rules/{penaltyRule}', [TeamPenaltyController::class, 'updateRule'])->name('auth.teams.penalty-rules.update');
    Route::delete('/teams/{team}/penalty-rules/{penaltyRule}', [TeamPenaltyController::class, 'destroyRule'])->name('auth.teams.penalty-rules.destroy');
    Route::post('/teams/{team}/penalty-fees', [TeamPenaltyController::class, 'storeFee'])->name('auth.teams.penalty-fees.store');
    Route::post('/teams/{team}/penalty-fees/{fee}/paid', [TeamPenaltyController::class, 'markFeePaid'])->name('auth.teams.penalty-fees.paid');
    Route::post('/teams/{team}/penalty-fees/{fee}/cancel', [TeamPenaltyController::class, 'cancelFee'])->name('auth.teams.penalty-fees.cancel');
    Route::post('/teams/{team}/penalty-fees/{fee}/refund', [TeamPenaltyController::class, 'refundFee'])->name('auth.teams.penalty-fees.refund');
    Route::post('/teams', [TeamController::class, 'store'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.teams.store');
    Route::put('/teams/{team}', [TeamController::class, 'update'])->name('auth.teams.update');
    Route::post('/teams/{team}/images', [TeamController::class, 'updateImages'])->name('auth.teams.images.update');
    Route::delete('/teams/{team}', [TeamController::class, 'destroy'])->name('auth.teams.destroy');
    Route::post('/teams/{team}/invite', [TeamController::class, 'invite'])->name('auth.teams.invite');
    Route::post('/teams/{team}/join-requests', [TeamController::class, 'requestJoin'])->name('auth.teams.join-requests.store');
    Route::post('/team-invitations/{invitation}/accept', [TeamController::class, 'acceptInvitation'])
        ->name('auth.team-invitations.accept');
    Route::post('/team-invitations/{invitation}/decline', [TeamController::class, 'declineInvitation'])
        ->name('auth.team-invitations.decline');
    Route::get('/team-invitations/token/{token}/accept', [TeamController::class, 'acceptInvitationByToken'])
        ->name('auth.team-invitations.accept-by-token');
    Route::post('/team-join-requests/{joinRequest}/approve', [TeamController::class, 'approveJoinRequest'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.team-join-requests.approve');
    Route::post('/team-join-requests/{joinRequest}/decline', [TeamController::class, 'declineJoinRequest'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.team-join-requests.decline');
    Route::post('/teams/{team}/members', [TeamController::class, 'storeMember'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.teams.members.store');
    Route::post('/teams/{team}/external-members', [TeamController::class, 'storeExternalMember'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.teams.external-members.store');
    Route::put('/teams/{team}/external-members/{externalMember}', [TeamController::class, 'updateExternalMember'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.teams.external-members.update');
    Route::post('/teams/{team}/external-members/{externalMember}/invite', [TeamController::class, 'inviteExternalMember'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.teams.external-members.invite');
    Route::delete('/teams/{team}/external-members/{externalMember}', [TeamController::class, 'removeExternalMember'])
        ->name('auth.teams.external-members.destroy');
    Route::post('/teams/{team}/broadcast-mail', [TeamController::class, 'sendTeamBroadcastMail'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.teams.broadcast-mail.store');
    Route::post('/team-role-offers/{offer}/{decision}', [TeamRoleOfferController::class, 'respond'])->whereIn('decision', ['accept', 'decline', 'cancel'])->name('auth.team-role-offers.respond');
    Route::put('/teams/{team}/members/{user}', [TeamController::class, 'updateMember'])
        ->middleware(EnsureApiCorsHeaders::class)
        ->name('auth.teams.members.update');
    Route::delete('/teams/{team}/members/{user}', [TeamController::class, 'removeMember'])->name('auth.teams.members.destroy');

    // EVENTS
    Route::get('/events', [EventController::class, 'index'])->name('auth.events.index');
    Route::put('/events/default-filters', [EventController::class, 'saveDefaultFilters'])->name('auth.events.default-filters.update');
    Route::post('/events', [EventController::class, 'store'])->name('auth.events.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('auth.events.show');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('auth.events.edit');
    Route::get('/events/{event}/calendar.ics', [EventCompetitivenessController::class, 'exportIcs'])->name('auth.events.calendar');
    Route::put('/events/{event}', [EventController::class, 'update'])->name('auth.events.update');
    Route::post('/events/{event}/cancel', [EventController::class, 'cancel'])->name('auth.events.cancel');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('auth.events.destroy');

    // EVENT PARTICIPATION
    Route::post('/events/{event}/join', [EventController::class, 'join'])->name('auth.events.join');
    Route::post('/events/{event}/leave', [EventController::class, 'leave'])->name('auth.events.leave');
    Route::put('/events/{event}/attendance', [EventController::class, 'recordAttendance'])->name('auth.events.attendance.update');
    Route::post('/events/{event}/attendance/finalize', [EventController::class, 'finalizeAttendance'])->name('auth.events.attendance.finalize');
    Route::post('/events/{event}/comments', [EventController::class, 'comment'])->name('auth.events.comments.store');
    Route::get('/events/{event}/chat', [EventController::class, 'chat'])->name('auth.events.chat');

    // POSTS
    Route::get('/feed', [PostController::class, 'index'])->name('auth.feed.index');
    Route::get('/posts', [PostController::class, 'index'])->name('auth.posts.index');
    Route::post('/posts', [PostController::class, 'store'])->name('auth.posts.store');
    Route::put('/posts/{post}', [PostController::class, 'update'])->name('auth.posts.update');
    Route::delete('/posts/{post}', [PostController::class, 'destroy'])->name('auth.posts.destroy');
    Route::post('/posts/{post}/helpful', [PostHelpfulController::class, 'toggle'])->name('auth.posts.helpful');

    // JOBS
    Route::get('/jobs', [OrganizationJobController::class, 'publicIndex'])->name('auth.jobs.index');

    // STORIES
    Route::post('/stories', [StoryController::class, 'store'])->name('auth.stories.store');
    Route::post('/stories/{story}/viewed', [StoryController::class, 'viewed'])->name('auth.stories.viewed');
    Route::post('/stories/{story}/react', [StoryController::class, 'react'])->name('auth.stories.react');
    Route::delete('/stories/{story}', [StoryController::class, 'destroy'])->name('auth.stories.destroy');

    // COMMENTS
    Route::get('/posts/{post}/comments', [CommentController::class, 'index'])->name('auth.comments.index');
    Route::post('/posts/{post}/comments', [CommentController::class, 'store'])->name('auth.comments.store');
    Route::put('/comments/{comment}', [CommentController::class, 'update'])->name('auth.comments.update');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('auth.comments.destroy');

    // LIKES
    Route::post('/posts/{post}/like', [LikeController::class, 'togglePost'])->name('auth.posts.like');

    // CONTENT REPORTS
    Route::post('/reports', [ContentReportController::class, 'store'])->name('auth.reports.store');
    Route::post('/reports/{report}/appeal', [ContentReportController::class, 'appeal'])->name('auth.reports.appeal');
    Route::get('/reports/{report}/decision', [ContentReportController::class, 'decision'])->name('auth.reports.decision');

    // CHAT
    Route::get('/conversations', [ConversationController::class, 'index'])->name('auth.conversations.index');
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])->name('auth.conversations.show');
    Route::post('/conversations/{conversation}/request', [\App\Http\Controllers\DirectMessageRequestController::class, 'update'])->middleware('throttle:chat-messages')->name('auth.chat.requests.update');
    Route::post('/conversations', [ConversationController::class, 'store'])->middleware('throttle:chat-messages')->name('auth.conversations.store');
    Route::put('/conversations/{conversation}', [ConversationController::class, 'update'])->name('auth.conversations.update');
    Route::put('/conversations/{conversation}/mute', [ConversationController::class, 'mute'])->name('auth.conversations.mute');
    Route::delete('/conversations/{conversation}/leave', [ConversationController::class, 'leave'])->name('auth.conversations.leave');
    Route::delete('/conversations/{conversation}/clear', [ConversationController::class, 'clear'])->name('auth.conversations.clear');
    Route::delete('/conversations/{conversation}/delete-for-me', [ConversationController::class, 'deleteForMe'])->name('auth.conversations.delete-for-me');
    Route::post('/conversations/{conversation}/members', [ConversationController::class, 'addMembers'])->middleware('throttle:chat-messages')->name('auth.conversations.members.store');
    Route::delete('/conversations/{conversation}/members/{user}', [ConversationController::class, 'removeMember'])->name('auth.conversations.members.destroy');
    Route::put('/conversations/{conversation}/owner', [ConversationController::class, 'transferOwner'])->name('auth.conversations.owner.update');
    Route::put('/conversations/{conversation}/members/{user}/role', [ConversationController::class, 'updateMemberRole'])->name('auth.conversations.members.role.update');
    Route::delete('/conversations/{conversation}', [ConversationController::class, 'destroy'])->name('auth.conversations.destroy');
    Route::post('/conversations/{conversation}/typing', [ConversationController::class, 'typing'])->middleware('throttle:chat-presence')->name('auth.conversations.typing');
    Route::post('/conversation-invitations/{invitation}/accept', [ConversationController::class, 'acceptInvitation'])->name('auth.conversation-invitations.accept');
    Route::post('/conversation-invitations/{invitation}/decline', [ConversationController::class, 'declineInvitation'])->name('auth.conversation-invitations.decline');

    Route::get('/messages', fn () => redirect()->route('auth.conversations.index'))->name('auth.messages.index');
    Route::post('/messages', [MessageController::class, 'store'])->middleware('throttle:chat-messages')->name('auth.messages.store');
    Route::post('/messages/read', [MessageController::class, 'markAsRead'])->name('auth.messages.read');
    Route::post('/messages/{message}/send-now', [MessageController::class, 'sendScheduledNow'])->middleware('throttle:chat-messages')->name('auth.messages.send-now');
    Route::delete('/messages/{message}/hide', [MessageController::class, 'hideForMe'])->name('auth.messages.hide');
    Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->name('auth.messages.destroy');
    Route::post('/messages/{message}/reactions', [MessageController::class, 'react'])->name('auth.messages.reactions.store');

    // FRIENDS
    Route::get('/friends', [FriendController::class, 'index'])->name('auth.friends.index');
    Route::post('/friends/invitations', [FriendController::class, 'store'])->name('auth.friends.invitations.store');
    Route::post('/friends/invitations/{invitation}/accept', [FriendController::class, 'accept'])->name('auth.friends.invitations.accept');
    Route::post('/friends/invitations/{invitation}/decline', [FriendController::class, 'decline'])->name('auth.friends.invitations.decline');
    Route::delete('/friends/invitations/{invitation}', [FriendController::class, 'withdraw'])->name('auth.friends.invitations.withdraw');
    Route::get('/friends/invitations/token/{token}/accept', [FriendController::class, 'acceptByToken'])->name('auth.friends.invitations.accept-by-token');
    Route::delete('/friends/{user}', [FriendController::class, 'destroy'])->name('auth.friends.destroy');

    // FILES
    Route::get('/files', [FileController::class, 'index'])->name('auth.files.index');
    Route::post('/files', [FileController::class, 'store'])->middleware('throttle:file-uploads')->name('auth.files.store');
    Route::post('/files/{file}/share', [FileController::class, 'share'])->middleware('throttle:file-share')->name('auth.files.share');
    Route::put('/files/{file}', [FileController::class, 'update'])->middleware('throttle:file-update')->name('auth.files.update');
    Route::get('/files/{file}/preview', [FileController::class, 'preview'])->middleware('throttle:file-preview')->name('auth.files.preview');
    Route::get('/files/{file}/download', [FileController::class, 'download'])->middleware('throttle:file-downloads')->name('auth.files.download');
    Route::delete('/files/{file}', [FileController::class, 'destroy'])->middleware('throttle:file-delete')->name('auth.files.destroy');

    // FOLDERS
    Route::post('/folders', [FolderController::class, 'store'])->middleware('throttle:file-folder-create')->name('auth.folders.store');
    Route::post('/folders/{folder}/share', [FolderController::class, 'share'])->middleware('throttle:file-share')->name('auth.folders.share');
    Route::put('/folders/{folder}', [FolderController::class, 'update'])->middleware('throttle:file-folder-update')->name('auth.folders.update');
    Route::delete('/folders/{folder}', [FolderController::class, 'destroy'])->middleware('throttle:file-folder-delete')->name('auth.folders.destroy');

    // RIDES
    Route::get('/rides/locations', RideLocationController::class)->middleware('throttle:ride-geocoding')->name('auth.rides.locations');
    Route::get('/rides', [RideController::class, 'index'])->name('auth.rides.index');
    Route::post('/rides', [RideController::class, 'store'])->name('auth.rides.store');
    Route::put('/rides/{ride}', [RideController::class, 'update'])->name('auth.rides.update');
    Route::post('/rides/{ride}/join', [RideController::class, 'join'])->name('auth.rides.join');
    Route::post('/rides/{ride}/price/confirm', [RideController::class, 'confirmPrice'])->name('auth.rides.price.confirm');
    Route::post('/rides/{ride}/requests/{user}/approve', [RideController::class, 'approveRequest'])->name('auth.rides.requests.approve');
    Route::post('/rides/{ride}/requests/{user}/reject', [RideController::class, 'rejectRequest'])->name('auth.rides.requests.reject');
    Route::delete('/rides/{ride}/members/{user}', [RideController::class, 'removeMember'])->name('auth.rides.members.destroy');
    Route::post('/rides/{ride}/leave', [RideController::class, 'leave'])->name('auth.rides.leave');
    Route::delete('/rides/{ride}', [RideController::class, 'destroy'])->name('auth.rides.destroy');

    // NOTIFICATIONS
    Route::get('/notifications', [NotificationController::class, 'index'])->name('auth.notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('auth.notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('auth.notifications.read');
    Route::post('/notifications/{notification}/unread', [NotificationController::class, 'markAsUnread'])->name('auth.notifications.unread');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('auth.notifications.destroy');

});
