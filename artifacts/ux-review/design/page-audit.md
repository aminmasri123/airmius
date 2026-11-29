# Vollständiges Web-Seiteninventar

Statische Prüfung: 140 Vue-Dateien im Pages-Verzeichnis, 421 Komponenten mitgeprüft. Enthält auch Partials; entspricht nicht der Zahl eindeutiger Routen. 24 Blade-Dateien und 388 Flutter-Screendateien zusätzlich inventarisiert, nicht vollständig fachlich geprüft.

Jede Vue-Datei wurde vollständig eingelesen und mit dem Vue-SFC-Parser geprüft. Suchregeln markieren Prüfbedarf, keine nachgewiesenen Laufzeitfehler. Kein Treffer bedeutet keine Freigabe. SHA-256 und Fundzeilen stehen in page-audit.json. Zeilenzahl und section-Anzahl messen keine sichtbare Seitenhöhe.

| Datei | Templatezeilen | Sections | Einklappen/Tabs im Quelltext | Prüfkandidaten |
|---|---:|---:|---|---|
| resources/js/Pages/API/Index.vue | 19 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/API/Partials/ApiTokenManager.vue | 181 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/CompleteProfile.vue | 83 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/ConfirmPassword.vue | 36 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/ClubVerifications/Index.vue | 117 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Clubs/Index.vue | 269 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Clubs/Show.vue | 60 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Commerce/ClubPayouts.vue | 23 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Commerce/Index.vue | 260 | 0 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Invoices/Index.vue | 439 | 6 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/MailCenter/Index.vue | 329 | 5 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Moderation/Index.vue | 252 | 2 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/OperatingContracts/Index.vue | 487 | 10 | Nicht erkannt | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Admin/Operations/Index.vue | 229 | 8 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Admin/OutfitSubscriptions/Index.vue | 114 | 0 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Payments/Index.vue | 204 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/ProductAnalytics/Index.vue | 86 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/ProviderCosts/Index.vue | 168 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Settings/Index.vue | 489 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/SubscriptionInvoices/Index.vue | 110 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Admin/Subscriptions/Index.vue | 553 | 8 | Nicht erkannt | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Admin/TrainerApplications/Index.vue | 87 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Badges/Index.vue | 65 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Badges/Show.vue | 33 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Badges/UserIndex.vue | 39 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Blogs/Categories.vue | 132 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Blogs/Index.vue | 388 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Challenges/Index.vue | 90 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Chat/Index.vue | 1182 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Chat/Unavailable.vue | 8 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue | 568 | 9 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/ClubCockpit/Shop.vue | 67 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/ClubInventory/Index.vue | 70 | 5 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue | 3114 | 27 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/ClubMemberships/Removal.vue | 21 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/ClubStaffScheduling/Index.vue | 80 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Clubs/DeletionSettings.vue | 68 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Clubs/Newsletter.vue | 82 | 5 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue | 1293 | 15 | Ja | Schrift ≤10px; ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Commerce/BankTransfer.vue | 48 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Commerce/Cart.vue | 246 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Commerce/Index.vue | 2145 | 17 | Ja | Raster ≥4 Spalten; ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Commerce/Logistics.vue | 59 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Commerce/ProductShow.vue | 150 | 1 | Nicht erkannt | Raster ≥4 Spalten |
| resources/js/Pages/Auth/Dashboard/Commerce/WebsiteProject.vue | 3 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Events/Edit.vue | 67 | 4 | Nicht erkannt | Raster ≥4 Spalten |
| resources/js/Pages/Auth/Dashboard/Events/Index.vue | 1192 | 7 | Nicht erkannt | Raster ≥4 Spalten; Schrift ≤10px |
| resources/js/Pages/Auth/Dashboard/Events/Show.vue | 720 | 5 | Nicht erkannt | Raster ≥4 Spalten |
| resources/js/Pages/Auth/Dashboard/Feed/Index.vue | 660 | 2 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Files/Index.vue | 788 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Friends/Index.vue | 245 | 4 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/GamificationRules/Index.vue | 166 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Index.vue | 381 | 5 | Nicht erkannt | Schrift ≤10px |
| resources/js/Pages/Auth/Dashboard/Learning/MyCourses.vue | 64 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Learning/Studio.vue | 659 | 4 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Maturity/Index.vue | 512 | 5 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/MediaGuidelines/Index.vue | 248 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Notifications/Index.vue | 116 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Nutrition/Index.vue | 960 | 19 | Ja | Raster ≥4 Spalten; ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/OutfitSubscriptions/Index.vue | 606 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Planning/FamilyCalendar.vue | 48 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Planning/Index.vue | 83 | 6 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Recruiting/Index.vue | 181 | 6 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Rides/Index.vue | 551 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/RolesPermissions/Index.vue | 229 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Settings/DataErasure.vue | 119 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Settings/Index.vue | 1880 | 10 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/SponsorApplications/Create.vue | 135 | 7 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/SponsorWorkspace/Index.vue | 582 | 15 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Sponsors/Edit.vue | 173 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Sponsors/Index.vue | 311 | 5 | Nicht erkannt | Weiß + Primärfarbe |
| resources/js/Pages/Auth/Dashboard/SportMap/Index.vue | 1766 | 8 | Ja | Raster ≥4 Spalten; Schrift ≤10px; ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/SportMatching/Index.vue | 134 | 6 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Sports/Index.vue | 378 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Subscriptions/BankTransfer.vue | 82 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Support/Index.vue | 317 | 8 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Teams/Index.vue | 2095 | 9 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Teams/Profile.vue | 429 | 5 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/TrainerCockpit/Index.vue | 393 | 8 | Ja | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/TrainerCockpit/Resignation.vue | 24 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Training/ExerciseEdit.vue | 31 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Training/ExerciseLibrary.vue | 22 | 0 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Training/Index.vue | 836 | 12 | Ja | Raster ≥4 Spalten; Schrift ≤10px; ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Training/LogCreate.vue | 887 | 6 | Ja | Raster ≥4 Spalten; Schrift ≤10px |
| resources/js/Pages/Auth/Dashboard/Training/LogShow.vue | 202 | 8 | Nicht erkannt | Feste Mindest-/Breite; ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/Training/PlanItemEdit.vue | 44 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Training/PlanItemShow.vue | 127 | 4 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Users/Create.vue | 112 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Users/Edit.vue | 187 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Users/Index.vue | 481 | 4 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Users/Profile.vue | 661 | 13 | Nicht erkannt | ≥8 section-Tags |
| resources/js/Pages/Auth/Dashboard/WorkAutomation/Index.vue | 73 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Dashboard/Workspaces/Index.vue | 34 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/ForgotPassword.vue | 40 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/GuardianConsent/Pending.vue | 78 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Login.vue | 97 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Register.vue | 301 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/ResetPassword.vue | 61 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/Suspended.vue | 66 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/TwoFactorChallenge.vue | 95 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Auth/VerifyEmail.vue | 48 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Errors/Forbidden.vue | 41 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guardian/Children.vue | 141 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guardian/CreateAccount.vue | 126 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guardian/Login.vue | 51 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guardian/Verify.vue | 72 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Blog/Index.vue | 130 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Blog/Show.vue | 96 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Discovery/Cities.vue | 60 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Discovery/Show.vue | 184 | 8 | Nicht erkannt | ≥8 section-Tags |
| resources/js/Pages/Guest/E-Learning.vue | 109 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Events.vue | 100 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Gamification.vue | 414 | 11 | Nicht erkannt | ≥8 section-Tags |
| resources/js/Pages/Guest/Jobs.vue | 441 | 4 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/LearningCertificateVerify.vue | 56 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/LearningCourseShow.vue | 411 | 6 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Marketplace.vue | 841 | 17 | Nicht erkannt | Raster ≥4 Spalten; Schrift ≤10px; ≥8 section-Tags |
| resources/js/Pages/Guest/MarketplaceBankTransfer.vue | 72 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/MarketplaceOrderStatus.vue | 59 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/MarketplaceProductShow.vue | 703 | 6 | Ja | Raster ≥4 Spalten |
| resources/js/Pages/Guest/MarketplaceProviderShow.vue | 207 | 3 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/MarketplaceWishlist.vue | 163 | 2 | Nicht erkannt | Schrift ≤10px |
| resources/js/Pages/Guest/NewsletterStatus.vue | 17 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Pricing.vue | 206 | 4 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Sponsors.vue | 256 | 10 | Nicht erkannt | Raster ≥4 Spalten; ≥8 section-Tags |
| resources/js/Pages/Guest/Sportarten.vue | 84 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Top-Inhalte.vue | 83 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Vereine.vue | 126 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Guest/Werbeagentur.vue | 370 | 8 | Nicht erkannt | ≥8 section-Tags |
| resources/js/Pages/Legal/Show.vue | 110 | 2 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Maintenance.vue | 96 | 1 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/PrivacyPolicy.vue | 15 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Profile/Partials/DeleteUserForm.vue | 94 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Profile/Partials/LogoutOtherBrowserSessionsForm.vue | 103 | 0 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Profile/Partials/TwoFactorAuthenticationForm.vue | 57 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Profile/Partials/UpdatePasswordForm.vue | 61 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Profile/Partials/UpdateProfileInformationForm.vue | 154 | 0 | Ja | Kein Treffer der Suchregeln |
| resources/js/Pages/Profile/Show.vue | 45 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/TermsOfService.vue | 15 | 0 | Nicht erkannt | Kein Treffer der Suchregeln |
| resources/js/Pages/Welcome.vue | 493 | 10 | Ja | Schrift ≤10px; ≥8 section-Tags |

