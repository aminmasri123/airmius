# Vollständiges statisches Webinventar

Direkte Textreferenz ist nur Testzuordnung, kein Ausführungs- oder Abdeckungsbeweis. Dynamische URLs und Komponenten bleiben unaufgelöst. API-Routen stehen vollständig in route-test-map.json.

## Seiten

| Seite | Render-Quellen | Direkte Tests |
|---|---|---|
| API/Index | Keine statische Referenz | Keine direkte Referenz |
| API/Partials/ApiTokenManager | Keine statische Referenz | Keine direkte Referenz |
| Auth/CompleteProfile | app/Http/Controllers/ProfileCompletionController.php | tests/Feature/ProfileCompletionWebTest.php |
| Auth/ConfirmPassword | Keine statische Referenz | Keine direkte Referenz |
| Auth/Dashboard/Admin/Clubs/Index | app/Http/Controllers/AdminClubController.php | tests/Feature/AdminClubManagementTest.php |
| Auth/Dashboard/Admin/Clubs/Show | app/Http/Controllers/AdminClubWorkspaceController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/ClubVerifications/Index | app/Http/Controllers/ClubVerificationController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/Commerce/ClubPayouts | app/Http/Controllers/ClubPayoutController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/Commerce/Index | app/Http/Controllers/AdminCommerceController.php | tests/Feature/FrontendLocaleBundleContractTest.php |
| Auth/Dashboard/Admin/Invoices/Index | app/Http/Controllers/Api/V1/AdminBackofficeController.php, app/Http/Controllers/InvoiceController.php | tests/Feature/AdminInvoiceManagementTest.php |
| Auth/Dashboard/Admin/MailCenter/Index | app/Http/Controllers/MailCenterController.php | tests/Feature/MailCenterControllerTest.php |
| Auth/Dashboard/Admin/Moderation/Index | app/Http/Controllers/ModerationController.php | tests/Feature/ModerationDsaProcessTest.php |
| Auth/Dashboard/Admin/OperatingContracts/Index | app/Http/Controllers/OperatingContractController.php | tests/Feature/OperatingContractFeatureTest.php |
| Auth/Dashboard/Admin/Operations/Index | app/Http/Controllers/AdminOperationsController.php | tests/Feature/AdminOperationsCenterTest.php |
| Auth/Dashboard/Admin/OutfitSubscriptions/Index | app/Http/Controllers/AdminOutfitSubscriptionPlanController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/Payments/Index | app/Http/Controllers/PaymentController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/ProductAnalytics/Index | app/Http/Controllers/ProductAnalyticsController.php | tests/Feature/ProductAnalyticsPrivacyTest.php |
| Auth/Dashboard/Admin/ProviderCosts/Index | app/Http/Controllers/ProviderCostController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/Settings/Index | app/Http/Controllers/SettingController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/SubscriptionInvoices/Index | app/Http/Controllers/SubscriptionInvoiceController.php | Keine direkte Referenz |
| Auth/Dashboard/Admin/Subscriptions/Index | app/Http/Controllers/SubscriptionPlanController.php | tests/Feature/AdminSubscriptionManagementTest.php |
| Auth/Dashboard/Admin/TrainerApplications/Index | app/Http/Controllers/AccountRoleApplicationController.php | Keine direkte Referenz |
| Auth/Dashboard/Badges/Index | app/Http/Controllers/BadgeController.php | Keine direkte Referenz |
| Auth/Dashboard/Badges/Show | app/Http/Controllers/UserBadgeController.php | Keine direkte Referenz |
| Auth/Dashboard/Badges/UserIndex | app/Http/Controllers/UserBadgeController.php | Keine direkte Referenz |
| Auth/Dashboard/Blogs/Categories | app/Http/Controllers/BlogCategoryController.php | Keine direkte Referenz |
| Auth/Dashboard/Blogs/Index | app/Http/Controllers/BlogPostController.php | tests/Feature/BlogTranslationWorkflowTest.php, tests/Feature/FrontendLocaleBundleContractTest.php |
| Auth/Dashboard/Challenges/Index | app/Http/Controllers/ChallengeController.php | Keine direkte Referenz |
| Auth/Dashboard/Chat/Index | app/Http/Controllers/ConversationController.php | tests/Feature/ConversationPublicLinkTest.php, tests/Feature/MobileWebSmokeTest.php |
| Auth/Dashboard/Chat/Unavailable | app/Http/Controllers/ConversationController.php | tests/Feature/ConversationPublicLinkTest.php |
| Auth/Dashboard/ClubCockpit/Index | app/Http/Controllers/ClubCockpitController.php | tests/Feature/ClubCockpitGovernanceTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Frontend/clubCalendar.test.mjs |
| Auth/Dashboard/ClubCockpit/Shop | app/Http/Controllers/CommerceCheckoutController.php | Keine direkte Referenz |
| Auth/Dashboard/ClubInventory/Index | app/Http/Controllers/ClubInventoryPageController.php | tests/Feature/ClubInventoryApiTest.php, tests/Frontend/clubMetadataRender.test.mjs, tests/Unit/ClubInventoryWebContractTest.php |
| Auth/Dashboard/ClubMemberships/Index | app/Http/Controllers/ClubMembershipController.php | tests/Feature/ClubAuditLogTest.php, tests/Feature/ClubInvoicePaymentStatusTest.php, tests/Feature/ClubMembershipAccessTest.php, tests/Feature/ClubMembershipLifecycleIntegrationTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/Wcag22AccessibilityContractTest.php, tests/Frontend/clubMembershipProspectsRender.test.mjs, tests/Frontend/clubMetadataRender.test.mjs, tests/Frontend/clubYearPeriodsRender.test.mjs, tests/Frontend/contributionPolicyLinkRender.test.mjs, tests/Unit/ClubMembershipImportPreviewContractTest.php, tests/Unit/ClubSurveyWebWorkspaceContractTest.php |
| Auth/Dashboard/ClubMemberships/Removal | app/Http/Controllers/ClubMemberRemovalController.php | Keine direkte Referenz |
| Auth/Dashboard/Clubs/DeletionSettings | app/Http/Controllers/ClubDeletionController.php | Keine direkte Referenz |
| Auth/Dashboard/Clubs/Newsletter | app/Http/Controllers/ClubNewsletterPageController.php | tests/Feature/ClubNewsletterTest.php |
| Auth/Dashboard/Clubs/Profile | app/Http/Controllers/ClubController.php | tests/Feature/ClubMembershipLifecycleIntegrationTest.php, tests/Feature/ClubMetadataConfigurationTest.php, tests/Feature/ClubOrganizationStructureTest.php, tests/Feature/ClubProfileSplitPermissionsTest.php, tests/Frontend/clubBrandingRender.test.mjs, tests/Frontend/clubContactMasterDataRender.test.mjs, tests/Frontend/clubGovernanceRender.test.mjs, tests/Frontend/clubLegalMasterDataRender.test.mjs, tests/Frontend/clubMembershipChangeRender.test.mjs, tests/Frontend/clubMetadataRender.test.mjs, tests/Frontend/clubOrganizationRender.test.mjs, tests/Frontend/clubPolicyDocumentsRender.test.mjs, tests/Frontend/clubYearPeriodsRender.test.mjs, tests/Unit/ClubMemberCardWebContractTest.php |
| Auth/Dashboard/ClubStaffScheduling/Index | app/Http/Controllers/ClubStaffSchedulingPageController.php | Keine direkte Referenz |
| Auth/Dashboard/Commerce/BankTransfer | app/Http/Controllers/CommerceCheckoutController.php | Keine direkte Referenz |
| Auth/Dashboard/Commerce/Cart | app/Http/Controllers/CommerceCheckoutController.php | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Unit/MarketplacePhase30WebReadinessContractTest.php |
| Auth/Dashboard/Commerce/Index | app/Http/Controllers/CommerceCheckoutController.php | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/CriticalCheckoutExperienceContractTest.php, tests/Feature/MarketplaceProductSubmissionTest.php, tests/Feature/Wcag22AccessibilityContractTest.php, tests/Unit/MarketplacePhase30WebReadinessContractTest.php, tests/Unit/SponsorCampaignWebReadinessContractTest.php |
| Auth/Dashboard/Commerce/ProductShow | app/Http/Controllers/CommerceCheckoutController.php | tests/Feature/CheckoutIdempotencySecurityTest.php |
| Auth/Dashboard/Commerce/WebsiteProject | app/Http/Controllers/Api/V1/WebsiteProjectController.php | Keine direkte Referenz |
| Auth/Dashboard/Events/Edit | app/Http/Controllers/EventController.php | Keine direkte Referenz |
| Auth/Dashboard/Events/Index | app/Http/Controllers/EventController.php | tests/Feature/EventIndexTest.php, tests/Feature/MobileWebSmokeTest.php |
| Auth/Dashboard/Events/Show | app/Http/Controllers/EventController.php | tests/Feature/EventFileContextWorkflowTest.php, tests/Feature/EventParticipationWebFlowTest.php, tests/Feature/EventRouteWorkflowTest.php, tests/Frontend/clubMetadataRender.test.mjs, tests/Frontend/clubYearPeriodsRender.test.mjs |
| Auth/Dashboard/Feed/Index | app/Http/Controllers/PostController.php | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/FeedTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/PersonaPermissionMatrixTest.php |
| Auth/Dashboard/Files/Index | app/Http/Controllers/FileController.php | tests/Feature/EventFileContextWorkflowTest.php, tests/Feature/FileManagerFeatureTest.php |
| Auth/Dashboard/Friends/Index | app/Http/Controllers/FriendController.php | tests/Feature/Wcag22AccessibilityContractTest.php |
| Auth/Dashboard/GamificationRules/Index | app/Http/Controllers/GamificationRuleController.php | Keine direkte Referenz |
| Auth/Dashboard/Index | app/Http/Controllers/DashboardController.php | tests/Feature/DashboardDailyFlowTest.php, tests/Feature/MobileWebSmokeTest.php |
| Auth/Dashboard/Learning/MyCourses | app/Http/Controllers/PublicLearningController.php | Keine direkte Referenz |
| Auth/Dashboard/Learning/Studio | app/Http/Controllers/LearningStudioController.php | tests/Feature/LearningStudioTest.php, tests/Feature/Wcag22AccessibilityContractTest.php |
| Auth/Dashboard/Maturity/Index | app/Http/Controllers/DashboardController.php | tests/Feature/MaturityWebSessionApiTest.php |
| Auth/Dashboard/MediaGuidelines/Index | app/Http/Controllers/MediaGuidelineController.php | tests/Unit/PlatformAdminPhase33SecurityContractTest.php |
| Auth/Dashboard/Notifications/Index | app/Http/Controllers/NotificationController.php | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| Auth/Dashboard/Nutrition/Index | app/Http/Controllers/NutritionController.php | tests/Feature/NutritionFeatureTest.php |
| Auth/Dashboard/OutfitSubscriptions/Index | app/Http/Controllers/OutfitSubscriptionController.php | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/CriticalCheckoutExperienceContractTest.php, tests/Unit/SubscriptionPhase31WebReadinessContractTest.php |
| Auth/Dashboard/Planning/FamilyCalendar | app/Http/Controllers/PlanningPageController.php | Keine direkte Referenz |
| Auth/Dashboard/Planning/Index | app/Http/Controllers/PlanningPageController.php | Keine direkte Referenz |
| Auth/Dashboard/Recruiting/Index | app/Http/Controllers/RecruitingPipelineController.php | tests/Feature/RecruitingPipelineContractTest.php |
| Auth/Dashboard/Rides/Index | app/Http/Controllers/RideController.php | tests/Feature/RideFeatureTest.php, tests/Unit/Phase29To40WebMobileParityContractTest.php, tests/Unit/RideSharingPhase38ContractTest.php |
| Auth/Dashboard/RolesPermissions/Index | app/Http/Controllers/RolePermissionController.php | Keine direkte Referenz |
| Auth/Dashboard/Settings/DataErasure | app/Http/Controllers/UserDataErasureController.php | Keine direkte Referenz |
| Auth/Dashboard/Settings/Index | app/Http/Controllers/UserSettingsController.php | tests/Feature/ClubInvoicePaymentStatusTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/NavigationModulesTest.php, tests/Feature/SettingsLazyLoadingTest.php, tests/Feature/Wcag22AccessibilityContractTest.php, tests/Unit/SubscriptionPhase31WebReadinessContractTest.php |
| Auth/Dashboard/SponsorApplications/Create | app/Http/Controllers/AccountRoleApplicationController.php | Keine direkte Referenz |
| Auth/Dashboard/Sponsors/Index | app/Http/Controllers/SponsorController.php | tests/Feature/FrontendLocaleBundleContractTest.php |
| Auth/Dashboard/SponsorWorkspace/Index | app/Http/Controllers/SponsorWorkspaceController.php | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/RoleExperienceTest.php, tests/Feature/SponsorAgencyWorkspaceContractTest.php, tests/Unit/SponsorCampaignWebReadinessContractTest.php |
| Auth/Dashboard/SportMap/Index | app/Http/Controllers/SportMapController.php | tests/Feature/SportMapFeatureTest.php |
| Auth/Dashboard/SportMatching/Index | app/Http/Controllers/SportMatchingController.php | tests/Feature/SportMatchingFeatureTest.php, tests/Feature/Wcag22AccessibilityContractTest.php |
| Auth/Dashboard/Sports/Index | app/Http/Controllers/SportAdminController.php | tests/Feature/SportAdminControllerTest.php |
| Auth/Dashboard/Subscriptions/BankTransfer | app/Http/Controllers/SubscriptionCheckoutController.php | Keine direkte Referenz |
| Auth/Dashboard/Support/Index | app/Http/Controllers/SupportCenterController.php | tests/Feature/SupportCenterWebTest.php, tests/Unit/Phase29To40WebMobileParityContractTest.php, tests/Unit/SupportHelpPhase39ContractTest.php |
| Auth/Dashboard/Teams/Index | app/Http/Controllers/ClubController.php, app/Http/Controllers/TeamController.php | tests/Feature/InertiaPayloadBudgetTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/Wcag22AccessibilityContractTest.php, tests/Frontend/clubMetadataRender.test.mjs, tests/Unit/TeamLifecycleWorkspaceContractTest.php |
| Auth/Dashboard/Teams/Profile | app/Http/Controllers/TeamController.php | tests/Feature/TeamDailyLifeApiTest.php |
| Auth/Dashboard/TrainerCockpit/Index | app/Http/Controllers/TrainerCockpitController.php | tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/TrainerCockpitWeeklyControlTest.php |
| Auth/Dashboard/TrainerCockpit/Resignation | app/Http/Controllers/TrainerResignationController.php | Keine direkte Referenz |
| Auth/Dashboard/Training/ExerciseEdit | app/Http/Controllers/TrainingExercisePageController.php | tests/Feature/TrainingSharedExerciseContentTest.php |
| Auth/Dashboard/Training/ExerciseLibrary | app/Http/Controllers/TrainingExercisePageController.php | Keine direkte Referenz |
| Auth/Dashboard/Training/Index | app/Http/Controllers/TrainingController.php | tests/Feature/TrainingWorkspaceIndexTest.php, tests/Feature/Wcag22AccessibilityContractTest.php, tests/Unit/AppShellAccessibilityContractTest.php, tests/Unit/TrainingModalArchitectureContractTest.php, tests/Unit/TrainingWorkspaceSurfaceContractTest.php |
| Auth/Dashboard/Training/LogCreate | app/Http/Controllers/TrainingController.php | tests/Feature/EventRouteWorkflowTest.php, tests/Feature/TrainingRouteWorkflowTest.php, tests/Feature/TrainingWorkflowIntegrationTest.php, tests/Unit/AppShellAccessibilityContractTest.php |
| Auth/Dashboard/Training/LogShow | app/Http/Controllers/TrainingController.php | Keine direkte Referenz |
| Auth/Dashboard/Training/PlanItemEdit | app/Http/Controllers/TrainingController.php | tests/Feature/TrainingExerciseContentTest.php, tests/Unit/TrainingModalArchitectureContractTest.php |
| Auth/Dashboard/Training/PlanItemShow | app/Http/Controllers/TrainingController.php | Keine direkte Referenz |
| Auth/Dashboard/Users/Create | app/Http/Controllers/MemberController.php | Keine direkte Referenz |
| Auth/Dashboard/Users/Edit | app/Http/Controllers/MemberController.php | Keine direkte Referenz |
| Auth/Dashboard/Users/Index | app/Http/Controllers/MemberController.php, app/Http/Controllers/UserController.php | tests/Feature/MemberIndexFeatureTest.php |
| Auth/Dashboard/Users/Profile | app/Http/Controllers/UserController.php | tests/Feature/UserSportCvProfileTest.php |
| Auth/Dashboard/WorkAutomation/Index | app/Http/Controllers/WorkAutomationPageController.php | tests/Feature/WorkAutomationJobTest.php |
| Auth/Dashboard/Workspaces/Index | app/Http/Controllers/RoleWorkspaceController.php | Keine direkte Referenz |
| Auth/ForgotPassword | Keine statische Referenz | Keine direkte Referenz |
| Auth/GuardianConsent/Pending | app/Http/Controllers/GuardianConsentController.php | tests/Feature/ProfileCompletionWebTest.php |
| Auth/Login | Keine statische Referenz | Keine direkte Referenz |
| Auth/Register | Keine statische Referenz | Keine direkte Referenz |
| Auth/ResetPassword | routes/web.php | Keine direkte Referenz |
| Auth/Suspended | Keine statische Referenz | Keine direkte Referenz |
| Auth/TwoFactorChallenge | Keine statische Referenz | Keine direkte Referenz |
| Auth/VerifyEmail | Keine statische Referenz | Keine direkte Referenz |
| Errors/Forbidden | Keine statische Referenz | tests/Feature/ClubMembershipAccessTest.php |
| Guardian/Children | app/Http/Controllers/GuardianAccessController.php | tests/Feature/PersonaPermissionMatrixTest.php |
| Guardian/CreateAccount | app/Http/Controllers/GuardianAccessController.php | Keine direkte Referenz |
| Guardian/Login | app/Http/Controllers/GuardianAccessController.php | Keine direkte Referenz |
| Guardian/Verify | app/Http/Controllers/GuardianAccessController.php | Keine direkte Referenz |
| Guest/Blog/Index | app/Http/Controllers/BlogPostController.php | tests/Feature/BlogPublicTest.php, tests/Feature/BlogTranslationWorkflowTest.php, tests/Feature/LocalizedBlogFeedTest.php |
| Guest/Blog/Show | app/Http/Controllers/BlogPostController.php | tests/Feature/BlogPublicTest.php, tests/Feature/BlogTranslationWorkflowTest.php, tests/Feature/LocalizedBlogFeedTest.php |
| Guest/Discovery/Cities | app/Http/Controllers/PublicDiscoveryController.php | tests/Feature/PublicDiscoverySeoTest.php |
| Guest/Discovery/Show | app/Http/Controllers/PublicDiscoveryController.php | tests/Feature/PublicDiscoverySeoTest.php |
| Guest/E-Learning | app/Http/Controllers/PublicLearningController.php, app/Http/Controllers/PublicMarketplaceController.php | tests/Feature/GuestExperienceOptimizationTest.php |
| Guest/Events | app/Http/Controllers/PublicDiscoveryController.php | tests/Feature/PublicDiscoverySeoTest.php |
| Guest/Gamification | routes/guest.php | Keine direkte Referenz |
| Guest/Jobs | app/Http/Controllers/OrganizationJobController.php | Keine direkte Referenz |
| Guest/LearningCertificateVerify | app/Http/Controllers/PublicLearningController.php | tests/Feature/LearningStudioTest.php |
| Guest/LearningCourseShow | app/Http/Controllers/PublicLearningController.php | tests/Feature/Wcag22AccessibilityContractTest.php |
| Guest/Marketplace | app/Http/Controllers/PublicMarketplaceController.php | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/CriticalCheckoutExperienceContractTest.php, tests/Feature/GuestExperienceOptimizationTest.php, tests/Feature/PublicMarketplaceTest.php, tests/Feature/StagingHttpDeliveryAuditTest.php |
| Guest/MarketplaceBankTransfer | app/Http/Controllers/CommerceCheckoutController.php | Keine direkte Referenz |
| Guest/MarketplaceOrderStatus | app/Http/Controllers/CommerceCheckoutController.php | Keine direkte Referenz |
| Guest/MarketplaceProductShow | app/Http/Controllers/PublicMarketplaceController.php | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/CriticalCheckoutExperienceContractTest.php, tests/Feature/PublicMarketplaceTest.php |
| Guest/MarketplaceProviderShow | app/Http/Controllers/PublicMarketplaceController.php | Keine direkte Referenz |
| Guest/MarketplaceWishlist | app/Http/Controllers/PublicMarketplaceController.php | tests/Feature/PublicMarketplaceTest.php |
| Guest/NewsletterStatus | app/Http/Controllers/ClubNewsletterPageController.php | tests/Feature/ClubNewsletterTest.php |
| Guest/Pricing | app/Http/Controllers/PricingController.php | tests/Feature/ClubSubscriptionPermissionTest.php, tests/Feature/GuestPricingCheckoutSecurityTest.php, tests/Frontend/pricingUx.test.mjs |
| Guest/Sponsors | app/Http/Controllers/PublicSponsorController.php | Keine direkte Referenz |
| Guest/Sportarten | app/Http/Controllers/PublicDiscoveryController.php | tests/Feature/PublicDiscoverySeoTest.php |
| Guest/Top-Inhalte | routes/guest.php | Keine direkte Referenz |
| Guest/Vereine | app/Http/Controllers/PublicClubController.php | tests/Feature/PublicDiscoverySeoTest.php |
| Guest/Werbeagentur | routes/guest.php | Keine direkte Referenz |
| Legal/Show | app/Http/Controllers/LegalPageController.php | tests/Feature/CookieTrackingConsentTest.php, tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| Maintenance | Keine statische Referenz | tests/Feature/ClubInventoryApiTest.php, tests/Feature/MaintenanceCustomizationTest.php, tests/Feature/PublicMachineEndpointsMaintenanceTest.php, tests/Frontend/maintenanceRender.test.mjs |
| PrivacyPolicy | Keine statische Referenz | Keine direkte Referenz |
| Profile/Partials/DeleteUserForm | Keine statische Referenz | tests/Feature/LocalizedLegalGuestPagesTest.php |
| Profile/Partials/LogoutOtherBrowserSessionsForm | Keine statische Referenz | Keine direkte Referenz |
| Profile/Partials/TwoFactorAuthenticationForm | Keine statische Referenz | Keine direkte Referenz |
| Profile/Partials/UpdatePasswordForm | Keine statische Referenz | Keine direkte Referenz |
| Profile/Partials/UpdateProfileInformationForm | Keine statische Referenz | Keine direkte Referenz |
| Profile/Show | Keine statische Referenz | Keine direkte Referenz |
| TermsOfService | Keine statische Referenz | Keine direkte Referenz |
| Welcome | routes/guest.php | tests/Feature/CookieTrackingConsentTest.php, tests/Feature/LocalizedGuestSeoTest.php, tests/Feature/MobileAdminCommerceParityApiTest.php, tests/Feature/RegistrationTest.php, tests/Feature/WelcomePublicTest.php |