## Gemeinsame Komponenten mit Prüfkandidaten

- resources/js/Components/Admin/Commerce/AdminCommerceAdsPanel.vue: Raster ≥4 Spalten
- resources/js/Components/Auth/Feed/FeedStories.vue: Schrift ≤10px
- resources/js/Components/Auth/Feed/FeedStoryRail.vue: Schrift ≤10px
- resources/js/Components/Auth/Layouts/AppLayout.vue: Schrift ≤10px
- resources/js/Components/Auth/Layouts/AppMobileBottomNav.vue: Raster ≥4 Spalten; Schrift ≤10px
- resources/js/Components/Auth/Layouts/AppNotificationMenu.vue: Schrift ≤10px
- resources/js/Components/Auth/Layouts/AppSearchResults.vue: Schrift ≤10px
- resources/js/Components/Auth/Sidebar.vue: Schrift ≤10px
- resources/js/Components/Auth/WorkspaceSwitcher.vue: Schrift ≤10px
- resources/js/Components/Commerce/CommerceAdsPanel.vue: Raster ≥4 Spalten
- resources/js/Components/Commerce/MarketplaceProductCard.vue: Schrift ≤10px
- resources/js/Components/Dashboard/DashboardDailyFlowWidget.vue: Raster ≥4 Spalten; Schrift ≤10px
- resources/js/Components/Dashboard/DashboardNutritionWidget.vue: Schrift ≤10px
- resources/js/Components/Events/EventCalendarView.vue: Raster ≥4 Spalten
- resources/js/Components/Events/EventCreateStepDetails.vue: Raster ≥4 Spalten
- resources/js/Components/Events/EventCreateWizardHeader.vue: Raster ≥4 Spalten
- resources/js/Components/Events/EventDashboardHeader.vue: Schrift ≤10px
- resources/js/Components/Events/EventEditModal.vue: Raster ≥4 Spalten
- resources/js/Components/Events/EventListView.vue: Schrift ≤10px
- resources/js/Components/FormSection.vue: Raster ≥4 Spalten
- resources/js/Components/Guest/Subnav.vue: Raster ≥4 Spalten; Schrift ≤10px
- resources/js/Components/Guest/WelcomeHeroSection.vue: Schrift ≤10px
- resources/js/Components/Nutrition/NutritionHydrationTrackerForm.vue: Raster ≥4 Spalten
- resources/js/Components/Nutrition/NutritionIdeasPanel.vue: Raster ≥4 Spalten
- resources/js/Components/SportMap/SportMapMapOverlay.vue: Schrift ≤10px
- resources/js/Components/SportMap/SportMapPlaceImagesField.vue: Raster ≥4 Spalten
- resources/js/Components/SportMap/SportMapRouteGeneratorProposalStep.vue: Schrift ≤10px
- resources/js/Components/Teams/TeamDailyHomeWidget.vue: Schrift ≤10px
- resources/js/Components/Training/TrainingAnalysisPanel.vue: Raster ≥4 Spalten
- resources/js/Components/Training/TrainingDashboardHeader.vue: Raster ≥4 Spalten
- resources/js/Components/Training/TrainingLogMobileBottomBar.vue: Raster ≥4 Spalten
- resources/js/Components/Training/TrainingLogStepTabs.vue: Schrift ≤10px
- resources/js/Components/Training/TrainingWeekPanel.vue: Schrift ≤10px

## Aktuelle Button-Kontraste aus design-tokens.json

| Palette | Text | Fläche | Kontrast | 4,5:1 |
|---|---|---|---:|---|
| dark | #0c1016 | #f4f7fb | 17.746 | Ja |
| air | #0c1016 | #0ea5e9 | 6.880 | Ja |
| womanly | #ffffff | #be185d | 6.038 | Ja |
| champion | #ffffff | #b45309 | 5.022 | Ja |
| sprint | #ffffff | #047857 | 5.484 | Ja |
| arena | #ffffff | #334155 | 10.355 | Ja |
| pulse | #ffffff | #c2410c | 5.178 | Ja |
| trail | #ffffff | #4d7c0f | 4.993 | Ja |
| bazaar | #172033 | #ff8a00 | 6.885 | Ja |
| vital | #151515 | #6CC63A | 8.501 | Ja |