## Webrouten

| Methode | URL | Name | Direkte Tests |
|---|---|---|---|
| GET/HEAD | // | welcome | tests/Feature/CookieTrackingConsentTest.php, tests/Feature/LocalizedGuestSeoTest.php, tests/Feature/LocalizedWebManifestTest.php, tests/Feature/PublicSeoTest.php, tests/Feature/SecurityHeadersTest.php, tests/Feature/WelcomePublicTest.php |
| GET/HEAD | /abos | guest.pricing | tests/Feature/AgencyAdsOptimizationContractTest.php, tests/Feature/ClubSubscriptionPermissionTest.php, tests/Feature/GuestPricingCheckoutSecurityTest.php, tests/Feature/PublicSeoTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /account/confirm-email-change/{token} | account.email-change.confirm | Keine direkte Referenz |
| GET/HEAD | /admin/badges | admin.badges.index | Keine direkte Referenz |
| POST | /admin/badges | admin.badges.store | Keine direkte Referenz |
| PUT | /admin/badges/{badge} | admin.badges.update | Keine direkte Referenz |
| DELETE | /admin/badges/{badge} | admin.badges.destroy | Keine direkte Referenz |
| GET/HEAD | /admin/blog-categories | blog-categories.index | Keine direkte Referenz |
| POST | /admin/blog-categories | blog-categories.store | Keine direkte Referenz |
| PUT | /admin/blog-categories/{blogCategory} | blog-categories.update | Keine direkte Referenz |
| DELETE | /admin/blog-categories/{blogCategory} | blog-categories.destroy | Keine direkte Referenz |
| GET/HEAD | /admin/blogs | blogs.index | tests/Feature/BlogTranslationWorkflowTest.php |
| POST | /admin/blogs | blogs.store | tests/Feature/BlogPublicTest.php, tests/Feature/BlogTranslationWorkflowTest.php |
| POST | /admin/blogs/content-images | blogs.content-images.store | tests/Unit/PlatformAdminPhase33SecurityContractTest.php |
| PUT | /admin/blogs/{blogPost} | blogs.update | tests/Feature/BlogPublicTest.php |
| DELETE | /admin/blogs/{blogPost} | blogs.destroy | Keine direkte Referenz |
| GET/HEAD | /admin/blogs/{blogPost}/preview | blogs.preview | tests/Feature/BlogPublicTest.php |
| POST | /admin/club-subscriptions/{subscription}/cancel | admin.club-subscriptions.cancel | Keine direkte Referenz |
| POST | /admin/club-subscriptions/{subscription}/renew | admin.club-subscriptions.renew | Keine direkte Referenz |
| GET/HEAD | /admin/club-verifications | admin.club-verifications.index | Keine direkte Referenz |
| PUT | /admin/club-verifications/{club}/approve | admin.club-verifications.approve | tests/Feature/MobilePlatformAdminApiTest.php |
| PUT | /admin/club-verifications/{club}/reject | admin.club-verifications.reject | Keine direkte Referenz |
| GET/HEAD | /admin/clubs | admin.clubs.index | tests/Feature/AdminClubManagementTest.php |
| GET/HEAD | /admin/clubs/{club} | admin.clubs.show | tests/Feature/AdminClubWorkspaceTest.php |
| PATCH | /admin/clubs/{club} | admin.clubs.update | Keine direkte Referenz |
| DELETE | /admin/clubs/{club} | admin.clubs.destroy | tests/Feature/AdminClubManagementTest.php |
| PUT | /admin/clubs/{club}/subscription | admin.clubs.subscription.update | tests/Feature/AdminSubscriptionManagementTest.php |
| PATCH | /admin/clubs/{club}/verification-status | admin.clubs.verification-status.update | Keine direkte Referenz |
| GET/HEAD | /admin/commerce | admin.commerce.index | tests/Feature/MobileAdminCommerceParityApiTest.php |
| POST | /admin/commerce/addons | admin.commerce.addons.store | Keine direkte Referenz |
| PUT | /admin/commerce/addons/{addon} | admin.commerce.addons.update | Keine direkte Referenz |
| POST | /admin/commerce/campaigns | admin.commerce.campaigns.store | Keine direkte Referenz |
| PUT | /admin/commerce/campaigns/{campaign} | admin.commerce.campaigns.update | Keine direkte Referenz |
| PUT | /admin/commerce/campaigns/{campaign}/status | admin.commerce.campaigns.status.update | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /admin/commerce/club-payouts | admin.club-payouts.index | Keine direkte Referenz |
| PUT | /admin/commerce/club-payouts/accounts/{account} | admin.club-payouts.review | tests/Feature/ClubPayoutAccountTest.php |
| POST | /admin/commerce/club-payouts/items/{item} | admin.club-payouts.transfer | tests/Feature/ClubPayoutAccountTest.php |
| POST | /admin/commerce/coupons | admin.commerce.coupons.store | tests/Feature/AdminCommerceListsExportTest.php |
| PUT | /admin/commerce/coupons/{coupon} | admin.commerce.coupons.update | Keine direkte Referenz |
| DELETE | /admin/commerce/coupons/{coupon} | admin.commerce.coupons.destroy | Keine direkte Referenz |
| GET/HEAD | /admin/commerce/export.csv | admin.commerce.export.csv | Keine direkte Referenz |
| PUT | /admin/commerce/marketplace-commissions | admin.commerce.marketplace-commissions.update | Keine direkte Referenz |
| POST | /admin/commerce/marketplace-visuals | admin.commerce.marketplace-visuals.update | Keine direkte Referenz |
| GET/HEAD | /admin/commerce/orders/{order}/credit-note | admin.commerce.orders.credit-note | Keine direkte Referenz |
| GET/HEAD | /admin/commerce/orders/{order}/invoice | admin.commerce.orders.invoice | Keine direkte Referenz |
| PUT | /admin/commerce/orders/{order}/issue | admin.commerce.orders.issue | Keine direkte Referenz |
| POST | /admin/commerce/orders/{order}/issue/reply | admin.commerce.orders.issue.reply | Keine direkte Referenz |
| POST | /admin/commerce/orders/{order}/mark-paid | admin.commerce.orders.mark-paid | tests/Feature/TariffAccountAccessTest.php |
| POST | /admin/commerce/orders/{order}/refund | admin.commerce.orders.refund | Keine direkte Referenz |
| PUT | /admin/commerce/orders/{order}/shipping | admin.commerce.orders.shipping | Keine direkte Referenz |
| PUT | /admin/commerce/payout-profiles/{profile} | admin.commerce.payout-profiles.update | Keine direkte Referenz |
| PUT | /admin/commerce/payouts/{payout}/paid | admin.commerce.payouts.paid | Keine direkte Referenz |
| POST | /admin/commerce/payouts/{user} | admin.commerce.payouts.create | Keine direkte Referenz |
| POST | /admin/commerce/products | admin.commerce.products.store | tests/Feature/AdminAreaSecurityTest.php |
| POST | /admin/commerce/products/bulk | admin.commerce.products.bulk | tests/Feature/MobileAdminCommerceParityApiTest.php |
| PUT | /admin/commerce/products/{product} | admin.commerce.products.update | tests/Feature/AdminAreaSecurityTest.php |
| DELETE | /admin/commerce/products/{product} | admin.commerce.products.destroy | Keine direkte Referenz |
| POST | /admin/commerce/products/{product}/stock | admin.commerce.products.stock.adjust | Keine direkte Referenz |
| PUT | /admin/commerce/returns/{returnRequest} | admin.commerce.returns.update | Keine direkte Referenz |
| PUT | /admin/commerce/seller-applications/{sellerApplication} | admin.commerce.seller-applications.update | Keine direkte Referenz |
| PUT | /admin/commerce/settings | admin.commerce.settings.update | Keine direkte Referenz |
| POST | /admin/commerce/shipping-rates | admin.commerce.shipping-rates.store | Keine direkte Referenz |
| PUT | /admin/commerce/shipping-rates/{shippingRate} | admin.commerce.shipping-rates.update | Keine direkte Referenz |
| POST | /admin/commerce/tax-rates | admin.commerce.tax-rates.store | Keine direkte Referenz |
| PUT | /admin/commerce/tax-rates/{taxRate} | admin.commerce.tax-rates.update | Keine direkte Referenz |
| PUT | /admin/commerce/website-requests/{websiteRequest} | admin.commerce.website-requests.update | Keine direkte Referenz |
| GET/HEAD | /admin/gamification | gamification-rules.index | Keine direkte Referenz |
| PUT | /admin/gamification | gamification-rules.update | Keine direkte Referenz |
| GET/HEAD/POST/PUT/PATCH/DELETE/OPTIONS | /admin/inactive-users | admin.inactive-users.index | Keine direkte Referenz |
| GET/HEAD | /admin/invoices | invoices.index | tests/Feature/AdminInvoiceManagementTest.php, tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/MobileBackofficeParityTest.php |
| POST | /admin/invoices | invoices.store | tests/Feature/AdminInvoiceManagementTest.php, tests/Feature/ClubNumberRangeIntegrationTest.php, tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/MobileBackofficeParityTest.php |
| DELETE | /admin/invoices/{invoice} | invoices.destroy | tests/Feature/AdminInvoiceManagementTest.php |
| PUT | /admin/invoices/{invoice}/status | invoices.status.update | tests/Feature/AdminInvoiceManagementTest.php |
| PUT | /admin/learning/courses/{course}/quality | admin.learning.courses.quality.update | Keine direkte Referenz |
| GET/HEAD | /admin/mail-center | admin.mail-center.index | tests/Feature/MailCenterControllerTest.php |
| PUT | /admin/mail-center/preferences | admin.mail-center.preferences.update | tests/Feature/MailCenterControllerTest.php |
| PUT | /admin/mail-center/senders/{category} | admin.mail-center.senders.update | tests/Feature/MailCenterControllerTest.php |
| POST | /admin/mail-center/senders/{category}/test | admin.mail-center.senders.test | Keine direkte Referenz |
| POST | /admin/mail-center/{mailDelivery}/resend | admin.mail-center.resend | Keine direkte Referenz |
| PUT | /admin/mail-center/{mailDelivery}/resolve | admin.mail-center.resolve | tests/Feature/MailCenterControllerTest.php |
| GET/HEAD | /admin/media-guidelines | admin.media-guidelines.index | Keine direkte Referenz |
| POST | /admin/media-guidelines/visuals | admin.media-guidelines.visuals.update | Keine direkte Referenz |
| GET/HEAD | /admin/members | members.index | tests/Feature/AdminCreatedUserProvisioningTest.php, tests/Feature/GlobalSearchTest.php, tests/Feature/MemberIndexFeatureTest.php |
| POST | /admin/members | members.store | tests/Feature/AdminCreatedUserProvisioningTest.php |
| GET/HEAD | /admin/members/create | members.create | Keine direkte Referenz |
| PUT | /admin/members/{user} | members.update | tests/Feature/AdminAreaSecurityTest.php |
| DELETE | /admin/members/{user} | members.destroy | tests/Feature/AdminAreaSecurityTest.php, tests/Unit/RideSharingPhase38ContractTest.php |
| GET/HEAD | /admin/members/{user}/edit | members.edit | tests/Feature/AdminAreaSecurityTest.php, tests/Feature/ClubMemberDuplicateMergeTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /admin/members/{user}/inactivity-notice | admin.members.inactivity-notice | Keine direkte Referenz |
| GET/HEAD | /admin/moderation | admin.moderation.index | tests/Feature/AdminOperationsCenterTest.php, tests/Feature/ModerationDsaProcessTest.php |
| PUT | /admin/moderation/flags/{flag} | admin.moderation.flags.update | tests/Feature/ModerationDsaProcessTest.php |
| PUT | /admin/moderation/reports/{report} | admin.moderation.reports.update | tests/Feature/ModerationDsaProcessTest.php |
| PUT | /admin/moderation/reports/{report}/appeal | admin.moderation.reports.appeal.update | tests/Feature/ModerationDsaProcessTest.php |
| GET/HEAD | /admin/operating-contracts | admin.operating-contracts.index | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/OperatingContractFeatureTest.php |
| POST | /admin/operating-contracts | admin.operating-contracts.store | tests/Feature/OperatingContractFeatureTest.php |
| PUT | /admin/operating-contracts/{operatingContract} | admin.operating-contracts.update | tests/Feature/OperatingContractFeatureTest.php |
| DELETE | /admin/operating-contracts/{operatingContract} | admin.operating-contracts.destroy | tests/Feature/OperatingContractFeatureTest.php |
| GET/HEAD | /admin/operations | admin.operations.index | tests/Feature/AdminOperationsCenterTest.php |
| GET/HEAD | /admin/operations/data | admin.operations.data | tests/Feature/AdminOperationsCenterTest.php |
| PUT | /admin/outfit-deliveries/{delivery} | admin.outfit-deliveries.update | Keine direkte Referenz |
| DELETE | /admin/outfit-deliveries/{delivery} | admin.outfit-deliveries.destroy | Keine direkte Referenz |
| POST | /admin/outfit-deliveries/{delivery}/delivered | admin.outfit-deliveries.delivered | Keine direkte Referenz |
| PUT | /admin/outfit-deliveries/{delivery}/issue | admin.outfit-deliveries.issue.update | tests/Feature/OutfitSubscriptionModuleTest.php |
| POST | /admin/outfit-deliveries/{delivery}/shipped | admin.outfit-deliveries.shipped | tests/Feature/OutfitSubscriptionModuleTest.php |
| POST | /admin/outfit-subscription-plans | admin.outfit-subscription-plans.store | tests/Feature/OutfitSubscriptionModuleTest.php |
| PUT | /admin/outfit-subscription-plans/{plan} | admin.outfit-subscription-plans.update | Keine direkte Referenz |
| DELETE | /admin/outfit-subscription-plans/{plan} | admin.outfit-subscription-plans.destroy | tests/Feature/OutfitSubscriptionModuleTest.php |
| GET/HEAD | /admin/outfit-subscriptions | admin.outfit-subscriptions.index | Keine direkte Referenz |
| POST | /admin/outfit-subscriptions/visuals | admin.outfit-subscriptions.visuals.update | Keine direkte Referenz |
| DELETE | /admin/outfit-subscriptions/{subscription} | admin.outfit-subscriptions.destroy | Keine direkte Referenz |
| POST | /admin/outfit-subscriptions/{subscription}/cancel | admin.outfit-subscriptions.cancel | Keine direkte Referenz |
| POST | /admin/outfit-subscriptions/{subscription}/mark-paid | admin.outfit-subscriptions.mark-paid | tests/Feature/OutfitSubscriptionModuleTest.php |
| POST | /admin/outfit-subscriptions/{subscription}/mark-unpaid | admin.outfit-subscriptions.mark-unpaid | Keine direkte Referenz |
| POST | /admin/outfit-subscriptions/{subscription}/payment-reminder | admin.outfit-subscriptions.payment-reminder | Keine direkte Referenz |
| PUT | /admin/outfit-subscriptions/{subscription}/shipping-address | admin.outfit-subscriptions.shipping-address.update | tests/Feature/OutfitSubscriptionModuleTest.php |
| GET/HEAD | /admin/payments | payments.index | tests/Feature/ClubWorkspaceIsolationTest.php |
| POST | /admin/payments | payments.store | Keine direkte Referenz |
| DELETE | /admin/payments/{payment} | payments.destroy | Keine direkte Referenz |
| POST | /admin/permissions | permissions.store | Keine direkte Referenz |
| GET/HEAD | /admin/product-analytics | admin.product-analytics.index | tests/Feature/ProductAnalyticsPrivacyTest.php |
| GET/HEAD | /admin/provider-costs | admin.provider-costs.index | Keine direkte Referenz |
| GET/HEAD | /admin/role-assignments | role-assignments.index | Keine direkte Referenz |
| PATCH | /admin/role-assignments/{user} | role-assignments.update | Keine direkte Referenz |
| POST | /admin/roles | roles.store | Keine direkte Referenz |
| GET/HEAD | /admin/roles-permissions | roles-permissions.index | Keine direkte Referenz |
| PUT | /admin/roles/{role} | roles.update | tests/Feature/AdminAreaSecurityTest.php |
| DELETE | /admin/roles/{role} | roles.destroy | Keine direkte Referenz |
| GET/HEAD | /admin/settings | admin.settings.index | tests/Feature/AdminAreaSecurityTest.php, tests/Feature/NotificationRoutingContractTest.php |
| PUT | /admin/settings | admin.settings.update | tests/Feature/NotificationRoutingContractTest.php |
| GET/HEAD | /admin/sponsor-applications | admin.sponsor-applications.index | tests/Feature/NotificationRoutingContractTest.php |
| PUT | /admin/sponsor-applications/{application}/approve | admin.sponsor-applications.approve | tests/Feature/RoleApplicationTest.php |
| PUT | /admin/sponsor-applications/{application}/reject | admin.sponsor-applications.reject | Keine direkte Referenz |
| POST | /admin/sponsor-partnerships/{partnership}/decision | sponsors.partnerships.decision | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /admin/sponsors | sponsors.index | tests/Feature/TariffAccountAccessTest.php |
| POST | /admin/sponsors | sponsors.store | Keine direkte Referenz |
| PUT | /admin/sponsors/{sponsor} | sponsors.update | Keine direkte Referenz |
| DELETE | /admin/sponsors/{sponsor} | sponsors.destroy | Keine direkte Referenz |
| POST | /admin/sponsors/{sponsor}/review | sponsors.review | tests/Unit/SponsorProfileReviewTest.php |
| GET/HEAD | /admin/sports | admin.sports.index | tests/Feature/SportAdminControllerTest.php |
| POST | /admin/sports | admin.sports.store | tests/Feature/AdminAreaSecurityTest.php, tests/Feature/SportAdminControllerTest.php |
| PUT | /admin/sports/{sport} | admin.sports.update | tests/Feature/SportAdminControllerTest.php |
| DELETE | /admin/sports/{sport} | admin.sports.destroy | tests/Feature/SportAdminControllerTest.php |
| POST | /admin/subscription-checkouts/{checkout}/mark-paid | admin.subscription-checkouts.mark-paid | tests/Feature/AdminSubscriptionManagementTest.php |
| GET/HEAD | /admin/subscription-invoices | admin.subscription-invoices.index | Keine direkte Referenz |
| GET/HEAD | /admin/subscription-invoices/{subscriptionInvoice}/download | admin.subscription-invoices.download | Keine direkte Referenz |
| POST | /admin/subscription-invoices/{subscriptionInvoice}/mark-paid | admin.subscription-invoices.mark-paid | Keine direkte Referenz |
| PUT | /admin/subscription-plans/{subscriptionPlan} | admin.subscription-plans.update | tests/Feature/AdminSubscriptionManagementTest.php |
| GET/HEAD | /admin/subscriptions | admin.subscriptions.index | tests/Feature/AdminSubscriptionManagementTest.php |
| GET/HEAD | /admin/trainer-applications | admin.trainer-applications.index | Keine direkte Referenz |
| PUT | /admin/trainer-applications/{application}/approve | admin.trainer-applications.approve | tests/Feature/RoleApplicationTest.php |
| PUT | /admin/trainer-applications/{application}/reject | admin.trainer-applications.reject | tests/Feature/RoleApplicationTest.php |
| POST | /admin/user-subscriptions/{subscription}/cancel | admin.user-subscriptions.cancel | Keine direkte Referenz |
| POST | /admin/user-subscriptions/{subscription}/renew | admin.user-subscriptions.renew | Keine direkte Referenz |
| GET/HEAD | /admin/users | users.index | tests/Feature/AdminSubscriptionManagementTest.php |
| POST | /admin/users | users.store | Keine direkte Referenz |
| GET/HEAD | /admin/users/create | users.create | tests/Feature/AdminCreatedUserProvisioningTest.php |
| PUT | /admin/users/{user} | users.update | Keine direkte Referenz |
| DELETE | /admin/users/{user} | users.destroy | Keine direkte Referenz |
| GET/HEAD | /admin/users/{user}/edit | users.edit | tests/Feature/AdminAreaSecurityTest.php, tests/Feature/MobilePlatformAdminApiTest.php, tests/Feature/UserRoleAssignmentTest.php |
| PUT | /admin/users/{user}/subscription | admin.users.subscription.update | tests/Feature/AdminSubscriptionManagementTest.php, tests/Feature/UserSubscriptionAccountManagementTest.php |
| GET/HEAD | /ads/active | ads.active | tests/Feature/AdDeliveryPlacementTest.php, tests/Feature/AgencyAdsOptimizationContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /ads/impression | — | tests/Feature/PromotedPostDeliveryTest.php |
| GET/HEAD | /ads/posts/{post} | — | Keine direkte Referenz |
| GET/HEAD | /ads/{campaign}/click | ads.click | tests/Feature/AgencyAdsOptimizationContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /ads/{campaign}/conversion | ads.conversion | tests/Feature/AdConversionConsentTest.php |
| GET/HEAD | /agb | terms.show | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /auth/{provider}/callback | social-auth.callback | Keine direkte Referenz |
| GET/HEAD | /auth/{provider}/redirect | social-auth.redirect | Keine direkte Referenz |
| GET/HEAD | /badges | auth.badges.index | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /badges/{userBadge} | auth.badges.show | Keine direkte Referenz |
| GET/HEAD | /billing/invoices/{kind}/{invoice}/download | auth.billing.invoices.download | tests/Feature/MemberBillingInvoiceAccessTest.php |
| POST | /billing/invoices/{kind}/{invoice}/question | auth.billing.invoices.question | Keine direkte Referenz |
| GET/HEAD | /blog | guest.blog.index | tests/Feature/BlogPublicTest.php, tests/Feature/BlogTranslationWorkflowTest.php, tests/Feature/LocalizedBlogFeedTest.php, tests/Feature/PublicSeoTest.php |
| GET/HEAD | /blog/kategorie/{blogCategory} | guest.blog.category | tests/Feature/BlogPublicTest.php, tests/Feature/LocalizedBlogFeedTest.php |
| GET/HEAD | /blog/rss.xml | guest.blog.rss | tests/Feature/BlogPublicTest.php, tests/Feature/BlogTranslationWorkflowTest.php, tests/Feature/GuestExperienceOptimizationTest.php, tests/Feature/LocalizedBlogFeedTest.php, tests/Feature/PublicMachineEndpointsMaintenanceTest.php, tests/Feature/StagingHttpDeliveryAuditTest.php, tests/Unit/PublicContentPhase40ContractTest.php |
| GET/HEAD | /blog/{blogPost} | guest.blog.show | tests/Feature/BlogPublicTest.php, tests/Feature/BlogTranslationWorkflowTest.php, tests/Feature/LocalizedBlogFeedTest.php, tests/Feature/PublicSeoTest.php |
| GET/POST/HEAD | /broadcasting/auth | — | Keine direkte Referenz |
| GET/HEAD | /card | auth.commerce.cart.index | Keine direkte Referenz |
| GET/HEAD | /cart | auth.commerce.cart.redirect | Keine direkte Referenz |
| GET/HEAD | /challenges | auth.challenges.index | Keine direkte Referenz |
| GET/HEAD | /checkout/commerce/{order}/bank-transfer | commerce-checkout.bank-transfer.show | Keine direkte Referenz |
| GET/HEAD | /checkout/commerce/{order}/cancel | commerce-checkout.cancel | tests/Feature/PaymentCancellationSecurityTest.php |
| GET/HEAD | /checkout/commerce/{order}/success | commerce-checkout.success | Keine direkte Referenz |
| GET/HEAD | /checkout/csrf-token | checkout.csrf-token | Keine direkte Referenz |
| GET/HEAD | /checkout/guest-commerce/{order}/{token}/bank-transfer | commerce-checkout.guest.bank-transfer.show | tests/Feature/PublicMarketplaceTest.php |
| GET/HEAD | /checkout/guest-commerce/{order}/{token}/cancel | commerce-checkout.guest.cancel | tests/Feature/PaymentCancellationSecurityTest.php |
| GET/HEAD | /checkout/guest-commerce/{order}/{token}/success | commerce-checkout.guest.success | Keine direkte Referenz |
| GET/HEAD | /checkout/outfit-subscriptions/{subscription}/cancel | outfit-subscription-checkout.cancel | tests/Feature/PaymentCancellationSecurityTest.php |
| GET/HEAD | /checkout/outfit-subscriptions/{subscription}/success | outfit-subscription-checkout.success | Keine direkte Referenz |
| GET/HEAD | /checkout/subscriptions/{checkout}/bank-transfer | subscription-checkout.bank-transfer.show | Keine direkte Referenz |
| GET/HEAD | /checkout/subscriptions/{checkout}/cancel | subscription-checkout.cancel | tests/Feature/GuestPricingCheckoutSecurityTest.php |
| GET/HEAD | /checkout/subscriptions/{checkout}/success | subscription-checkout.success | Keine direkte Referenz |
| POST | /checkout/subscriptions/{subscriptionPlan} | subscription-checkout.store | tests/Feature/ClubSubscriptionPermissionTest.php, tests/Feature/GuestPricingCheckoutSecurityTest.php |
| GET/HEAD | /club-cockpit | auth.club-cockpit.index | tests/Feature/AdminSubscriptionManagementTest.php, tests/Feature/ClubCockpitGovernanceTest.php, tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/RoleExperienceTest.php, tests/Feature/StagedRolloutAcceptanceContractTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Frontend/navigationUx.test.mjs |
| POST | /club-external-members/{externalMember}/invite | auth.club-memberships.email-members.invite | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /club-inventory | auth.club-inventory.index | tests/Feature/ClubInventoryApiTest.php, tests/Feature/DocumentedWorkspaceRoutesTest.php, tests/Feature/SelfServiceChannelGapMatrixContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /club-member-invitations/token/{token}/accept | auth.club-member-invitations.accept | tests/Feature/ClubMemberInvitationFlowTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /club-membership-requests/{membershipRequest}/approve | auth.club-membership-requests.approve | tests/Feature/ClubContributionProrationTest.php, tests/Feature/ClubMembershipApplicationFlowTest.php, tests/Feature/ClubMembershipLifecycleIntegrationTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php |
| POST | /club-membership-requests/{membershipRequest}/decline | auth.club-membership-requests.decline | tests/Feature/ClubMembershipApplicationFlowTest.php, tests/Feature/ClubMembershipLifecycleIntegrationTest.php |
| POST | /club-membership-requests/{membershipRequest}/request-information | auth.club-membership-requests.request-information | Keine direkte Referenz |
| POST | /club-membership-requests/{membershipRequest}/respond | auth.club-membership-requests.respond | Keine direkte Referenz |
| POST | /club-membership-requests/{membershipRequest}/waitlist | auth.club-membership-requests.waitlist | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /club-memberships | auth.club-memberships.index | tests/Feature/ClubAuditLogTest.php, tests/Feature/ClubInvoicePaymentStatusTest.php, tests/Feature/ClubMembershipAccessTest.php, tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/NotificationCenterFeatureTest.php, tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/SelfServiceChannelGapMatrixContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /club-memberships/import-template | auth.club-memberships.import-template | Keine direkte Referenz |
| GET/HEAD | /club-staff-scheduling | auth.club-staff-scheduling.index | Keine direkte Referenz |
| GET/HEAD | /club-work-automation | auth.work-automation.index | tests/Feature/WorkAutomationJobTest.php |
| GET/HEAD | /clubs | — | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/MobileWebSmokeTest.php |
| POST | /clubs | auth.clubs.store | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/RoleApplicationTest.php |
| GET/HEAD | /clubs/{club} | auth.clubs.show | tests/Feature/ClubDeletionLifecycleTest.php, tests/Feature/ClubMemberInvitationFlowTest.php, tests/Feature/ClubMembershipChangeRequestTest.php, tests/Feature/ClubMembershipLifecycleIntegrationTest.php, tests/Feature/ClubPermissionsTest.php, tests/Feature/ClubProfileSplitPermissionsTest.php, tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/NotificationCenterFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /clubs/{club} | auth.clubs.update | Keine direkte Referenz |
| DELETE | /clubs/{club} | auth.clubs.destroy | tests/Feature/ClubDeletionLifecycleTest.php |
| POST | /clubs/{club}/club-external-members/{externalMember}/merge/{user} | auth.club-memberships.external-members.merge | Keine direkte Referenz |
| GET/HEAD | /clubs/{club}/deletion | auth.clubs.deletion.show | Keine direkte Referenz |
| POST | /clubs/{club}/deletion | auth.clubs.deletion.request | tests/Feature/ClubDeletionLifecycleTest.php |
| DELETE | /clubs/{club}/deletion | auth.clubs.deletion.cancel | tests/Feature/ClubDeletionLifecycleTest.php |
| POST | /clubs/{club}/deletion-archive-confirmation | auth.clubs.deletion.archive-confirmation | tests/Feature/ClubFinancialClosingExportTest.php |
| POST | /clubs/{club}/deletion-code | auth.clubs.deletion.code | Keine direkte Referenz |
| POST | /clubs/{club}/deletion-review | auth.clubs.deletion.review | Keine direkte Referenz |
| POST | /clubs/{club}/external-members/{externalMember}/member-number | auth.club-memberships.external-members.member-number | tests/Feature/ClubNumberRangeIntegrationTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /clubs/{club}/images | auth.clubs.images.update | Keine direkte Referenz |
| POST | /clubs/{club}/jobs | auth.clubs.jobs.store | tests/Feature/OrganizationJobPermissionTest.php |
| POST | /clubs/{club}/member-timeline | auth.club-memberships.timeline.store | Keine direkte Referenz |
| DELETE | /clubs/{club}/member-timeline/{timelineEntry} | auth.club-memberships.timeline.destroy | Keine direkte Referenz |
| GET/HEAD | /clubs/{club}/members/{child}/guardians | auth.clubs.members.guardians.index | tests/Feature/ClubGuardianRelationshipManagementTest.php |
| POST | /clubs/{club}/members/{child}/guardians | auth.clubs.members.guardians.store | tests/Feature/ClubGuardianRelationshipManagementTest.php |
| POST | /clubs/{club}/members/{child}/guardians/{relationship}/accept | auth.clubs.members.guardians.accept | Keine direkte Referenz |
| POST | /clubs/{club}/members/{child}/guardians/{relationship}/decline | auth.clubs.members.guardians.decline | Keine direkte Referenz |
| POST | /clubs/{club}/members/{child}/guardians/{relationship}/primary | auth.clubs.members.guardians.primary | Keine direkte Referenz |
| POST | /clubs/{club}/members/{child}/guardians/{relationship}/revoke | auth.clubs.members.guardians.revoke | Keine direkte Referenz |
| OPTIONS | /clubs/{club}/members/{user} | auth.clubs.members.update.options | Keine direkte Referenz |
| PUT | /clubs/{club}/members/{user} | auth.clubs.members.update | tests/Feature/ClubPermissionsTest.php |
| GET/HEAD | /clubs/{club}/members/{user}/relationships | auth.clubs.members.relationships.index | Keine direkte Referenz |
| POST | /clubs/{club}/members/{user}/relationships | auth.clubs.members.relationships.store | Keine direkte Referenz |
| POST | /clubs/{club}/membership-change-requests | auth.club-membership-change-requests.store | tests/Feature/ClubMembershipLifecycleIntegrationTest.php |
| POST | /clubs/{club}/membership-pause-requests | auth.club-membership-pause-requests.store | Keine direkte Referenz |
| POST | /clubs/{club}/membership-requests | auth.club-membership-requests.store | tests/Feature/ClubMembershipApplicationFlowTest.php, tests/Feature/ClubMembershipLifecycleIntegrationTest.php, tests/Feature/TariffAccountAccessTest.php |
| DELETE | /clubs/{club}/membership-requests | auth.club-membership-requests.destroy | tests/Feature/ClubMembershipApplicationFlowTest.php |
| POST | /clubs/{club}/membership-termination-requests | auth.club-membership-termination-requests.store | tests/Feature/ClubMembershipLifecycleIntegrationTest.php |
| POST | /clubs/{club}/membership/bank-transactions/import | auth.club-memberships.bank-transactions.import | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /clubs/{club}/membership/contribution-rules | auth.club-memberships.contribution-rules.store | tests/Feature/ClubContributionRulesTest.php, tests/Feature/ClubPermissionsTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /clubs/{club}/membership/contribution-rules/{contributionRule} | auth.club-memberships.contribution-rules.update | Keine direkte Referenz |
| GET/HEAD | /clubs/{club}/membership/datev-export | auth.club-memberships.datev-export | tests/Feature/TariffAccountAccessTest.php |
| PUT | /clubs/{club}/membership/datev-settings | auth.club-memberships.datev-settings.update | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| POST | /clubs/{club}/membership/email-members | auth.club-memberships.email-members.store | tests/Feature/TariffAccountAccessTest.php |
| POST | /clubs/{club}/membership/email-members/import | auth.club-memberships.email-members.import | tests/Feature/ClubMembershipImportFlowTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /clubs/{club}/membership/finance-entries | auth.club-memberships.finance-entries.store | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php |
| PUT | /clubs/{club}/membership/finance-entries/{financeEntry} | auth.club-memberships.finance-entries.update | tests/Feature/ClubSepaSettlementTest.php |
| POST | /clubs/{club}/membership/leave | auth.club-memberships.leave | tests/Feature/ClubMembershipLifecycleIntegrationTest.php |
| POST | /clubs/{club}/membership/removal-objection | auth.club-memberships.removal-objection | tests/Feature/ClubMembershipLifecycleIntegrationTest.php |
| GET/HEAD | /clubs/{club}/membership/sepa-export | auth.club-memberships.sepa-export | tests/Feature/TariffAccountAccessTest.php |
| PUT | /clubs/{club}/membership/sepa-settings | auth.club-memberships.sepa-settings.update | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| PUT | /clubs/{club}/membership/settings | auth.club-memberships.settings.update | tests/Feature/ClubPermissionsTest.php |
| POST | /clubs/{club}/membership/types | auth.club-memberships.types.store | tests/Feature/ClubMembershipLifecycleIntegrationTest.php |
| PUT | /clubs/{club}/membership/types/{membershipType} | auth.club-memberships.types.update | Keine direkte Referenz |
| PUT | /clubs/{club}/membership/{user} | auth.club-memberships.members.update | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/MembershipStatusNotificationTest.php |
| DELETE | /clubs/{club}/membership/{user} | auth.club-memberships.members.destroy | tests/Feature/ClubAuditLogTest.php |
| POST | /clubs/{club}/membership/{user}/invoices | auth.club-memberships.invoices.store | tests/Feature/ClubAuditLogTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /clubs/{club}/membership/{user}/member-number | auth.club-memberships.members.member-number | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /clubs/{club}/newsletter | auth.clubs.newsletter.show | tests/Feature/ClubNewsletterTest.php |
| POST | /clubs/{club}/newsletter | auth.clubs.newsletter.send | Keine direkte Referenz |
| GET/HEAD | /clubs/{club}/settings/deletion | auth.clubs.settings.deletion | Keine direkte Referenz |
| GET/HEAD | /clubs/{club}/settings/deletion/financial-export | auth.clubs.deletion.financial-export | tests/Feature/ClubFinancialClosingExportTest.php |
| GET/HEAD | /clubs/{club}/shop | auth.club-shop | tests/Feature/MobileCommerceSellerApiTest.php |
| PATCH | /clubs/{club}/shop/items/{item} | auth.club-shop.fulfill | Keine direkte Referenz |
| PUT | /clubs/{club}/shop/payout-account | auth.club-shop.account | tests/Feature/ClubPayoutAccountTest.php |
| POST | /clubs/{club}/sponsors | auth.clubs.sponsors.store | tests/Feature/ClubSponsorPermissionsTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /clubs/{club}/sponsors/{sponsor} | auth.clubs.sponsors.update | tests/Feature/ClubSponsorPermissionsTest.php, tests/Feature/TariffAccountAccessTest.php |
| DELETE | /clubs/{club}/sponsors/{sponsor} | auth.clubs.sponsors.destroy | tests/Feature/ClubSponsorPermissionsTest.php |
| PUT | /comments/{comment} | auth.comments.update | tests/Feature/FeedTest.php |
| DELETE | /comments/{comment} | auth.comments.destroy | tests/Feature/FeedTest.php |
| GET/HEAD | /commerce | auth.commerce.index | tests/Feature/MarketplaceProductSubmissionTest.php, tests/Feature/PaymentCancellationSecurityTest.php, tests/Feature/PublicMarketplaceTest.php, tests/Feature/RoleExperienceTest.php |
| POST | /commerce/addons/{addon} | auth.commerce.addons.checkout | tests/Feature/CommerceClubPermissionTest.php |
| POST | /commerce/campaigns | auth.commerce.campaigns.store | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /commerce/campaigns/{campaign} | auth.commerce.campaigns.update | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| DELETE | /commerce/campaigns/{campaign} | auth.commerce.campaigns.destroy | Keine direkte Referenz |
| POST | /commerce/campaigns/{campaign}/groups | auth.commerce.campaigns.groups.store | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| POST | /commerce/campaigns/{campaign}/groups/{group}/creatives | auth.commerce.campaigns.groups.creatives.store | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| POST | /commerce/campaigns/{campaign}/payment | auth.commerce.campaigns.payment | tests/Feature/TariffAccountAccessTest.php |
| PUT | /commerce/campaigns/{campaign}/status | auth.commerce.campaigns.status.update | Keine direkte Referenz |
| POST | /commerce/cart/checkout | auth.commerce.cart.checkout | tests/Feature/CheckoutIdempotencySecurityTest.php |
| PUT | /commerce/cart/items/{item} | auth.commerce.cart.items.update | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| DELETE | /commerce/cart/items/{item} | auth.commerce.cart.items.destroy | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| POST | /commerce/cart/items/{product} | auth.commerce.cart.items.store | Keine direkte Referenz |
| GET/HEAD | /commerce/documents/{order}/{type} | commerce.documents.signed | Keine direkte Referenz |
| POST | /commerce/my-products/{product} | auth.commerce.my-products.update | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| DELETE | /commerce/my-products/{product} | auth.commerce.my-products.destroy | Keine direkte Referenz |
| PUT | /commerce/my-products/{product}/status | auth.commerce.my-products.status.update | Keine direkte Referenz |
| POST | /commerce/orders/{order}/cancel | auth.commerce.orders.cancel | tests/Feature/PublicMarketplaceTest.php |
| GET/HEAD | /commerce/orders/{order}/credit-note | auth.commerce.orders.credit-note | Keine direkte Referenz |
| GET/HEAD | /commerce/orders/{order}/invoice | auth.commerce.orders.invoice | Keine direkte Referenz |
| POST | /commerce/orders/{order}/issue | auth.commerce.orders.issue | Keine direkte Referenz |
| POST | /commerce/orders/{order}/returns | auth.commerce.orders.returns.store | Keine direkte Referenz |
| POST | /commerce/payout-profile | auth.commerce.payout-profile.store | Keine direkte Referenz |
| POST | /commerce/payouts/request | auth.commerce.payouts.request | Keine direkte Referenz |
| POST | /commerce/products | auth.commerce.products.store | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/MarketplaceProductSubmissionTest.php, tests/Feature/PublicMarketplaceTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /commerce/products/import | auth.commerce.products.import | Keine direkte Referenz |
| GET/HEAD | /commerce/products/import-template | auth.commerce.products.import-template | Keine direkte Referenz |
| GET/HEAD | /commerce/products/{product} | auth.commerce.products.show | Keine direkte Referenz |
| POST | /commerce/products/{product} | auth.commerce.products.checkout | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/MobileCommerceSellerApiTest.php, tests/Feature/PublicMarketplaceTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /commerce/provider-locations | auth.commerce.provider-locations.store | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /commerce/provider-locations/{location} | auth.commerce.provider-locations.update | Keine direkte Referenz |
| DELETE | /commerce/provider-locations/{location} | auth.commerce.provider-locations.destroy | Keine direkte Referenz |
| POST | /commerce/provider-profile | auth.commerce.provider-profile.store | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /commerce/seller-application | auth.commerce.seller-application.store | Keine direkte Referenz |
| GET/HEAD | /commerce/website-projects/{websiteRequest} | auth.commerce.website-project.page | Keine direkte Referenz |
| POST | /commerce/website-requests | auth.commerce.website-requests.store | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| PATCH | /commerce/website-requests/{websiteRequest} | auth.commerce.website-project.update | tests/Feature/WebsiteProjectCollaborationTest.php |
| POST | /commerce/website-requests/{websiteRequest}/messages | auth.commerce.website-project.messages | tests/Feature/WebsiteProjectTest.php |
| GET/HEAD | /commerce/website-requests/{websiteRequest}/project | auth.commerce.website-project.show | tests/Feature/WebsiteProjectTest.php |
| POST | /commerce/website-requests/{websiteRequest}/withdraw | auth.commerce.website-project.withdraw | tests/Feature/WebsiteProjectCollaborationTest.php |
| GET/HEAD | /community-richtlinien | legal.community | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| POST | /conversation-invitations/{invitation}/accept | auth.conversation-invitations.accept | tests/Feature/ChatSecurityTest.php |
| POST | /conversation-invitations/{invitation}/decline | auth.conversation-invitations.decline | Keine direkte Referenz |
| GET/HEAD | /conversations | auth.conversations.index | tests/Feature/ChatSecurityTest.php, tests/Feature/MobileChatMessageApiTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /conversations | auth.conversations.store | tests/Feature/ChatSecurityTest.php, tests/Feature/CommunicationScopeSafetyRegressionTest.php, tests/Feature/MinorSafetyConceptTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /conversations/{conversation} | auth.conversations.show | tests/Feature/ConversationPublicLinkTest.php |
| PUT | /conversations/{conversation} | auth.conversations.update | tests/Feature/ChatSecurityTest.php |
| DELETE | /conversations/{conversation} | auth.conversations.destroy | tests/Feature/ChatSecurityTest.php |
| DELETE | /conversations/{conversation}/clear | auth.conversations.clear | tests/Feature/ChatSecurityTest.php |
| DELETE | /conversations/{conversation}/leave | auth.conversations.leave | Keine direkte Referenz |
| POST | /conversations/{conversation}/members | auth.conversations.members.store | tests/Feature/ChatSecurityTest.php |
| DELETE | /conversations/{conversation}/members/{user} | auth.conversations.members.destroy | tests/Feature/ChatSecurityTest.php |
| PUT | /conversations/{conversation}/members/{user}/role | auth.conversations.members.role.update | tests/Feature/ChatSecurityTest.php |
| PUT | /conversations/{conversation}/mute | auth.conversations.mute | tests/Feature/ChatSecurityTest.php |
| PUT | /conversations/{conversation}/owner | auth.conversations.owner.update | tests/Feature/ChatSecurityTest.php |
| POST | /conversations/{conversation}/typing | auth.conversations.typing | Keine direkte Referenz |
| GET/HEAD | /cookies | legal.cookies | tests/Feature/CookieTrackingConsentTest.php, tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /country-catalog | country-catalog.index | tests/Feature/CountryCatalogTest.php |
| POST | /country-catalog | country-catalog.store | tests/Feature/CountryCatalogTest.php |
| GET/HEAD | /dashboard | auth.dashboard | tests/Feature/AccountSuspensionEnforcementTest.php, tests/Feature/ClubDeletionLifecycleTest.php, tests/Feature/DashboardDailyFlowTest.php, tests/Feature/GuardianAccessFlowTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/RoleExperienceTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /dashboard/maturity | auth.maturity.index | tests/Feature/MaturityWebSessionApiTest.php, tests/Feature/TariffAccountAccessTest.php |
| PATCH | /dashboard/preferences | auth.dashboard.preferences.update | tests/Feature/DashboardDailyFlowTest.php |
| GET/HEAD | /daten-loeschen | legal.data-erasure | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php, tests/Feature/PrivacyRightsProcessTest.php, tests/Feature/UserDataErasureTest.php |
| GET/HEAD | /datenschutz | policy.show | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /documents/club-sepa-fee-recharge-credits/{credit} | club-sepa-fee-recharge-credits.documents.signed | Keine direkte Referenz |
| GET/HEAD | /e-learning | guest.e-learning | tests/Feature/GuestExperienceOptimizationTest.php, tests/Feature/LearningCourseTranslationWorkflowTest.php, tests/Feature/LearningDiscoveryTest.php, tests/Feature/LearningStudioTest.php, tests/Feature/LocalizedWebManifestTest.php, tests/Feature/MarketplaceProductSubmissionTest.php, tests/Feature/ObservabilityReadinessTest.php, tests/Feature/StagingHttpDeliveryAuditTest.php |
| GET/HEAD | /e-learning/certificates/{code} | guest.learning.certificates.verify | tests/Feature/LearningCertificateVerificationTest.php, tests/Feature/LearningStudioTest.php |
| GET/HEAD | /e-learning/courses/{course} | guest.learning.courses.show | tests/Feature/GlobalSearchTest.php, tests/Feature/LearningCourseTranslationWorkflowTest.php, tests/Feature/LearningStudioTest.php |
| GET/HEAD | /eltern-login | guardian-access.create | tests/Unit/GuardianPhase32WebReadinessContractTest.php |
| POST | /eltern-login | guardian-access.store | tests/Feature/GuardianAccessFlowTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Unit/GuardianPhase32WebReadinessContractTest.php |
| GET/HEAD | /eltern-login/code | guardian-access.verify | tests/Feature/GuardianAccessFlowTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /eltern-login/code | guardian-access.confirm | tests/Feature/GuardianAccessFlowTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /eltern/einladungen/{relationship}/ablehnen | guardian-access.invitations.decline | Keine direkte Referenz |
| POST | /eltern/einladungen/{relationship}/annehmen | guardian-access.invitations.accept | Keine direkte Referenz |
| GET/HEAD | /eltern/kinder | guardian-access.children | tests/Feature/GuardianAccessFlowTest.php, tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /eltern/kinder/{child}/ablehnen | guardian-access.children.reject | tests/Feature/GuardianAccessFlowTest.php |
| PUT | /eltern/kinder/{child}/widerrufen | guardian-access.children.revoke | tests/Feature/GuardianAccessFlowTest.php |
| PUT | /eltern/kinder/{child}/zustimmen | guardian-access.children.approve | tests/Feature/GuardianAccessFlowTest.php |
| GET/HEAD | /eltern/konto-erstellen | guardian-access.account.create | Keine direkte Referenz |
| POST | /eltern/konto-erstellen | guardian-access.account.store | tests/Feature/GuardianAccessFlowTest.php |
| POST | /eltern/logout | guardian-access.destroy | Keine direkte Referenz |
| POST | /email/verification-notification | verification.send | Keine direkte Referenz |
| GET/HEAD | /email/verify | verification.notice | tests/Feature/EmailVerificationTest.php |
| GET/HEAD | /email/verify/{id}/{hash} | verification.verify | tests/Feature/EmailVerificationTest.php |
| GET/HEAD | /events | auth.events.index | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/EventIndexTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /events | auth.events.store | tests/Feature/EventCreationPermissionTest.php, tests/Feature/EventParticipationWebFlowTest.php, tests/Feature/EventRouteWorkflowTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /events/default-filters | auth.events.default-filters.update | Keine direkte Referenz |
| GET/HEAD | /events/{event} | auth.events.show | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/EventFileContextWorkflowTest.php, tests/Feature/EventParticipationWebFlowTest.php, tests/Feature/EventRouteWorkflowTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /events/{event} | auth.events.update | Keine direkte Referenz |
| DELETE | /events/{event} | auth.events.destroy | Keine direkte Referenz |
| PUT | /events/{event}/attendance | auth.events.attendance.update | tests/Feature/EventParticipationWebFlowTest.php |
| POST | /events/{event}/attendance/finalize | auth.events.attendance.finalize | Keine direkte Referenz |
| GET/HEAD | /events/{event}/calendar.ics | auth.events.calendar | tests/Feature/EventCalendarExportTest.php |
| POST | /events/{event}/cancel | auth.events.cancel | tests/Feature/EventParticipationWebFlowTest.php |
| GET/HEAD | /events/{event}/chat | auth.events.chat | Keine direkte Referenz |
| POST | /events/{event}/comments | auth.events.comments.store | Keine direkte Referenz |
| GET/HEAD | /events/{event}/edit | auth.events.edit | Keine direkte Referenz |
| POST | /events/{event}/join | auth.events.join | tests/Feature/EventParticipationWebFlowTest.php, tests/Feature/ServerLocalizationContractTest.php |
| POST | /events/{event}/leave | auth.events.leave | Keine direkte Referenz |
| GET/HEAD | /family-calendar | auth.family-calendar.index | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /feed | auth.feed.index | tests/Feature/FeedTest.php, tests/Feature/FriendsPostTest.php, tests/Feature/MinorSafetyConceptTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/NavigationModulesTest.php, tests/Feature/NotificationCenterFeatureTest.php, tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/PrivatePostTest.php, tests/Feature/RoleExperienceTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /files | auth.files.index | tests/Feature/DocumentedWorkspaceRoutesTest.php, tests/Feature/EventFileContextWorkflowTest.php, tests/Feature/FileManagerFeatureTest.php, tests/Feature/SelfServiceChannelGapMatrixContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /files | auth.files.store | tests/Feature/FileManagerFeatureTest.php, tests/Feature/SelfServiceChannelGapMatrixContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /files/{file} | auth.files.update | tests/Feature/FileManagerFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| DELETE | /files/{file} | auth.files.destroy | tests/Feature/FileManagerFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /files/{file}/download | auth.files.download | tests/Feature/FileFolderPermissionAuditTest.php, tests/Feature/FileManagerFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /files/{file}/preview | auth.files.preview | tests/Feature/ChatSecurityTest.php |
| POST | /files/{file}/share | auth.files.share | tests/Feature/TariffAccountAccessTest.php |
| POST | /folders | auth.folders.store | tests/Feature/FileManagerFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /folders/{folder} | auth.folders.update | tests/Feature/TariffAccountAccessTest.php |
| DELETE | /folders/{folder} | auth.folders.destroy | tests/Feature/FileManagerFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /folders/{folder}/share | auth.folders.share | tests/Feature/FileManagerFeatureTest.php |
| GET/HEAD | /forgot-password | password.request | tests/Feature/PasswordResetTest.php |
| POST | /forgot-password | password.email | tests/Feature/PasswordResetTest.php |
| GET/HEAD | /friends | auth.friends.index | tests/Feature/FriendInvitationTest.php |
| POST | /friends/invitations | auth.friends.invitations.store | tests/Feature/FriendInvitationTest.php |
| GET/HEAD | /friends/invitations/token/{token}/accept | auth.friends.invitations.accept-by-token | tests/Feature/FriendInvitationTest.php |
| DELETE | /friends/invitations/{invitation} | auth.friends.invitations.withdraw | Keine direkte Referenz |
| POST | /friends/invitations/{invitation}/accept | auth.friends.invitations.accept | Keine direkte Referenz |
| POST | /friends/invitations/{invitation}/decline | auth.friends.invitations.decline | Keine direkte Referenz |
| DELETE | /friends/{user} | auth.friends.destroy | Keine direkte Referenz |
| GET/HEAD | /gamification | guest.gamification | Keine direkte Referenz |
| GET/HEAD | /guardian-consent/pending | guardian-consent.pending | tests/Feature/GuardianAccessFlowTest.php, tests/Feature/MinorSafetyConceptTest.php, tests/Feature/ProfileCompletionWebTest.php |
| POST | /guardian-consent/resend | guardian-consent.resend | tests/Feature/GuardianAccessFlowTest.php |
| GET/HEAD | /guardian-consent/{token} | guardian-consent.show | tests/Feature/GuardianAccessFlowTest.php |
| POST | /guardian-consent/{token} | guardian-consent.approve | tests/Feature/GuardianAccessFlowTest.php, tests/Feature/RegistrationTest.php |
| DELETE | /guardian-consent/{token} | guardian-consent.reject | tests/Feature/GuardianAccessFlowTest.php |
| GET/HEAD | /guardian-consent/{token}/approve | guardian-consent.approve-direct | tests/Feature/GuardianAccessFlowTest.php |
| GET/HEAD | /guardian-consent/{token}/reject | guardian-consent.reject-direct | tests/Feature/GuardianAccessFlowTest.php |
| GET/HEAD | /home | auth.home | tests/Feature/ProfileCompletionWebTest.php, tests/Feature/RegistrationTest.php, tests/Feature/RoleExperienceTest.php |
| GET/HEAD | /impressum | legal.imprint | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /jobs | guest.jobs | Keine direkte Referenz |
| POST | /jobs/{organizationJob}/interest | guest.jobs.interest | Keine direkte Referenz |
| GET/HEAD | /jugendschutz | legal.minors | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /kontakt-und-melden | legal.reporting | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /konto-loeschen | legal.account-deletion | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php, tests/Feature/UserDataErasureTest.php |
| GET/HEAD | /learning/certificates/{certificate} | auth.learning.certificates.show | tests/Feature/LearningCertificateLogoTest.php, tests/Feature/LearningCertificateVerificationTest.php, tests/Feature/LearningStudioTest.php |
| POST | /learning/courses/{course}/assignments/{assignment}/submissions | auth.learning.assignments.submissions.store | tests/Feature/LearningAutomaticAssignmentTest.php, tests/Feature/LearningStudioTest.php |
| POST | /learning/courses/{course}/enroll | auth.learning.courses.enroll | tests/Feature/LearningStudioTest.php |
| POST | /learning/courses/{course}/lessons/{lesson}/comments | auth.learning.lessons.comments.store | tests/Feature/LearningStudioTest.php |
| PUT | /learning/courses/{course}/lessons/{lesson}/complete | auth.learning.lessons.complete | tests/Feature/LearningStudioTest.php |
| POST | /learning/courses/{course}/lessons/{lesson}/notes | auth.learning.lessons.notes.store | Keine direkte Referenz |
| PUT | /learning/courses/{course}/lessons/{lesson}/progress | auth.learning.lessons.progress.update | tests/Feature/LearningStudioTest.php |
| GET/HEAD | /learning/courses/{course}/lessons/{lesson}/video | auth.learning.lessons.video | tests/Feature/LearningStudioTest.php |
| POST | /learning/courses/{course}/quizzes/{quiz}/attempts | auth.learning.quizzes.attempts.store | tests/Feature/LearningStudioTest.php |
| POST | /learning/courses/{course}/reviews | auth.learning.reviews.store | tests/Feature/LearningStudioTest.php |
| PUT | /learning/enrollments/{enrollment}/participation | auth.learning.enrollments.participation | tests/Feature/LearningParticipationTest.php |
| GET/HEAD | /learning/my-courses | auth.learning.my-courses.index | tests/Feature/LearningDiscoveryTest.php, tests/Feature/LearningStudioTest.php |
| GET/HEAD | /learning/studio | auth.learning.studio.index | tests/Feature/LearningAssessmentTest.php, tests/Feature/LearningDeletionTest.php, tests/Feature/LearningStudioTest.php |
| POST | /learning/studio/certificate-logo | auth.learning.studio.certificate-logo.store | tests/Feature/LearningCertificateLogoTest.php, tests/Frontend/learningCertificateLogo.test.mjs |
| POST | /learning/studio/courses | auth.learning.studio.courses.store | tests/Feature/LearningCourseTranslationWorkflowTest.php, tests/Feature/LearningStudioTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /learning/studio/courses/{course} | auth.learning.studio.courses.update | tests/Feature/LearningLessonUploadTest.php |
| DELETE | /learning/studio/courses/{course} | auth.learning.studio.courses.destroy | Keine direkte Referenz |
| PUT | /learning/studio/courses/{course}/assignment-submissions/{submission} | auth.learning.studio.assignment-submissions.update | tests/Feature/LearningStudioTest.php |
| POST | /learning/studio/courses/{course}/assignments | auth.learning.studio.assignments.store | tests/Feature/LearningAssessmentTest.php |
| PUT | /learning/studio/courses/{course}/assignments/{assignment} | auth.learning.studio.assignments.update | tests/Feature/LearningAssessmentTest.php |
| PUT | /learning/studio/courses/{course}/comments/{comment} | auth.learning.studio.comments.update | tests/Feature/LearningStudioTest.php |
| POST | /learning/studio/courses/{course}/comments/{comment}/replies | auth.learning.studio.comments.replies.store | tests/Feature/LearningStudioTest.php |
| POST | /learning/studio/courses/{course}/coupons | auth.learning.studio.coupons.store | Keine direkte Referenz |
| POST | /learning/studio/courses/{course}/enrollments | auth.learning.studio.enrollments.store | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /learning/studio/courses/{course}/enrollments/{enrollment}/participation-confirmation | auth.learning.studio.enrollments.participation-confirmation | Keine direkte Referenz |
| PUT | /learning/studio/courses/{course}/enrollments/{enrollment}/revoke | auth.learning.studio.enrollments.revoke | Keine direkte Referenz |
| POST | /learning/studio/courses/{course}/lessons | auth.learning.studio.lessons.store | tests/Feature/LearningStudioTest.php |
| PUT | /learning/studio/courses/{course}/lessons/reorder | auth.learning.studio.lessons.reorder | tests/Feature/LearningStudioTest.php |
| PUT | /learning/studio/courses/{course}/lessons/{lesson} | auth.learning.studio.lessons.update | Keine direkte Referenz |
| DELETE | /learning/studio/courses/{course}/lessons/{lesson} | auth.learning.studio.lessons.destroy | tests/Feature/LearningStudioTest.php |
| GET/HEAD | /learning/studio/courses/{course}/offer-evaluation | auth.learning.studio.courses.offer-evaluation | Keine direkte Referenz |
| GET/HEAD | /learning/studio/courses/{course}/offer-evaluation.csv | auth.learning.studio.courses.offer-evaluation.export | Keine direkte Referenz |
| POST | /learning/studio/courses/{course}/quizzes | auth.learning.studio.quizzes.store | tests/Feature/LearningAssessmentTest.php |
| PUT | /learning/studio/courses/{course}/quizzes/{quiz} | auth.learning.studio.quizzes.update | tests/Feature/LearningAssessmentTest.php |
| DELETE | /learning/studio/courses/{course}/quizzes/{quiz} | auth.learning.studio.quizzes.destroy | tests/Feature/LearningStudioTest.php |
| PUT | /learning/studio/courses/{course}/quizzes/{quiz}/attempts/{attempt} | auth.learning.studio.quiz-attempts.update | Keine direkte Referenz |
| GET/HEAD | /learning/studio/courses/{course}/report.csv | auth.learning.studio.courses.report | Keine direkte Referenz |
| POST | /learning/studio/courses/{course}/sections | auth.learning.studio.sections.store | Keine direkte Referenz |
| DELETE | /learning/studio/courses/{course}/sections/{section} | auth.learning.studio.sections.destroy | Keine direkte Referenz |
| POST | /learning/studio/courses/{course}/uploads | auth.learning.studio.uploads.store | tests/Feature/LearningLessonUploadTest.php, tests/Feature/LearningStudioTest.php |
| GET/HEAD | /login | login | tests/Feature/AdminOperationsCenterTest.php, tests/Feature/AuthenticationTest.php, tests/Feature/GuardianAccessFlowTest.php, tests/Feature/MarketplaceProductSubmissionTest.php, tests/Feature/PrivacyCenterTest.php, tests/Feature/PublicMarketplaceTest.php, tests/Feature/RegistrationTest.php, tests/Feature/SupportCenterWebTest.php, tests/Frontend/sessionGuard.test.mjs |
| POST | /login | login.store | tests/Feature/AuthenticationTest.php, tests/Frontend/sessionGuard.test.mjs |
| POST | /logout | logout | tests/Feature/AccountSuspensionEnforcementTest.php |
| GET/HEAD | /marketplace | guest.marketplace | tests/Feature/CommerceLocalizationContractTest.php, tests/Feature/GuestExperienceOptimizationTest.php, tests/Feature/LocalizedGuestSeoTest.php, tests/Feature/LocalizedWebManifestTest.php, tests/Feature/ObservabilityReadinessTest.php, tests/Feature/PublicMarketplaceTest.php, tests/Feature/PublicSeoTest.php, tests/Feature/StagingHttpDeliveryAuditTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /marketplace/orders/{order}/{token}/returns | commerce-checkout.guest.returns.store | Keine direkte Referenz |
| GET/HEAD | /marketplace/products/{product} | guest.marketplace.products.show | tests/Feature/PublicMarketplaceTest.php, tests/Feature/PublicSeoTest.php |
| POST | /marketplace/products/{product}/checkout | guest.marketplace.products.checkout | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/PublicMarketplaceTest.php |
| POST | /marketplace/products/{product}/wishlist | auth.commerce.products.wishlist.store | tests/Feature/PublicMarketplaceTest.php |
| DELETE | /marketplace/products/{product}/wishlist | auth.commerce.products.wishlist.destroy | tests/Feature/PublicMarketplaceTest.php |
| GET/HEAD | /marketplace/providers/{type}/{id} | guest.marketplace.providers.show | tests/Feature/PublicSeoTest.php |
| GET/HEAD | /marketplace/wishlist | auth.commerce.wishlist.index | tests/Feature/PublicMarketplaceTest.php |
| GET/HEAD | /member-removals/{removal} | auth.member-removals.show | Keine direkte Referenz |
| POST | /member-removals/{removal} | auth.member-removals.respond | Keine direkte Referenz |
| POST | /membership-bank-transactions/{bankTransaction}/confirm | auth.club-memberships.bank-transactions.confirm | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /membership-invoices/{invoice} | auth.club-memberships.invoices.update | tests/Feature/ClubAuditLogTest.php, tests/Feature/ClubInvoiceLedgerRegressionTest.php |
| POST | /membership-invoices/{invoice}/payments | auth.club-memberships.invoices.payments.store | tests/Feature/ClubPartialPaymentTest.php, tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /membership-invoices/{invoice}/reminder | auth.club-memberships.invoices.reminder | tests/Feature/TariffAccountAccessTest.php |
| POST | /membership-invoices/{invoice}/replacement | auth.club-memberships.invoices.replacement.store | Keine direkte Referenz |
| GET/HEAD | /messages | auth.messages.index | tests/Feature/CommunicationScopeSafetyRegressionTest.php, tests/Feature/ConversationPublicLinkTest.php, tests/Feature/MobileChatMessageApiTest.php, tests/Feature/SupportInboxNotificationTest.php, tests/Feature/WebsiteProjectCollaborationTest.php, tests/Feature/WebsiteProjectTest.php |
| POST | /messages | auth.messages.store | tests/Feature/ChatSecurityTest.php, tests/Feature/CommunicationScopeSafetyRegressionTest.php, tests/Feature/ConversationPublicLinkTest.php, tests/Feature/MobileChatMessageApiTest.php, tests/Feature/SupportInboxNotificationTest.php, tests/Feature/WebsiteProjectCollaborationTest.php, tests/Feature/WebsiteProjectTest.php |
| POST | /messages/read | auth.messages.read | Keine direkte Referenz |
| DELETE | /messages/{message} | auth.messages.destroy | Keine direkte Referenz |
| DELETE | /messages/{message}/hide | auth.messages.hide | tests/Feature/ChatSecurityTest.php |
| POST | /messages/{message}/reactions | auth.messages.reactions.store | Keine direkte Referenz |
| POST | /messages/{message}/send-now | auth.messages.send-now | Keine direkte Referenz |
| GET/HEAD | /newsletter/abbestellen/{token} | guest.newsletter.unsubscribe | Keine direkte Referenz |
| GET/HEAD | /newsletter/bestaetigen/{token} | guest.newsletter.confirm | tests/Feature/ClubNewsletterTest.php |
| GET/HEAD | /notifications | auth.notifications.index | tests/Feature/DocumentedWorkspaceRoutesTest.php, tests/Feature/NotificationCenterFeatureTest.php, tests/Feature/NotificationRoutingContractTest.php, tests/Feature/SelfServiceChannelGapMatrixContractTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /notifications/read-all | auth.notifications.read-all | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/NotificationCenterFeatureTest.php |
| DELETE | /notifications/{notification} | auth.notifications.destroy | tests/Feature/NotificationCenterFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /notifications/{notification}/read | auth.notifications.read | tests/Feature/NotificationCenterFeatureTest.php |
| POST | /notifications/{notification}/unread | auth.notifications.unread | tests/Feature/NotificationCenterFeatureTest.php |
| GET/HEAD | /nutrition | auth.nutrition.index | tests/Feature/NutritionFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /nutrition/ai/meal-image | auth.nutrition.ai.meal-image | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /nutrition/foods/barcode | auth.nutrition.foods.barcode | tests/Feature/NutritionFeatureTest.php |
| GET/HEAD | /nutrition/foods/search | auth.nutrition.foods.search | tests/Feature/NutritionFeatureTest.php |
| PATCH | /nutrition/goal | auth.nutrition.goal.update | tests/Feature/NutritionFeatureTest.php |
| POST | /nutrition/meals | auth.nutrition.meals.store | tests/Feature/NutritionFeatureTest.php |
| PATCH | /nutrition/meals/{nutritionMeal} | auth.nutrition.meals.update | Keine direkte Referenz |
| DELETE | /nutrition/meals/{nutritionMeal} | auth.nutrition.meals.destroy | tests/Feature/NutritionFeatureTest.php |
| POST | /nutrition/water | auth.nutrition.water.store | Keine direkte Referenz |
| PUT | /organization-jobs/{organizationJob} | auth.organization-jobs.update | tests/Feature/OrganizationJobPermissionTest.php |
| DELETE | /organization-jobs/{organizationJob} | auth.organization-jobs.destroy | tests/Feature/OrganizationJobPermissionTest.php |
| POST | /outfit-deliveries/{delivery}/issue | auth.outfit-deliveries.issue.request | tests/Feature/OutfitSubscriptionModuleTest.php |
| GET/HEAD | /outfit-subscriptions | auth.outfit-subscriptions.index | tests/Feature/OutfitSubscriptionModuleTest.php, tests/Feature/PaymentCancellationSecurityTest.php |
| POST | /outfit-subscriptions/plans/{plan} | auth.outfit-subscriptions.store | tests/Feature/CheckoutIdempotencySecurityTest.php, tests/Feature/OutfitSubscriptionModuleTest.php, tests/Feature/PaymentCancellationSecurityTest.php |
| PUT | /outfit-subscriptions/style-profile | auth.outfit-subscriptions.profile.update | tests/Feature/CoreWorkspaceAjaxContractTest.php, tests/Feature/OutfitSubscriptionModuleTest.php |
| POST | /outfit-subscriptions/{subscription}/cancel | auth.outfit-subscriptions.cancel | tests/Feature/OutfitSubscriptionModuleTest.php |
| POST | /outfit-subscriptions/{subscription}/pause | auth.outfit-subscriptions.pause | tests/Feature/OutfitSubscriptionModuleTest.php |
| POST | /outfit-subscriptions/{subscription}/resume | auth.outfit-subscriptions.resume | Keine direkte Referenz |
| GET/HEAD | /planning | auth.planning.index | Keine direkte Referenz |
| GET/HEAD | /posts | auth.posts.index | tests/Feature/ProfileVisibilityTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /posts | auth.posts.store | tests/Feature/ClubRoleDefinitionTest.php, tests/Feature/FriendsPostTest.php, tests/Feature/PrivatePostTest.php, tests/Feature/ProfileVisibilityTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /posts/{post} | auth.posts.update | tests/Feature/FriendsPostTest.php, tests/Feature/PrivatePostTest.php |
| DELETE | /posts/{post} | auth.posts.destroy | Keine direkte Referenz |
| GET/HEAD | /posts/{post}/comments | auth.comments.index | tests/Feature/FeedTest.php |
| POST | /posts/{post}/comments | auth.comments.store | Keine direkte Referenz |
| POST | /posts/{post}/helpful | auth.posts.helpful | Keine direkte Referenz |
| POST | /posts/{post}/like | auth.posts.like | Keine direkte Referenz |
| GET/HEAD/POST/PUT/PATCH/DELETE/OPTIONS | /preise | — | tests/Feature/PublicSeoTest.php |
| GET/HEAD | /profile-completion | auth.profile-completion.edit | tests/Feature/ProfileCompletionWebTest.php |
| PUT | /profile-completion | auth.profile-completion.update | tests/Feature/ProfileCompletionWebTest.php |
| PUT | /profile/recommendations/{profileRecommendation}/approve | auth.profile.recommendations.approve | Keine direkte Referenz |
| PUT | /profile/recommendations/{profileRecommendation}/reject | auth.profile.recommendations.reject | Keine direkte Referenz |
| PUT | /profile/skills/{userSportSkill} | auth.profile.skills.update | Keine direkte Referenz |
| POST | /profile/sports | auth.profile.sports.store | Keine direkte Referenz |
| GET/HEAD | /recruiting-pipeline | auth.recruiting-pipeline.index | Keine direkte Referenz |
| PUT | /recruiting-pipeline/applications/{interest} | auth.recruiting-pipeline.applications.update | Keine direkte Referenz |
| DELETE | /recruiting-pipeline/applications/{interest} | auth.recruiting-pipeline.applications.destroy | Keine direkte Referenz |
| POST | /recruiting-pipeline/applications/{interest}/chat | auth.recruiting-pipeline.applications.chat | Keine direkte Referenz |
| GET/HEAD | /register | register | tests/Feature/GovernanceReadinessTest.php, tests/Feature/MinorSafetyConceptTest.php, tests/Feature/RegistrationTest.php |
| POST | /register | register.store | tests/Feature/MinorSafetyConceptTest.php, tests/Feature/RegistrationTest.php |
| POST | /reports | auth.reports.store | tests/Feature/FeedTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /reports/{report}/appeal | auth.reports.appeal | Keine direkte Referenz |
| POST | /reset-password | password.update | tests/Feature/PasswordResetTest.php |
| GET/HEAD | /reset-password | password.reset.query | tests/Feature/PasswordResetTest.php |
| GET/HEAD | /reset-password/{token} | password.reset | Keine direkte Referenz |
| GET/HEAD | /rides | auth.rides.index | tests/Feature/MobileRideApiTest.php, tests/Feature/RideAddressTest.php, tests/Feature/RideFeatureTest.php, tests/Feature/RideGeocodingTest.php |
| POST | /rides | auth.rides.store | tests/Feature/MobileRideApiTest.php, tests/Feature/RideAddressTest.php, tests/Feature/RideFeatureTest.php, tests/Feature/RidePricingFlowTest.php |
| GET/HEAD | /rides/locations | auth.rides.locations | tests/Feature/RideGeocodingTest.php, tests/Frontend/rideLocations.test.mjs |
| PUT | /rides/{ride} | auth.rides.update | tests/Feature/RidePricingFlowTest.php |
| DELETE | /rides/{ride} | auth.rides.destroy | Keine direkte Referenz |
| POST | /rides/{ride}/join | auth.rides.join | tests/Feature/RideFeatureTest.php, tests/Feature/RidePricingFlowTest.php |
| POST | /rides/{ride}/leave | auth.rides.leave | tests/Feature/RideFeatureTest.php |
| DELETE | /rides/{ride}/members/{user} | auth.rides.members.destroy | Keine direkte Referenz |
| POST | /rides/{ride}/price/confirm | auth.rides.price.confirm | tests/Feature/RidePricingFlowTest.php |
| POST | /rides/{ride}/requests/{user}/approve | auth.rides.requests.approve | tests/Feature/RideFeatureTest.php |
| POST | /rides/{ride}/requests/{user}/reject | auth.rides.requests.reject | Keine direkte Referenz |
| GET/HEAD | /robots.txt | robots | tests/Feature/GuestExperienceOptimizationTest.php, tests/Feature/LocalizedBlogFeedTest.php, tests/Feature/PublicMachineEndpointsMaintenanceTest.php, tests/Feature/StagingHttpDeliveryAuditTest.php, tests/Unit/PublicContentPhase40ContractTest.php |
| POST | /role-applications | auth.role-applications.store | tests/Feature/RoleApplicationTest.php |
| DELETE | /role-applications/{application} | auth.role-applications.withdraw | Keine direkte Referenz |
| GET/HEAD | /rss.xml | guest.blog.rss.alias | tests/Feature/PublicMachineEndpointsMaintenanceTest.php |
| GET/HEAD | /sanctum/csrf-cookie | sanctum.csrf-cookie | Keine direkte Referenz |
| GET/HEAD | /saved-views | auth.saved-views.index | tests/Feature/SavedViewTest.php |
| POST | /saved-views | auth.saved-views.store | tests/Feature/SavedViewTest.php |
| PUT | /saved-views/{savedView} | auth.saved-views.update | Keine direkte Referenz |
| DELETE | /saved-views/{savedView} | auth.saved-views.destroy | Keine direkte Referenz |
| GET/HEAD | /search | auth.search | tests/Feature/GlobalSearchTest.php |
| GET/HEAD | /session-status | session.status | tests/Feature/BrowserSessionsTest.php |
| GET/HEAD | /settings | auth.settings | tests/Feature/AdminAreaSecurityTest.php, tests/Feature/AdminSubscriptionManagementTest.php, tests/Feature/ClubInvoicePaymentStatusTest.php, tests/Feature/DocumentedWorkspaceRoutesTest.php, tests/Feature/MobilePushDeliveryServiceTest.php, tests/Feature/NavigationModulesTest.php, tests/Feature/NotificationRoutingContractTest.php, tests/Feature/PlatformDeliveryFoundationTest.php, tests/Feature/RegistrationTest.php, tests/Feature/SelfServiceChannelGapMatrixContractTest.php, tests/Feature/SettingsLazyLoadingTest.php |
| PUT | /settings | auth.settings.update | tests/Feature/AdminSubscriptionManagementTest.php, tests/Feature/CookieTrackingConsentTest.php, tests/Feature/FriendsPostTest.php, tests/Feature/MobilePushDeliveryServiceTest.php, tests/Feature/NavigationModulesTest.php, tests/Feature/NotificationRoutingContractTest.php, tests/Feature/PlatformDeliveryFoundationTest.php, tests/Feature/SelfServiceChannelGapMatrixContractTest.php |
| GET/HEAD | /settings/daten-loeschen | auth.settings.privacy.erasure | tests/Feature/UserDataErasureTest.php |
| POST | /settings/daten-loeschen | auth.settings.privacy.erasure.destroy | tests/Feature/UserDataErasureTest.php |
| POST | /settings/daten-loeschen/code | auth.settings.privacy.erasure.code | tests/Feature/UserDataErasureTest.php |
| PATCH | /settings/privacy/correction | auth.settings.privacy.correct | tests/Feature/PrivacyCenterTest.php, tests/Feature/PrivacyRightsProcessTest.php |
| GET/HEAD | /settings/privacy/export | auth.settings.privacy.export | tests/Feature/PrivacyExportPaymentsTest.php, tests/Feature/PrivacyRightsProcessTest.php |
| POST | /settings/privacy/withdraw-consents | auth.settings.privacy.withdraw-consents | tests/Feature/PrivacyCenterTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /settings/sport-activities | auth.sport-activities.store | Keine direkte Referenz |
| DELETE | /settings/sport-activities | auth.sport-activities.destroy-all | Keine direkte Referenz |
| PUT | /settings/sport-activities/{activity} | auth.sport-activities.update | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| DELETE | /settings/sport-activities/{activity} | auth.sport-activities.destroy | tests/Feature/CoreWorkspaceAjaxContractTest.php |
| DELETE | /settings/sport-integrations/{account} | auth.sport-integrations.destroy | Keine direkte Referenz |
| POST | /settings/sport-integrations/{account}/sync | auth.sport-integrations.sync | Keine direkte Referenz |
| GET/HEAD | /settings/sport-integrations/{provider}/callback | auth.sport-integrations.callback | Keine direkte Referenz |
| GET/HEAD | /settings/sport-integrations/{provider}/connect | auth.sport-integrations.connect | Keine direkte Referenz |
| PUT | /settings/sport-profiles/{sport} | auth.settings.sport-profiles.update | tests/Feature/TariffAccountAccessTest.php |
| DELETE | /settings/sport-profiles/{sport} | auth.settings.sport-profiles.destroy | Keine direkte Referenz |
| POST | /settings/subscription-invoices/{subscriptionInvoice}/cancel-open-payment | auth.settings.subscription-invoices.cancel-open-payment | Keine direkte Referenz |
| DELETE | /settings/subscription-invoices/{subscriptionInvoice}/open-payment | auth.settings.subscription-invoices.destroy-open-payment | Keine direkte Referenz |
| GET/HEAD | /shared-files/{token} | files.shared-download | Keine direkte Referenz |
| GET/HEAD | /site.webmanifest | site.webmanifest | tests/Feature/GuestExperienceOptimizationTest.php, tests/Feature/LocalizedBlogFeedTest.php, tests/Feature/LocalizedWebManifestTest.php, tests/Feature/PublicMachineEndpointsMaintenanceTest.php, tests/Unit/PublicContentPhase40ContractTest.php |
| GET/HEAD | /sitemap.xml | sitemap | tests/Feature/BlogPublicTest.php, tests/Feature/BlogTranslationWorkflowTest.php, tests/Feature/GuestExperienceOptimizationTest.php, tests/Feature/LearningCourseTranslationWorkflowTest.php, tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedBlogFeedTest.php, tests/Feature/LocalizedGuestSeoTest.php, tests/Feature/PublicDiscoverySeoTest.php, tests/Feature/PublicMachineEndpointsMaintenanceTest.php, tests/Feature/PublicSeoTest.php, tests/Feature/StagingHttpDeliveryAuditTest.php, tests/Unit/PublicContentPhase40ContractTest.php |
| GET/HEAD | /sponsor-cockpit | auth.sponsor-workspace.index | tests/Feature/NotificationRoutingContractTest.php, tests/Feature/RoleExperienceTest.php, tests/Feature/SponsorDeliverableManagementTest.php, tests/Feature/TariffAccountAccessTest.php |
| DELETE | /sponsor-cockpit/inquiries/{inquiry} | auth.sponsor-workspace.inquiries.destroy | Keine direkte Referenz |
| POST | /sponsor-cockpit/inquiries/{inquiry}/respond | auth.sponsor-workspace.inquiries.respond | Keine direkte Referenz |
| POST | /sponsor-cockpit/partnerships | auth.sponsor-workspace.partnerships.store | tests/Unit/SponsorCampaignWebReadinessContractTest.php |
| DELETE | /sponsor-cockpit/partnerships/{partnership} | auth.sponsor-workspace.partnerships.withdraw | Keine direkte Referenz |
| PUT | /sponsor-cockpit/profile | auth.sponsor-workspace.profile.update | Keine direkte Referenz |
| POST | /sponsor-cockpit/profile/logo | auth.sponsor-workspace.profile.logo | Keine direkte Referenz |
| POST | /sponsor-cockpit/sponsors/{sponsor}/deliverables | auth.sponsor-workspace.deliverables.store | Keine direkte Referenz |
| PUT | /sponsor-cockpit/sponsors/{sponsor}/deliverables/{deliverable} | auth.sponsor-workspace.deliverables.update | Keine direkte Referenz |
| DELETE | /sponsor-cockpit/sponsors/{sponsor}/deliverables/{deliverable} | auth.sponsor-workspace.deliverables.destroy | Keine direkte Referenz |
| POST | /sponsor-cockpit/sponsors/{sponsor}/deliverables/{deliverable}/notify | auth.sponsor-workspace.deliverables.notify | tests/Feature/SponsorDeliverableManagementTest.php |
| POST | /sponsor-cockpit/team | auth.sponsor-workspace.team.invite | Keine direkte Referenz |
| PATCH | /sponsor-cockpit/team/{membership} | auth.sponsor-workspace.team.update | Keine direkte Referenz |
| DELETE | /sponsor-cockpit/team/{membership} | auth.sponsor-workspace.team.destroy | Keine direkte Referenz |
| POST | /sponsor-cockpit/team/{membership}/accept | auth.sponsor-workspace.team.accept | Keine direkte Referenz |
| POST | /sponsor-cockpit/team/{membership}/decline | auth.sponsor-workspace.team.decline | Keine direkte Referenz |
| POST | /sponsor-cockpit/team/{membership}/transfer-ownership | auth.sponsor-workspace.team.transfer-ownership | Keine direkte Referenz |
| GET/HEAD | /sponsor-werden | auth.sponsor-applications.create | tests/Feature/NotificationRoutingContractTest.php |
| GET/HEAD | /sponsoren | guest.sponsors | tests/Feature/RevenueTrustWorkflowTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /sponsoren/anfragen | guest.sponsors.inquiries.store | Keine direkte Referenz |
| DELETE | /sponsoren/anfragen/{inquiry} | guest.sponsors.inquiries.withdraw | Keine direkte Referenz |
| GET/HEAD | /sport-in/{country}/{city} | guest.cities.show | tests/Feature/PublicDiscoverySeoTest.php |
| GET/HEAD | /sport-map | auth.sport-map.index | tests/Feature/SportMapFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /sport-matching | auth.sport-matching.index | tests/Feature/SportMatchingFeatureTest.php |
| POST | /sport-matching | auth.sport-matching.store | tests/Feature/SportMatchingFeatureTest.php |
| PUT | /sport-matching/{sportMatching}/applications/{application} | auth.sport-matching.applications.update | Keine direkte Referenz |
| POST | /sport-matching/{sportMatching}/apply | auth.sport-matching.apply | Keine direkte Referenz |
| PUT | /sport-matching/{sportMatching}/attendance | auth.sport-matching.attendance.update | Keine direkte Referenz |
| POST | /sport-matching/{sportMatching}/attendance/no-show | auth.sport-matching.attendance.no-show | Keine direkte Referenz |
| POST | /sport-matching/{sportMatching}/cancel | auth.sport-matching.cancel | Keine direkte Referenz |
| POST | /sport-matching/{sportMatching}/dismiss | auth.sport-matching.dismiss | Keine direkte Referenz |
| POST | /sport-matching/{sportMatching}/withdraw | auth.sport-matching.withdraw | Keine direkte Referenz |
| POST | /sport-places | auth.sport-places.store | tests/Feature/SportMapFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /sport-places/{sportPlace} | auth.sport-places.update | Keine direkte Referenz |
| DELETE | /sport-places/{sportPlace} | auth.sport-places.destroy | Keine direkte Referenz |
| POST | /sport-route-proposals | auth.sport-route-proposals.store | tests/Feature/SportMapFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /sport-routes | auth.sport-routes.store | tests/Feature/SportMapFeatureTest.php |
| PUT | /sport-routes/{sportRoute} | auth.sport-routes.update | Keine direkte Referenz |
| DELETE | /sport-routes/{sportRoute} | auth.sport-routes.destroy | Keine direkte Referenz |
| POST | /sport-tracks | auth.sport-tracks.store | tests/Feature/SportMapFeatureTest.php, tests/Feature/TariffAccountAccessTest.php |
| PUT | /sport-tracks/{sportRouteTrack} | auth.sport-tracks.update | Keine direkte Referenz |
| DELETE | /sport-tracks/{sportRouteTrack} | auth.sport-tracks.destroy | Keine direkte Referenz |
| GET/HEAD | /sportarten | guest.sports | tests/Feature/PublicDiscoverySeoTest.php, tests/Feature/PublicSeoTest.php |
| GET/HEAD | /sportarten/{sport} | guest.sports.show | tests/Feature/PublicDiscoverySeoTest.php |
| GET/HEAD | /sportstaedte | guest.cities | tests/Feature/PublicDiscoverySeoTest.php |
| POST | /standort/anlegen | contact.store | tests/Feature/WelcomePublicTest.php |
| GET/HEAD | /storage/{path} | storage.local | Keine direkte Referenz |
| PUT | /storage/{path} | storage.local.upload | Keine direkte Referenz |
| POST | /stories | auth.stories.store | tests/Feature/ClubRoleDefinitionTest.php, tests/Feature/FeedTest.php |
| DELETE | /stories/{story} | auth.stories.destroy | tests/Feature/FeedTest.php |
| POST | /stories/{story}/react | auth.stories.react | tests/Feature/FeedTest.php |
| POST | /stories/{story}/viewed | auth.stories.viewed | tests/Feature/FeedTest.php |
| GET/HEAD | /subscription-invoices/{subscriptionInvoice}/download | auth.subscription-invoices.download | Keine direkte Referenz |
| GET/HEAD | /support | auth.support.index | tests/Feature/SupportCenterWebTest.php, tests/Unit/SupportHelpPhase39ContractTest.php |
| GET/HEAD | /team-invitations/token/{token}/accept | auth.team-invitations.accept-by-token | Keine direkte Referenz |
| POST | /team-invitations/{invitation}/accept | auth.team-invitations.accept | tests/Feature/TeamMemberManagementTest.php |
| POST | /team-invitations/{invitation}/decline | auth.team-invitations.decline | Keine direkte Referenz |
| OPTIONS | /team-join-requests/{joinRequest}/approve | auth.team-join-requests.approve.options | Keine direkte Referenz |
| POST | /team-join-requests/{joinRequest}/approve | auth.team-join-requests.approve | tests/Feature/TeamMemberManagementTest.php |
| OPTIONS | /team-join-requests/{joinRequest}/decline | auth.team-join-requests.decline.options | Keine direkte Referenz |
| POST | /team-join-requests/{joinRequest}/decline | auth.team-join-requests.decline | Keine direkte Referenz |
| POST | /team-role-offers/{offer}/{decision} | auth.team-role-offers.respond | tests/Feature/TeamMemberManagementTest.php, tests/Feature/TeamRoleOfferTest.php |
| OPTIONS | /teams | auth.teams.store.options | tests/Frontend/navigationUx.test.mjs |
| GET/HEAD | /teams | auth.teams.index | tests/Feature/ClubRoleDefinitionTest.php, tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/InertiaPayloadBudgetTest.php, tests/Feature/MobileWebSmokeTest.php, tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Feature/TeamMemberManagementTest.php, tests/Frontend/navigationUx.test.mjs |
| POST | /teams | auth.teams.store | tests/Feature/ClubPermissionsTest.php, tests/Feature/ClubRoleDefinitionTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Feature/TeamMemberManagementTest.php, tests/Frontend/navigationUx.test.mjs |
| GET/HEAD | /teams/{team} | auth.teams.show | tests/Feature/ClubWorkspaceIsolationTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Feature/TeamRoleOfferTest.php |
| PUT | /teams/{team} | auth.teams.update | Keine direkte Referenz |
| DELETE | /teams/{team} | auth.teams.destroy | Keine direkte Referenz |
| GET/HEAD | /teams/{team}/attendance-stats | auth.teams.attendance-stats | tests/Feature/TeamMemberManagementTest.php |
| POST | /teams/{team}/images | auth.teams.images.update | Keine direkte Referenz |
| POST | /teams/{team}/invite | auth.teams.invite | tests/Feature/TeamMemberManagementTest.php |
| POST | /teams/{team}/join-requests | auth.teams.join-requests.store | tests/Feature/GlobalSearchTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Feature/TeamMemberManagementTest.php |
| POST | /teams/{team}/members | auth.teams.members.store | tests/Feature/TeamMemberManagementTest.php |
| OPTIONS | /teams/{team}/members/{user} | auth.teams.members.update.options | Keine direkte Referenz |
| PUT | /teams/{team}/members/{user} | auth.teams.members.update | tests/Feature/TeamMemberManagementTest.php, tests/Feature/TeamRoleOfferTest.php |
| DELETE | /teams/{team}/members/{user} | auth.teams.members.destroy | tests/Feature/TeamMemberManagementTest.php |
| GET/HEAD | /teams/{team}/penalties | auth.teams.penalties.index | Keine direkte Referenz |
| POST | /teams/{team}/penalty-fees | auth.teams.penalty-fees.store | Keine direkte Referenz |
| POST | /teams/{team}/penalty-fees/{fee}/cancel | auth.teams.penalty-fees.cancel | Keine direkte Referenz |
| POST | /teams/{team}/penalty-fees/{fee}/paid | auth.teams.penalty-fees.paid | Keine direkte Referenz |
| POST | /teams/{team}/penalty-fees/{fee}/refund | auth.teams.penalty-fees.refund | Keine direkte Referenz |
| POST | /teams/{team}/penalty-rules | auth.teams.penalty-rules.store | tests/Feature/TariffAccountAccessTest.php |
| PUT | /teams/{team}/penalty-rules/{penaltyRule} | auth.teams.penalty-rules.update | Keine direkte Referenz |
| DELETE | /teams/{team}/penalty-rules/{penaltyRule} | auth.teams.penalty-rules.destroy | Keine direkte Referenz |
| GET/HEAD | /top-inhalte | guest.top-inhalte | Keine direkte Referenz |
| GET/HEAD | /trainer-cockpit | auth.trainer-cockpit.index | tests/Feature/PersonaPermissionMatrixTest.php, tests/Feature/RoleExperienceTest.php, tests/Feature/StagedRolloutAcceptanceContractTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainerCockpitWeeklyControlTest.php |
| GET/HEAD | /trainer-cockpit/plan-evaluation | auth.trainer-cockpit.plan-evaluation | tests/Feature/TrainingPlanEvaluationTest.php |
| POST | /trainer-cockpit/plan-evaluation/logs/{trainingLog}/feedback | auth.trainer-cockpit.plan-evaluation.feedback | tests/Feature/TrainingPlanEvaluationTest.php |
| GET/HEAD | /trainer-resignation | auth.trainer-resignation.index | tests/Feature/TrainerResignationTest.php |
| POST | /trainer-resignation | auth.trainer-resignation.store | tests/Feature/TrainerResignationTest.php |
| GET/HEAD | /training | auth.training.index | tests/Feature/GlobalSearchTest.php, tests/Feature/NotificationRoutingContractTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingPlanPublicationVisibilityTest.php, tests/Feature/TrainingWorkspaceIndexTest.php |
| POST | /training/activities | auth.training.activities.store | Keine direkte Referenz |
| GET/HEAD | /training/ai/generations/{generation?} | auth.training.ai.generations.show | Keine direkte Referenz |
| POST | /training/ai/plans | auth.training.ai.plans.store | tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingAiSafetyProofTest.php |
| POST | /training/ai/plans/preview | auth.training.ai.plans.preview | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /training/exercises | auth.training.exercises.index | tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingExerciseSuitabilityTest.php, tests/Feature/TrainingSharedExerciseContentTest.php |
| POST | /training/exercises | auth.training.exercises.store | tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingSharedExerciseContentTest.php |
| GET/HEAD | /training/exercises/create | auth.training.exercises.create | Keine direkte Referenz |
| PUT | /training/exercises/{trainingExercise} | auth.training.exercises.update | tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingExerciseSuitabilityTest.php |
| POST | /training/exercises/{trainingExercise}/add-to-plan | auth.training.exercises.add-to-plan | tests/Feature/TrainingSharedExerciseContentTest.php |
| GET/HEAD | /training/exercises/{trainingExercise}/edit | auth.training.exercises.edit | tests/Feature/TrainingExerciseSuitabilityTest.php, tests/Feature/TrainingSharedExerciseContentTest.php |
| GET/HEAD | /training/exercises/{trainingExercise}/images/{imageId} | auth.training.exercises.images.show | tests/Feature/TrainingExplanationImageDeliveryTest.php |
| GET/HEAD | /training/items/{trainingPlanItem}/images/{imageId} | auth.training.items.images.show | tests/Feature/TrainingExerciseContentTest.php, tests/Feature/TrainingExplanationImageDeliveryTest.php |
| POST | /training/logs | auth.training.logs.store | tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingGamificationIntegrationTest.php, tests/Feature/TrainingSystemTest.php, tests/Feature/TrainingWorkflowIntegrationTest.php |
| GET/HEAD | /training/logs/create | auth.training.logs.create | tests/Feature/DashboardDailyFlowTest.php, tests/Feature/EventRouteWorkflowTest.php, tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingPlanPublicationVisibilityTest.php, tests/Feature/TrainingWorkflowIntegrationTest.php |
| GET/HEAD | /training/logs/{log} | auth.training.logs.show | tests/Feature/TariffAccountAccessTest.php, tests/Feature/TrainingPlanApiCrudTest.php, tests/Feature/TrainingSystemTest.php, tests/Feature/TrainingWorkspaceIndexTest.php |
| PUT | /training/logs/{log}/draft | auth.training.logs.draft.update | tests/Feature/TariffAccountAccessTest.php |
| DELETE | /training/logs/{log}/draft | auth.training.logs.draft.destroy | Keine direkte Referenz |
| POST | /training/logs/{log}/feedback | auth.training.logs.feedback.store | tests/Feature/TariffAccountAccessTest.php |
| POST | /training/plans | auth.training.plans.store | tests/Feature/TrainingPlanPublicationVisibilityTest.php |
| PUT | /training/plans/{plan} | auth.training.plans.update | tests/Feature/TrainingPlanPublicationVisibilityTest.php |
| DELETE | /training/plans/{plan} | auth.training.plans.destroy | Keine direkte Referenz |
| POST | /training/plans/{plan}/duplicate | auth.training.plans.duplicate | Keine direkte Referenz |
| POST | /training/plans/{plan}/items | auth.training.plans.items.store | tests/Feature/TrainingExerciseContentTest.php, tests/Feature/TrainingPlanPublicationVisibilityTest.php |
| GET/HEAD | /training/plans/{plan}/items/create | auth.training.plans.items.create | tests/Feature/TrainingExerciseContentTest.php |
| GET/HEAD | /training/plans/{plan}/items/{item} | auth.training.plans.items.show | tests/Feature/TrainingExerciseContentTest.php, tests/Feature/TrainingPlanPublicationVisibilityTest.php, tests/Feature/TrainingSharedExerciseContentTest.php, tests/Feature/TrainingSystemTest.php |
| PUT | /training/plans/{plan}/items/{item} | auth.training.plans.items.update | tests/Feature/TrainingExerciseContentTest.php, tests/Feature/TrainingSharedExerciseContentTest.php, tests/Feature/TrainingSystemTest.php |
| DELETE | /training/plans/{plan}/items/{item} | auth.training.plans.items.destroy | Keine direkte Referenz |
| POST | /training/plans/{plan}/items/{item}/duplicate | auth.training.plans.items.duplicate | Keine direkte Referenz |
| GET/HEAD | /training/plans/{plan}/items/{item}/edit | auth.training.plans.items.edit | tests/Feature/TrainingExerciseContentTest.php, tests/Feature/TrainingSharedExerciseContentTest.php |
| POST | /training/plans/{plan}/items/{item}/missed | auth.training.plans.items.missed | Keine direkte Referenz |
| POST | /training/plans/{plan}/publish | auth.training.plans.publish | Keine direkte Referenz |
| GET/HEAD | /two-factor-challenge | two-factor.login | Keine direkte Referenz |
| POST | /two-factor-challenge | two-factor.login.store | Keine direkte Referenz |
| POST | /two-factor-challenge/email-code | two-factor.email.send | tests/Feature/TwoFactorEmailLoginTest.php |
| POST | /two-factor-challenge/email-login | two-factor.email.login | tests/Feature/TwoFactorEmailLoginTest.php |
| GET/HEAD | /up | — | Keine direkte Referenz |
| DELETE | /user | current-user.destroy | tests/Feature/DeleteAccountTest.php, tests/Feature/PrivacyRightsProcessTest.php |
| POST | /user-subscriptions/{subscription}/cancel | auth.user-subscriptions.cancel | tests/Feature/UserSubscriptionAccountManagementTest.php |
| POST | /user-subscriptions/{subscription}/provider-portal | auth.user-subscriptions.provider-portal | tests/Feature/UserSubscriptionAccountManagementTest.php |
| GET/HEAD | /user/confirm-password | password.confirm | tests/Feature/AdminAreaSecurityTest.php, tests/Feature/PasswordConfirmationTest.php |
| POST | /user/confirm-password | password.confirm.store | tests/Feature/PasswordConfirmationTest.php |
| GET/HEAD | /user/confirmed-password-status | password.confirmation | Keine direkte Referenz |
| POST | /user/confirmed-two-factor-authentication | two-factor.confirm | Keine direkte Referenz |
| POST | /user/deletion-code | current-user.deletion-code | Keine direkte Referenz |
| POST | /user/language | user.language.update | tests/Feature/PlatformDeliveryFoundationTest.php |
| DELETE | /user/other-browser-sessions | other-browser-sessions.destroy | tests/Feature/BrowserSessionsTest.php |
| PUT | /user/password | user-password.update | tests/Feature/UpdatePasswordTest.php |
| GET/HEAD | /user/profile | profile.show | tests/Feature/EmailVerificationTest.php |
| PUT | /user/profile-information | user-profile-information.update | tests/Feature/ProfileInformationTest.php, tests/Feature/ProfileVisibilityTest.php, tests/Feature/TariffAccountAccessTest.php |
| DELETE | /user/profile-photo | current-user-photo.destroy | tests/Feature/TariffAccountAccessTest.php |
| GET/HEAD | /user/security/two-factor | security.two-factor.show | tests/Feature/TwoFactorChangeEmailCodeTest.php |
| POST | /user/security/two-factor | security.two-factor.enable | tests/Feature/TwoFactorChangeEmailCodeTest.php |
| DELETE | /user/security/two-factor | security.two-factor.disable | tests/Feature/TwoFactorChangeEmailCodeTest.php |
| POST | /user/security/two-factor/confirm | security.two-factor.confirm | Keine direkte Referenz |
| POST | /user/security/two-factor/email-code | security.two-factor.email-code | tests/Feature/TwoFactorChangeEmailCodeTest.php |
| POST | /user/security/two-factor/recovery-codes | security.two-factor.recovery | Keine direkte Referenz |
| PUT | /user/status | auth.user.status.update | Keine direkte Referenz |
| POST | /user/two-factor-authentication | two-factor.enable | tests/Feature/TwoFactorAuthenticationSettingsTest.php |
| DELETE | /user/two-factor-authentication | two-factor.disable | tests/Feature/TwoFactorAuthenticationSettingsTest.php |
| GET/HEAD | /user/two-factor-qr-code | two-factor.qr-code | Keine direkte Referenz |
| GET/HEAD | /user/two-factor-recovery-codes | two-factor.recovery-codes | tests/Feature/TwoFactorAuthenticationSettingsTest.php |
| POST | /user/two-factor-recovery-codes | two-factor.regenerate-recovery-codes | tests/Feature/TwoFactorAuthenticationSettingsTest.php |
| GET/HEAD | /user/two-factor-secret-key | two-factor.secret-key | Keine direkte Referenz |
| GET/HEAD | /users/{user} | auth.users.show | tests/Feature/TariffAccountAccessTest.php, tests/Feature/UserSportCvProfileTest.php |
| POST | /users/{user}/block | auth.users.block | Keine direkte Referenz |
| DELETE | /users/{user}/block | auth.users.unblock | Keine direkte Referenz |
| POST | /users/{user}/follow | auth.users.follow | Keine direkte Referenz |
| DELETE | /users/{user}/follow | auth.users.unfollow | Keine direkte Referenz |
| POST | /users/{user}/recommendations | auth.users.recommendations.store | Keine direkte Referenz |
| POST | /users/{user}/skills/{userSportSkill}/endorse | auth.users.skills.endorse | Keine direkte Referenz |
| GET/HEAD | /veranstaltungen | guest.events | tests/Feature/PublicDiscoverySeoTest.php, tests/Feature/PublicSeoTest.php |
| GET/HEAD | /veranstaltungen/{event} | guest.events.show | tests/Feature/PublicDiscoverySeoTest.php |
| GET/HEAD | /verein-loeschen | legal.club-deletion | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /vereine | guest.vereine | tests/Feature/LocalizedWebManifestTest.php, tests/Feature/ObservabilityReadinessTest.php, tests/Feature/PublicDiscoverySeoTest.php, tests/Feature/PublicSeoTest.php, tests/Feature/StagedRolloutAcceptanceContractTest.php, tests/Feature/StagingHttpDeliveryAuditTest.php |
| GET/HEAD | /vereine/{club} | guest.clubs.show | tests/Feature/ClubNewsletterTest.php, tests/Feature/PublicDiscoverySeoTest.php, tests/Feature/TariffAccountAccessTest.php |
| POST | /vereine/{club}/newsletter | guest.newsletter.subscribe | tests/Feature/ClubNewsletterTest.php |
| GET/HEAD | /verify-email/{id}/{hash} | email.verification.bridge | tests/Feature/LocalSmtpTransportIntegrationTest.php |
| POST | /webhooks/commerce/paypal | webhooks.commerce.paypal | tests/Feature/PaymentWebhookSignatureTest.php |
| POST | /webhooks/commerce/stripe | webhooks.commerce.stripe | tests/Feature/PaymentWebhookSignatureTest.php, tests/Feature/ProviderWebhookAndBankIdempotencyTest.php |
| POST | /webhooks/mail/postmark | webhooks.mail.postmark | tests/Feature/ClubNewsletterTest.php, tests/Feature/ClubSepaNoticeTest.php |
| POST | /webhooks/outfit-subscriptions/paypal | webhooks.outfit-subscriptions.paypal | tests/Feature/OutfitSubscriptionModuleTest.php, tests/Feature/PaymentWebhookSignatureTest.php |
| POST | /webhooks/paypal | webhooks.paypal | tests/Feature/PaymentWebhookSignatureTest.php, tests/Feature/ProviderWebhookAndBankIdempotencyTest.php |
| POST | /webhooks/stripe | webhooks.stripe | tests/Feature/PaymentWebhookSignatureTest.php, tests/Feature/ProviderWebhookAndBankIdempotencyTest.php, tests/Feature/SubscriptionLifecycleContractTest.php |
| GET/HEAD | /website-projects/{websiteRequest}/attachments/{attachment} | website-project.attachment | Keine direkte Referenz |
| GET/HEAD | /werbeagentur-fuer-vereine | guest.werbeagentur | tests/Feature/PublicSeoTest.php |
| POST | /werbeagentur-fuer-vereine/anfrage | guest.werbeagentur.request | Keine direkte Referenz |
| GET/HEAD | /werbeagentur-für-vereine | — | tests/Feature/PublicSeoTest.php |
| GET/HEAD | /widerruf | legal.withdrawal | tests/Feature/LegalPagesTest.php, tests/Feature/LocalizedLegalGuestPagesTest.php |
| GET/HEAD | /workspaces | auth.workspaces.index | tests/Feature/RoleExperienceTest.php, tests/Feature/StagedRolloutAcceptanceContractTest.php, tests/Feature/WorkspaceContextTest.php |
| DELETE | /workspaces/clubs/current | auth.workspaces.club.clear | tests/Feature/WorkspaceContextTest.php |
| POST | /workspaces/clubs/{club} | auth.workspaces.club.select | tests/Feature/WorkspaceContextTest.php |
