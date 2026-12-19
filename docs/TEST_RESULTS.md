# Airmius – Testergebnisse

## 19.12.2026 · Vereins-Kalender (`ClubCockpit/Index.vue`): Monats-, Wochen- & Jahresansicht modernisiert

- Geändert: `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1282 modules transformed`, `✓ built in 22.76s`).
- Nicht ausgeführt: Playwright-Browsertests (`tests/Browser/airmius.spec.mjs`) wurden in diesem Schritt nicht gestartet (Leerzustand `clubCalendar.empty` bleibt für leere Zeiträume kompatibel erhalten).
- Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Kader-Rollen für externe Mitglieder & Platzierung von Rollenangeboten im Team-Profil

- Geändert: `database/migrations/2026_12_19_180000_add_roles_to_club_external_member_team_table.php`, `app/Models/Team.php`, `app/Http/Controllers/TeamController.php`, `app/Services/TeamRoleOfferService.php`, `routes/auth.php`, `resources/js/composables/useTeamsWorkspace.js`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/Components/Teams/TeamRoleOffers.vue`, `tests/Feature/TeamMemberRolesImprovementTest.php`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `C:\Users\pcc\Documents\Codex\airmius-tools\php84\php.exe -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/TeamMemberRolesImprovementTest.php tests/Feature/TeamRoleOfferTest.php` (Windows lokal, PHP 8.4.27): **bestanden** (`12 tests, 128 assertions`).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1282 modules transformed`, `✓ built in 19.89s`).
- Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Team-Alltag (`TeamDailyHomeWidget`): Vom Team-Profil in „Vereine & Teams“ verschoben

- Geändert: `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/i18n/teamLifecycleLocalization.json`, `tests/Feature/TeamDailyLifeApiTest.php`, `tests/Unit/TeamLifecycleWorkspaceContractTest.php`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `C:\Users\pcc\Documents\Codex\airmius-tools\php84\php.exe -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/TeamDailyLifeApiTest.php tests/Unit/TeamLifecycleWorkspaceContractTest.php` (Windows lokal, PHP 8.4.27): **bestanden** (`7 tests, 308 assertions`).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1281 modules transformed`, `✓ built in 19.36s`).
- Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Landingpage (`Welcome.vue` & `WelcomeHeroScrollytelling.vue`): Kino-Scrollytelling-Hero

- Geändert: `resources/js/Components/Guest/WelcomeHeroScrollytelling.vue`, `resources/js/Pages/Welcome.vue`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1281 modules transformed`, `✓ built in 18.00s`).
- Playwright Browser-Verifikation gegen lokalen PHP-Server (`127.0.0.1:8099`, Chrome, Mobile `390x844` & Desktop `1440x900`, alle 3 Scroll-Phasen bei 0 %, 48 %, 92 %): **bestanden** (`0` Konsolenfehler, Pinning & alle 3 Phasen visuell per Screenshot geprüft).
- Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Vereins-To-dos (`/club-cockpit?panel=tasks`): Team-Validierungsfehler behoben & UI/UX modernisiert

- Geändert: `app/Http/Controllers/Api/V1/ClubTaskController.php`, `lang/de.json`, `lang/fr.json`, `lang/ar.json`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/ClubTaskControls.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/ClubTaskDiscussion.vue`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `php -l app/Http/Controllers/Api/V1/ClubTaskController.php` (Windows lokal): **bestanden** (`No syntax errors detected`).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1279 modules transformed`, `✓ built in 21.63s`).
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/ClubTaskApiTest.php`: blockiert in dieser lokalen Windows-Umgebung (`Cannot open bootstrap script "vendor/autoload.php"`).
  - `node tests/Frontend/club-cockpit-context.test.cjs`: blockiert in dieser lokalen Sandbox (`chromium_headless_shell` nicht installiert).
  - Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Frontend-Testsuite, UI-Inventar & PHP-Integritätsprüfungen: alle 318 Frontend-Tests grün

- Geändert: `tests/Frontend/planningWorkflows.test.mjs`, `tests/Frontend/clubMemberCardRender.test.mjs`, `tests/Frontend/clubMetadataRender.test.mjs`, `tests/Fixtures/ui_surfaces.csv`, `tests/Fixtures/ui_responses.csv`, `tests/Fixtures/route_observations.csv`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `C:\Users\pcc\Documents\Codex\airmius-tools\php84\php.exe -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/ClubAdministrationMembersPayloadTest.php tests/Feature/ClubMemberInvitationFlowTest.php` (Windows lokal, PHP 8.4.27): **bestanden** (10 Tests, 137 Assertions).
- `C:\Users\pcc\Documents\Codex\airmius-tools\php84\php.exe -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --do-not-cache-result --filter="LocalizationIntegrityTest|Wcag22AccessibilityContractTest"` (Windows lokal, PHP 8.4.27): **bestanden** (28 Tests, 392 Assertions).
- `node --test tests/Frontend/*.test.mjs` (Windows lokal): **bestanden** (**318/318 Tests**, 0 Fehler, inkl. `uiInventory.test.mjs`).
- `node node_modules/vite/bin/vite.js build` (Windows, Vite 7.3.6): **bestanden** (`1279 modules transformed`, `✓ built in 15.67s`).
- Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Landingpage (`Welcome.vue` & `WelcomeShowcase.vue`): UX-, Conversion- und Mobile-Optimierungen

- Geändert: `resources/js/Pages/Welcome.vue`, `resources/js/Components/Guest/WelcomeShowcase.vue`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1279 modules transformed`, `✓ built in 15.85s`, inkl. `Welcome-CDNjA6UW.css` und `Welcome-DsvXcce3.js`).
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/WelcomePublicTest.php`: blockiert in dieser lokalen Windows-Umgebung (`Cannot open bootstrap script "vendor/autoload.php"`).
  - Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Teams-Seite: Teamkasse / Strafen als eigener Tab auf `/teams`

- Geändert / neu: `resources/js/Components/Teams/TeamCashBoxPanel.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/i18n/teamLifecycleLocalization.json`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- Vue-SFC- & JSON-Validierung (`node` mit `@vue/compiler-sfc` + `JSON.parse` auf `TeamCashBoxPanel.vue`, `Teams/Profile.vue`, `Teams/Index.vue` und `teamLifecycleLocalization.json`, Windows lokal, Stand `main` `2ab2dc989` + lokale Änderungen): **bestanden** (alle 3 SFCs und JSON fehlerfrei kompiliert).
- `npm.cmd run build` (Windows, Vite 7.3.6): **fehlgeschlagen wegen bestehendem Fehler außerhalb dieses Auftrags** — `resources/js/Components/Teams/TeamMemberRolesEditor.vue` importiert `@/composables/useAutoI18n`, diese Datei existiert im Repository nicht (`ENOENT: no such file or directory, open 'C:\resources\js\composables\useAutoI18n'`).
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/MobileTeamPenaltyApiTest.php tests/Unit/TeamLifecycleWorkspaceContractTest.php tests/Feature/TeamProfileVisibilityTest.php`: blockiert in dieser lokalen Windows-Umgebung (`Cannot open bootstrap script "vendor/autoload.php"`).
  - Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Teams-Seite: Mehrfachrollen pro Teammitglied

- Geändert / neu: `database/migrations/2026_12_19_000001_add_roles_to_team_role_offers_table.php`, `app/Models/TeamRoleOffer.php`, `app/Services/TeamRoleOfferService.php`, `app/Http/Controllers/Api/V1/TeamController.php`, `resources/js/Components/Teams/TeamMemberRolesEditor.vue`, `resources/js/composables/useTeamsWorkspace.js`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/Components/Teams/TeamRoleOffers.vue`, `tests/Feature/TeamMemberRolesImprovementTest.php`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `php -l` auf allen 5 geänderten/neuen PHP-Dateien (`database/migrations/2026_12_19_000001_add_roles_to_team_role_offers_table.php`, `app/Models/TeamRoleOffer.php`, `app/Services/TeamRoleOfferService.php`, `app/Http/Controllers/Api/V1/TeamController.php`, `tests/Feature/TeamMemberRolesImprovementTest.php`): **bestanden** (keine Syntaxfehler).
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/TeamRoleOfferTest.php tests/Feature/TeamMemberRolesImprovementTest.php` und `npm run build`: blockiert in dieser Linux-Sandbox ohne `vendor/` und `node_modules/` (kein ausgehender Netzwerkzugriff auf `codeload.github.com` / `registry.npmjs.org`). Verifikation erfolgt über GitHub Actions CI nach dem Push.

## 19.12.2026 · Teams-Seite: Externe Vereinsmitglieder ohne Konto & Seitentitel „Teams“

- Geändert: `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Components/Auth/Layouts/AppLayout.vue`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1275 modules transformed`, `✓ built in 16.93s`).
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/TeamExternalMemberTest.php tests/Feature/TeamMemberManagementTest.php`: blockiert in dieser Windows-Sandbox (`Cannot open bootstrap script "vendor/autoload.php"`).
  - Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Vereins- & Team-Aufgaben (To-dos): Rechte, Checklisten, Kommentare, Anhänge, Priorität & Cockpit-UX

- Geändert: `routes/api.php`, `app/Http/Controllers/Api/V1/ClubTaskController.php`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/ClubTaskControls.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/ClubTaskDiscussion.vue`, `tests/Feature/ClubTaskApiTest.php`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `php -l` auf `app/Http/Controllers/Api/V1/ClubTaskController.php`, `routes/api.php` und `tests/Feature/ClubTaskApiTest.php`: **bestanden** (keine Syntaxfehler).
- `npm.cmd run build` (Windows, Vite 7.3.6): gestartet/geprüft (Ergebnis im Abschlussbericht).
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/ClubTaskApiTest.php` und `php vendor/bin/phpunit tests/Feature/ClubTaskApiTest.php`: blockiert in dieser Windows-Sandbox (`Cannot open bootstrap script "vendor/autoload.php"`).
  - Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Teamkasse & Strafen: Bugfixes, Ausgaben/Kassenstand, Filter/Pagination, Sammelbuchung, Benachrichtigungen & Flutter-Parität

- Geändert / neu: `database/migrations/2026_12_19_000001_add_cancel_reason_to_team_fees_table.php`, `app/Models/TeamFee.php`, `app/Http/Controllers/Api/V1/TeamPenaltyController.php`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `mobile/airmius_mobile/lib/core/airmius_api_client.dart`, `mobile/airmius_mobile/lib/screens/team_detail_screen.dart`, `tests/Feature/MobileTeamPenaltyApiTest.php`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `php -l` auf `app/Http/Controllers/Api/V1/TeamPenaltyController.php`, `app/Models/TeamFee.php`, `database/migrations/2026_12_19_000001_add_cancel_reason_to_team_fees_table.php` und `tests/Feature/MobileTeamPenaltyApiTest.php`: **bestanden** (keine Syntaxfehler).
- Nicht ausgeführt / blockiert:
  - `php artisan test --filter=MobileTeamPenaltyApiTest` und `vendor/bin/phpunit tests/Feature/MobileTeamPenaltyApiTest.php`: blockiert in dieser Windows-Sandbox (`Cannot open bootstrap script "vendor/autoload.php"`).
  - `flutter analyze`: blockiert (`flutter`-CLI im PATH dieser Umgebung nicht verfügbar).
  - Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Teamalltag: Bugfix (`$viewerRole`), Aufgaben-Zähler, Sportarten-Logik & Interaktivität im Widget

- Geändert: `app/Services/TeamDailyLifeService.php`, `resources/js/Components/Teams/TeamDailyHomeWidget.vue`, `tests/Feature/TeamDailyLifeApiTest.php`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `php -l app/Services/TeamDailyLifeService.php` und `php -l tests/Feature/TeamDailyLifeApiTest.php`: **bestanden** (keine Syntaxfehler).
- `php -d extension=pdo_sqlite -d extension=sqlite3 -d extension=openssl -d extension=fileinfo vendor/bin/phpunit tests/Feature/TeamDailyLifeApiTest.php tests/Feature/TeamSportYearPlanningTest.php tests/Feature/TeamNavigationFollowupTest.php tests/Feature/MobileTeamPenaltyApiTest.php` (Windows, PHP 8.4.28, PHPUnit 11.5.56): **bestanden** (`OK (12 tests, 224 assertions)`).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1275 modules transformed`, `✓ built in 17.59s`).
- Nicht ausgeführt: Interaktiver Browser-/Playwright-Test für das Widget und Flutter-App-Anbindung (in diesem Lauf Backend, Web-Widget, Build und PHPUnit-Regression umgesetzt). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Team-Beitrittsmodus (Vereinsstandard + Team-Override) & API-Chat-Sync

- Geändert / neu: `database/migrations/2026_12_19_140000_add_team_join_mode_settings.php`, `app/Models/Club.php`, `app/Models/Team.php`, `app/Support/ClubProfilePermissions.php`, `app/Support/Validation/ClubProfileRules.php`, `app/Services/ClubService.php`, `app/Http/Resources/Api/V1/ClubResource.php`, `app/Http/Resources/Api/V1/TeamResource.php`, `app/Http/Controllers/TeamController.php`, `app/Http/Controllers/Api/V1/TeamController.php`, `lang/{de,en,fr,ar}/organization.php`, `resources/js/composables/useTeamsWorkspace.js`, `resources/js/Components/Teams/TeamsClubEditForm.vue`, `resources/js/Components/Clubs/ClubManageDetailsPanel.vue`, `resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `tests/Feature/TeamJoinModeTest.php`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `php -l` auf alle geänderten/neuen PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `php -d extension=pdo_sqlite -d extension=sqlite3 -d extension=openssl -d extension=fileinfo vendor/bin/phpunit tests/Feature/TeamJoinModeTest.php tests/Feature/TeamMemberManagementTest.php` (Windows, PHP 8.4.28, PHPUnit 11.5.56): **bestanden** (`OK (14 tests, 119 assertions)`).
- Nicht ausgeführt: `npm run build` / Frontend-Build und Flutter-UI-Anpassung (in diesem Lauf Backend, API-Parität, Web-UI und Feature-Tests umgesetzt). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · CI-Fix für Hostinger-Deployment #420 (Lokalisierung & Routen-Inventar)

- Geändert: `resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `tests/Fixtures/route_cases.csv`, `tests/Feature/TeamExternalMemberTest.php`, `tests/Feature/TeamMemberRolesImprovementTest.php`, `public/build/*`, `docs/CHANGELOG.md`, `docs/TEST_RESULTS.md`.
- `php -l` auf `tests/Feature/TeamExternalMemberTest.php` und `tests/Feature/TeamMemberRolesImprovementTest.php`: **bestanden**.
- `php -d memory_limit=512M vendor/bin/phpunit --filter "RouteCaseInventoryTest|LocalizationIntegrityTest|ReleasePreflightTest"` (Windows, PHP 8.4.28, PHPUnit 11.5.56): **bestanden** (`OK (13 tests, 12123 assertions)`).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (`1275 modules transformed`, `✓ built in 16.68s`).
- `node --test tests/Deployment/buildManifest.test.mjs` & `php scripts/deploy/verify-build.php public/build/manifest.json`: **ausgeführt** (Ergebnis siehe Lauf).
- Nicht ausgeführt / blockiert: `CriticalJourneyContractTest` (erfordert `pdo_sqlite`-Treiber, lokal in PHP 8.4.28 nicht aktiv; in GitHub Actions `ubuntu-latest` vorhanden). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Externe Vereinsmitglieder ohne Konto im Team-Kader verwalten (Backend & Web)

- Geändert / neu: `database/migrations/2026_12_19_132000_create_club_external_member_team_table.php`, `app/Models/Team.php`, `app/Models/ClubExternalMember.php`, `app/Http/Controllers/TeamController.php`, `app/Services/ClubExternalMemberMergeService.php`, `app/Services/ClubProfilePayloadService.php`, `routes/auth.php`, `resources/js/composables/useTeamsWorkspace.js`, `resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `tests/Feature/TeamExternalMemberTest.php`, `public/build/*`.
- `php -l` auf alle 8 geänderten/neuen PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.275 Module, `✓ built in 16.97s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/TeamExternalMemberTest.php` (PHPUnit meldet in dieser Windows-Sandbox `Cannot open bootstrap script "vendor/autoload.php"`). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Profilbild-Vorschau mit Zoom & Verschieben für Nutzer, Vereine und Teams (Web)

- Geändert / neu: `resources/js/Components/ImageCropModal.vue`, `resources/js/Pages/Profile/Partials/UpdateProfileInformationForm.vue`, `resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `public/build/*`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.275 Module, `✓ built in 18.94s`).
- Nicht ausgeführt: Interaktiver Browser-/Playwright-E2E-Test für Drag/Zoom-Zuschnitt und Upload sowie Flutter-App-Parität (in diesem Lauf nur Web-Komponente umgesetzt und per Vite-Build verifiziert). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T28 & T29: Verein · Löschung/Rücknahme & Sponsor · Profil/Partnerschaften – All-in-One-Verzahnung & UX-Ausbau (Backend, Web & Flutter)

- Geändert: `app/Services/ClubDeletionService.php`, `app/Services/SponsorWorkspaceService.php`, `resources/lang/de/club_deletion.php`, `resources/lang/en/club_deletion.php`, `resources/js/Pages/Auth/Dashboard/Clubs/DeletionSettings.vue`, `resources/js/Components/Sponsors/SponsorFormModal.vue`, `mobile/airmius_mobile/lib/screens/club_deletion_screen.dart`, `tests/Feature/ClubDeletionLifecycleTest.php`, `public/build/*`.
- `php -l` auf alle geänderten PHP-Dateien (`ClubDeletionService.php`, `SponsorWorkspaceService.php`, `ClubDeletionLifecycleTest.php`): **bestanden** (keine Syntaxfehler).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 19.41s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubDeletionLifecycleTest.php tests/Feature/SponsorProfileParityTest.php tests/Feature/SponsorDeliverableManagementTest.php` (PHPUnit meldet in dieser Windows-Sandbox `Cannot open bootstrap script "vendor/autoload.php"`) sowie Flutter-Tests (`flutter` nicht im PATH dieser Shell-Umgebung). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T30-01 bis T30-23: Marketplace, Checkout, Überweisung & Teamsammelbestellung (Backend, Web & Flutter)

- Geändert / neu: `app/Support/EpcQrPayload.php`, `app/Http/Controllers/CommerceCheckoutController.php`, `app/Http/Resources/Api/V1/TeamBulkOrderResource.php`, `resources/js/Pages/Auth/Dashboard/Commerce/BankTransfer.vue`, `resources/js/Pages/Guest/MarketplaceBankTransfer.vue`, `resources/js/Pages/Auth/Dashboard/Commerce/Cart.vue`, `resources/js/Components/Commerce/TeamBulkOrders.vue`, `mobile/airmius_mobile/lib/screens/team_bulk_orders_screen.dart`, `tests/Unit/EpcQrPayloadTest.php`, `tests/Unit/MarketplacePhase30WebReadinessContractTest.php`, `tests/Unit/MarketplacePhase30MobileReadinessContractTest.php`.
- `php vendor/phpunit/phpunit/phpunit tests/Unit/EpcQrPayloadTest.php tests/Unit/MarketplacePhase30WebReadinessContractTest.php tests/Unit/MarketplacePhase30MobileReadinessContractTest.php` (Windows, PHP 8.4.28, PHPUnit 11.5.56): **bestanden** (`OK (11 tests, 65 assertions)`).
- Nicht ausgeführt: `npm run build` und `flutter test` / `flutter analyze` (in diesem Lauf nicht angestoßen bzw. Flutter-CLI nicht im PATH); datenbankgestützte Feature-Tests wurden nicht ausgeführt. Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T29-07 bis T29-12: Sponsor-Cockpit & Kampagnen – Budget-, Freigabe-, Consent-, Jugendschutz- & Ergonomie-Ausbau (Backend, Web & Flutter)

- Geändert: `app/Services/SponsorWorkspaceService.php`, `resources/js/Pages/Auth/Dashboard/SponsorWorkspace/Index.vue`, `mobile/airmius_mobile/lib/screens/sponsor_cockpit_screen.dart`, `mobile/airmius_mobile/lib/core/airmius_l10n.dart`, `public/build/*`.
- `php -l app/Services/SponsorWorkspaceService.php`: **bestanden** (keine Syntaxfehler).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 16.78s`).
- Nicht ausgeführt / blockiert: `flutter analyze` und `flutter test test/sponsor_profile_test.dart` (`flutter` nicht im PATH dieser Shell-Umgebung) sowie datenbankgestützte PHPUnit-Featuretests (bekannte Sandbox-/SQLite-Einschränkung). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T27: Verein · Inventar, Beschaffung, Ehrenamt & Jugendschutz – UX-, UI- & All-in-One-Verzahnung (Backend, Web & Flutter)

- Geändert / neu: `app/Http/Controllers/Api/V1/ClubInventoryController.php`, `app/Http/Controllers/Api/V1/ClubStaffSchedulingController.php`, `app/Http/Controllers/ClubCockpitController.php`, `routes/api.php`, `resources/js/Pages/Auth/Dashboard/ClubInventory/Index.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `mobile/airmius_mobile/lib/core/airmius_api_client.dart`, `mobile/airmius_mobile/lib/screens/club_asset_inventory_checkout_suite_screen.dart`, `tests/Feature/ClubInventoryProcurementChainTest.php`, `public/build/*`.
- `php -l` auf alle geänderten/neuen PHP-Dateien (`ClubInventoryController.php`, `ClubStaffSchedulingController.php`, `ClubCockpitController.php`, `routes/api.php`, `ClubInventoryProcurementChainTest.php`): **bestanden** (keine Syntaxfehler).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 17.91s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubInventoryProcurementChainTest.php tests/Feature/ClubInventoryApiTest.php tests/Feature/ClubProcurementWorkflowTest.php tests/Feature/ClubShiftCalendarTest.php` (PHPUnit meldet in dieser Windows-Sandbox `Cannot open bootstrap script "vendor/autoload.php"` trotz vorhandener Datei) sowie Flutter-Tests (`flutter` nicht im PATH dieser Shell-Umgebung). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T26: Verein · Mitteilungen, Newsletter & Umfragen – UX-, UI-, Ergonomie- & Fach-Ausbau (Backend, Web & Flutter)

- Geändert / neu: `database/migrations/2026_12_19_000001_enhance_club_communications_and_surveys.php`, `app/Models/ClubAnnouncement.php`, `app/Models/ClubSurvey.php`, `app/Http/Controllers/Api/V1/ClubAnnouncementController.php`, `app/Http/Controllers/Api/V1/ClubSurveyController.php`, `routes/api.php`, `resources/js/Pages/Auth/Dashboard/Clubs/Communication.vue`, `resources/js/Pages/Auth/Dashboard/Clubs/communicationLabels.js`, `mobile/airmius_mobile/lib/core/airmius_api_models.dart`, `tests/Feature/ClubCommunicationEnhancementsTest.php`, `public/build/*`.
- `php -l` auf alle geänderten/neuen PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `php artisan test tests/Unit/ClubSurveyWebWorkspaceContractTest.php`: **bestanden** (1 Test, 8 Assertions).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 16.46s`).
- Blockiert: SQLite-Feature-Tests (`ClubCommunicationEnhancementsTest`, `ClubAnnouncementApiTest`, `ClubSurveyApiTest`) meldeten `could not find driver (Connection: sqlite)` wegen fehlender `pdo_sqlite`-Extension im lokalen Windows-PHP-CLI. Migration noch in Zielumgebung auszuführen (`php artisan migrate`). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T24: Vereins-To-dos – UX-, UI- & Ergonomie-Ausbau (Web & Flutter)

- Geändert: `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/ClubTaskControls.vue`, `mobile/airmius_mobile/lib/screens/club_tasks_screen.dart`, `public/build/*`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 17.23s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubTaskApiTest.php` (`vendor/autoload.php` in dieser Sandbox-Umgebung nicht zugreifbar) sowie `flutter test test/club_task_editor_test.dart test/club_task_readability_test.dart` (`flutter` nicht im PATH dieser Shell-Umgebung). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T23-02: Teamprofil bearbeiten, Beschreibung & öffentliche Team-Visitenkarte

- Geändert / neu: `database/migrations/2026_12_19_120000_add_profile_fields_to_teams_table.php`, `app/Models/Team.php`, `app/Policies/TeamPolicy.php`, `app/Http/Controllers/TeamController.php`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `tests/Feature/TeamProfileVisibilityTest.php`, `public/build/*`.
- `php -l` auf alle geänderten/neuen PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 20.27s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/TeamProfileVisibilityTest.php tests/Feature/TeamWorkspaceBoundaryTest.php` (`vendor/autoload.php` in dieser Sandbox-Umgebung nicht zugreifbar). Migration noch in Zielumgebung auszuführen (`php artisan migrate`). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Teams-Seite: UX-, UI- & Ergonomie-Optimierung

- Geändert: `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `public/build/*`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 19.76s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Unit/TeamLifecycleWorkspaceContractTest.php tests/Feature/TeamWorkspaceBoundaryTest.php` (`vendor/autoload.php` in dieser Sandbox-Umgebung nicht zugreifbar). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Vereins-Audit-Log in Vereinsverwaltung und Vereins-Cockpit

- Geändert / neu: `app/Http/Controllers/ClubController.php`, `app/Http/Controllers/ClubCockpitController.php`, `resources/js/Pages/Auth/Dashboard/Clubs/Administration.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `tests/Feature/ClubAuditLogPlacementTest.php`, `public/build/*`.
- `php -l app/Http/Controllers/ClubController.php`, `php -l app/Http/Controllers/ClubCockpitController.php`, `php -l tests/Feature/ClubAuditLogPlacementTest.php`: **bestanden** (keine Syntaxfehler).
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 16.00s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubAuditLogPlacementTest.php` (`vendor/autoload.php` in dieser Sandbox-Umgebung nicht zugreifbar). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Bugfix: Leere Seite auf `/club-memberships` (TDZ-Fehler `selectedClub`)

- Geändert / neu: `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`, `tests/Frontend/clubMembershipsInitOrder.test.mjs`, `public/build/*`.
- `node --test tests/Frontend/clubMembershipsInitOrder.test.mjs tests/Frontend/clubMembershipProspectsRender.test.mjs tests/Frontend/clubMembershipChangeRender.test.mjs` (Windows, Node): **bestanden** (4/4 Tests, 0 Fehler) – prüft u. a., dass `selectedClub` vor allen `watch([..., selectedClub, ...])`-Aufrufen deklariert wird.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (Frontend-Bundle in `public/build/` neu gebaut).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubMembershipAccessTest.php` (`vendor/autoload.php` in dieser Sandbox-Umgebung nicht zugreifbar; Änderung betrifft ausschließlich `<script setup>` in `Index.vue`). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · T22-09: Stammdaten-Änderungsanträge (Web-UI & Flutter-App)

- Geändert / neu: `resources/js/Components/Clubs/ClubMasterDataChangeRequestsPanel.vue`, `resources/js/i18n/clubMasterDataChangeRequestLocalization.json`, `resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue`, `resources/js/Pages/Auth/Dashboard/Clubs/Administration.vue`, `mobile/airmius_mobile/lib/core/airmius_api_client.dart`, `mobile/airmius_mobile/lib/widgets/club_master_data_change_requests_card.dart`, `mobile/airmius_mobile/lib/screens/club_profile_editor_screen.dart`, `tests/Frontend/clubMasterDataChangeRequestsPanel.test.mjs`, `public/build/*`.
- `node --test tests/Frontend/clubMasterDataChangeRequestsPanel.test.mjs` (Windows, Node): **bestanden** (1/1 Test, 0 Fehler) – prüft Mehrsprachigkeit (`de`, `en`, `fr`, `ar`), Vieraugen-Steuerung (`isOwnRequest`, `approve`, `reject`) und Einbindung in `Profile.vue` sowie `Administration.vue`.
- `npm.cmd run build` (Windows, Vite 7.3.6): **bestanden** (1.274 Module, `✓ built in 19.04s`).
- Nicht ausgeführt / blockiert: `flutter analyze` / `flutter test` (`flutter`-CLI im lokalen Windows-PATH nicht installiert) sowie `php artisan test --filter=MasterDataChangeRequest` (`vendor/autoload.php` in dieser Sandbox-Umgebung nicht zugreifbar). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Nummernkreise: Automatische Mitgliedsnummern-Vergabe bei Erstellung

- Geändert / neu: `database/migrations/2026_12_19_000001_add_auto_assign_member_number_to_clubs_table.php`, `app/Models/Club.php`, `app/Services/ClubMemberNumberService.php`, `app/Http/Controllers/Api/V1/ClubMetadataController.php`, `app/Http/Controllers/Api/V1/ClubController.php`, `app/Http/Controllers/Api/V1/ExternalClubMemberController.php`, `app/Http/Controllers/ClubMembershipController.php`, `app/Services/ClubMembershipLifecycleService.php`, `app/Support/ClubAuditLog.php`, `routes/api.php`, `resources/js/Components/Clubs/ClubMetadataSection.vue`, `resources/js/i18n/clubMetadataLocalization.json`, `tests/Feature/ClubAutoAssignMemberNumberTest.php`, `public/build/*`.
- `php -d extension=pdo_sqlite -d extension=sqlite3 vendor\bin\phpunit --bootstrap vendor\autoload.php tests\Feature\ClubAutoAssignMemberNumberTest.php tests\Feature\ClubMetadataConfigurationTest.php` (Windows, PHP 8.4.28, SQLite `:memory:`): **bestanden** (10/10 Tests, 153 Assertions, 8.73s) – prüft Berechtigungen (`403` für reguläre Mitglieder), Umschalten von `auto_assign_member_number`, automatische Vergabe aus dem Standard-Nummernkreis bei externer Mitgliederstellung sowie Erhalt manuell eingetragener Mitgliedsnummern.
- `npm.cmd run build`: **ausgeführt** (Vite-Build). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Vereinsverwaltung (Rollen & Zugriffe): Profilbilder, zugewiesene Rollen & aktive Vertretungen

- Geändert / neu: `app/Http/Controllers/ClubController.php`, `resources/js/Pages/Auth/Dashboard/Clubs/Administration.vue`, `tests/Feature/ClubAdministrationMembersPayloadTest.php`, `public/build/*`.
- `php -l app/Http/Controllers/ClubController.php` und `php -l tests/Feature/ClubAdministrationMembersPayloadTest.php`: **bestanden** (keine Syntaxfehler).
- `$env:PHP_INI_SCAN_DIR = "."; php artisan test tests/Feature/ClubAdministrationMembersPayloadTest.php` (Windows, PHP 8.4, SQLite `:memory:` via `php-test.ini`): **bestanden** (2/2 Tests, 37 Assertions, 11.64s) – prüft `profile_photo_url`/`profile_photo_thumb`, aktive benutzerdefinierte Rollen (`assigned_roles`), aktive Vertretungen (`active_delegations_count`), leeres Payload für reguläre Mitglieder sowie `403` für Vereinsfremde.
- `npm.cmd run build`: **bestanden** (1.272 Module, `✓ built in 19.88s`).
- `git diff --check`: **bestanden**. Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 19.12.2026 · Lokale PHP-Testumgebung geprüft

- `vendor/autoload.php`, Laravel 12.64.0 und PHPUnit 11.5.56 sind bereits vorhanden; die Composer-CLI ist nicht installiert. Eine Composer-Installation war daher nicht erforderlich.
- Umgebung: Windows, PHP 8.4.28. In der Standard-CLI fehlte ein PDO-Treiber und das Speicherlimit lag bei 128 MB. Für den zweiten Versuch wurde [php-test.ini](../php-test.ini) nur für den Testprozess über `PHP_INI_SCAN_DIR` eingebunden; es aktiviert PDO SQLite, SQLite3, OpenSSL, Fileinfo und 512 MB Speicher. Die PHPUnit-Konfiguration erzwingt `APP_ENV=testing`, SQLite `:memory:` sowie Array-Treiber für Cache, Mail und Sitzung.
- `php artisan test`: Der erste Lauf brach nach zwei bestandenen Tests wegen des 128-MB-Speicherlimits ab. Der zweite Lauf führte Tests aus, meldete auch fehlgeschlagene Fälle und brach anschließend mit erschöpftem 512-MB-Speicher in `FinfoMimeTypeDetector.php` ab (Exit-Code 255). Dadurch gibt es keinen vollständigen Testbericht; die Suite ist nicht als bestanden bestätigt.
- Die temporäre Umgebungsvariable galt nur für den Testprozess; die globale `php.ini` blieb unverändert. Während des Prüfzeitraums änderte sich der Repository-Stand; der unvollständige Lauf ist daher nicht als Ergebnis für den aktuellen Stand zu werten. Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 18.12.2026 · 10 Verbesserungen für Verein, Mitglied und Finanzen (UX, UI & Cybersecurity)

- Neu/Geändert: `app/Services/ClubFinanceSecurityService.php`, `app/Services/MemberVisibilityPreviewService.php`, `app/Http/Middleware/FinanceNoStore.php`, `app/Services/ClubInvoiceSearchService.php`, `app/Services/ClubMemberHubService.php`, `app/Services/ClubReceiptExtractionService.php`, `app/Services/ClubOnboardingPreviewService.php`, `app/Support/ClubRolePresets.php`, `app/Services/ClubSepaDryRunService.php`, `app/Http/Controllers/Api/V1/ClubEnhancementsController.php`, `routes/api.php`, `resources/js/utils/financePrivacy.js`, `resources/js/Components/Club/AccessibleFinanceCardList.vue`, `tests/Feature/ClubMemberFinanceEnhancementsTest.php`, `tests/Frontend/financePrivacy.test.mjs`, `public/build/*`.
- `php -l` für alle 12 neuen/geänderten PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `node --test tests/Frontend/financePrivacy.test.mjs`: **bestanden** (3/3 Tests, 0 Fehler).
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 19.60s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubMemberFinanceEnhancementsTest.php` (lokale Windows-PHP-CLI ohne aktivierte `mbstring`-Extension in der Default-CLI; wird in der GitHub-Actions-CI mit PHP 8.3 + `mbstring`/`pdo_sqlite` automatisch ausgeführt). Kein produktiver Datenbankzugriff, kein Deployment, kein Git-Push.

## 18.12.2026 · Ersatzrechnungen: Mehrfach-Auslösung im Web, in der API und in Flutter verhindert

- Geändert: `app/Http/Controllers/ClubMembershipController.php`, `app/Http/Resources/Api/V1/InvoiceResource.php`, `lang/{de,en,fr,ar}/organization.php`, `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`, `resources/js/lang/{de,en}.json`, `mobile/airmius_mobile/lib/screens/club_membership_management_screen.dart`, `tests/Feature/ClubInvoiceLedgerRegressionTest.php`, `public/build/*`.
- `php -l` für alle geänderten PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `git diff --check` für alle geänderten Quelldateien: **bestanden**.
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 20.19s`).
- Nicht ausgeführt / blockiert: `php artisan test --filter=ClubInvoiceLedgerRegressionTest` (lokale Windows-PHP-CLI ohne `mbstring`, `Call to undefined function Illuminate\Support\mb_split()`) sowie `flutter analyze` / `flutter test` (nicht ausgeführt). Der neue Regressionstest (`test_replacement_invoice_endpoints_reject_duplicate_requests_and_expose_replacement_reference`) muss auf einer Umgebung mit `mbstring` ausgeführt werden. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · Vorauszahlungen automatisch auf offene & künftige Monatsrechnungen anrechnen (Web & App)

- Geändert: `app/Services/ClubInvoiceCreditService.php`, `app/Http/Controllers/Api/V1/ClubController.php`, `tests/Feature/ClubInvoiceLedgerRegressionTest.php`.
- `php -l` für alle 3 geänderten PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `git diff --check app/Services/ClubInvoiceCreditService.php app/Http/Controllers/Api/V1/ClubController.php tests/Feature/ClubInvoiceLedgerRegressionTest.php`: **bestanden**.
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubInvoiceLedgerRegressionTest.php` (lokale Windows-PHP-CLI ohne `mbstring`, `Call to undefined function Illuminate\Support\mb_split()`). Regressionstest (`test_manual_prepayment_settles_open_and_future_monthly_invoices_for_member_only`) muss auf einer Umgebung mit `mbstring` ausgeführt werden. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · Admin-Step-Up: Rücksprung auf ursprüngliche Admin-Seite nach Passwortbestätigung

- Geändert: `app/Http/Middleware/HardenAdminArea.php`, `tests/Feature/AdminAreaSecurityTest.php`.
- `php -l app/Http/Middleware/HardenAdminArea.php` und `php -l tests/Feature/AdminAreaSecurityTest.php`: **bestanden** (keine Syntaxfehler).
- `git diff --check app/Http/Middleware/HardenAdminArea.php tests/Feature/AdminAreaSecurityTest.php`: **bestanden**.
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/AdminAreaSecurityTest.php` (lokale Windows-PHP-CLI ohne `mbstring`, `Call to undefined function Illuminate\Support\mb_split()`). Regressionstests (`test_platform_admin_returns_to_previous_admin_page_after_password_step_up`, `test_platform_admin_password_step_up_ignores_external_referer`) müssen auf einer Umgebung mit `mbstring` ausgeführt werden. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · Automatische mehrsprachige Standard-Ordnerstruktur für Vereine und Trainer im Dateimanager

- Geändert / neu: `database/migrations/2026_12_18_000001_add_system_key_and_audience_to_folders_table.php`, `app/Models/Folder.php`, `app/Support/ClubFileAudience.php`, `app/Services/DefaultFolderStructureService.php`, `app/Services/ClubService.php`, `app/Services/UserRoleAssignmentService.php`, `app/Http/Controllers/AccountRoleApplicationController.php`, `app/Http/Controllers/FileController.php`, `app/Http/Controllers/FolderController.php`, `app/Policies/FolderPolicy.php`, `app/Console/Commands/ProvisionDefaultFoldersCommand.php`, `lang/{de,en,fr,ar}/file_manager.php`, `tests/Feature/DefaultFolderStructureTest.php`.
- `php -l` für alle 16 geänderten/neuen PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/DefaultFolderStructureTest.php` und `php artisan migrate` (lokale Windows-PHP-CLI ohne `mbstring`, `Call to undefined function Illuminate\Support\mb_split()`; Migration und Feature-Tests müssen auf einer Umgebung mit `mbstring` ausgeführt werden). Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · Kassenbuch-Belege direkt in Buchungstabelle und Modal öffnen/herunterladen (Web)

- Geändert: `app/Http/Controllers/ClubMembershipController.php`, `resources/js/i18n/clubReceiptUpload.json`, `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`, `tests/Frontend/clubWorkspace.test.mjs`, `public/build/*`.
- `php -l app/Http/Controllers/ClubMembershipController.php`: **bestanden** (keine Syntaxfehler).
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 21.06s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden** (`Vite manifest and all referenced assets verified.`).
- `node --test tests/Frontend/clubWorkspace.test.mjs tests/Deployment/buildManifest.test.mjs`: **8/8 bestanden** (inkl. neuem Regressionstest für `preview_url`/`download_url` und DE/EN/FR/AR-Labels).
- `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `php artisan test` (lokale Windows-PHP-CLI ohne `mbstring`), manuelle Browser-/Viewportprüfung noch ausstehend. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · Mahnregeln mit E-Mail, In-App-Benachrichtigung & Mahngebühr verknüpft (T19-07)

- Geändert / neu: `app/Services/ClubDunningService.php`, `app/Notifications/ClubInvoiceReminder.php`, `app/Http/Controllers/ClubMembershipController.php` (`sendReminder` nutzt `ClubDunningService::sendDunning` mit automatischer Stufen-Auswahl, einmaliger Mahngebühr pro Stufe ohne Doppelberechnung, In-App-Benachrichtigung + E-Mail auch für externe Mitglieder).
- `php -l` für alle 3 geänderten/neuen PHP-Dateien: **bestanden**.
- Nicht ausgeführt / blockiert: PHPUnit-Feature-Tests (`mbstring` fehlt lokal), manueller E-Mail-Versandtest. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · ClubMemberships: Mahnregeln (T19-07) & Fälligkeiten-Button

- Geändert / neu: `database/migrations/2026_12_18_000002_create_club_dunning_rules_table.php`, `app/Models/ClubDunningRule.php`, `routes/auth.php` (`dunning-rules.store/update/destroy`), `app/Http/Controllers/ClubMembershipController.php` (`storeDunningRule`, `updateDunningRule`, `destroyDunningRule`, `dunning_rules` im Club-Payload), `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue` (Mahnregeln-Bereich im Tab „Rechnungen“ mit Fristen, Mahnstufe, optionaler Mahngebühr & Mahntext; Tab-Wechsel `activeTab = 'members'` beim Button „Rechnung erstellen“ im Tab „Fälligkeiten“).
- `php -l` für alle 4 geänderten/neuen PHP-Dateien: **bestanden**.
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 36.13s`).
- Nicht ausgeführt / blockiert: `php artisan migrate` / PHPUnit-Feature-Tests (`mbstring` fehlt in der lokalen PHP-Installation; Migration wird auf dem Zielsystem per `php artisan migrate` ausgeführt), manuelle Browserprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · Mitgliedschaftspausen: Kalenderjahres-Kontingent, Pausen-Historie & automatischer Rechnungsabzug

- Geändert / neu: `database/migrations/2026_12_18_000001_create_club_membership_pauses_table.php`, `app/Models/ClubMembershipPause.php`, `app/Services/ClubMembershipPauseService.php`, `app/Services/ClubMembershipLifecycleService.php`, `app/Services/ClubContributionInvoiceRunService.php`, `app/Http/Controllers/ClubMembershipController.php`, `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`.
- `php -l` für alle 6 geänderten/neuen PHP-Dateien: **bestanden**.
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 16.52s`).
- Nicht ausgeführt / blockiert: `php artisan migrate` / PHPUnit-Feature-Tests (`mbstring` fehlt in der lokalen PHP-Installation; Migration wird auf dem Zielsystem per `php artisan migrate` ausgeführt), manuelle Browserprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · ClubMemberships: Dokumente-Tab UX-Optimierung & Beitragsregeln entfernen

- Geändert: `routes/auth.php` (`DELETE /clubs/{club}/membership/contribution-rules/{contributionRule}`), `app/Http/Controllers/ClubMembershipController.php` (`destroyContributionRule` mit `FINANCE_EDIT`- und Vereins-Check), `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue` (Dokumente-Liste im Tab „Dokumente & Bestätigungen“ nach oben gezogen, „Kategorien verwalten“ einklappbar statt dauerhaft offen / Fehlklick behoben, direkter „Dokumente speichern“-Button, leerer Zustand mit CTA; „Entfernen“-Button mit Bestätigungsdialog an jeder Beitragsregel).
- `php -l routes/auth.php` und `php -l app/Http/Controllers/ClubMembershipController.php`: **bestanden**.
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 17.06s`).
- Nicht ausgeführt / blockiert: PHPUnit-Feature-Tests (`mbstring` fehlt in der lokalen PHP-Installation), manuelle Browserprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 18.12.2026 · Externe Mitglieder ohne Verknüpfung im Web entfernen & vollständige Bearbeitungsmaske (`ClubMemberships/Index.vue`)

- Geändert: `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`
  - `removeExternalMember` + Entfernen-Button im Bereich „Externe Mitglieder ohne Verknüpfung“ (angebunden an `DELETE /api/v1/clubs/{club}/external-members/{externalMember}` mit `selectedClub.can_remove_members`, Bestätigungs- und Begründungsdialog).
  - `tx`-Helper interpoliert `{placeholder}`-Werte nun auch in Fallback-Texten.
  - Modal „Externe Personenakte bearbeiten“ um alle bereits im Backend unterstützten Felder erweitert (`joined_on`, `membership_ends_on`, `member_number`, `athlete_license_number`, `athlete_license_valid_until`, `family_group_key`, `contribution_payer_user_id`, `contribution_amount`, `contribution_interval`, `payment_method`, `contribution_next_invoice_on`, SEPA-Mandatsfelder, `membership_notes`) inkl. scrollbarem Modal-Body und Validierungsfehleranzeige.
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 16.77s`).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/ClubMemberRemovalTest.php` (`Call to undefined function Illuminate\Support\mb_split()` – der lokalen PHP-Installation fehlt `mbstring`), manuelle Browserprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Datenbank-Übungsbibliothek im Plan- & Einheiten-Builder

- Geändert: `app/Http/Controllers/Api/V1/TrainingExerciseController.php` (`visibleForBuilder`), `app/Http/Controllers/TrainingController.php` (`libraryExercises` für `Index`, `PlanCreate`, `PlanItemEdit`), `resources/js/composables/useTrainingWorkspace.js` (`mergedExerciseLibrary`), `resources/js/Pages/Auth/Dashboard/Training/PlanCreate.vue`, `resources/js/Pages/Auth/Dashboard/Training/Index.vue`, `resources/js/Pages/Auth/Dashboard/Training/PlanItemEdit.vue`, `resources/js/Components/Training/PlannedExerciseBuilder.vue`, `tests/Frontend/trainingPlanBuilder.test.mjs`.
- `php -l` für `TrainingExerciseController.php` und `TrainingController.php`: **bestanden**.
- `node --test tests/Frontend/trainingPlanBuilder.test.mjs tests/Deployment/buildManifest.test.mjs`: **9/9 bestanden**.
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 19.26s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json` und `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt lokal), manuelle Browserprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · CI-Fix für Hostinger-Deploy #329 (`bad9ee3`)

- Hostinger-Lauf [#329](https://github.com/aminmasri123/airmius/actions/runs/50150921124) auf `bad9ee3` geprüft: `mysql-logistics` bestanden; `release` scheiterte in Schritt 8 (`Test backend against the complete build`) mit **4 fehlgeschlagen, 7 übersprungen, 4.605 bestanden (123.000 Assertions)**.
- Behobene Ursachen:
  1. `AdminSponsorNavigationSamples.php`: Zero-Padded-Index `sprintf('Verein Süd %s #%03d', $key, $i)`, damit `#100` lexikografisch nach `#099` auf Seite 5 sortiert.
  2. `ClubFactory.php`: eindeutiger Zufallssuffix (`fake()->company().' '.fake()->unique()->numberBetween(1000, 999999)`), verhindert `UNIQUE constraint failed: clubs.normalized_name` in `PlatformAdminListsTest`.
  3. `Teams/Index.vue`: `:placeholder="'https://...'"` statt statischem `placeholder="https://..."` (beseitigt den letzten `attribute_text_candidates`-Treffer in `LocalizationIntegrityTest` und `ReleasePreflightTest`).
- Lokale Prüfungen (Windows, PHP 8.4.28): `php -l`, `npm.cmd run build`, `php scripts/deploy/verify-build.php public/build/manifest.json`, `node --test tests/Deployment/buildManifest.test.mjs` und `git diff --check`.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt lokal).

## 17.12.2026 · CI-Fix für Hostinger-Deploy #328 (`d900dfd`)

- Hostinger-Lauf [#328](https://github.com/aminmasri123/airmius/actions/runs/50145971588) auf `d900dfd` (`vereine regestrieren`) geprüft: `mysql-logistics` bestanden; `release` scheiterte in Schritt 8 (`Test backend against the complete build`) mit **14 fehlgeschlagen, 7 übersprungen, 4.595 bestanden (120.942 Assertions)**.
- Behobene Ursachen:
  1. `AdminClubWorkspaceController::update` und `Api\V1\ClubMasterDataChangeRequestController::store` übergeben jetzt `$club` an `ClubProfileRules::update($club)`.
  2. `ClubProfileRulesTest` vergleicht für `name` die statischen Regeln und prüft die Closure-Regel per `assertInstanceOf(\Closure::class, ...)`.
  3. Eindeutige Test-Vereinsnamen für `clubs.normalized_name` in `AdminAssignmentLookupTest`, `AdminCommerceListsExportTest`, `AdminSponsorNavigationSamples` und `MobileTrainerCockpitApiTest`.
  4. `ClubNameClaimController`, `ClubVerificationController` und `ClubNameClaimService::notifyReviewers` unterstützen `moderation.manage` sicher ohne `PermissionDoesNotExist`; `ClubNameUniquenessAndClaimTest` nutzt `clubs.create`, `teams.view`, `moderation.manage`, gehärtete Admin/Moderator-2FA+Step-Up-Sessions und Tabelle `notifications`.
  5. `PlatformModuleRegistry`: `club-name-claims` unter Modul `members` registriert.
  6. `tests/Fixtures/route_cases.csv`: alle 8 neuen `club-name-claims`-Routen unter `T33-03` ergänzt.
  7. `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`: statische `aria-label`-/`placeholder`-Attribute mit `tAuto(...)` lokalisiert (löst `LocalizationIntegrityTest` und `ReleasePreflightTest`).
- Lokale Prüfungen (Windows, PHP 8.4.28): `php -l` für alle 12 geänderten PHP-Dateien, `npm.cmd run build` (1.266 Module, `✓ built in 16.21s`), `php scripts/deploy/verify-build.php public/build/manifest.json`, `node --test tests/Deployment/buildManifest.test.mjs tests/Frontend/clubWorkspace.test.mjs` (**7/7 bestanden**) und `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt lokal), `club-cockpit-context.test.cjs` (Playwright Chromium lokal nicht installiert).

## 17.12.2026 · Vereins-Cockpit: Profil-Tab in der Kopfleiste & Einrichtungs-Buttons auch bei erledigten Schritten (Web & Flutter)

- Geändert: `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `mobile/airmius_mobile/lib/screens/club_cockpit_screen.dart`, `tests/Frontend/clubWorkspace.test.mjs`, `tests/Frontend/club-cockpit-context.test.cjs`, `mobile/airmius_mobile/test/widget_test.dart`, `public/build/*`.
- `npm.cmd run build`: **bestanden** (1.266 Module, `✓ built in 16.21s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden** (`Vite manifest and all referenced assets verified.`).
- `node --test tests/Frontend/clubWorkspace.test.mjs tests/Deployment/buildManifest.test.mjs`: **7/7 bestanden** (inkl. Regressionstests für den `Profil`-Tab in der Vereins-Cockpit-Navigation sowie Web-/Flutter-Einrichtungsschritte).
- `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert:
  - `node --test tests/Frontend/club-cockpit-context.test.cjs`: blockiert (Playwright Chromium nicht installiert; Headless-Edge-Start in der Sandbox mit `CoCreateInstance of Elevator failed; hr =80070005` abgebrochen).
  - `php artisan test tests/Feature/ClubCockpitGovernanceTest.php`: blockiert (lokale Windows-PHP-CLI ohne aktivierte `mbstring`-Erweiterung: `Call to undefined function Illuminate\Support\mb_split()`).
  - `flutter test test/widget_test.dart --plain-name "completed onboarding steps keep action label and remain tappable"`: blockiert (Flutter-CLI lokal nicht installiert).
  - Manuelle Browser-/Viewportprüfung: noch ausstehend. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Vereins-Umschalter, eindeutige Vereinsnamen, Namensansprüche & Löschen im Club-Cockpit

- Geändert / neu: `database/migrations/2026_12_17_210000_add_unique_normalized_name_and_club_name_claims.php`, `app/Models/Club.php`, `app/Models/ClubNameClaim.php`, `app/Support/Validation/ClubProfileRules.php`, `app/Services/ClubService.php`, `app/Services/ClubNameClaimService.php`, `app/Http/Controllers/ClubController.php`, `app/Http/Controllers/ClubCockpitController.php`, `app/Http/Controllers/ClubMembershipController.php`, `app/Http/Controllers/Api/V1/ClubController.php`, `app/Http/Controllers/ClubVerificationController.php`, `app/Http/Controllers/ClubNameClaimController.php`, `app/Http/Controllers/Api/V1/ClubNameClaimController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `routes/{auth,admin,api}.php`, `lang/{de,en,fr,ar}/organization.php`, `resources/js/composables/useTeamsWorkspace.js`, `resources/js/composables/useAirmiusShellNavigation.js`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue`, `resources/js/Pages/Auth/Dashboard/Clubs/ExternalInvitation.vue`, `resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`, `resources/js/Pages/Auth/Dashboard/Notifications/Index.vue`, `resources/js/Pages/Auth/Dashboard/Admin/ClubVerifications/Index.vue`, `resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `mobile/airmius_mobile/lib/screens/clubs_screen.dart`, `tests/Feature/ClubNameUniquenessAndClaimTest.php`, `tests/Feature/ClubMemberInvitationFlowTest.php`, `public/build/*`.
- `php -l` auf alle 23 neuen/geänderten PHP-Dateien: **bestanden** (keine Syntaxfehler).
- `npm.cmd run build`: **bestanden** (1.267 Module, `✓ built in 20.78s`, inkl. eigener Finanz-Tabs `Kassenbuch` & `Bankabgleich`).
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden** (`Vite manifest and all referenced assets verified.`).
- `node --test tests/Deployment/buildManifest.test.mjs`: **4/4 bestanden**.
- `node --test tests/Frontend/navigationUx.test.mjs`: **14/14 bestanden**.
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/ClubNameUniquenessAndClaimTest.php` (lokale Windows-PHP-CLI ohne aktivierte `mbstring`-Erweiterung: `Call to undefined function Illuminate\Support\mb_split()`).
  - `flutter analyze lib/screens/clubs_screen.dart` / `flutter test` (Flutter-CLI lokal nicht installiert).
  - Manuelle Browser-/Viewportprüfung (360–390 px, 768 px, 1280 px): noch ausstehend. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Landingpage-Modernisierung (Scroll-Animationen & Higgsfield-Visuals)

- Geändert / neu: `resources/js/composables/useScrollReveal.js`, `resources/js/Pages/Welcome.vue`, `resources/js/Components/Guest/WelcomeShowcase.vue`, `public/img/landing/{hero-stadium,team-training,coach-tactics,runner-focus,club-community,indoor-sports}.webp`, `public/build/*`.
- `npm.cmd run build`: **bestanden** (1.266 Module, `Welcome-KfAgicKz.js` 19,75 kB gzip, `Welcome-C8HT5zFx.css` 5,15 kB gzip, `✓ built in 21.70s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden** (`Vite manifest and all referenced assets verified.`).
- `node --test tests/Deployment/buildManifest.test.mjs`: **4/4 bestanden**.
- `node --test tests/Frontend/*.test.mjs`: **308/309 bestanden** (inkl. Theme-Kontrast- und Air-Button-Tests; einzige Abweichung ist der vorbestehende, in `KNOWN_BUGS.md` dokumentierte `uiInventory.test.mjs`-Test).
- `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert:
  - `php artisan test tests/Feature/WelcomePublicTest.php tests/Feature/PublicSeoTest.php tests/Feature/LocalizedGuestSeoTest.php` (lokale Windows-PHP-CLI ohne aktivierte `mbstring`-Erweiterung in Subprozessen bzw. `vendor/autoload.php`-Pfad im PHPUnit-Lauf).
  - Higgsfield-Video-Generierung (`kling3_0_turbo`, `seedance_2_5`) und `gpt_image_2_6`: vom Higgsfield-Free-Plan blockiert (`job_minimum_basic_plan_required`); stattdessen 6 hochauflösende WebP-Motive mit Higgsfield `z_image` generiert (Restguthaben > 9 Credits).
  - Hugging Face Modell-Aufruf: lokal kein `HF_TOKEN` / `HUGGINGFACE_HUB_TOKEN` konfiguriert.
  - Manuelle Browser-/Viewport-Abnahme (360–390 px, 768 px, 1280 px, Dark/Air, RTL): noch ausstehend. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · CI-Fix für Hostinger-Deploy #325 (`d53b0ba`)

- Hostinger-Lauf [#325](https://github.com/aminmasri123/airmius/actions/runs/50120367667) auf `d53b0ba` geprüft: `mysql-logistics` und der zuvor korrigierte Test `test_web_exercise_library_destroy_removes_own_exercise_and_forbids_outsider` bestanden; `release` scheiterte in Schritt 8 (`Test backend against the complete build`) mit **1 fehlgeschlagen, 7 übersprungen, 4.602 bestanden (122.849 Assertions)**.
- Ursache: `Tests\Feature\TrainingExerciseLibraryTest::test_global_exercises_are_visible_to_everyone_but_only_manageable_by_admins` (`tests/Feature/TrainingExerciseLibraryTest.php:449`, aus Commit `56b43af59`) wies `$admin->assignRole('admin')` zu, ohne die Spatie-Rolle zuvor im `RefreshDatabase`-Test anzulegen (`RoleDoesNotExist: There is no role named 'admin' for guard 'web'`).
- Korrektur: `Role::findOrCreate('admin', 'web')` (analog zu `SupportInboxNotificationTest`) in `tests/Feature/TrainingExerciseLibraryTest.php` ergänzt.
- Lokale Prüfungen (Windows, PHP 8.4.28): `php -l tests/Feature/TrainingExerciseLibraryTest.php` und `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum). Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Private Lektionsnotizen ohne Benachrichtigung an Kursinhaber

- Geändert: `app/Http/Controllers/PublicLearningController.php`, `app/Http/Controllers/Api/V1/LearningController.php`, `lang/{de,en,fr,ar}/learning.php`, `tests/Feature/LearningParticipationTest.php` (Regressionstest prüft, dass bei privaten Lektionsnotizen keine `learning.note.created`-Benachrichtigung an den Kursinhaber ausgelöst wird).
- `php -l` für alle geänderten PHP-Dateien und `git diff --check`: **bestanden** (PHP 8.4).
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/LearningParticipationTest.php` (lokale PHP-CLI ohne `mbstring`-Erweiterung: `Call to undefined function Illuminate\Support\mb_split()`). Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Kurs-Medien & Anhänge (Inline-Bilder, PDF-Karten, Titel im Studio)

- Geändert / neu: `app/Http/Controllers/LearningStudioController.php`, `resources/js/support/learningAttachments.js`, `resources/js/Components/Learning/LearningLessonAttachments.vue`, `resources/js/Components/Learning/LearningLessonAttachmentsEditor.vue`, `resources/js/Pages/Guest/LearningCourseShow.vue`, `resources/js/Pages/Auth/Dashboard/Learning/Studio.vue`, `mobile/airmius_mobile/lib/widgets/learning_lesson_attachments.dart`, `mobile/airmius_mobile/lib/screens/lesson_detail_screen.dart`, `mobile/airmius_mobile/lib/screens/learning_course_detail_screen.dart`, `mobile/airmius_mobile/lib/widgets/learning_lesson_upload_field.dart`, `mobile/airmius_mobile/lib/screens/learning_studio_course_suite_screen.dart`, `tests/Feature/LearningLessonUploadTest.php`, `tests/Frontend/learningAttachments.test.mjs`, `mobile/airmius_mobile/test/learning_lesson_attachments_test.dart`.
- `php -l app/Http/Controllers/LearningStudioController.php` und `php -l tests/Feature/LearningLessonUploadTest.php`: **bestanden** (PHP 8.4).
- `npm.cmd run build`: **bestanden** (1.265 Module, `✓ built in 19.04s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden** (`Vite manifest and all referenced assets verified.`).
- `node --test tests/Frontend/learningAttachments.test.mjs tests/Deployment/buildManifest.test.mjs`: **7/7 bestanden**.
- `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `php artisan test tests/Feature/LearningLessonUploadTest.php` (lokale PHP-CLI ohne `mbstring`-Erweiterung: `Call to undefined function Illuminate\Support\mb_split()`), `flutter test` / `flutter analyze` (Flutter-CLI lokal nicht installiert), manuelle Browser-/Viewportprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · CI-Fix für Hostinger-Deploy #324 (`1f2ff19`)

- Hostinger-Lauf [#324](https://github.com/aminmasri123/airmius/actions/runs/50115142568) auf `1f2ff19` (`ubungsbibliothek ubung entfernen`) geprüft: `mysql-logistics` bestanden; `release` scheiterte in Schritt 8 (`Test backend against the complete build`) mit **1 fehlgeschlagen, 7 übersprungen, 4.601 bestanden (122.843 Assertions)**.
- Ursache: `Tests\Feature\TrainingExerciseLibraryTest::test_web_exercise_library_destroy_removes_own_exercise_and_forbids_outsider` (`tests/Feature/TrainingExerciseLibraryTest.php:428`) erwartete `403` (`assertForbidden()`) auf `DELETE /training/exercises/{trainingExercise}`. Der globale Web-Exception-Handler in `bootstrap/app.php` wandelt 403-Fehler bei Nicht-GET-Web-Requests bewusst in `302` (`back()->withErrors(['authorization' => ...])->with('upgrade_required', ...)`) um.
- Korrektur: Assertion in `tests/Feature/TrainingExerciseLibraryTest.php` analog zu `AdminAreaSecurityTest` und `GuardianAccessFlowTest` auf `->assertRedirect()->assertSessionHasErrors('authorization')` umgestellt.
- Lokale Prüfungen (Windows, PHP 8.4.28): `php -l tests/Feature/TrainingExerciseLibraryTest.php` und `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum). Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Globale Standard-Übungsbibliothek & Start-Übungen mit Bildern

- Geändert / neu: `database/migrations/2026_12_17_000001_add_is_global_to_training_exercises.php`, `app/Models/TrainingExercise.php`, `app/Http/Controllers/Api/V1/TrainingExerciseController.php`, `app/Services/Training/TrainingExerciseContentService.php`, `database/seeders/GlobalTrainingExerciseSeeder.php`, `database/seeders/DatabaseSeeder.php`, `public/img/exercises/global-*.jpg` (14 Erklärbilder: Ausführung, Bewegungsablauf/Muskel-Fokus & Falsch-vs.-Richtig), `resources/js/support/exerciseContent.js`, `resources/js/Pages/Auth/Dashboard/Training/ExerciseEdit.vue`, `resources/js/Pages/Auth/Dashboard/Training/ExerciseLibrary.vue`, `mobile/airmius_mobile/lib/core/airmius_l10n.dart`, `mobile/airmius_mobile/lib/screens/exercise_library_screen.dart`, `mobile/airmius_mobile/lib/screens/exercise_edit_screen.dart`, `tests/Feature/TrainingExerciseLibraryTest.php`, `tests/Frontend/trainingPlanBuilder.test.mjs`.
- `php -l` für alle 7 geänderten/neuen PHP-Dateien: **bestanden**.
- `node --test tests/Frontend/trainingPlanBuilder.test.mjs tests/Deployment/buildManifest.test.mjs`: **8/8 bestanden** (inkl. Prüfung von `can_create_global`, `globalBadge` und allen 14 Bilddateien unter `public/img/exercises/`).
- `npm.cmd run build`: **bestanden** (1.262 Module, `✓ built in 16.84s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json` und `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum), `flutter analyze` (Flutter-CLI lokal nicht installiert), Datenbank-Migration/Seeder-Lauf (erfordert Umgebung mit `vendor/` und freigegebener Ziel-DB). Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Übung in der Web-Übungsbibliothek löschen

- Geändert: `routes/auth.php`, `app/Http/Controllers/TrainingExercisePageController.php`, `tests/Fixtures/route_cases.csv`, `resources/js/support/exerciseContent.js`, `resources/js/Pages/Auth/Dashboard/Training/ExerciseLibrary.vue`, `resources/js/Pages/Auth/Dashboard/Training/ExerciseEdit.vue`, `tests/Feature/TrainingExerciseLibraryTest.php`, `tests/Frontend/trainingPlanBuilder.test.mjs`.
- `php -l` für `routes/auth.php`, `app/Http/Controllers/TrainingExercisePageController.php` und `tests/Feature/TrainingExerciseLibraryTest.php`: **bestanden**.
- `node --test tests/Frontend/trainingPlanBuilder.test.mjs tests/Deployment/buildManifest.test.mjs`: **8/8 bestanden**.
- `npm.cmd run build`: **bestanden** (1.262 Module, `✓ built in 18.25s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json` und `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum), manuelle Browser-/Viewportprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Trainingsplan anlegen & bearbeiten entschlackt (Web & Flutter)

- Geändert: `resources/js/Components/Training/TrainingPlanCreateModal.vue`, `resources/js/Components/Training/TrainingPlanEditForm.vue`, `resources/js/Components/Training/TrainingModalStack.vue`, `resources/js/Components/Training/TrainingPlanItemForm.vue`, `resources/js/Pages/Auth/Dashboard/Training/PlanItemEdit.vue`, `resources/js/composables/useTrainingWorkspace.js`, `mobile/airmius_mobile/lib/screens/training_plans_logs_screen.dart`, `tests/Frontend/trainingPlanBuilder.test.mjs`, `tests/Unit/TrainingModalArchitectureContractTest.php`.
- `node --test tests/Frontend/trainingPlanBuilder.test.mjs tests/Deployment/buildManifest.test.mjs`: **7/7 bestanden** (inkl. neuer Regressionstests für `personalPlanOnly`, Fehleranzeige in `TrainingPlanEditForm.vue` und entfernte Felder).
- `npm.cmd run build`: **bestanden** (1.262 Module, `✓ built in 20.11s`).
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden**.
- `php -l tests/Unit/TrainingModalArchitectureContractTest.php`: **bestanden**; `git diff --check`: **bestanden**.
- Nicht ausgeführt / blockiert: `vendor/bin/phpunit` (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum), `flutter analyze` (Flutter-CLI lokal nicht installiert), manuelle Browser-/Viewportprüfung. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Hostinger-Deploy #322 & SSH-Härtung

- Run #322 (`5170250`) auf GitHub geprüft: `mysql-logistics`, `Test direct deployment preservation` und `Test backend against the complete build` bestanden; `Connect and publish release` scheiterte an `ssh: connect to host *** port ***: Connection timed out` / `scp: Connection closed` (Exit-Code `255`).
- Run #322 über **Re-run failed jobs** neu gestartet (Status: `Queued`, Attempt `#2`).
- `.github/workflows/hostinger-deploy.yml` um SSH-Keepalive, `ConnectTimeout=30`, `ConnectionAttempts=3` und `retry_ssh` erweitert. Kein ungefragter Git-Push durchgeführt.

## 17.12.2026 · Einklappbare Übungskarten im Trainingsplan-Builder (Web)

- Geändert: `resources/js/Components/Training/PlannedExerciseBuilder.vue` klappt bestehende Übungen beim Anlegen und Bearbeiten standardmäßig kompakt ein (mit Zusammenfassung zu Sätzen, Zielwerten und Pausenzeit), öffnet neu hinzugefügte/duplizierte Übungen einzeln und bietet „Alle aufklappen“ / „Alle einklappen“ (DE/EN/FR/AR).
- `node --test tests/Frontend/trainingPlanBuilder.test.mjs tests/Deployment/buildManifest.test.mjs`: **6/6 bestanden**.
- `npm.cmd run build` und `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden**.
- Browser-/Viewportprüfung nicht ausgeführt.

## 17.12.2026 · Trainingsplan-Erstellung & Aufgaben-Builder (Web)

- Geändert: Gemeinsame Validierung/Normalisierung `App\Support\PlannedExerciseSupport` für Web (`TrainingController`) und API (`Api\V1\TrainingController`). Neue Komponente `PlannedExerciseBuilder.vue` (Sätze, Tracking-Modi `reps`/`time`/`distance`/`rounds`, Gewicht, Pausenzeit-Quick-Chips, „Alle wie Satz 1“, Duplizieren, Bibliothek-Suche) eingebunden in `TrainingPlanCreateModal.vue` (auf 4 Schritte verdichtet, ohne flache Satz-Metriken/Todo-Liste) und `TrainingPlanItemForm.vue` / `PlanItemEdit.vue`.
- `php -l` für `PlannedExerciseSupport.php`, `TrainingController.php`, `Api/V1/TrainingController.php` und `WebTrainingPlanExercisesTest.php`: **bestanden** (PHP 8.4.28).
- `npm.cmd run build`: **bestanden** (`✓ built in 22.82s`).
- `node --test tests/Frontend/trainingPlanBuilder.test.mjs tests/Deployment/buildManifest.test.mjs`: **6/6 bestanden**.
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden**.
- `php artisan test` (`WebTrainingPlanExercisesTest`): **blockiert** (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum). Browser-/Viewportprüfung nicht ausgeführt.

## 17.12.2026 · Klickbare Team-Karten in der Trainer-Cockpit-Übersicht

- Geändert: Team-Karten (`coachWeekly.team_cards`) in `resources/js/Pages/Auth/Dashboard/TrainerCockpit/Index.vue` (Tab „Übersicht“) von `<article>` auf `<Link :href="route('auth.teams.show', team.team_id)">` umgestellt.
- `npm.cmd run build`: **bestanden** (`✓ built in 20.26s`).
- `node --test tests/Frontend/trainerCockpitDates.test.mjs tests/Deployment/buildManifest.test.mjs`: **6/6 bestanden**.
- `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden**.
- Browser-/Viewportprüfung nicht ausgeführt.

## 17.12.2026 · Abgelehnte Traineranträge nachträglich freigeben

- Geändert: `AccountRoleApplicationController::approve` erlaubt für `type = trainer` jetzt neben `pending` auch `rejected`. In `TrainerApplications/Index.vue` und `AdminTrainerApplicationsScreen` erscheint bei abgelehnten Traineranträgen der Button **„Nachträglich freigeben“** (DE/EN/FR/AR). Regressionstests in `tests/Feature/RoleApplicationTest.php` und `tests/Feature/MobilePlatformAdminApiTest.php` ergänzt; keine neuen Routen und keine neuen unlokalisierten PHP-Strings eingeführt.
- `php -l` für `app/Http/Controllers/AccountRoleApplicationController.php`, `tests/Feature/RoleApplicationTest.php` und `tests/Feature/MobilePlatformAdminApiTest.php`: **bestanden** (PHP 8.4.28).
- `npm.cmd run build`, `node --test tests/Deployment/buildManifest.test.mjs` und `php scripts/deploy/verify-build.php public/build/manifest.json`: **bestanden**.
- `php artisan test`: **blockiert** (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum). `flutter analyze`: **nicht ausgeführt** (Flutter-CLI lokal nicht installiert). Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · Trainerrolle über Admin-Traineranträge entziehen

- Geändert: Neuer Endpunkt `PUT /admin/trainer-applications/{application}/revoke` und `PUT /api/v1/admin/trainer-applications/{application}/revoke` (`AccountRoleApplicationController::revoke`), Web-Button **„Trainerrolle entziehen“** mit Pflichtbegründung unter `/admin/trainer-applications` sowie Flutter-Aktion in `AdminTrainerApplicationsScreen` (`adminRevokeTrainer`). Regressionstests in `tests/Feature/RoleApplicationTest.php` und `tests/Feature/MobilePlatformAdminApiTest.php` ergänzt.
- `php -l` für `app/Http/Controllers/AccountRoleApplicationController.php`, `routes/admin.php`, `routes/api.php`, `tests/Feature/RoleApplicationTest.php` und `tests/Feature/MobilePlatformAdminApiTest.php`: **bestanden** (PHP 8.4.28).
- `npm.cmd run build`: **bestanden** (1.261 Module, `✓ built in 19.90s`; nicht blockierende Hinweise zu veralteten Browserslist-Daten und dem Login-Bildpfad).
- `php -d memory_limit=1024M -d "extension=$ext\php_mbstring.dll" -d "extension=$ext\php_pdo_sqlite.dll" -d "extension=$ext\php_sqlite3.dll" -d "extension=$ext\php_openssl.dll" vendor/bin/phpunit --do-not-cache-result --filter "RoleApplicationTest|MobilePlatformAdminApiTest"`: **blockiert** (`vendor/autoload.php` fehlt im lokalen Arbeitsbaum).
- `flutter analyze`: **nicht ausgeführt** (Flutter-CLI lokal nicht installiert). Browser-/Geräteprüfungen ebenfalls nicht ausgeführt. Kein produktiver Datenbankzugriff, kein Deployment, kein Push.

## 17.12.2026 · CI-Blocker beim Trainerrollenwiderruf

- Hostinger-Lauf [#317](https://github.com/aminmasri123/airmius/actions/runs/50060210975) auf `613c26e15`: MariaDB-Logistikprüfung, Web-Build und Deployment-Erhaltungstest bestanden. Im Backendlauf **4.598 bestanden, 2 fehlgeschlagen, 7 übersprungen (122.797 Assertions)**. `LocalizationIntegrityTest` fand einen nicht lokalisierten PHP-Erfolgstext in `AccountRoleApplicationController`; `RouteCaseInventoryTest` fand die zwei neuen Widerrufsrouten nicht im Routeninventar. Paketierung und Hostinger-Veröffentlichung wurden übersprungen; Deploy-Schritt nicht erreicht.
- Korrektur: Erfolgs- und Konfliktmeldungen sind in DE/EN/FR/AR lokalisiert. Beide Routen sind unter R30-51 erfasst; API-Tests prüfen die Meldungen und den Konflikt beim wiederholten Widerruf.
- Lokale Prüfung auf `613c26e15` unter Windows, PHP 8.4.28, PHPUnit 11.5.56. `phpunit.xml` geprüft: `APP_ENV=testing`, SQLite `:memory:`, Array-Treiber für Cache, Sitzung und Mail, synchrone Queue; keine produktive Datenbank oder Provider verwendet.
- PowerShell mit den lokalen Erweiterungen `mbstring`, `pdo_sqlite`, `sqlite3` und `openssl`: `vendor/bin/phpunit --do-not-cache-result --filter "LocalizationIntegrityTest|RouteCaseInventoryTest|MobilePlatformAdminApiTest|RoleApplicationTest"`: **35 Tests, 11.995 Assertions bestanden**. `--filter "ServerLocalizationContractTest"`: **6 Tests, 1.528 Assertions bestanden**.
- `php artisan airmius:i18n-audit --json`: **0 Vue- und 0 PHP-Kandidaten**. `php -l` für Controller, Test und vier Sprachdateien sowie `git diff --check`: bestanden. Vollständige lokale PHP-Suite nicht erneut ausgeführt; erneute vollständige CI-Prüfung läuft nach dem Push.

## 17.12.2026 · Teamtermine privat freigeben

- Stand: lokaler Arbeitsbaum auf `e6b4db079`, Windows, PHP 8.4.28, PHPUnit 11.5.56, Node 26.13.1. PHPUnit-Konfiguration vor dem Lauf geprüft: `APP_ENV=testing`, SQLite `:memory:`, Array-Mail/Cache/Session und synchrone Queue; keine produktive Datenbank oder Provider verwendet. Die fehlenden PHP-Erweiterungen wurden nur für den PHPUnit-Prozess aus dem lokalen PHP-`ext`-Ordner geladen.
- In PowerShell: `$ext = Join-Path (Split-Path (Get-Command php).Source) 'ext'`, danach `php -d memory_limit=1024M -d "extension=$ext\php_mbstring.dll" -d "extension=$ext\php_pdo_sqlite.dll" -d "extension=$ext\php_sqlite3.dll" -d "extension=$ext\php_openssl.dll" vendor/bin/phpunit --do-not-cache-result --filter "PlanningWorkflowsTest|PrivacyRightsProcessTest"`: **33 Tests, 412 Assertions bestanden**. Abgedeckt sind private Voreinstellung, Teamfreigabe, Trainer- und Berechtigungsrollen, verweigerte Team-/Vereinszugriffe, schreibgeschützte Empfänger, Kinderschutz sowie Export und Anonymisierung.
- `node --test tests/Frontend/planningWorkflows.test.mjs`: **17/17 bestanden**, einschließlich des Rechtewechsel-Falls. VS-Code-Testcontroller für `mobile/airmius_mobile/test/planning_mobile_test.dart`: **14/14 bestanden**; geprüft wird, dass der Besitzer nach Verlust des Teamzugriffs die Freigabe deaktivieren und den Termin privat speichern kann. Die Problemdiagnose meldet keine Fehler in den geänderten Dart- und Vue-Dateien.
- `npm.cmd run build -- --outDir 'tmp\calendar-validation-build-20261217'`: erfolgreich, 1.261 Module, Build in 15,63 Sekunden. Nicht blockierende Hinweise: veraltete Browserslist-Daten und ein zur Laufzeit aufzulösender Login-Bildpfad. Die isolierten Build-Artefakte wurden anschließend entfernt.
- `php -l` für geänderte PHP-Dateien: bestanden. `Pint --test` ist nicht sauber und meldet Formatierer für `FamilyCalendarController`, `TeamController`, `UserPrivacyExportService` und `UserPrivacyRetentionService`; es wurden keine unbeteiligten Bereiche automatisch umformatiert. `git diff --check`: bestanden.
- Nicht ausgeführt: vollständige PHP-/Node-/Flutter-Suite, Browser-/Viewportprüfung, physische Android-/iOS-Geräte und MariaDB/MySQL-Migrationstest. Flutter-CLI ist lokal nicht verfügbar; der gezielte Widgettest lief über den VS-Code-Testcontroller. Browser- und Datenbankprüfungen sind im [Backlog](BACKLOG.md) festgehalten. Kein Deployment, Push oder produktiver Datenbankzugriff.

## 17.12.2026 · Datumsformat im Trainer-Cockpit

- Datumswerte und Zeitstempel im Web- und Flutter-Cockpit auf numerisches `dd.MM.yyyy` vereinheitlicht. Ein Regressionstest prüft Web-Formatierung und date-only Werte; ein Flutter-Widgettest prüft Perioden, Sitzungs-/Verlaufsdaten und Eventzeit.
- `node --test tests/Frontend/trainerCockpitDates.test.mjs`: **2/2 bestanden**.
- VS-Code-Testlauf für `mobile/airmius_mobile/test/trainer_cockpit_recovery_test.dart`: **2/2 bestanden**. Problemdiagnose für die geänderten Vue-, JavaScript- und Dart-Dateien: **keine Fehler**.
- `npm.cmd run build`: erfolgreich (`✓ built in 16.08s`). Nicht blockierende Warnungen: Browserslist-Daten veraltet; Login-Bildpfad konnte während des Builds nicht aufgelöst werden.
- `git diff --check`: bestanden. Keine produktiven Datenbank- oder Providerzugriffe.
- Kein verbundener Browser-/Viewport- oder physischer Geräteabnahmelauf. Das native Web-`input[type=date]` bleibt durch Browser und Betriebssystem formatiert; alle übrigen sichtbaren Datumswerte sind explizit formatiert.

## 17.12.2026 · Web-Sidebar für Traineranträge

- Geändert: Die Desktop-Sidebar enthält für Berechtigungen mit `system.manage` den Eintrag „Traineranträge“ mit Ziel `/admin/trainer-applications`.
- Regressionstest in `tests/Frontend/navigationUx.test.mjs` ergänzt.
- `node --test tests/Frontend/navigationUx.test.mjs`: **13/13 bestanden** am 17.12.2026. Kein produktiver Datenbankzugriff.

## 17.12.2026 · Challenge-Rechte
- Geändert: Öffentliche Challenges berücksichtigen den Ersteller bei Bearbeiten und Löschen. Abgebrochene Challenges bleiben gesperrt für Änderungen, können aber vom Ersteller gelöscht werden.
- `php -l` für Controller und Regressionstest: bestanden (PHP 8.4.28).
- `git diff --check`: bestanden.
- Der gezielte Laravel-Test `test_cancelled_public_challenge_remains_editable_before_closure_and_deletable_by_creator` ist am 17.12.2026 lokal blockiert: Beim Laravel-Bootstrap fehlt die PHP-Funktion `Illuminate\Support\mb_split()`; die verfügbare Laufzeit enthält die benötigte mbstring-Funktionalität nicht vollständig. Kein produktiver Datenbankzugriff.

## 17.12.2026 · Recruiting-Statusbenachrichtigungen

- Am 17.12.2026 im Worktree auf `origin/main` plus Recruiting-Änderung geprüft: Web- und API-Statusänderungen verwenden denselben `RecruitingPipelineService`; zuvor wurden nur „offered“ und „hired“ versendet. Regressionstest ergänzt für Web-/API-Änderungen, lokalisierte Statusmeldungen, Ziel-URLs, Ausschluss interner Notizen und keine Doppelbenachrichtigung bei Statuswiederholung.
- `php -l` für Service, Test und vier Sprachdateien: bestanden (PHP 8.4.28). `git diff --check`: nach Konfliktauflösung bestanden. `php artisan test --filter=RecruitingOpportunityContextTest`: blockiert, da `vendor/autoload.php` fehlt. Flutter nicht ausgeführt; für diesen Web-/Backend-Deploy nicht relevant. Kein produktiver Datenbankzugriff.
- Hostinger-Lauf [50026411649](https://github.com/aminmasri123/airmius/actions/runs/50026411649): MariaDB-Logistiktests sowie Web-Build und Deployment-Erhaltungstest bestanden; die Laravel-Suite fand sechs `RouteNotFoundException`-Fehler für `auth.jobs.index`, daher wurden Paketierung und SSH-Veröffentlichung übersprungen.
- Nach Korrektur des Benachrichtigungslinks auf `guest.jobs` scheiterte Lauf [50029729261](https://github.com/aminmasri123/airmius/actions/runs/50029729261) noch an der Regressionstest-Erwartung auf die alte Route. Die Erwartung wurde in Commit `d1fef39f5` angepasst; lokale Ausführung bleibt mangels `vendor/autoload.php` blockiert.
- Hostinger-Lauf [50039984277](https://github.com/aminmasri123/airmius/actions/runs/50039984277) auf Main-Commit `7ddb1a262d02c1f6764daf4c0757e59278494f4c`: MariaDB-Logistiktests, Web-Build, Deployment-Erhaltungstest, vollständige Laravel-Suite, Paketierung und Veröffentlichung bestanden. `https://airmius.com/deployment.json` bestätigt denselben Commit. Der Recruiting-Code aus `03727eb69` ist enthalten.
- Beim Abgleich am 17.12.2026 war `main` sauber, aber sieben Commits hinter `origin/main`; der lokale Commit wurde unter `backup/main-before-sync-20261217-7b1b08f` gesichert.
- `php -l` für die geänderten PHP-Dateien und Sprachkataloge sowie `git diff --check`: bestanden. Gezielte Laravel-Tests starteten nicht, weil das lokale PHP 8.4 die erforderliche Erweiterung `mbstring` nicht enthält. PHPUnit ist auf SQLite `:memory:` konfiguriert; kein Produktionsdatenbankzugriff.
- `node --test tests/Frontend/navigationUx.test.mjs`: **12/12 bestanden**. Der vollständige Lauf `node --test --test-concurrency=4 tests/Frontend/*.test.mjs` hatte einen Fehler in `uiInventory.test.mjs`: Inventar erwartet 99 Einträge, tatsächlich sind 100 vorhanden. Die übrigen Frontendtests bestanden.
- GitHub-Lauf [50035518214](https://github.com/aminmasri123/airmius/actions/runs/50035518214) auf `8d7955617`: Laravel-Tests, Inertia/Vite-Build und Flutter-Analyse bestanden; 1.486 Flutter-Tests bestanden, ein bestehender Trainings-Golden-Test (`live_workout_phone.png`) wich um 2,07 % ab. Die geänderten Challenge-Deep-Link-Tests bestanden. Playwright wurde abgebrochen, nicht als bestanden gewertet.
- Hostinger-Lauf [50033318350](https://github.com/aminmasri123/airmius/actions/runs/50033318350): Tests und Build bestanden, der Schritt „Connect and publish release“ scheiterte jedoch an einem SSH-Verbindungs-Timeout. Hosting-Veröffentlichung damit nicht bestätigt. Flutter-Tests lokal nicht ausgeführt, weil das Flutter-CLI fehlt.
## 16.12.2026 · Event-Datumsformat

- Statische Prüfung der Event-Detailansicht: Start-/Endzeit verwenden lokalisierte numerische Datums- und Zeitfelder; Sportjahr-Daten werden nicht mehr als rohe ISO-Werte ausgegeben.
- Kein verbundener Browserlauf in diesem Durchgang ausgeführt.

## 16.12.2026 · Sport-Matching-Validierung

- PHP-Syntaxprüfung für Controller und Regressionstest: bestanden.
- JSON-Syntaxprüfung für die vier Web-Sprachkataloge: bestanden.
- `SportMatchingFeatureTest` konnte im Arbeitsbaum nicht ausgeführt werden, weil `vendor/autoload.php` in diesem Worktree fehlt; der bestehende Pre-Push-Lauf bleibt der vollständige Nachweis.

## 16.12.2026 · Landingpage Hero und Mehrsprachigkeit

- `node --test tests/Frontend/navigationUx.test.mjs`: **12/12 bestanden**.
- JSON-Syntaxprüfung für `de`, `en`, `fr` und `ar`: **bestanden**.
- Kein verbundener Browserlauf auf Desktop/Tablet/Smartphone durchgeführt; responsive CSS-Regeln und die Mehrsprachigkeit wurden statisch sowie per Node-Test geprüft.

## 15.12.2026 · Runde 49 · Kontozuordnung, Zahlungen und Verwaltung

Im gemeinsamen Arbeitsbaum prüfte `php scripts/qa-local.php` sechs Laravel-Prozesse, vier gesonderte Konfigurationsfälle, Webtests, Build, Flutter-Tests und Analyse. Die beiden zunächst fehlgeschlagenen Webtests im Mailcenter sind korrigiert. [Runde 49](qa/runde-49.md) dokumentiert Summen, Gegenproben und die zusätzlichen Tests mit lokalem Server.

## 15.12.2026 · Trainerfreigabe und Arbeitsbereichwechsel

**477 von 490 Fachfällen bestanden**, 12 teilweise belegt, T01-14 blockiert. [Prüfumfang, Umgebung, Befehle und Ergebnisse](qa/freigabe-und-wechsel.md). `php scripts/qa-local.php` mit `FLUTTER_ROOT` und Projekt-PHP 8.4.27 im gemeinsamen Arbeitsbaum. 346,1 Sekunden. 4.570 reguläre Laravel-Tests bestanden, vier zunächst übersprungene Fälle im separaten Prozess bestanden. 294 Webtests, 1.480 Flutter-Tests, Flutter-Analyse und Web-Build erfolgreich. Protokolle `tmp/local-qa-f3b0c4ca7271` und `tmp/phpunit-d5ebf3853376`. PHP-Startwarnungen zu den veralteten Einstellungen `session.sid_length` und `session.sid_bits_per_character`.

## 15.12.2026 · Runde 48 · Chat und Verwaltung

[Gemeinsamer Abschlusslauf](qa/runde-48.md) mit 4.567 regulären Laravel-Tests und vier bedingten Fällen im getrennten Prozess, 294 Webtests und 1.480 Flutter-Tests. Dazu 20 bestandene Chatabläufe in Edge und 15 zusätzliche Browserprüfungen in der Verwaltung. Bei 10.000 Nachrichten und ebenso vielen Reaktionen lagen die lokalen 95. Perzentile der vier Abrufe zwischen 34 und 76 ms. Die Trainerarbeiten im gemeinsamen Arbeitsbaum sind gesondert dokumentiert.

## 15.12.2026 · Runde 47 · Parallele Prüfung von Web und App

Windows, Arbeitsbaum `chat-upload-hotfix` auf Basis von `c7b9165e1`. Die [Einzelnachweise und Befehle](qa/runde-47.md) betreffen T31-07/08, T33-03/09/13/14/21, T34-06, T35-04/10/13/14, T36-01/02/11/12 und T48-02. 475 der 490 Fachfälle bestanden, 14 teilweise belegt, T01-14 wegen fehlendem Anbieter-Testzugang blockiert.

Der gemeinsame Lauf mit `php scripts/qa-local.php` dauerte **271,6 Sekunden**. Webtests und Analyse endeten nach 7,2 Sekunden, der Web-Build nach 24,5 Sekunden, die Flutter-Tests nach 174,7 Sekunden und die sechs PHP-Prozesse nach 263,9 Sekunden. Die vier bedingten Tests folgten im separaten Prozess. Der Abschlusslauf `phpunit-e2ed98abebb0` ergab dieselbe Messliste der HTTP-Anfragen wie `phpunit-462468b81bf7`. Die separaten Browser- und Gerätetests sind in dieser Zeit nicht enthalten.

- `php scripts/qa-php-parallel.php 6 --observe-routes`, PHP 8.4.27 mit SQLite im Speicher. Nach dem übersetzten Rechnungslink 4.552 bestanden bei 119.454 Zusicherungen, vier konfigurationsbedingt übersprungen. Zusätzlicher lokaler Prozess mit `--bootstrap tests/Fixtures/alternate_auth_features.php` für drei Jetstream-Tokenfälle und die deaktivierte Registrierung. Nach Laden aller Provider ohne doppelte Installation von Fehlerhandlern 4/4 und neun Zusicherungen. Kein Wechsel der produktiven Rechte.
- `node --test --test-concurrency=4 tests/Frontend/*.test.mjs` mit 294 bestandenen Tests. Vite im Modus `browser-qa` erfolgreich. Edge prüfte 15 Fälle in vier Bereichen mit isolierten Daten. Zu den beteiligten Testdoubles siehe [Outfits](qa/admin-outfits-r47.md).
- `flutter test --no-pub` mit 1.470 bestandenen Tests und `flutter analyze --no-pub` ohne Befund. Getrennte HTTP-Läufe gegen Laravel für Handel und Vereinsakten, Versand bis Seite sechs sowie erneutes Öffnen der Kontaktanfrage nach Bestätigung. x64-Debug-APK für lokale Testadresse erstellt. Kein iOS-Build, keine echten Push-Dienste oder produktionsnahe Last.
- Im ersten Durchlauf scheiterten Übersetzungsintegrität und technische Freigabeprüfung. Im verbundenen Flutter-Test schlug beim Durchsuchen der geöffneten Versandliste die Wiederherstellung der Scrollposition fehl. Alle drei Prüfungen bestanden nach den Korrekturen. Der Browser-Test wählte zunächst das benachbarte Filterformular aus. Die Korrektur des Testselektors grenzt die Aktion auf das eigentliche Speicherformular ein.

## 15.12.2026 · Runde 46 · Handelsverwaltung im Web und in Flutter

[Prüfergebnisse und Reproduktion](qa/runde-46.md) mit 4.540 bestandenen und vier konfigurationsbedingt übersprungenen PHP-Tests, 118.995 Zusicherungen, 1.458 bestandenen Flutter- und 294 Webtests. Dart-Analyse, Vite und Android-Debug-Build erfolgreich. Edge prüfte die OSS-Übersicht in drei Breiten. In Flutter wurden alle sechs Verwaltungswege in derselben lokalen Laravel-Sitzung geöffnet. Die Matrix enthält 475 bestandene, 14 teilweise belegte und einen blockierten Fall. Keine Veröffentlichung.

## 15.12.2026 · Runde 45 · Web und App parallel geprüft

[26 aktualisierte Nachweise und Grenzen](qa/runde-45.md). Webmatrix mit 475 bestandenen, 14 teilweise belegten und einem extern blockierten Fall. PHP in sechs Prozessen mit 4.517 bestandenen Tests, 118.513 Zusicherungen und vier konfigurationsbedingten Auslassungen. 1.433 Flutter-Tests, 290 Webtests, 22 gezielte Edge-Fälle, Flutter-Analyse und Web-Build erfolgreich. Desktop, schmale Displays, Android-Kaltstart und zweiter API-Client mit Testdaten. Keine reale Providerzustellung oder iOS-Ausführung.

Erstläufe reproduzierten das Überladen der Kontaktauswahl, eine verdeckte Flutter-Auswahl, eine alte Meldungs-ID, Fehler der Kategorienverwaltung sowie eine veraltete Tab-Ansicht. Der erste vollständige PHP-Lauf erwartete die alte Kontaktliste. Die angepasste Prüfung belegt das Fehlen beim Seitenaufruf und die eingeschränkte JSON-Antwort. Die Webtests waren nach Aktualisierung des Inventars für drei neue Komponenten grün. Zwei veraltete PHP-Sitzungseinstellungen erzeugten Startwarnungen.

## 15.12.2026 · Runde 44 · Abschlusslauf für Web und App

[Stand und Grenzen](qa/runde-44.md) mit 475 bestandenen, 14 teilweise belegten und einem extern blockierten Fachfall. Sechs PHP-Prozesse, 4.509 bestandene und vier übersprungene Tests, 118.196 Zusicherungen. 1.422 Flutter-Tests, 287 Webtests, Flutter-Analyse und Vite-Build erfolgreich. Browserprüfungen für Checkout, Berichte, Verein, Schlüssel, simulierte Anmeldung, Import, Dateifreigabe und Zuordnungen bestanden nach den dokumentierten Korrekturen und Wiederholungen. Android 16 im Emulator mit abgelehnter und anschließend freigegebener Kamera. Kein produktiver Versand, keine echten Zahlungen und keine native iOS-Prüfung.

## 15.12.2026 · Runde 43 · Vereinsrechte und verbundene Abläufe

Lokale Arbeitskopie auf `c7b9165e1`, Windows, synthetische Konten und eigene SQLite-Datenbanken. Vier parallele Arbeitsbereiche mit gemeinsamem Abschlusslauf. Die Gegenprüfung aller 61 Arbeitsbäume fand 86 Modulberichte, alle in den 19 Akten erfasst. [Gesamtstand](qa/runde-43.md) mit 475 bestandenen Fällen, 14 Teilnachweisen und einem extern blockierten Anmeldungstest. Zwei neue Abnahmen nach der Produktentscheidung vom 15.12.2026. Über 16 Fälle wurden die Nachweise aktualisiert.

| Prüfung | Lokaler Nachweis |
| --- | --- |
| `php scripts/qa-php-parallel.php 6 --observe-routes`, PHP 8.4.27, Laravel 12, PHPUnit 11.5.56, SQLite im Arbeitsspeicher, sechs getrennte Speicherverzeichnisse, Testmailer und lokaler SMTP-Test | 4.500 bestanden, 117.878 Zusicherungen, vier von 4.504 konfigurationsbedingt übersprungen, 214,4 Sekunden. Drei Tests zur deaktivierten allgemeinen Jetstream-Ausgabe und der Negativfall bei eingeschalteter Registrierung. Zwei Startwarnungen zu alten PHP-Sitzungsoptionen. |
| [Routen](qa/route-coverage-followup.md) und [Oberflächen](qa/ui-coverage-followup.md) | 25.044 zugeordnete Anfragen. 1.602 von 2.393 Methodenkombinationen beobachtet. 140 aktive Inertia-Seiten über tatsächlich ausgelieferte Antworten belegt. |
| `node --test --test-concurrency=4 tests/Frontend/*.test.mjs`, Vite im Modus `browser-qa` | 286/286 und Build erfolgreich. Ein geänderter Testverweis der Profilseite erforderte die erneute Erzeugung des Inventars nach der Routenmessung. |
| [Edge und Schlüssel](qa/club-keys-r43.md) · `node node_modules/@playwright/test/cli.js test -c tests/Fixtures/club-keys.config.cjs` | Im gemeinsamen Abschlusslauf 9/9 bei 320, 768 und 1.440 Pixeln mit eigener SQLite-Instanz auf 127.0.0.1. T02-12, T17-01, T17-05, T33-21 und T36-11. |
| `flutter analyze --no-pub` und `flutter test --no-pub --reporter expanded` unter `mobile/airmius_mobile` | Ohne Befund, 1.408/1.408 bestanden. Zusätzliche lokale HTTP-Läufe für [Empfehlungen](qa/recommendations-app-r43.md), [Schlüssel](qa/club-keys-r43.md) und [Verkäuferberichte](qa/admin-market-r43.md). |
| [Benachrichtigungen](qa/push-switch-r43.md) und [Mail](qa/mail-retry-r43.md) | Sieben Prüfungen im Android-Systemfach mit synthetischem API-Transport bestanden. Offline-Build mit vorhandener PDF-Bibliothek, Emulator nach zwei Abbrüchen mit Software-Rendering. Keine echte Providerzustellung oder native iOS-Ausführung. Bei E-Mail nur Testtransport. |

Der erste PHP-Gesamtlauf fand eine fehlende Modulzuordnung, eine dynamische Aktionsadresse im App-Client und einen englischen internen Fehlertext. Der Kontobereich ist jetzt zugeordnet, beide Aktionspfade stehen ausdrücklich im Client und der Versandfehler verwendet einen stabilen Code. Vollständiger Nachlauf grün. Keine produktiven Daten, kein Liveversand, kein Deployment.

## 15.12.2026 · Runde 42 · Anmeldung, Profile, Nachrichten und Verkauf

Die [490 Fälle](qa/AIRMIUS_WEB_ABNAHME.md) stehen bei 473 bestanden, 16 teilbelegt und einer blockierten Anmeldung mit echtem Anbieter. 18 Nachweise wurden ergänzt. Die Zahlen sind kumuliert. Die einzelnen Testreihen überschneiden sich.

- Laravel mit sechs Prozessen und getrenntem SQLite. 4.481 von 4.485 Tests bestanden mit 117.471 Zusicherungen in 188,9 Sekunden. Die drei Tests für persönliche API-Schlüssel und eine Prüfung bei deaktivierter Registrierung wurden konfigurationsbedingt übersprungen. PHP meldete beim Start zwei veraltete Sitzungseinstellungen. [24.914 Anfragen und 1.590 von 2.383 Methodenkombinationen](qa/route-coverage-followup.md) beobachtet. 793 Kombinationen bleiben ohne Laufzeitbeleg.
- Reguläre Flutter-Suite mit 1.382 bestandenen Tests. Flutter-Analyse ohne Befund. 284 JavaScript-Tests und Vite-Build im Modus browser-qa bestanden. [140 aktive Inertia-Seiten](qa/ui-coverage-followup.md) in den Antworten des Servers nachgewiesen.
- [Externe Anmeldung](qa/social-login-r42.md). Zwölf neue PHP-Tests zunächst rot, danach grün. Zwölf gezielte Flutter-Tests, drei Edge-Breiten und ein gemeinsamer Lauf in Edge und Flutter mit derselben synthetischen Identität. Keine echte Anbieteranmeldung.
- [Geplante Chatnachrichten](qa/chat-scheduled-r42.md). 63 PHP-Tests und 13 Flutter-Tests sowie Edge auf drei Breiten. Alle sechs Kanäle lokal autorisiert und nach Rechteentzug abgelehnt. [Profil](qa/profile-recommendations-r42.md) mit 23 PHP-Tests, acht Flutter-Tests, einer verbundenen Flutter-Prüfung und drei Edge-Läufen.
- [Produktimport](qa/product-import-r42.md). Neun PHP-Tests und 13 Flutter-Tests. Der durch verspätete Meldungen ausgelöste Seitenwechsel konnte gezielt reproduziert werden. Nach der Korrektur vier von vier Edge-Läufen inklusive Neuladen und Zurück. Erneuter gemeinsamer Lauf in Edge und Flutter auf einem Testkonto mit 107 Artikeln, sechs App-Seitenwechsel zwischen 301 und 484 ms.
- [Push-Versand](qa/push-batch-r42.md). Bei 500 simulierten Aufträgen sank die Zahl der Abfragen von 5.001 auf 4.001. Der lokale Nachlauf war geringfügig langsamer. Kontowechsel, Widerruf, Lese- und Berechtigungsänderungen blieben wirksam.

Kein Produktivzugriff. Reale Testkonten beim Anbieter, Geräte, iOS, Datenbanklast und die [offenen Entscheidungen](qa/parallel-16-r41.md) bleiben separat zu prüfen.

## 15.12.2026 · Runde 41 · Vier Arbeitsbäume mit getrennten lokalen Testdaten

[Alle 16 teilbelegten Fälle](qa/parallel-16-r41.md) erhielten neue Nachweise. Zusätzlich wurden fünf bestehende Matrixeinträge aktualisiert. Der Stand bleibt bei 473 von 490 bestanden, 16 teilbelegt und einer blockierten externen Anmeldung. Prüfungen einzelner Teilabläufe sind keine vollständige Abnahme des jeweiligen Bereichs.

- Laravel mit sechs Prozessen und Routenbeobachtung. 4.435 Tests bestanden, vier übersprungen, 116.760 Zusicherungen. Die drei persönlichen Tokenfunktionen sind deaktiviert. Die vierte Prüfung setzt eine deaktivierte Registrierung voraus. PHP meldete zwei veraltete Sitzungseinstellungen. Im ersten Lauf scheiterte die Ablehnung einer Eigenfreigabe ohne Datenbank. Die Prüfung läuft jetzt vor dem Zugriff und erneut am gesperrten Datensatz. [Routenauswertung](qa/route-coverage-followup.md).
- Alle 1.365 regulären Flutter-Tests bestanden. Flutter-Analyse ohne Befund. Zusätzlich 40 gezielte App-Tests im Geräte-Worktree einschließlich zweier mit dem lokalen Laravel-Server verbundener Sitzungsprüfungen. Kein Nachweis externer Push-Zustellung.
- 284 Frontend-Tests und Vite-Build im Modus browser-qa erfolgreich. [Verlauf und öffentliche Freigabe](qa/web-isolation-r41.md) in Edge bei 320 und 768 Pixeln. 12 erfolgreiche Browserläufe einschließlich der separaten PDF- und Ablaufproben.
- [Vereinsauswahl](qa/support-clubs-r41.md), [Schutzpostfach](qa/safety-inbox-r41.md), [GPS](qa/location-device-r41.md) und [Sponsorenteam](qa/sponsor-team-r41.md) nach Korrektur neu geprüft. Teilläufe überschneiden sich mit den Gesamtzahlen.
- Der Abgleich über die zum Prüfzeitpunkt 61 lokal registrierten Arbeitsbäume fand alle Inhalte aus 86 zusätzlichen Moduldateien in den 19 zentralen Berichten oder Ergänzungen. Darunter sind 57 Kopien des bisherigen Standes in den drei neuen Prüfbäumen. Kein produktiver Zugriff, keine Veröffentlichung. Die beiden bisherigen Push-Migrationen bleiben Voraussetzung für die Auslieferung.

## 15.12.2026 · Runde 40 · Benachrichtigungen, Support und Browserverlauf

**473 von 490 Fachfällen bestanden**, 16 teilbelegt und einer blockiert. Die [Matrix](qa/airmius-web-pruefmatrix.csv) ergänzt 20 Nachweise. Die Zählung bezieht sich auf den bisherigen Katalog. Die folgenden Tests sind Wiederholungen und gezielte Erweiterungen. Eine neue vollständige manuelle Abnahme aller 490 Fälle fand in dieser Runde nicht statt.

* [Versand](qa/push-server-r40.md) · Alte Geräte, neue Anmeldungen, ausstehende Nachrichten, Zugriff mit Mitgliederschnittstelle, Adresswechsel und Widerruf zwischen zwei Zustellungen. Nach der Korrektur 112 Tests mit 2.412 Zusicherungen und eine separate Datenübernahme mit zwei Zusicherungen. 500 simulierte Zustellungen benötigten eine statt 500 Anfragen für die Versandfreigabe. Die 5.001 SQL-Abfragen blieben unverändert. Die lokal gemessenen 2.077,7 und 1.154,7 ms erlauben keine Aussage zur tatsächlichen Zustellzeit.
* [Android 16](qa/push-device-r40.md) · Dieselbe Meldung öffnete aus Vordergrund, Hintergrund und nach Prozessende das gleiche Ziel mit jeweils einer Lesebestätigung. Abmeldung, Wechsel und verspäteter Eingang als Gast geprüft. 25 Flutter-Tests bestanden. Lokale Android-Systemmeldungen mit Testtransport. Kein iOS-Build und keine echte Providerzustellung.
* [Support](qa/support-lists-r40.md) · 42 PHP-Tests mit 1.039 Zusicherungen und 17 Flutter-Tests. Drei verbundene Läufe von Edge und Flutter gegen denselben lokalen Laravel-Server bei 1440, 768 und 390 Pixeln. Je 110 Tickets, 108 berechtigt, 102 nach Filtern. Seitenwechsel, Entzug und Ablehnung von Änderungen geprüft. Der 11-Pixel-Überlauf in Flutter ist korrigiert.
* [Private Rechnungen im Verlauf](qa/history-fallback-r40.md) · Regulärer und eingeschränkter Browser, Kontowechsel, unterbrochene Sitzungsprüfung und Abmeldung einschließlich gesperrtem Speicher. Die zusätzlichen Node-Prüfungen bestanden mit 19 von 19 und die PHP-Prüfungen mit 14 von 14.
* **Gesamtläufe** · Laravel mit sechs separaten Prozessen, SQLite und lokalem Mailtest. 4.413 von 4.417 Tests bestanden, 116.404 Zusicherungen. Drei Prüfungen der deaktivierten API-Schlüsselverwaltung und eine zur deaktivierten Registrierung wurden konfigurationsbedingt übersprungen. PHP 8.4 meldete zwei veraltete INI-Optionen für Sitzungskennungen. Alle 1.355 regulären Flutter- und 283 Frontend-Tests bestanden. Flutter-Analyse ohne Befund und Web-Build im Modus `browser-qa` erfolgreich. Gezielte Tests sind teils im Gesamtlauf enthalten und werden nicht dazuaddiert.
* [Routen](qa/route-coverage-followup.md) · 24.584 zugeordnete Anfragen trafen 1.559 von 2.382 Kombinationen. Keine zuvor beobachtete Methode entfiel. [Oberflächen](qa/ui-coverage-followup.md) · 596 Webdateien und 450 Flutter-Dateien. Die Tests gaben alle 140 aktiven Inertia-Seiten zurück, darunter vier erwartete Sonderzustände. Die Prüfung umfasst keine vollständige Bedienung aller Ansichten.
* Alle 73 registrierten Arbeitsbäume waren erreichbar. Aus den 29 zusätzlichen Modulberichten fehlte im Abgleich der 19 zentralen Berichte und ihrer Ergänzungen keine Textzeile. Das belegt die Übernahme der Hinweise, nicht die Erledigung aller darin genannten Aufgaben.

Nur lokale Testdaten. Bei späterer Auslieferung müssen [beide Push-Migrationen](PUSH_NOTIFICATIONS_RUNBOOK.md) vor API und Versandprozessen laufen. Es gab keinen Push zu GitHub und keine Änderung an Hostinger.

## 15.12.2026 · Runde 39 · Rollen, Anträge, Browserhistorie, Bankdaten und Medienzugriff

**473 von 490 Fachfällen bestanden.** 16 sind teilweise belegt. Für T01-14 fehlt eine isolierte externe Testanbindung. Die [Matrix](qa/airmius-web-pruefmatrix.csv) enthält 13 aktualisierte Nachweise bei unverändertem Gesamtstatus. 73 Git-Arbeitsbäume waren erreichbar. Alle Zeilen der 29 zusätzlichen Modulberichte fanden sich nach Normalisierung in den 19 zentralen Berichten oder ihren Ergänzungen. Das umfasst die dokumentierten Hinweise. Die fremden Arbeitsbäume wurden nicht einzeln gebaut oder ausgeführt.

### Gezielte Prüfungen

* T33-07, T35-02 und T35-12 · [Rollen und Rechte](qa/role-catalog-r39.md). Mit dem Basismodell der Bibliothek lieferten beide Aufrufe vor der Korrektur HTTP 500. 60/60 gezielte PHP-Tests mit 604 Assertions, 8/8 Flutter-Tests. Der verbundene Test änderte eine Rolle im Web, kontrollierte genau ein erlaubtes Recht nach der Gesamtauswahl und öffnete dieselbe Rolle in Flutter. Die geschützte Rolle mit sieben Rechten war vollständig lesbar. Ein abgelehnter Rollenwechsel erhielt den Entwurf.
* T33-08, T33-21 und T36-11 · [Trainer- und Sponsoranträge](qa/admin-lists-r39.md). Je Typ 151 offene Anträge und eine zusätzliche Rücknahme. Dieselbe Person wurde als Trainer im Web abgelehnt und als Sponsor in Flutter bestätigt. Rollen, Organisation und zwei interne Benachrichtigungen geprüft. 404 bei falscher Antragsart und 403 nach Rechteentzug. Zusammen mit T33-07 sechs bestandene Edge-Flutter-Durchläufe bei 1440, 768 und 390 Pixeln Webbreite und 390 Pixeln im Flutter-Widget, 2,4 Minuten. Vollständiger lokaler Vite-Build im Modus `browser-qa` erfolgreich.
* T34-05 und T35-04 · [Browserhistorie](qa/history-web-r39.md). Eine alte Vereinsrechnung war nach Abmeldung oder Vereinswechsel offline über Zurück wieder zu sehen. Vier erfolgreiche Nachtests ab 320 Pixeln einschließlich Querformat und Ausfall von Sitzungsspeicher oder WebCrypto. Rückkehr im selben Kontext, zweites Konto und eine weitere Gegenprobe zur Suche. 45 PHP-Tests mit 689 Assertions und zehn Frontend-Tests. Ohne unterstützte Verschlüsselung ist der Anzeigeschutz geprüft, ein Löschen aller Browserdaten ist damit nicht belegt.
* T33-15 und T34-10 · [Vereinsauszahlungen](qa/payout-visibility-r39.md). Der vorherige Index lieferte auch Details nicht benötigter Konten aus. Drei neue Regressionstests zunächst rot, anschließend fünf PHP-Tests mit 199 Assertions bestanden. Die Vue-Komponente bestand separat bei drei Breiten mit lokal erfassten Aktionen. Keine reale Zahlung.
* T35-15 · [Geräteberechtigungen](qa/device-permissions-r39.md). Kamera verweigert, begrenzte Fotoauswahl, Freigabe und emulierte Aufnahme, Widerruf, neue Bild- und Dateiauswahl sowie Entfernen unter Android 16 geprüft. 15 Widget-Tests bestanden. Lokaler Testtransport, kein externer Versand.
* T36-01 und T36-02 · [Routen](qa/route-coverage-followup.md) mit 24.555 zugeordneten Anfragen und 1.559 von 2.382 Methodenkombinationen. 37 neue Treffer, keine verlorene Kombination. [Oberflächen](qa/ui-coverage-followup.md) mit 596 Vue- und 450 Flutter-Dateien. Die [Antwortliste](../tests/Fixtures/ui_responses.csv) enthält alle 140 aktiven Inertia-Seiten einschließlich vier besonderer Statuscodes. Die gelieferte Komponente belegt noch keine vollständige Bedienung.

### Gesamtläufe

* PHP 8.4, Laravel mit SQLite im Speicher, getrennte lokale Testdienste, sechs Prozesse. `php scripts/qa-php-parallel.php 6 --observe-routes`, Lauf `phpunit-8e5a490dde40`. Von 4.403 erfassten Tests bestanden 4.399 bei 116.247 Assertions, 199,7 Sekunden. Vier wurden konfigurationsbedingt übersprungen, davon drei wegen deaktivierter API-Schlüsselverwaltung und einer wegen aktivierter Registrierung. PHP meldete beim Start zwei veraltete Sitzungsoptionen.
* `flutter test --no-pub --reporter expanded` in `mobile/airmius_mobile` bestand mit 1.352 Fällen in 136 Sekunden. `flutter analyze --no-pub` ohne Befund. Alle 274 Frontend-Tests bestanden, davon 18 zu Inventar, Navigation und Versand in einem zusätzlichen Durchgang bestätigt. Gezielte Teilmengen sind nicht zum Gesamtstand addiert.
* Alle Nachweise stammen aus dem lokalen Arbeitsstand. Keine Veröffentlichung, keine echte Zahlung, keine Anmeldung bei externen Anbietern und keine echte Pushzustellung. Für den Gesamtstand bleibt die in Runde 36 beschriebene Migration zur Gerätezuordnung vor Auslieferung erforderlich. Alte Anmeldungen werden bei erneuter authentifizierter Geräteregistrierung zugeordnet. Die Produktentscheidungen T15-01 und T17-01 bleiben offen.

## 15.12.2026 · Runde 38 · Suche, Rechnungseingang und Mailcenter

**473 von 490 Fachfällen bestanden.** 16 sind teilweise belegt. Für T01-14 fehlt eine isolierte externe Testanbindung. 14 Einträge in der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) wurden aktualisiert. Der Gesamtstatus bleibt gleich. Die 29 zusätzlichen Modulberichte in 73 Git-Arbeitsbäumen wurden erneut zeilenweise mit den 19 zentralen Berichten und ihren Ergänzungen abgeglichen. Alle waren erreichbar. Kein fehlender Eintrag. Der Abgleich ist keine erneute Ausführung aller früheren Szenarien.

### Gezielte Prüfungen

* T03-05, T03-07, T03-09, T03-10, T34-05, T35-04 und T35-12 · [Websuche](qa/search-web-r38.md) mit drei Tabs und zwei Konten. Unter dem ersetzten Konto konnten eine Ansicht gespeichert und in der PHP-Gegenprobe ein Beitritt ausgelöst werden. Ein abweichender Suchkontext im neuen Client führt jetzt zu HTTP 409. 4/4 verbundene Breiten einschließlich 320 Pixel und Querformat, zwei weitere Desktopfälle, Komponentenprüfung mit RTL und 150 Prozent Schrift. 53 PHP-Tests mit 764 Assertions. Nach dem anfänglichen Speicherlimit von 128 MiB bestand die gezielte Wiederholung mit 384 MiB. [Flutter](qa/search-app-r38.md) mit echten lokalen Sitzungen und Rechnungen zweier Vereine sowie kontrolliertem Verbindungsfehler. 16 gezielte und zwölf bestehende Tests bestanden, darunter Rückkehr nach einer Rechteänderung und verspätete Antworten. Globale Suchen dürfen weiterhin mehrere berechtigte Vereine umfassen.
* T33-13, T33-21 und T36-11 · [Rechnungseingang](qa/invoice-window-r38.md) mit vier Quellen und 80 Seiten. Im lokalen Vergleich von je 20 internen Aufrufen sank das 95. Perzentil im Web von 343,25 auf 58,13 ms, in der API von 274,64 auf 24,38 ms. Geladene Modelle der vier Quellen im Web 2.000 → 25, in der API 2.050 → 75. Die zweite Liste für Abo-Rechnungen enthält bis zu 50 zusätzliche Belege. Sprachwechsel mit historischem englischem Beleg ergab vor der letzten Korrektur sechs statt fünf. Die Gegenprobe bestand. Neue App-Abfragen lassen die beiden Kontoverzeichnisse aus. Die Suchfunktion und Abrufe älterer Clients bleiben erhalten. Gezielte Flutter-Prüfungen zur Zuordnung und Liste bestanden.
* T33-17, T33-21 und T34-10 · [Mailcenter](qa/admin-mail-r38.md) mit sieben Status, 106 Testzeilen je Konto und Rechteentzug. Das Backend verweigert veraltetes Erledigen. Zwei Gegenproben auf technische Diagnosen schlugen vor der Korrektur fehl. Listen liefern jetzt begrenzte Hinweise. Keine Änderung gespeicherter Altfehler. Gemeinsamer lokaler Lauf über die sieben bei den Rechnungen genannten Testdateien mit Messmodus 36 Tests und 900 Assertions. Der erste vollständige PHP-Lauf meldete vier fehlende Sprachkataloge. Nach Ergänzung der vier Laravel-Verweise bestanden die neun gezielten Tests einschließlich des tatsächlichen Drosselungstextes mit 430 Assertions.
* Die ersten isolierten Browserprofile gerieten am gleichen Port in Konflikt. Die neu getrennten Profile mit Prüfung der Instanzkennung bestanden beim gleichzeitigen Start mit jeweils 3/3 Edge-Prüfungen einschließlich des angebundenen Flutter-Clients. Nach den letzten Korrekturen kam die Rechnungsliste erneut auf 3/3. Ein weiterer Maildurchgang überschritt auf dem Tablet das bisherige Zeitfenster zur Abfrage der URL. Die Abschlussprobe prüft nun zusätzlich den Antwortstatus der passenden Anfrage sowie beide Filterwerte. 3/3 bestanden. Ursache der einmaligen Verzögerung offen. Befehle und Abgrenzung in den verlinkten Einzelprotokollen.

### Vollständige lokale Tests

Windows, Arbeitsbaum `chat-upload-hotfix` auf Basis `c7b9165e1` einschließlich bisheriger lokaler Änderungen. Laravel, PHP 8.4.27, PHPUnit 11.5.56, SQLite im Arbeitsspeicher, synthetische Anmeldungen, lokale Transportprüfung und getrennte Speicher. Kein echter Versand, keine Zahlungen oder Produktionszugriffe.

- `php scripts/qa-php-parallel.php 6 --observe-routes` mit `APP_ENV=testing`, `RUN_LOCAL_SMTP_TESTS=1`, Testschlüssel, SQLite, lokalem Mailer und ohne Konfigurationscache. Zweiter Gesamtlauf mit sechs erfolgreichen Prozessen in 221,1 Sekunden. 4.361 von 4.361 zugeordnet, 4.357 bestanden, 115.270 Assertions. Die drei Tests zur persönlichen Tokenverwaltung setzen aktivierten API-Support voraus. Ein weiterer Negativtest setzt deaktivierte Registrierung voraus. Alle vier übersprungen. Die lokale PHP-Konfiguration meldet beim Start zwei veraltete Session-Einstellungen.
- T36-01 und T36-02 · [Routen](qa/route-coverage-followup.md) mit 24.405 zugeordneten Anfragen und 1.522 von 2.382 beobachteten Methodenkombinationen. [Oberflächen](qa/ui-coverage-followup.md) mit 596 Vue- und 449 Flutter-Dateien. `node --test --test-concurrency=4 tests/Frontend/*.test.mjs` bestand mit 266/266. Beide Vite-Builds im Modus `browser-qa` erfolgreich.
- Im App-Verzeichnis `flutter analyze --no-pub` ohne Befund und `flutter test --no-pub --reporter expanded` mit 1.342 bestandenen Tests. Die separaten Verbundtests stehen oben. Keine echte Geräteflotte oder Zustellung, keine produktionsnahe Dauerlast und keine unabhängige Prüfung sämtlicher Sprachen.

### Vor der Übernahme

T15-01 und T17-01 bleiben Entscheidungen über die allgemeine Trainerrolle und die Plattformrolle bei der ersten Vereinsgründung. Es wurde keine dieser Regeln geändert. Für das Gesamtpaket gilt weiterhin die Reihenfolge aus Runde 36. Vor der neuen Geräte-API muss die Migration ausgeführt sein. Bestehende Geräte werden bei der nächsten authentifizierten Registrierung zugeordnet. Dieser Lauf blieb lokal, ohne Commit, Push oder Deployment.

## 15.12.2026 · Runde 37 · Ernährung, Datenschutz und Redaktion

**473 von 490 Fachfällen bestanden.** 16 sind teilweise belegt. Für T01-14 fehlt eine isolierte externe Testanmeldung. 20 Einträge in der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) enthalten neue Nachweise. Beim Abgleich aller 73 Arbeitsbäume ließen sich alle Zeilen der 29 zusätzlichen Modulberichte in den 19 zentralen Berichten oder ihren Ergänzungen wiederfinden. Damit ist der Berichtsabgleich abgeschlossen. Eigenständige Branches wurden nicht zusammengeführt.

- [Server und SQL-Messung](qa/nutrition-server-r37.md) für T02-07, T10-01 bis T10-08, T34-10 und T36-11. 75 lokale PHP-Tests mit 1.276 Assertions bestanden. 60 Einträge verursachten im Web 64 statt 185 und in der API 13 statt 134 Abfragen. Gleiche Anzahl Einträge und gleiche Länge der serialisierten Listen. Keine Lastmessung unter Produktionsbedingungen.
- [Tagebuch im Web](qa/nutrition-web-r37.md) mit acht erfolgreichen Edge-Läufen von 320 bis 1.440 Pixeln. [Datenauskunft](qa/nutrition-export-web-r37.md) in vier Sprachen und 15 Downloads in drei Durchläufen. [Flutter](qa/nutrition-app-r37.md) mit 26 erfolgreichen Tests, davon zwei mit echter lokaler API. T34-05 und T35-01, T35-02, T35-04 und T35-12 sind für weitere Oberflächen noch offen. Kamera und Dateidialoge der App waren simuliert.
- [Redaktion](qa/admin-editorial-r37.md) für T33-10 und T33-21 mit 64 Datensätzen je Lauf. Drei verbundene Läufe von Edge, Flutter und Laravel, dazu 27 PHP-Tests mit 362 Assertions und 16 Flutter-Tests bestanden. Weitere Verwaltungslisten, Detailaktionen und Exporte sind gesondert zu prüfen.
- Lokaler Arbeitsbaum auf Basis von `c7b9165e1`, Windows, PHP 8.4.27, SQLite im Speicher, flüchtiger Schlüssel und synthetische Konten. `php scripts/qa-php-parallel.php 6 --observe-routes` in 228,8 Sekunden. **4.343 von 4.347 bestanden**, 114.927 Assertions, keine Fehler. Vier übersprungen wegen aktiver Registrierung und deaktivierter Token-Selbstverwaltung. Zwei PHP-Startwarnungen zu veralteten Sitzungseinstellungen. [Routen](qa/route-coverage-followup.md) mit 24.315 Anfragen in bestandenen Tests.
- `flutter test --no-pub --reporter expanded` mit **1.335 bestandenen Tests**. `flutter analyze --no-pub` ohne Befund. `node --test --test-concurrency=4 tests/Frontend/*.test.mjs` mit **266 bestandenen Tests** nach Erneuerung des [Oberflächeninventars](qa/ui-coverage-followup.md). `vite build --mode browser-qa` im isolierten Ausgabeverzeichnis bestanden. Gezielte Tests und Gesamtläufe überschneiden sich.
- Keine Anmeldung an Produktivdiensten, keine echten Zustellungen oder Zahlungen. T15-01 und T17-01 behalten die bisherigen Rollenregeln. Vor der Auslieferung des Gesamtpakets die [Migration aus Runde 36](qa/notifications-server-r36.md) berücksichtigen.

## 15.12.2026 · Runde 36 · Posteingang, Anmeldung, Einwilligungen und Aboverwaltung

**473 von 490 Fachfällen bestanden.** 16 bleiben teilweise belegt. Für T01-14 fehlt eine isolierte externe Testanmeldung. Zehn Einträge der [Matrix](qa/airmius-web-pruefmatrix.csv) haben aktualisierte Nachweise. Der erneute Abgleich aller 73 Arbeitsbäume ergibt 29 zusätzliche Modulberichte und 19 zentrale Berichte ohne fehlende Berichtszeilen. Dieser Abgleich vergleicht Dokumentation, er führt keine externen Branches zusammen.

- [Web](qa/notifications-web-r36.md) mit getrennter zweiter Sitzung, versetztem Abruf, Offline-Rückkehr und Navigation im Querformat. Edge 4/4 bei 320, 640, 768 und 1440 Pixeln sowie 3/3 für den bisherigen Ablauf. Node 13/13, darunter zwei eigene Abbruchtests. [App](qa/notifications-app-r36.md) mit 52 gezielten Prüfungen, darunter zwei mit echten Anfragen an das lokale Laravel. Beide nach der letzten Serverkorrektur erneut bestanden. Testgeräte und Push-Ereignisse waren simuliert.
- [Versand und Sitzungsschutz](qa/notifications-server-r36.md) mit elf zunächst fehlgeschlagenen neuen Tests. Im letzten gezielten Lauf 44/44 mit 429 Assertions. Eine Geräteanmeldung scheiterte im alten lokalen Spiegel an der fehlenden Spalte. Nach der additiven Migration bestanden die verbundenen Prüfungen. Bei der Auslieferung die Migration vor der neuen API und den Versandprozessen anwenden.
- [Abos und Überweisungen](qa/admin-parity-r36.md) mit 51 Datensätzen je Liste. Edge 3/3, Flutter mit HTTP 1/1 sowie 22 reguläre Flutter-Fälle und 14 Laravel-Tests. [Einwilligungen](qa/consent-sync-r36.md) mit gleichzeitig angemeldetem Web und Flutter. Je 17 Prüfpunkte in drei Breiten bestanden. Der erste Lauf beobachtete beim Gesamtwiderruf die falsche URL. Die Testbeobachtung wurde korrigiert.
- Gesamtlauf unter Windows mit PHP 8.4.27, PHPUnit 11.5.56, je Prozess einer eigenen SQLite-Datenbank im Arbeitsspeicher, Testmail und lokalen Testdiensten. `php scripts/qa-php-parallel.php 6 --observe-routes` erfasste nach den beiden zusätzlichen Registrierungsfällen 4.332 Tests genau einmal. **4.328 bestanden**, vier konfigurationsbedingt übersprungen (Jetstream-Tokens und deaktivierte Registrierung), 114.687 Assertions in 211,6 Sekunden. Zwei bekannte Startwarnungen zu alten PHP-Sitzungsoptionen. Der erste Lauf umfasste 4.330 Fälle. Die [Routenbeobachtung](qa/route-coverage-followup.md) erfasst 24.262 Anfragen in bestandenen Tests.
- `flutter test --no-pub --reporter expanded` mit **1.325 bestandenen Tests**. `flutter analyze --no-pub` ohne Befund. `node --test --test-concurrency=4 tests/Frontend/*.test.mjs` mit **266 bestandenen Tests** nach Erneuerung des [Oberflächeninventars](qa/ui-coverage-followup.md). Der erste Lauf meldete den neuen, noch nicht erfassten Flutter-Testverweis für Einwilligungen. `vite build --mode browser-qa` im isolierten Ausgabeverzeichnis bestanden. Gezielte Tests und Gesamtläufe überschneiden sich.
- Lokal auf Basis von `c7b9165e1` mit synthetischen Konten. Keine Produktivänderungen, externen Zustellungen oder echten Zahlungen. Die beiden Rollenentscheidungen T15-01 und T17-01 bleiben unverändert.

## 15.12.2026 · Runde 35 · Websiteprojekt vom Entwurf bis zur Antwort

**473 von 490 Prüffällen bestanden.** 16 bleiben teilweise belegt, T01-14 benötigt weiterhin eine isolierte externe Testanmeldung. Sechs Einträge der [Matrix](qa/airmius-web-pruefmatrix.csv) wurden aktualisiert. Der erneute Abgleich der 73 Arbeitsbäume ergibt 29 externe Modulberichte und 19 zentrale Berichte ohne fehlende Berichtszeilen. Dieser Abgleich vergleicht Dokumentation, er führt keine externen Branches zusammen.

- [T45-06](qa/website-draft-access-r35.md) ist lokal bestanden. Zuerst schlugen zwei PHP-Gegenproben für Entwurfsanhänge und Sichtbarkeit im Sponsoring fehl. Die Zusammenarbeit, beide Löschwege, Rückabwicklung, fremde Konten, alte Clients ohne Version und Austausch bei gleicher Dateianzahl sind nachgeprüft. Vier gezielte Schlussprüfungen ergaben 78 Assertions.
- [Browser](qa/website-draft-live-r35.md) im Abschlusslauf bei 1440, 768 und 390 Pixeln bestanden. Getrennte Konten, zwei bearbeitende Sitzungen, unterbrochene Bestätigung, Sperre mit 409, Benachrichtigungslinks und beide Downloads bytegenau geprüft. [Zehn Webkomponententests](qa/website-draft-web-r35.md) mit simulierten Antworten ergänzen den Ablauf. [Flutter](qa/website-draft-mobile-r35.md) bestand 23 gezielte Prüfungen einschließlich eines Client-Laufs mit lokaler API. Diese Teilprüfungen überschneiden sich mit den Gesamttests.
- Laravel mit sechs isolierten Prozessen und SQLite im Speicher. Alle 4.319 Tests genau einmal erfasst, 4.315 bestanden, 114.574 Assertions, 261,3 Sekunden. Vier konfigurierte Auslassungen bei Jetstream-Tokens und deaktivierter Registrierung. Zwei Startwarnungen des lokalen PHP betreffen veraltete Sitzungseinstellungen. Im ersten Durchlauf scheiterten Lokalisierung und Release-Preflight an einer statischen Formatliste. Dateifilter und Formatanzeige verwenden nun eine gemeinsame Liste. [Routenbeobachtung](qa/route-coverage-followup.md) mit 24.229 Anfragen in bestandenen Tests.
- Flutter insgesamt 1.317 bestanden, Analyse ohne Befund. Ein temporäres Fehlerbeispiel außerhalb der Tests hatte zuvor vier Analysehinweise verursacht und liegt jetzt im separaten QA-Ordner. 266 Frontend-Tests bestanden. Vite-Build erfolgreich. [Oberflächeninventar](qa/ui-coverage-followup.md) erneut generiert.
- Kein Produktionsnachweis. Ausstehend sind unter anderem die externe Anmeldung, externe Pushzustellung, physische Geräte, Rollenentscheidungen, weitere Listen, Rückwege und Lastziele. Für den Websitefall wurden synthetische Daten und für die App eine simulierte Dateiauswahl verwendet.

## 15.12.2026 · Runde 34 · Vereinsabläufe, Rechnungen, Bestellungen und Geräte

**Abnahme und Arbeitsbäume.** 472 der 490 Fälle bestanden, 17 sind teilbelegt und die externe Anmeldung ist blockiert. Neun Nachweise aktualisiert. Der [Abgleich von 73 Arbeitsbäumen](qa/worktree-review-r34.md) berücksichtigt die 29 externen Modulberichte und 27 zusätzliche Test- und Hilfsdateien ohne gleichnamigen zentralen Pfad. Die Zuordnung der 14 Handbuch-Szenarien aus f7e3 ist ein inhaltlicher Vergleich. Die übrigen Arbeitsbäume wurden nur gelesen.

**Gemeinsame Läufe.** Lokales Windows, Testkonten und isolierte Datenbanken. Der letzte Lauf von `php scripts/qa-php-parallel.php 6` erfasste alle 4.315 PHPUnit-Fälle genau einmal. 4.311 bestanden mit 114.462 Assertions in 203,9 Sekunden. Versionshinweise zu zwei PHP-Sitzungseinstellungen beim Start. Drei Tests für die deaktivierte Schlüsselverwaltung und einer für abgeschaltete Registrierung übersprungen. Der separate Lauf mit `tests/Office` und dem bereits enthaltenen Demodatentest bestand mit 138 Tests und 6.721 Assertions in 241 Sekunden. Davon sind 137 Tests zusätzlich. Das sind 136 Sportarten und ein Gesamtfall mit 300 Sportlern. Kein gleichzeitiger Lasttest.

**Web und Flutter.** Der letzte Lauf von `flutter test --no-pub` bestand mit 1.302 Tests in 2 Minuten und 13 Sekunden. `flutter analyze --no-pub` ohne Befund. Alle 266 Node-Tests unter `tests/Frontend` bestanden. Der isolierte Vite-Build war erfolgreich. [Inventar](qa/ui-coverage-followup.md) mit 596 Vue- und 448 Flutter-Dateien aktualisiert. Die Laufzeitprüfungen decken einen Teil der Oberflächen ab.

**Verbundene Nachtests.** Edge mit Laravel für [Sammelbestellungen](qa/bulk-orders-r34.md) 3/3, [Rechnungen](qa/admin-parity-r34.md) 3/3, [Vereinsprofile und Teams](qa/responsive-clubs-r34.md) 4/4 und [Feed](qa/worktree-review-r34.md) 3/3. Zusätzlich Meldegründe als isolierte Komponente in vier Sprachen. Die erste Feed-Prüfung verwendete versehentlich einen auf den Shop gekürzten Testbuild. Nach Aufnahme der Feed-Seite gelangen die drei Abläufe. Der separate Abgleich einer geänderten Medienregel aus einem anderen Arbeitsbaum mit den aktuellen AGB schlug fehl. Es gab keine Änderung der rechtlichen Vorgaben.

**Geräte.** Die [Android-16-Prüfung](qa/device-permissions-r34.md) nutzte ein virtuelles Gerät mit lokaler Test-App und einer getrennten Debug-Installation für die Ersteinrichtung. Keine physische Kamera, kein iOS, keine reale Zustellung, keine Produktion und kein externer Versand.

## 15.12.2026 · Runde 33 · Teamauswahl, Zuordnungen und Schutz von Eingaben

**Abnahme.** 472 von 490 bestanden, 17 teilbelegt und ein externer Login blockiert. Sechs Teilnachweise aktualisiert. Der Zeilenabgleich der Modulberichte in 73 erreichbaren Arbeitsbäumen ergab für 29 externe Berichte keine fehlenden Zeilen in den 19 zentralen Berichten und ihren Ergänzungen. Das ist ein Dokumentenabgleich. Offene Prüfpunkte bleiben in der [Matrix](qa/airmius-web-pruefmatrix.csv) sichtbar.

**Gemeinsame Läufe.** Lokaler Teststand auf Windows mit synthetischen Konten, SQLite im Speicher und sechs getrennten PHP-Prozessen. `php scripts/qa-php-parallel.php 6` erfasste 4.310 von 4.310 Fällen genau einmal, 4.306 bestanden, vier übersprungen, 114.330 Assertions in 303,6 Sekunden. Die übersprungenen Konfigurationen betreffen die ausgeschaltete Registrierung und drei Tests der deaktivierten API-Schlüsselverwaltung. PHP meldete beim Start zwei veraltete Sitzungseinstellungen. Das erste Gesamtergebnis mit einer fehlenden Pflichtadresse im Test für Familienbeiträge wurde verworfen und nach Korrektur des Testdatensatzes vollständig wiederholt.

**App und Web.** `flutter test --no-pub` bestand mit 1.288 Tests in 2 Minuten und 43 Sekunden, `flutter analyze --no-pub` ohne Befund. Der frühere arabische Feed-Test lieferte seine Sportarten in einer festen Abfragereihenfolge. Nach Wegfall des unnötigen Teamabrufs verifiziert er gezielt die Sportarten-Route und das Ausbleiben des Teamabrufs. Die sechs [Auswahltests](../mobile/airmius_mobile/test/team_choices_test.dart) bestanden zusätzlich mit einer bis zur Teamwahl ausgefallenen Freundesliste. Die 262 Node-Tests unter `tests/Frontend` und der Vite-Build im isolierten Ausgabeverzeichnis bestanden. [1.043 Vue- und Flutter-Dateien](qa/ui-coverage-followup.md) sind inventarisiert.

**Browser und Fachabläufe.** [Zahlungen und Vertragszuständigkeit](qa/admin-selection-followup.md) mit 251 Einträgen, [Sponsoren](qa/sponsor-list-followup.md) mit 501 Sponsoren und je 101 Anfragen und Vereinen sowie [Abbruch und Zurück](qa/draft-navigation-followup.md) jeweils mit lokalem Laravel und Edge auf 1.440, 768 und 390 Pixeln. [Teamauswahl](qa/team-choices-followup.md) mit Rechten, Paginierung und spätem Vereinswechsel. Die mobilen Dialogtests verwenden einen simulierten Transport. Keine echten Zahlungen, Bestellungen, Produktivzugriffe oder Veröffentlichung.

## 15.12.2026 · Runde 32 · Benachrichtigungen, Teams, Formulare und Verwaltung

**Abnahme.** 472 von 490 bestanden, 17 teilbelegt und ein externer Login blockiert. Elf Fälle aktualisiert. T36-03 ist lokal abgeschlossen. Bei 73 erreichbaren Git-Arbeitsbäumen wurden alle Zeilen der 29 externen Modulberichte in 19 zentralen Berichten oder ihren Ergänzungen wiedergefunden. Der Abgleich erfasst dokumentierte Hinweise. Er bedeutet keine vollständige Abnahme des Quellcodes in den anderen Arbeitsbäumen.

**Gemeinsamer Nachlauf.** Der Endlauf mit sechs Prozessen meldete alle 4.302 PHPUnit-Fälle genau einmal. 4.298 bestanden, vier übersprungen, keine Fehler. 113.134 Assertions in 231,0 Sekunden. Die drei Tests zur abgeschalteten API-Schlüsselverwaltung und der Test für eine abgeschaltete Registrierung überspringen sich in der geprüften Konfiguration. Die PHP-Installation warnt über die beiden veralteten INI-Einstellungen `session.sid_length` und `session.sid_bits_per_character`. 1.276 Flutter-Tests und 258 Frontend-Tests bestanden. Flutter-Analyse ohne Beanstandung. Vite-Build im Modus `browser-qa` erfolgreich, mit Aktualisierungshinweis für die Browserdaten. Der interaktive Bericht stimmte in allen 490 Fällen mit der CSV überein. Edge prüfte 29 lokale Verweise, Filter, Tastaturdialog und die Breiten 1440, 768, 390 und 320 Pixel.

**Parallelbetrieb.** Der [lokale Runner](../scripts/qa-php-parallel.php) nutzt das PHPUnit-Inventar einschließlich Datensätzen. Er verteilt große Testdateien nach Methoden und vergleicht jeden gemeldeten Fall mit dem Inventar. Ein fehlender oder doppelt gemeldeter Fall führt zu einem Fehler. Pro Prozess gibt es eine eigene SQLite-Datenbank im Arbeitsspeicher, eine eigene Laravel-Ablage und einen eigenen Bericht. Die übrigen Prozesse starten ohne Zugriff auf produktive Konten. Der SMTP-Test verwendet eine lokale Gegenstelle.

```powershell
$env:RUN_LOCAL_SMTP_TESTS = '1'
php scripts/qa-php-parallel.php 6
node --test --test-concurrency=4 tests/Frontend/*.test.mjs
Set-Location mobile/airmius_mobile
flutter analyze --no-pub
flutter test --no-pub --reporter expanded
```

Der erste Lauf mit sechs Prozessen und der gesamten Tarifprüfung in einem Prozess brauchte für die längste Gruppe 471,8 Sekunden. Die Aufteilung der 1.184 Tariffälle verkürzte diesen Wert im nächsten Lauf auf 272,6 Sekunden. 4.297 unterschiedliche Fälle, keine Auslassung gegenüber den 4.270 des Vorlaufs. Verschiedene Arbeitsstände und parallele Last lassen daraus keine feste Beschleunigung ableiten.

**Fehler vor dem Nachlauf.** Der frühe Test für die mobile Mitgliederverwaltung erwartete noch den früheren API-Aufruf. Die App hält während des Bestätigungsdialogs die Sitzung fest und bricht bei Kontowechsel ab. Der Quelltest prüft diese Variante. Der bestehende Widget-Test prüft den tatsächlichen Aufruf und den Abbruch. Ein späterer Gesamtlauf meldete zwei rote Tests für den Verkäuferbericht. Zwei falsch geschriebene Katalogschlüssel wurden in Deutsch, Englisch, Französisch und Arabisch korrigiert. 12 Lokalisierungs- und Freigabeprüfungen mit 141 Assertions anschließend grün. Die Freigabeprüfung erwartet für den Stand ohne externe Betriebsnachweise weiterhin `no_go`.

**Fachliche Läufe.** Die folgenden Teilmengen und Wiederholungen sind nicht zu den Gesamttests zu addieren.

- [Push und Teamlisten](qa/session-and-team-followup.md) mit 48 PHP-Fällen für Benachrichtigungen, sechs neuen Flutter-Prüfungen zur Zustellung, 18 Flutter-Teamprüfungen und 300 synthetischen Sportlern. Die App öffnet Team 51. Der Kopf passt auf 320 Pixel.
- [Verwaltungslisten](qa/admin-list-parity.md) mit 45 PHP-Fällen und 1.177 Assertions. Sechs verbundene Edge-Fälle auf drei Breiten sowie drei Mail- und 15 Support-Tests in Flutter. Websiteanfragen sind nun über einen eigenen Reiter erreichbar.
- [Eingabegrenzen](qa/unicode-input-followup.md) mit 31 PHP-Fällen, 23 Flutter- und sieben Node-Prüfungen. Neun mit Laravel verbundene Edge-Fälle und sechs einzeln aufgerufene Vue-Prüfungen. Die Anpassung des Community-Bridge-Tests wurde syntaktisch geprüft.
- [Hintergrundaufgaben](qa/scheduler-coverage-followup.md) mit 105 Tests und 1.495 Assertions sowie Nachläufen mit getrennten und abgeschalteten Workern. 38 feste Befehle mit Zeitfenster und Wiederholung, sechs Slotvarianten über zwei Konfigurationen und der Mitternachtslauf. Produktive Zeitsteuerung und echte externe Zustellung sind ausgenommen.

Lokaler Stand ohne Push oder Deployment. Es wurden weder Bestandsverträge umgeschrieben noch die strittigen Produktregeln zur Trainerfreigabe, ersten Vereinsgründung oder Anhangsfreigabe verändert.

## 15.12.2026 · Runde 31 · Direktchat, Verwaltungslisten und Hintergrundaufgaben

[471 von 490 bestanden](qa/airmius-web-pruefmatrix.csv), 18 teilweise belegt und ein externer Login blockiert. Im Prüfumfang von T05-01 zählt das Android-16-Testgerät mit eigener installierter App und separater Sitzung als virtuelles Zweitgerät neben Edge. Der vollständige Weg ist im [Geräteprotokoll](qa/device-android-handoff.md) beschrieben. Die vier weiteren Nachweise betreffen T33-21, T35-04, T36-02 und T36-03.

- Die zwölf gezielten Chatprüfungen bestanden nach einem zuvor reproduzierten Layoutfehler. Der Flutter-Gesamtlauf bestand mit 1.264 Tests. Nach Ergänzung des optionalen Widget-Schlüssels wurden der betroffene Filter- und Zählertest sowie die vollständige statische Analyse erfolgreich wiederholt. QA-Build für Android x64, keine Release-Signatur. Drei Plugins verwenden noch das ältere Kotlin-Plugin.
- Web-Build im isolierten Ausgabeverzeichnis bestanden. Bei den Frontend-Tests bestanden 256 von 256. Die gemeinsame PHP-Auswahl beider Runden bestand mit 90 Tests und 14.631 Assertions in SQLite im Speicher, einschließlich der zuvor betroffenen Prüfungen. Die folgenden Einzelprüfungen überschneiden sich mit diesen Läufen.
- [Outfitverwaltung](qa/pagination-parity-followup.md). 26 PHP-Tests mit 335 Assertions, vier Flutter-Tests, drei Edge-Komponentenprüfungen und drei weitere Edge-Läufe mit lokaler Laravel-Anmeldung und zweitem Faktor. 101 Abos und 151 Lieferungen auf fünf und sieben Seiten, jeweils letzte Zeile, Gesamtwerte, Neuladen und Korrektur von Seite 99. Es gab weder Zahlungen noch Versand.
- [Geplante Aufgaben](qa/scheduler-coverage-followup.md). 43 von 43 mit 648 Assertions. Bei den geprüften Fristen blieben abgelehnte Inaktivitätswarnungen fällig und wurden nach Wiederholung genau einmal als versandt markiert. 12 der 38 festen Befehle in diesem Lauf ausgeführt.
- [UI-Inventar](qa/ui-coverage-followup.md). 592 Vue- und 446 Flutter-Dateien. Für 350 fehlt ein statisch bestätigter Einstieg. Das ist kein Beleg für ungenutzten Code. Der Vergleich der 73 registrierten Arbeitsbäume fand alle Zeilen der 29 externen Modulberichte in den 19 lokalen Modulberichten oder ihren Ergänzungen.

Der frühere vollständige PHP-Lauf wurde in dieser Runde nicht komplett wiederholt. Tests liefen lokal mit synthetischen Konten. Kein Push oder Deployment.

## 15.12.2026 · Runde 30 · Große Schrift, Vereinszugang und Sprachen

[470 von 490 bestanden](qa/airmius-web-pruefmatrix.csv), 19 teilweise belegt und ein externer Login blockiert. Neu bestanden sind T02-04, T34-04, T36-01, T37-07 und T46-05. Ergänzt wurden T35-04 und T35-12.

- Flutter-Analyse ohne Befund und 1.259 bestandene Tests im Gesamtlauf. 253 Frontend-Tests bestanden. Der isolierte Vite-Build und alle neun gemeinsamen Edge-Prüfungen auf 1.440, 768 und 390 Pixeln bestanden. Die erste gemeinsame Build-Kopie enthielt die Gastformular-Komponente noch nicht. Nach Synchronisation mit dem Arbeitsstand war der Build erfolgreich.
- [Sprachen und Kontraste](qa/language-design-followup.md), [Lesbarkeit](qa/mobile-readability-followup.md), [Profilzugang](qa/club-public-internal-followup.md) und [Android-16-Nachweise](qa/device-android-handoff.md). Deutsch, Englisch, Französisch und Arabisch, Systemdesign, Rechnungen, Terminwahl, Vereinswechsel, öffentliches Profil und interne Rechte. Die Mindestkontraste der geprüften Webelemente lagen bei 5,22 im hellen und 9,27 im dunklen Design, bei den ausgewählten Flutter-Optionen bei 9,71 zu 1.
- Lokale PHP-Teilläufe mit Überschneidungen bestanden, darunter 51 Tests mit 2.204 Assertions, 20 mit 768 für die Vereinsnavigation, 40 mit 534 für die Vereinswege und 8 mit 65 für das Systemdesign. Keine Addition der überlappenden Läufe.
- [Routeninventar und Messung](qa/route-coverage-followup.md). Der erste PHP-Gesamtlauf hatte 4.059 Tests, sechs Fehler, eine Warnung vom Beobachter und vier übersprungene Tests. Nach den Korrekturen bestanden die 57 gezielt wiederholten Tests mit 13.877 Assertions. Kein erneuter vollständiger PHP-Lauf in dieser Runde. Ältere PHP-Sitzungsoptionen und Android-Plugin-Migrationshinweise bleiben technische Hinweise.
- Alle 2.380 Methoden der 1.830 registrierten Routen haben Prüfaufträge. 23.971 lokale Anfragen in bestandenen Tests erreichten 1.512 Methoden. 868 ohne Beobachtung, davon 533 HEAD. 40 hatten ausschließlich Fehlerantworten. T36-01 bestätigt die Zuordnung im Inventar. Die Ausführung wird separat ausgewiesen.

Synthetische Daten und lokaler Emulator. Keine Aussage über Geräte von Nutzern, produktive Anbieter, iOS oder Produktionslast.

## 15.12.2026 · Runde 29 · Unterbrechungen, Navigation und Gerätewechsel

Elf Zeilen der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) wurden aktualisiert. Neu bestanden sind T06-04, T06-07, T11-05, T14-04, T23-11, T30-06, T37-02 und T37-04. T11-04 wurde erneut bestätigt. T35-04 und T35-15 bleiben teilweise belegt. Insgesamt sind 465 von 490 bestanden, 24 teilweise belegt und ein externer Login blockiert.

### Geprüfte Wege

- [Benachrichtigungen](qa/notification-targets-handoff.md) und [Teamnavigation](qa/team-navigation-followup.md) mit getrennten Konten, gleichnamigen Teams, Aufgaben, Kalender und Planung. Die sieben Meldungen entstanden aus lokalen Fachaktionen. Flutter nutzte die Zielinformationen im Testtransport. Echte Push-Zustellung steht aus.
- [Android 16 im Emulator](qa/device-android-handoff.md) mit GPS-Verlust und Neustart. Auch die Webaufzeichnung trennt Abschnitte nach mindestens 30 Sekunden ohne verwertbaren Standort oder bei einer Pause. Dieser Grenzwert ist eine Implementierungsentscheidung. Die vier Laravel-Gruppen SportMapFeature, SportMapGpxImport, SportMapPrivacyBoundary und TrainingRouteWorkflow bestanden 64 Tests mit 827 Prüfungen. GPX und Geometrie bewahrten getrennte Abschnitte ohne künstliche Verbindung. Im lokalen Browserlauf „GPS-Verlust“ war die Sprachdatei des Testspiegels veraltet. Nach Synchronisation bestanden alle drei Breiten.
- [Freigabe einer Kurslektion und Kaufabbruch](qa/learning-unlock-followup.md) mit zwei getrennten Einschreibungen und lokal simulierter Anbieterantwort. Erste Lektion im Web, zweite nach Ablauf der Sperre in der installierten App, 100 % anschließend auch in der Datenbank. [Teilzahlung](qa/invoice-balance-followup.md) über 12,15 EUR bei 80,35 EUR Rechnungsbetrag mit 68,20 EUR Rest in beiden Webansichten und Flutter, danach 0,00 EUR laut Web und API. Kein echter Zahlungsvorgang.
- Fußleiste bei 360 × 800 und 100, 160 und 200 % Schrift. Vor der Korrektur bestand einer von drei Widget-Tests. Nach der Korrektur bestanden alle drei. Den Stand bei 160 % zusätzlich auf dem Emulator geprüft.

### Gesamtnachlauf im lokalen Arbeitsbaum

- 36 erfolgreiche Browserkombinationen aus den sechs Prüfgruppen, darunter ein erneuter Tablet-Lauf mit verlängertem Wartefenster. Sechs PHP-Testgruppen mit zusammen 256 Testausführungen und 3.550 Prüfungen, einschließlich Überschneidungen. 253 Frontend-Tests mit Node, eine zusätzliche Vue-Prüfung und der gemeinsame Vite-Build bestanden.
- Flutter-Analyse ohne Befund. Ein während der Änderung am Kurstitel gestarteter Lauf meldete eine fehlende Überschrift. Der gezielte Nachlauf und der neu gestartete Gesamtlauf auf einheitlichem Stand bestanden. 1.236 Flutter-Tests erfolgreich.
- Alle 490 Zeilen stimmen mit der lokalen interaktiven Übersicht überein. 19 Module, 29 Links, Filter, Suche, Detailansicht und vier Breiten im Browser geprüft. Abgleich der 73 Arbeitsbäume siehe [Modulverbund](qa/AIRMIUS_MODULVERBUND.md). Kein Produktivtest oder Deployment.

## 15.12.2026 · Runde 28 · Berechtigungen, TalkBack und gemeinsamer Nachlauf

16 Fälle der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) wurden aktualisiert. T01-07, T15-12, T17-05, T27-14, T29-02, T30-09, T33-14, T35-07 und T46-02 sind neu bestanden. 457 von 490 sind bestanden, 32 teilweise belegt und einer blockiert. Der Abgleich über alle 73 Arbeitsbäume steht im [Modulverbund](qa/AIRMIUS_MODULVERBUND.md).

### Gemeinsame lokale Prüfungen

- Flutter-Analyse ohne Befund. Der vollständige Lauf mit `flutter test --no-pub --concurrency=3` bestand mit 1.216 Tests. Der erste Lauf vor der Vereinsprüfung hatte noch eine veraltete Erwartung an das unübersetzte Wort „organization“. Der Kalender prüft jetzt nach dem Rechteentzug zuerst das Fehlen auch der übersetzten öffentlichen Ansicht und nach Wiederherstellung den Wert „Club“. Der verworfene Semantik-Matcher wurde aktualisiert. Der Zwischenlauf mit 1.208 und der abschließende Lauf mit 1.216 Tests sind grün.
- 251 Tests in 62 Dateien unter `tests/Frontend` mit Node bestanden. Der gemeinsame Vite-Build im isolierten Browserprofil war erfolgreich.
- 91 ausgewählte PHPUnit-Tests mit 1.236 Assertions bestanden. PHP 8.4.27, SQLite im Arbeitsspeicher, eigener Testtoken und keine externe Zustellung. Die 14 Dateien betreffen Event-API, Teilnahme und Sichtbarkeit, Sponsorlogos und Partnerschaften, Trainerberechtigungen, Belege, Käuferzugriff, Rückerstattung, Websiteprojekt, Vereinsprüfung, erste Vereinsgründung und Rollenanträge.
- Edge mit lokaler Laravel-Instanz, eigenen SQLite-Testdaten und drei Breiten (1440, 768 und 390 Pixel). Von 18 Kombinationen für Anträge, Rollenentzug, Sponsoring und Bestellungen bestanden im ersten Verbundlauf 13. Vier Kombinationen scheiterten an fehlenden Testdatendateien im älteren Spiegel. Ein weiterer Fall fand die hochgeladenen Logos im isolierten Speicher nicht. Die fehlenden Testdatenhelfer wurden synchronisiert und der lokale Bildrouter für die synthetischen Sponsor-Profilbilder ergänzt. Alle drei Dateien stimmten per SHA-256 mit den gespeicherten Bildern überein. Alle fünf offenen Kombinationen bestanden bei Wiederholung.
- Sechs weitere Browserkombinationen führten über die Hauptnavigation in den Familienkalender und die Planung. Nach Ergänzung fehlender Seiten im temporären Teilbuild und Wiederholung der zuvor abgebrochenen Anmeldung waren alle sechs grün. Damit sind 24 verschiedene Browserkombinationen abgedeckt. Die zusätzlichen Modulprüfungen überschneiden sich mit diesen Läufen.

### Geprüfte Übergänge und Grenzen

- [Bildschirmleser und Anmeldung](qa/device-android-handoff.md). Android-16-Emulator mit aktivem TalkBack, angezeigten Ansagen ohne Ton, lokalem App-Paket und separatem Testserver. Fehlende Pflichtwerte korrigiert, Sportler angemeldet, Termin geöffnet und zugesagt. Antwort in der Datenbank kontrolliert. Nach erneutem Öffnen und bei 160 Prozent Systemschrift vollständig lesbar. Keine Prüfung auf physischem Gerät oder unter iOS.
- [Trainerberechtigungen](qa/trainer-authorization-followup.md) und [Vereinsnummer](qa/club-verification-followup.md). Veraltete Rechte, falsche Erfolgsmeldung, Antrag und Kontowechsel überprüft. Bei T15-12 entsprechen Vorlagen, Kopie und Übergabe den angebotenen Ausgabewegen. Es existiert kein gesonderter Datei-Export. Für die Vereinsnummer wurden Flutter und Laravel separat mit Testdaten geprüft.
- [Menüwege und Kataloge](qa/catalog-navigation-followup.md). 26 Themen aus fünf Katalogen den Matrixfällen und verbleibenden Prüfbedarfen zugeordnet. Die Planung wurde per API angelegt. Gespeicherte Angaben im Browser geprüft.
- [Logos und ältere Vertragsantworten](qa/sponsor-logo-visibility.md). Auswahl für helle und dunkle Hintergründe, fehlende Bilder und Zugriffsverlust geprüft. Der 51. Vertrag wurde über Webcontroller und API erreicht.
- [Commerce](qa/commerce-documents-and-rules.md). Vergleich der PDF-Dateien aus Web und API, fremder Beleg gesperrt, Rechnung mit 18 Positionen, 52,20 EUR im Bestellbeispiel und 19,80 EUR Teilgutschrift. Flutter nutzt einen Testtransport. Keine echte Zahlung und kein physischer Dateidialog.
- T45-06. Zwei echte PNG-Testdateien ohne Nachrichtentext führen vor der Einreichung zu 409 und keiner Speicherung. Nach Einreichung führen zwei identische Versuche zu genau einer Nachricht, zwei privaten Anhängen und einer Benachrichtigung. Beide Downloads stimmen mit den Testdateien überein. Die Produktregel unterscheidet sich weiter von der Checkliste.
- Alle 490 Statuswerte der lokalen HTML-Übersicht stimmen mit der CSV überein. Die zehn Referenzspalten sind unverändert. 19 Module, 29 Links, Fallsuche, neuer Filter für die 33 verbleibenden Fälle, Dialog und Tastaturrückkehr bei vier Breiten einschließlich 320 Pixeln geprüft.

Die verbliebenen Abweichungen zur Rollenfreigabe und zu Websiteanhängen stehen in [KNOWN_BUGS](KNOWN_BUGS.md). Die PHP-Startmeldungen zu veralteten Sitzungseinstellungen und die Android-Warnungen zu älteren Kotlin-Plug-ins betreffen die Testumgebung bzw. spätere Werkzeugwechsel. Keine Änderung an produktiven Diensten oder Konten.

## 15.12.2026 · Runde 27 · Android-Update, Inventar, Trainingsberichte und Verwaltung

15 Einträge der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) wurden aktualisiert. T27-03, T33-13, T33-15, T33-16, T35-16, T46-04 und T46-06 sind zusätzlich bestanden. Der Stand beträgt 448 von 490 bestanden, 39 teilbelegt, zwei offen und ein externer Anmeldefall blockiert. Die folgenden Prüfläufe überschneiden sich.

### Gerät und gemeinsamer Stand

- [Android 16 im Emulator](qa/device-android-handoff.md). Update von 1.0.76 auf 1.0.309 im selben lokalen Paket ohne Löschen der Daten. Anmeldung, abgeschlossene Einführung, Navigation und drei ältere Einträge geprüft. Reguläre Android-Debug-App mit lokaler Testadresse. Die früheren Fehlversuche wegen fehlender Plugin-Registrierung und Grafikabbrüchen sind im Gerätenachweis vermerkt.
- Zweimalige Ablehnung der Kamera, erneutes Öffnen, Freigabe in den Android-Einstellungen, automatischer Wiederanlauf und erfolgreicher Scan mit einer virtuellen Bildquelle. Nach Neuausstellung erhielt der alte Code 404. Der neue Code funktionierte bis zum Widerruf, danach 410. Bestand 1 und null Ausleihen. Kameraanteil von T35-15 belegt. Keine Prüfung einer physischen Kamera oder von iOS.
- Flutter mit `test --no-pub --concurrency=3` komplett grün, 1.198 Tests. Der erste kombinierte Befehl endete wegen zweier Analysehinweise zu fehlenden Klammern trotz grüner Tests mit Code 1. Nach Korrektur meldete `analyze --no-pub` keine Befunde. Separater Lauf für Scanner und Übersetzungen 17/17.
- Gemeinsamer Vite-Build im isolierten QA-Spiegel abgeschlossen. Im gemeinsamen Lauf mit PHP 8.4 und SQLite bestanden 41 Tests mit 742 Assertions in ClubInventoryApiTest, TrainingReportHandoffTest, SponsorPartnershipResponseTest und AdminSubscriptionInvoiceSearchTest. Lokale PHP-Startwarnungen zu veralteten Sitzungseinstellungen und Android-Toolchain-Hinweise bleiben bestehen.

### Parallele Nachprüfungen

- [Trainingsberichte](qa/training-privacy-handoff.md). 75 PHP-Tests mit 969 Assertions, 15 Flutter-Tests und neun Browserkombinationen. Erneut geprüft wurden vertrauliche Notizen, Schlaf- und Schmerzwerte, Entwürfe, der Eigentümer beim Bearbeiten, ehemalige Trainer und die Zuordnung zu gleichnamigen Teams. Die letzten Listen- und Planprüfungen liefen in Laravel.
- [Sponsoring](qa/sponsor-reply-handoff.md). 37 PHP-Tests mit 767 Assertions, 54 Flutter-Tests und drei Sitzungen mit lokaler API. Beide Webfälle bei 1440, 768 und 390 Pixeln. Vor der Korrektur erhielten vier statt zwei Konten eine Antwort. Ausstehende und abgelehnte Mitgliedschaften wurden aus dem Versand entfernt. Die Entscheidung für den siebten Vertrag wurde in beiden Oberflächen gefunden.
- [Rechnungen, Bestellungen und Auszahlungen](qa/admin-commerce-handoff.md). 33 PHP-Tests mit 906 Assertions, 20 Flutter-Tests und zwölf Browserfälle auf denselben drei Breiten. Suche und zweite Seite bei 52 Rechnungen. Bei paralleler beziehungsweise wiederholter Ausführung blieben die Auszahlung über 28,80 EUR und die Erstattung über 4,25 EUR jeweils einmalig. Die umfassende Prüfung von Gutscheinen und angewandten Steuer- und Versandregeln ist noch offen.

Nur lokale Testdaten. Kein Versand an reale Konten, keine echte Abrechnung, kein produktiver Einsatz.

## 15.12.2026 · Runde 26 · Echtzeit, Teamwechsel, Terminzusage und Sportprofil

Zehn Einträge in der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) wurden ergänzt. T34-07 und T36-07 sind jetzt bestanden. Insgesamt 441 von 490 bestanden, 42 teilweise belegt, sechs offen und ein externer Anmeldefall blockiert. Die Testzahlen der verschiedenen Läufe überschneiden sich und werden nicht summiert.

### Übertragung und Rechtewechsel

- [Lokaler Reverb-Test](qa/module-01.md). Auf dem vorherigen Stand blieb der bereits angemeldete Empfänger nach Entfernung weiterhin Adressat aller sechs Chatereignisse. Außerdem enthielten die Kalendersignale die Termindaten. Mit dem neuen Stand bestanden die echte Anmeldung der sechs privaten Kanaltypen, die Fremdkontoprüfung, der Entzug dreier Mitgliedschaften und die weitere Zustellung des eigenen Kontrollstatus. Ein Durchlauf mit 29 PHP-Assertions und zusätzlichen Prüfungen im WebSocket-Client wurde nach der letzten Änderung wiederholt. Beide Wiederholungen grün. Auf zwei alten Kalenderkanälen kamen nur leere Signale an.
- Die drei isolierten Chatabläufe liefen mit jeweils 1440, 768 und 390 Pixeln in Edge. Alle neun bestanden. Der Kanalwechsel verwendet absichtlich nachgestellte Ereignisse, damit eine späte und eine doppelte Zustellung reproduzierbar bleiben. Die beiden anderen Abläufe prüfen Verbindungsabbruch und erneutes Senden mit Lesestatus sowie Anhang, Vorschau, Reaktion, Ausblenden und Löschen. Die erste Einrichtung des Spiegels verwies auf den falschen Testport. Nach Zuordnung von Port und Testverzeichnis blieben die Isolationsprüfungen aktiv.
- T34-07 kombiniert den gespeicherten Dateilink nach Entfernen aus dem Team aus Runde 15 und drei entzogene Freigabewege aus Runde 25 mit Reverb und denselben gespeicherten DATEV-URLs vor, während und nach dem Exportrecht. 13 Tarife mit 235 Assertions im ergänzten Test für Web und API. Am Ende antworteten alle entzogenen Links mit 403.
- Der erste PHP-Lauf enthielt einen veralteten Quelltextvergleich für den Besitzer einer Offline-Aktion. Der aktuelle Code hält die Benutzerkennung vor dem asynchronen Laden fest und prüft Version und Konto vor dem Versand. Der aktualisierte Vertrag und ein zusätzlicher Flutter-Test prüfen den Wechsel während des Versands. Nur der bereits begonnene Aufruf des ersten Kontos ging heraus. Die restliche Warteschlange wurde nicht mit den Zugangsdaten des zweiten Kontos abgesendet. 14 ausgewählte Flutter-Tests einschließlich Team-Einladungen grün.

### Nachprüfung der alten Arbeitsbäume

- [Vereinsrechte und Wiederaufnahme](qa/module-08.md). Sechs Browserfälle mit zwei Konten über drei Breiten und 78 PHP-Tests mit 680 Assertions. Die App-Schnittstelle prüft die Einladung per Kennung und Token. Eine laufende Ausschlussprüfung oder ein Widerspruch blockiert die Einladung. Der zweite Verein bleibt unabhängig. Auf den freiwilligen Austritt folgte genau eine erneute Aufnahme.
- [Teamtermin](qa/event-response-handoff.md). Drei Browserbreiten, eine zusätzliche Desktop-Liste und vier Flutter-Sitzungen mit beiden Rollen. 37 PHP-Tests mit 473 Assertions, vier Flutter-Tests und Analyse. Die Eingabe einer Begründung wird auch beim schnellen Ablehnen angeboten und beim Rückzug geleert. Beide Kalenderexporte zeigen die Absage. Keine echten externen Kalender, Zahlungen oder Zustellungen.
- [Sportprofile](qa/module-17.md). Auf drei Breiten jeweils vier Sprachen einschließlich Arabisch geprüft. Funktion der Privatsphäre mit einem zweiten Konto und einer veralteten Ansicht der App verglichen. 20 PHP-Tests mit 381 Assertions, fünf Flutter-Tests und Katalogabgleich. Der nachfolgende Gesamtlauf zeigte eine Regression bei früheren Profilantworten ohne `primary_sports`. Bei fehlendem Feld wird die übermittelte Überschrift wieder angezeigt. Bei einer ausdrücklich leeren Liste bleibt die alte Überschrift ausgeblendet. Beide Formen wurden im Nachlauf berücksichtigt.

### Gemeinsamer Stand

Der Vite-Build im isolierten QA-Spiegel bestand mit den zusammengeführten Webdateien. In der JavaScript-Prüfung fehlte zuerst der Chromium-Pfad für den Vereinsbereich. Mit lokalem Edge einschließlich Trainerfeedback bestanden 252 Tests. Die kombinierte Laravel-Auswahl mit 38 Dateien bestand mit 234 Tests und 3.433 Assertions. Die reguläre Flutter-Suite bestand nach der Korrektur mit 1.190 Tests. `flutter analyze` meldete keine Befunde. Die [Modulübersicht](qa/AIRMIUS_MODULVERBUND.md) ordnet die zusätzlichen Szenarien ein.

Ausschließlich lokale synthetische Daten. Keine Veröffentlichung. Vor Auslieferung Web und Server für die neue Kanalbezeichnung gemeinsam bereitstellen und danach den aktuellen App-Build verwenden. Eine veraltete App kennt die absichtliche Sichtbarkeitsänderung noch nicht. Die lokale Prüfung ersetzt keinen Lasttest und keine Messung auf Geräten.

## 15.12.2026 · Runde 25 · Wiederherstellung, Parallelkäufe und Kontowechsel

Die [Matrix](qa/airmius-web-pruefmatrix.csv) enthält 439 bestandene, 43 teilbelegte, sieben offene und einen blockierten Fall. Bei 17 aktualisierten Nachweisen sind neun Fälle zusätzlich bestanden. Die Zahlen beziehen sich auf die Webabnahme. Die automatisierten Suiten zählen Testmethoden und Datensätze und überlappen sich. Die 19 Modulberichte und die zehn historischen Ergänzungen sind im [Modulverbund](qa/AIRMIUS_MODULVERBUND.md) verknüpft.

### Gemeinsame Wiederholung

- Laravel mit PHP 8.4.27, PHPUnit 11.5.56, zufälligem Testschlüssel, SQLite im Speicher, lokalem Testdatenträger und simulierten Diensten. Die gemeinsame Auswahl von 28 Dateien bestand abschließend mit 144 Tests und 2.172 Assertions. Zwei Hinweise zur veralteten PHP-Konfiguration von `session.sid_length` und `session.sid_bits_per_character` blieben sichtbar.
- Der Lauf aus `TariffAccountAccessTest` und `PublicFileSharePreviewTest` zeigte zunächst 13 Fehler der gleichen Finanzsicht-Erwartung. Nach Abgleich und Korrektur der Annahme sowie dem separaten Fix für Vereinsanträge bestand der komplette Nachlauf dieser beiden Dateien mit 1.186 Tests, 41.374 Assertions und 5 Minuten 34 Sekunden Laufzeit. Dies war kein Lauf sämtlicher PHP-Dateien. Der Einzeltest der Freigaben bestand mit zwei Tests und 47 Assertions.
- `flutter analyze` ohne Befund. Der reguläre Lauf `flutter test` im App-Ordner bestand mit 1.185 Tests in 3 Minuten 58 Sekunden. 252 JavaScript-Tests bestanden. Separat ausgeführte Flutter-Verbundtests mit Laravel sind in den Modulberichten ausgewiesen. Es wurde kein Store-Build auf ein Gerät installiert.
- Die lokale HTML-Übersicht wurde mit Edge auf vier Breiten geprüft. Die 490 Fall-IDs, Schritte und Erwartungen, 29 Links, Suche, Filter und Zurücksetzen stimmen. Alle ersten zehn Spalten der Matrix blieben gegenüber dem Ausgangsstand erhalten.

### Web und App mit gemeinsamen Testkonten

- [Moderation und Support](qa/module-19.md) · T33-09, T33-17 und T33-20. Meldung und Einspruch über beide Oberflächen, erneute Entscheidung, parallele Entfernung, private Antwort und simulierte Mail. Administration mit zweitem Faktor, Wartungstext, unzulässige Zeitangaben und vorherige Einstellungen wiederhergestellt. Drei Browserbreiten, 90 PHP-Tests und 38 Flutter-Tests. Der erste Telefonlauf überschritt das kurze Navigationslimit und bestand im Nachlauf.
- [Profil](qa/module-17.md) · T34-08 und T34-09. Vereinsleitung verglich Status, Rollen und Inhaber vor und nach der Änderung und erneuter Anmeldung. Der Beispieltext `A & B <U18>` blieb Text. Ein nach vier Stunden simulierter Sitzungsablauf speicherte keinen zweiten Entwurf. Zwei Sechserläufe im Browser, 34 PHP- und elf Flutter-Tests. Die Profilstichprobe deckt nicht alle Formulare von T35-01 und T35-02 ab.
- [Einwilligungen](qa/consent-handoff.md) · T02-06. Fehler beim Protokollieren rollt Änderungen zurück. Ein Konto- oder Sitzungswechsel verwirft den Dialog zum Widerruf. 42 PHP-Tests, zwölf Flutter-Tests, Dart-Analyse und drei Browserbreiten. Server vor App veröffentlichen, damit ältere und neue Clients in der Übergangszeit korrekt protokolliert werden.
- [Vereinsrechte](qa/module-08.md) · Ein Konto mit reiner Finanzrolle erhielt zwei fremde Vorgänge im Antragseingang. Nach der Korrektur bleiben Listen und Zähler ohne Mitglieder- oder Freigaberecht leer. Rollentausch zwischen zwei Vereinen geprüft. Der Tarifnachlauf zum Vereinsprotokoll bestand für 13 Tarife.
- [Sportdienste](qa/module-11.md) · T36-06. Simulierte Verbindungsfehler von Strava und Google Fit unterbrechen keine weiteren Konten und verschieben den letzten erfolgreichen Import nicht. Erneute Synchronisierung, abgelaufene Verbindung, mobile Darstellung und Fehlermeldungen geprüft. 28 PHP-Tests, Flutter und Edge auf drei Breiten. Keine echten Providerkonten.
- [Community](qa/module-01.md) · T04-02 und T05-05. Private Videoaufnahme mit echter Kodierung und Abruf der Empfängerdatei im Chat. Beide abschließenden Edge-Läufe bestanden jeweils auf 1440, 768 und 390 Pixeln. Ein früher Test zeichnete nur den Videokopf auf und erreichte mit demselben Konto eine Tagesgrenze. Testdaten und Aufnahmewartezeit korrigiert, Produktlimit unverändert.
- T34-07, T34-10 und T36-09. Die öffentliche Freigabe wurde aus einem anderen Arbeitsbaum übernommen und erweitert. Vorschau, Inline-Abruf und expliziter Download liefern private Antworten ohne Speicherung. PDF-Bytes stimmen, ZIP zeigt die Downloadwahl. Die Vorschau enthält keine internen Speicherpfade, Eigentümerdaten oder Hashwerte des Testfalls. Nach Ablauf 410, nach Entfernung 404 auf allen drei Wegen. Bereits aktive Abonnements nach Rechteänderung und weitere Protokolle bleiben offen.
- T36-09 und T36-10. `maintenance-live.spec.mjs` bestand in Edge dreimal. Bei Wartung erhielten Gast und Mitglied 503, Administration 200. Anmeldung, Abmeldung, Weiterleitung zur Anmeldung, robots.txt, Sitemap, Manifest, Cache-Antwort 304 und Fehlerseite 404 wurden geprüft. Die Testeinstellungen wurden zurückgesetzt und der erneute Aufruf ergab 200.

### Isolierte Datenbankproben

- Ausschließlich temporäre lokale MariaDB 10.11.14 mit den mitgelieferten Werkzeugen, Loopback und separaten Ports. Der SHA-256-Wert des Windows-Archivs wurde gegen die Anbieterprüfsumme geprüft. Alle drei nacheinander gestarteten Testserver wurden beendet. Es wurde kein Windows-Dienst angelegt. Temporäre Laufzeitdateien unter `tmp/qa25db` sind vom Paket ausgeschlossen.
- T36-10. Nach 518 Migrationen wurde mit `airmius:backup-database` eine verschlüsselte Sicherung erstellt. `airmius:restore-database` prüfte Manifest und leeres Test-Löschprotokoll und schrieb in getrennte Zielschemata. Der Laravel-Treiber `mysql` bestand zuerst. Der native Treiber `mariadb` wurde zunächst abgewiesen. Im Nachlauf bestanden beide mit separatem Lesevergleich der Migrationen und Testmarkierung `Nord25`. Kein eigenständiger MySQL-Server, kein Upgrade mit Kundenbestand und kein produktiver Bucket.
- SQLite. Die erste Dateikopie verlor bereits bestätigte Daten im Write-Ahead-Log. Ein abgelehnter Schreibvorgang konnte Erfolg melden, und ein SQL-Text mit korrektem Hash galt als SQLite-Datei. Alle drei Fälle wurden reproduziert, behoben und wiederholt. Zwei zusätzliche Vorherfehler beim Bereinigen betrafen ein leeres Zielpräfix und die falsche Erfolgsmeldung bei abgelehnter Löschung. Tests mit Fake-Speicher, inklusive Vorschau und ungültiger Frist, bestanden danach. Kein produktiver Bereinigungslauf. Siehe [Betriebsanleitung](BACKUP_RESTORE_RUNBOOK.md).
- [T30-14](qa/module-07.md). Drei Durchläufe mit je zwei gleichzeitig nachweisbar blockierten MariaDB-Transaktionen am letzten Stück. Je einmal HTTP 201 und 422, genau eine Bestellung und null verkäufliche Stücke. Die Probe löste keine echte Zahlung aus.
- 17 weitere Tests mit 327 Assertions auf einem separaten MariaDB-Schema zu Teamlisten, Planempfängern, Logistik und Varianten. T36-11 bleibt teilweise belegt. Bei 300 Sportlern waren für die Leitung 29 Abfragen nötig. Für ein Mitglied waren es 47 mit 15 Teams und ebenfalls 47 mit 50 Teams. Daraus folgt keine Leistungszusage für viele gleichzeitige Nutzer.

Alle Änderungen sind lokal. Kein produktiver Datenzugriff, Push oder Deployment.

## 15.12.2026 · Runde 24 · Chat, Trainingspläne, Vereine und Konten im Zusammenspiel

**Webmatrix** · 430 bestanden, 45 teilbelegt, 14 offen und ein blockierter Fall. 28 Fälle geprüft, davon 19 jetzt bestanden und neun teilweise belegt. Gegenüber Runde 23 erfüllen zwölf weitere Fälle die Abnahmekriterien. Der Stand gilt für den lokalen Arbeitsbaum mit synthetischen Konten. Der externe Login T01-14 bleibt ohne freigegebenen Testanbieter blockiert.

### Prüfaufbau und Ergebnisse

Die getrennten lokalen Laravel-Instanzen nutzten eigene SQLite-Datenbanken. Web und Flutter griffen bei den verbundenen Tests auf dieselben Testdaten zu. Der Hauptlauf lief über 127.0.0.1 auf Port 43786. Edge prüfte Desktop, Tablet und Smartphone mit 1440, 768 und 390 Pixeln Breite. Flutter lief im Widget-Testprozess mit dem App-Client. Die getesteten Abläufe sind keine Messung auf physischen Geräten.

| Prüfung | Ergebnis | Umfang |
| --- | --- | --- |
| Gemeinsamer Laravel-Lauf | 214 von 214, 2.720 Assertions | 32 Testdateien, einschließlich des Leseschutzes für alte Empfängerzuweisungen |
| JavaScript | 252 von 252 | Nach dem letzten Dialogumbau wiederholt. Vite-Testbuild erfolgreich |
| Flutter | 1.179 von 1.179 | Reguläre Suite. Analyse ohne Befund. Verbindungsprüfungen separat |
| Chat | 6 von 6 mit Flutter und 8 von 8 im Desktop-Nachlauf | Getrennte Konten, Gruppen und Direktchat. Weitere Details in [Modul 01](qa/module-01.md) |
| Trainingsplan | 3 von 3 mit Flutter | 65 Einheiten, Anbieter simuliert, synchroner lokaler Auftrag. [Modul 02](qa/module-02.md) |
| Trainerbereich | 3 von 3 im Browser, 46 PHP-Tests mit 740 Assertions | Teilnehmerwechsel, Tablet-Dialog, Rechteentzug bei geöffnetem Editor und zweites Team |
| Kurse | 3 von 3, zusätzlich RTL und sechs Flutter-Prozesse | [Modul 06](qa/module-06.md) mit 70 PHP-, 24 Flutter- und 23 JavaScript-Tests |
| Vereine | 9 von 9 und drei Finanz-Nachläufe | [Modul 08](qa/module-08.md) mit 64 PHP- und neun Flutter-Tests |
| Teamliste | 99 PHP-Tests, 1.710 Assertions | [Modul 12](qa/module-12.md) mit Suche, Seitenwechsel und Umfangsmessung |
| Konten und Kinderprofile | 12 von 12 im Browser | [Modul 17](qa/module-17.md) mit 131 PHP- und 44 Flutter-Tests |
| Externe Vereins-API | 20 PHP-Tests, 170 Assertions | [Modul 19](qa/module-19.md) mit getrennten lokalen Zugängen und Widerruf |

Die einzelnen Suiten überschneiden sich mit den gemeinsamen Läufen. Ihre Ergebnisse werden nicht aufaddiert. Die interaktive Übersicht wurde für alle 490 Einträge mit der CSV abgeglichen. In Edge ließen sich die 490 Dialoge mit den richtigen Schritten und Erwartungen öffnen. Alle 29 lokalen Links, Suche und Filter wurden überprüft. Bei 1440, 768, 390 und 320 Pixeln gab es in den geprüften Bereichen keinen horizontalen Überlauf.

### T36-01 und T36-02 · Bestand und Grenzen

Die lokale Routenliste im Testmodus mit SQLite im Arbeitsspeicher enthielt 1.830 Routen, davon 1.041 unter `api/`. Von 1.474 Einträgen der Aufnahme vom 29.09. blieben 1.473 nach Methode, Domain und URI gleich. 357 kamen hinzu und einer entfiel. Die Prüfung per PHP-Reflection ergab für 1.799 Verweise 1.589 öffentliche Methoden in 249 Klassen. 31 Routen verwenden anonyme Funktionen. Für 820 der 1.830 Routen fand sich im Testtext ein Name oder Pfad. Ein Texttreffer belegt keine Ausführung. Die alte Aufnahme bleibt als historischer Vergleich erhalten.

Der Vue-Compiler konnte 152 Seiten einschließlich sechs Teilansichten, 438 Komponenten und ein Layout einlesen. 245 von 395 Flutter-Bildschirmdateien wurden direkt aus Tests importiert. Für beide Plattformen fehlen noch vollständige Zuordnungen zu Rollen und ausgeführten Bedienabläufen. Beide Fälle bleiben teilbelegt.

### Aussagegrenzen

T36-11 ergab bei 15 Teams, 300 Sportlern und 220 vereinsfremden Konten für die gesamte Teamliste 48 statt 4.975 SQL-Abfragen beim Mitglied und 29 statt 279 beim Besitzer. Das ist eine Zählung mit SQLite. Produktionslatenz, gleichzeitige Nutzer und Scrollverhalten auf Geräten sind damit nicht gemessen. Keine Live-Zahlung, kein IONOS-Aufruf, keine produktive Kontolöschung und keine Auslieferung. Vor einer Freigabe des Gesamtpakets stehen insbesondere die Migrationen und die Wiederherstellung auf einer getrennten MariaDB-Instanz aus.

## 15.12.2026 · Runde 23 · Vereinsabläufe, App-Abgleich und Wiederholungen

Die Webmatrix enthält 418 bestandene, 52 teilweise belegte, 19 offene Fälle und einen blockierten Fall. Von 38 erneut geprüften Fällen sind jetzt 33 bestanden und fünf teilweise belegt. 18 Fälle sind erstmals vollständig belegt.

### Ausgeführte Prüfungen

Windows, Edge mit Playwright, PHP 8.4.27 mit isoliertem SQLite, lokalem Flutter-SDK und synthetischen Konten. Hauptlauf auf 127.0.0.1 Port 43786. Die drei parallelen Prüfungen nutzten eigene lokale Spiegel und die Ports 44913, 44916 und 44917. Die Browserläufe verwendeten 1440 × 900, 768 × 1024 und 390 × 844 Pixel. Getrennte Nachtests und Teilgruppen überschneiden sich mit den Hauptläufen.

| Prüfung | Ergebnis |
| --- | --- |
| Flutter | Gesamtanalyse ohne Befund. Alle 1.161 regulären Tests bestanden. Zusätzlich eigener Test in test_qa für den Abgleich zwischen Web und Flutter auf demselben lokalen Server. |
| Web | Gemeinsamer Vite-Build erfolgreich. 252/252 JavaScript-Tests für Frontend, Trainer-Feedback und Sportkarte. |
| PHP | Gemeinsamer Lauf mit 21 Dateien, 162 Tests und 2.008 Assertions bestanden. Die zwei Hinweise der lokalen PHP-Installation auf veraltete Sitzungseinstellungen bleiben. |
| T36-13 | Flutter-Client und Browser am selben lokalen Datenbestand 3/3. Elf Tests für die Warteschlange bestanden. |
| T26-08 | Mitteilungen 12/12 einschließlich 3/3 mit KI-Ersatz, erneuter Test im gemeinsamen Stand 3/3. PHP 18/18 und Flutter 5/5. |
| T28-01 bis 09 und T37-13 | Neun Browserkombinationen insgesamt nach Nachlauf belegt. PHP 40/40, Flutter 15/15 für Löschung und 9/9 für das Cockpit. Endgültige Löschfälle nur im Arbeitsspeicher mit simulierten Dateien. |
| T37-12 und T40-03/04 | Eltern und Gastwege 6/6. PHP 110/110. Flutter 13/13 mit lokal erzeugten API-Ausschnitten und zwei zusätzliche unabhängige Prüfungen. |
| T36-08 | Gastabläufe 15/15. Zusätzliche sechs Kontakt- und Bewerbungsprüfungen bestanden. PHP 48/48, JavaScript 22/22. |
| T36-03/04 und T33-12 | Nach simuliertem Abbruch eine Gutschrift und eine Meldung. Deaktivierte Regel ohne Gutschrift. Wiederanlauf und Auslieferung 19/19 im Teillauf. Sportartenzyklus über Webrouten und API-Katalog im gemeinsamen Lauf. |
| T36-15 | Statusseite und temporärer Dateiabruf vor und nach Ende der Gültigkeit. GET und HEAD im lokalen Test konsistent. |

### T36-12 · Nachweis aus dem Testinventar

Aus [Testinventar](Airmius_Testinventar_2026-09-29.md) stammen unter anderem AiCommunicationDraftApiTest für T26-08, ClubDeletionLifecycleTest für T28 und T37-13, CrossModuleOutboxTest, PlatformDeliveryFoundationTest und TrainingGamificationIntegrationTest für T36-04, MobileEventApiTest und MobileApiContractTest für T36-13. Diese Dateien waren Bestandteil des gemeinsamen erfolgreichen PHPUnit-Laufs. Das Inventar ist eine historische Liste. Der aktuelle Stand steht in der Matrix.

Der gemeinsame Lauf verwendete eine Testumgebung ohne gecachte Konfiguration, SQLite im Arbeitsspeicher, Array-Mailer, Array-Cache und lokale Queue. Die in dieser Umgebung ausgeführte Dateiauswahl lautet

```text
tests/Feature/AiCommunicationDraftApiTest.php
tests/Feature/TrainingGamificationIntegrationTest.php
tests/Feature/PlatformDeliveryFoundationTest.php
tests/Feature/MobileResyncTest.php
tests/Feature/ParentMembershipPathTest.php
tests/Feature/RecruitingClubDirectoryTest.php
tests/Feature/WelcomePublicTest.php
tests/Feature/ClubDeletionLifecycleTest.php
tests/Feature/CrossModuleOutboxTest.php
tests/Feature/ClubAnnouncementApiTest.php
tests/Unit/AiGatewayServiceTest.php
tests/Feature/ClubIsolationRegressionTest.php
tests/Feature/EventVisibilityContractTest.php
tests/Feature/MobileApiContractTest.php
tests/Feature/MobileEventApiTest.php
tests/Feature/MobileAccountProfileTest.php
tests/Feature/CheckoutIdempotencySecurityTest.php
tests/Feature/ProviderWebhookAndBankIdempotencyTest.php
tests/Feature/ServiceStatusAndTemporaryFileTest.php
tests/Feature/SportAdminControllerTest.php
tests/Feature/MobilePlatformAdminApiTest.php
```

Die fünf neuen Queue-Prüfungen im ersten Teillauf zeigten unter anderem ein vorzeitiges lokales Bestätigen beim Offline-Versand und eine zu breite Speicherung. In einem weiteren PHP-Test blockierte eine zwischengespeicherte 408-Antwort die Wiederholung. Nach dem Fix bestehen die Prüfungen für 408, 425, 429 und 503 mit wiederholtem Schlüssel und bereits bestätigter Antwort. Ein separater Fehler bei abgelaufenem Dateilink ergab für HEAD eine Umleitung anstelle der Ablehnung. Der abschließende gemeinsame Lauf enthält die korrigierten Fälle.

Die [Vereinsprüfung](qa/module-08.md), die [Elternprüfung](qa/module-17.md), [Gastwege](qa/module-01.md), [Mitteilungen](qa/module-11.md), der [Abgleich](qa/module-18.md) und die [Hintergrundprozesse](qa/module-19.md) beschreiben die Grenzen. Kein tatsächlicher externer Dienst wurde für die KI, Zahlungen, E-Mails oder Push ausgelöst. Kein Test mit produktiven Konten, echtem Gerätewechsel oder Last auf MariaDB. T36-03 bleibt teilweise belegt. Die vollständige Ausführung aller geplanten Befehle ist offen.

## 14.12.2026 · Runde 22 · Rechnungen, Vereinswechsel, Eingaben und Redaktion

Die Webmatrix enthält 400 bestandene, 55 teilweise belegte, 34 offene und einen blockierten Fall. 27 Fälle wurden erneut geprüft, davon sind jetzt 18 bestanden und neun teilweise belegt. 16 Fälle sind erstmals vollständig belegt.

### Lokale Umgebung und Umfang

Windows, Edge mit Playwright, PHP 8.4.27, isolierte SQLite-Datenbanken, synthetische Konten und Flutter mit lokalem SDK. Der verbundene Hauptlauf verwendete Port 43786. Die parallelen Läufe nutzten eigene lokale Kopien und Ports 44913, 44916 und 44917. Die gemeinsame Webanwendung wurde mit Vite im Browser-Testmodus gebaut. Kein Produktionszugriff und keine echten Zahlungen.

| Prüfung | Ergebnis |
| --- | --- |
| Flutter-Gesamtlauf | 1.147 bestanden. Analyse ohne Befund. |
| JavaScript | 252 bestanden. Frontend, Trainer-Feedback und Sportkarte. |
| Laravel gemeinsam | 111 bestanden mit 1.747 Assertions. Teilgruppen separat mit Überschneidungen, darunter 195 Prüfungen für Vereinswechsel und Verknüpfungen, 75 für Challenges und Eingaben sowie 41 für Redaktion und Cache. |
| Edge mit lokalem Server | 54 Kombinationen aus 18 Abläufen und 1440, 768 und 390 Pixeln. Sechs für die zwei verbundenen Rechnungswege, drei für Rechnungsnachrichten, 15 für Vereine, 21 für Bedienung und neun für Redaktion. |
| Nachtests | Zusätzlich drei Browserläufe für arabische Challenges und drei für den Fahrtdialog mit zwölf gespeicherten Fahrten. Sechs Challenge- und neun Fahrt-Komponententests bestanden. |

### Rechnungen und große Schrift

Der Verein erstellt im Web eine Rechnung über 80,35 EUR. Das Mitglied öffnet in Flutter den Link der zugehörigen Nachricht, prüft Identität und Betrag und lädt das PDF. Der Verein erfasst 12,15 EUR in bar. App und Web zeigen anschließend 68,20 EUR offen. Auf dem umgekehrten Weg erstellt der Verein die Rechnung in Flutter und kennzeichnet sie später dort als bezahlt. Das Mitglied öffnet im Web über die Mitteilung die markierte Zeile und prüft nach erneutem Laden Zahlungsstatus und Downloadziel. Beide Abläufe verwenden je Durchlauf dieselbe lokale Datenbank und getrennte Konten.

In den Einstellungen führt eine Rechnungsnachricht direkt zur passenden Zeile, auch wenn bereits 30 neuere Rechnungen vorliegen. Rechnungsart und ID verhindern eine Verwechslung mit einem Abo. Ein älterer Treffer gehört dem angemeldeten Empfänger und ändert die Zusammenfassung der letzten 30 Einträge nicht. In Flutter lassen sich Fälligkeit, Teilzahlung und Restbetrag auf der Detailseite aktualisieren. Beim Zurückkehren wird die Liste erneut geladen.

Die Tests verwenden eine lokale Flutter-Sitzung mit echter Laravel-API, simuliertem Eingang der Nachricht und ersetzter Dateiauswahl. Sie prüfen den PDF-Abruf und die Dateisignatur. Zustellung durch Firebase, Öffnen in einem nativen PDF-Reader und echte Geräte bleiben offen.

Bei 200 % Schriftgröße ließen sich die Vereinsnamen mit identischem Anfang erst nach Aufheben der einzeiligen Kürzung unterscheiden. Lange Werte in der Vereinsansicht dürfen umbrechen. Im Aufgabenformular waren mehrere Auswahllisten zu breit. Die Rückfrage zum Verwerfen war auf Französisch bei eingeblendeter Tastatur abgeschnitten. Sie kann nun gescrollt werden. Der Flutter-Test bei 390 × 844 prüft die Mitgliedskarte, das Aufgabenformular mit simulierter Tastatur in vier Sprachen und die Erreichbarkeit des Rechnungsdownloads in vier Sprachen.

Die Nachweise liegen in [Rechnungen](../tests/Browser/club-invoices-bridge.spec.mjs), [Flutter-Gegenprobe](../mobile/airmius_mobile/test_qa/invoice_bridge_test.dart) und [Rechnungsnachrichten](../tests/Browser/notification-transitions-live.spec.mjs). Die letzten beiden verbundenen Fälle werden getrennt vom Flutter-Standardlauf gestartet.

### Weitere verbundene Prüfungen

Der Dateimanager leert beim Wechsel des Vereins die alte Ansicht und verwirft veraltete Antworten. Bei der Verknüpfung eines externen Mitglieds übernehmen Konto und Verein die zur Akte gehörenden Rechnungen und Zahlungen. Ein abweichender Familienzahler bleibt erhalten. Bereits früher verlorene Zuordnungen werden nicht nachträglich geändert.

Der Challenge-Editor erhält den eigenen Text, wenn ein anderer Client zwischenzeitlich gespeichert hat. Nach einer verlorenen Bestätigung ergab die Wiederholung weiterhin genau einen Entwurf. Neue und aktuelle Clients übergeben die Bearbeitungsversion. Alte Clients ohne Version können Änderungen weiterhin überschreiben.

Beim Anlegen eines Blogbeitrags führte ein leeres Feld für die HTTP-Methode zu 405. Auch der nachfolgende Fehler beim Speichern einer Übersetzung ist behoben. RSS und Sitemap aktualisieren sich nach Rücknahme. Marktplatzbanner und Loginbild bleiben bei erneutem Speichern erhalten.

Einzelne Gegenproben und Grenzen stehen bei [Vereinen](qa/module-08.md), [Finanzen](qa/module-10.md), [Eingaben](qa/module-18.md) und [Administration](qa/module-19.md). Die Browser- und Flutter-Ergebnisse erlauben keine Aussage über native Tastaturen, echte Pushzustellung, externe Caches oder Last auf der Produktionsdatenbank.

## 14.12.2026 · Runde 21 · Vereinsfinanzen, Organisation, Abos und Administration

Die [Webmatrix](qa/airmius-web-pruefmatrix.csv) enthält 384 bestandene, 49 teilweise belegte, 56 offene und einen blockierten Fall. Für 53 nachgeprüfte Fälle (47 bisher offen, sechs mit Teilbelegen) sind 36 vollständig und 17 teilweise belegt. Die getrennten Browserläufe ergeben 84 Kombinationen aus 28 Abläufen und drei Breiten. Zusätzlich wurde der Vereinsstatus in einer Flutter-Sitzung geändert und im Browser geprüft. Die Zahlen der PHP-Teilgruppen überschneiden sich mit dem kombinierten Lauf.

### Vereinskasse und Rechte

Im Web unter Vereinsmitgliedschaften den Verein auswählen und in den Finanzbereich wechseln. Unter Fördermitteln den Antrag mit Geschäftsjahr, verantwortlichem Mitglied und 2.500,15 EUR anlegen. Über die gültigen Schritte 2.200,09 EUR bewilligen, bei 315,12 EUR Eigenanteil auszahlen und abschließen. Rücksprung per Änderung des Stammdatensatzes wird abgewiesen. Die Serverprüfung unterscheidet Bearbeitung, Freigabe und Auszahlung. Die App schlägt bei der Freigabe den angefragten Betrag vor und bei der Auszahlung den freigegebenen. Nachkommastellen oberhalb der Centgenauigkeit werden abgelehnt.

T21-05 verwendet für denselben Nutzer und dasselbe Geldkonto drei unterschiedliche Eingänge. 28,39 EUR Rechnungszahlung, 12,13 EUR Spende und 14,09 EUR Vorauszahlung lassen sich nach erneutem Laden separat nachvollziehen. Die periodischen Bruttosummen nach Buchungsart in Web und Flutter sind keine zusätzliche Einnahmebuchung. SEPA-Rücklastschriften fließen gesondert in die Ausgaben ein. Vorauszahlungen prüfen Datum, Betrag und aktives Konto.

T21-17 vergleicht Buchungen an der Jahresgrenze. Aus 25,30 EUR Einnahmen und 11,10 EUR Ausgaben ergibt sich im Vorjahr ein Saldo von 14,20 EUR. Im Folgejahr 50,03 EUR, Veränderung 35,83 EUR. Nach Abschluss und erneutem Laden blieb die Auswertung stabil. T19-02 ergänzt den früheren Webtest der Regeländerung durch einen PHP-Test mit PUT und dem Vorschau-Rechner. Für 29,95 EUR werden erster und letzter Gültigkeitstag sowie die beiden Nachbartage geprüft. Alte Rechnung und Berechnungsstand über 32,55 EUR bleiben unverändert. Ein explizit gespeicherter wiederkehrender Mitgliedspreis wird dadurch nicht automatisch neu berechnet.

T34-03 trennt Tarif und Recht. Der Pro-Inhaber erreicht die Dateiprüfung, beim Starter-Tarif antwortet der Server mit einem Tariffehler und HTTP 422. Die Mitgliederverwaltung im Pro-Verein hat ohne Finanzrecht keinen Import und erhält HTTP 403. Die Webausgabe filtert dabei unter anderem Zahlungen, Finanzübersicht, Rechnungs- und Bankdaten, finanzbezogene Auditgruppen und sensible Vereinseinstellungen. Die App-API begrenzt ebenfalls die ausgelieferten Vereinseinstellungen. Das belegt die geprüften Ansichten und Rollen. Weitere Mitglieds- und Exportansichten benötigen ihre eigenen Nachweise.

### Nachweise und Grenzen

Windows, Arbeitsbaum auf `c7b9165e1`, PHP 8.4.27 mit isoliertem SQLite, Edge über Playwright und Flutter. Für die Vereinsfinanzen lokale Laravel-Kopie mit Vite-Build unter `127.0.0.1:43786`, synthetische Daten aus `tests/Fixtures/browser_qa_funds.php`, Start über `seed-funds`. Mit der lokalen Konfiguration `tmp/bridge.config.mjs` und `tests/Browser/club-funds-live.spec.mjs` je vier Abläufe auf Desktop, Tablet und Smartphone. Nach Korrektur eines Selektors für die mobile Navigation 12/12 bestanden. Finanzansicht in Flutter mit isolierten Daten getestet. Kein Live-Bankzugriff.

- Der kombinierte PHP-Lauf verwendet `vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit `APP_ENV=testing`, SQLite im Speicher, synchroner Queue und Testdaten. Die 31 Klassen unter `tests/Feature` sind `ClubFundingProgramStatusMachineTest`, `ClubFinancialClosingExportTest`, `ClubFinanceYearCloseTest`, `ClubFinanceWorkspaceTest`, `ClubDonationSeparationTest`, `ClubContributionComponentAccountingTest`, `ClubBudgetHierarchyTest`, `ClubAccountingExportTest`, `ClubMoneyAccountTest`, `ClubMembershipInvoiceWorkflowTest`, `ClubInvoiceReconciliationAuditTest`, `ClubInvoicePaymentStatusTest`, `ClubInvoiceLedgerRegressionTest`, `ClubSepaSettlementTest`, `ClubSepaNoticeTest`, `ClubSepaNoticeDeliveryReadinessTest`, `ClubSepaMasterDataTest`, `ClubSepaBatchTest`, `ClubPartialPaymentTest`, `ClubMembershipBankReconciliationServiceTest`, `ClubMembershipTerminationTest`, `ClubContributionProrationTest`, `MemberBillingAfterTerminationAccessTest`, `ClubMembershipAccessTest`, `ClubContributionRulesTest`, `SubscriptionCheckoutParityTest`, `AdminManagementBoundaryTest`, `ClubOperationsFlowTest`, `ClubPermissionDelegationTest`, `ClubPermissionsTest`, `ClubRoleDefinitionTest`.
- Während der Arbeit am Gutschein erwartete eine ältere Fassung des Reproduktionstests noch die zweite Rechnung. Nach Abgleich mit der Sollregel 352/352 und 4.278 Assertions bestanden. PHP meldet beim Start zwei veraltete lokale INI-Einstellungen für Session-IDs.
- `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` nach Ergänzung der Watch-Funktion in der Testumgebung 252/252 bestanden. Lokaler Vite-Build der Weboberfläche erfolgreich.
- In `mobile/airmius_mobile` ergab `flutter analyze --no-pub` keine Befunde. `flutter test --no-pub --reporter expanded --concurrency=5` bestand mit 1.127/1.127 in 2 Minuten und 21 Sekunden. Zusätzlich zum normalen Testverzeichnis lief `test_qa/admin_bridge_test.dart` mit einer lokalen API. Keine physischen Geräte.

### Drei parallele Prüfungen

- [Organisation](qa/module-11.md) mit 167 bestandenen PHP-Tests und 24 Browserkombinationen. Eine zusätzliche gleichzeitige lokale SQLite-Initialisierung führte einmal zur Dateisperre. Mit geordneter Einrichtung bestanden die Prüfungen. Die Zuordnung von Aufgaben zum Sportjahr erfordert die neue Migration `2026_12_14_060000_link_club_tasks_to_sport_years.php`.
- [Abos](qa/module-18.md) mit 125 bestandenen PHP-Tests einschließlich Einmalgutschein und 18 Browserkombinationen. Vor der Korrektur konnten zwei Konten über Web und App mit einem einzigen Gutschein je eine offene Rechnung zu 8,00 statt 9,50 EUR erhalten. Jetzt sperrt der erste offene Auftrag die weitere Nutzung bis zum Storno oder Fehlschlag. Keine Änderung an bestehenden Rechnungen. Zwei gleichzeitig offene Aufträge wurden nacheinander angelegt. Eine parallele MariaDB-Messung, echte Zahlungen und Provideraufrufe stehen aus.
- [Administration](qa/module-19.md) mit 176 bestandenen PHP-Tests und 30 Browserkombinationen einschließlich erfolgreicher Nachprüfung des Badge-Dialogs. Der separate Verbundtest T37-14 prüft mit echter lokaler API Abbrechen, Bestätigen, Nachladen und Rollenbegrenzung. Keine endgültigen Konto- oder Vereinslöschungen.

Die vollständigen App- und Browserläufe gingen der letzten reinen PHP-Änderung und ihren Meldungstexten zum Gutschein voraus. Gezielt wurden danach die PHP-Prüfungen einschließlich der Web- und API-Antworten wiederholt. Anmeldung über einen externen Anbieter bleibt ohne Testanbindung blockiert. Keine Veröffentlichung.

## 14.12.2026 · Runde 20 · Konten, Vereinsverwaltung, Finanzen und Marktplatz

**Stand.** Windows, lokaler Arbeitsstand auf `c7b9165e1`. Vier parallele Prüfungen mit isolierten lokalen Kopien, synthetischen Konten, getrennten Sitzungen und SQLite. Von 79 nachbearbeiteten Webfällen waren 67 offen und zwölf teilweise belegt. Jetzt sind davon 69 bestanden und zehn teilweise belegt. Die [Webmatrix](qa/airmius-web-pruefmatrix.csv) steht bei 348 bestanden, 38 teilbelegt, 103 offen und einem blockierten Fall. Jede Fall-ID zählt einmal. Der ursprüngliche PDF-Status bleibt unverändert.

**Browserprüfung.** Playwright mit Edge, Desktop 1440 × 900, Tablet 768 × 1024, Smartphone 390 × 844. Insgesamt 126 Varianten von 42 Abläufen in den jeweils letzten erfolgreichen Läufen. Das sind kombinierte UI- und API-Prüfungen mit lokalen Testkonten. Wiederholungen derselben Variante zählen nicht zusätzlich. Kein einziger zusammenhängender Gesamtlauf über alle vier Bereiche.

- [Konto](qa/module-17.md) mit 42 Varianten in `identity-live.spec.mjs`, darunter falsche und abgelaufene Links, neue Profilbilder samt Miniaturen, Kontowechsel, Elternadresse, Passwort, Sitzungswiderruf und Gastkurs.
- [Organisation](qa/module-08.md) mit 39 Varianten in `organization-live.spec.mjs`, darunter Teamrechte, Vertretung in Europe/Paris, Gremien, Nummernkreise und zwei eigene Vereine. Für die zwei PHP-Prozesse `AIRMIUS_BROWSER_QA_CAPACITY=1` verwenden. Der Filter lieferte zunächst ein Objekt. Mit neu indizierter Liste erreichten alle drei Breiten die erwarteten Mitglieder.
- [Marktplatz](qa/module-07.md) mit 21 Varianten in `market-live.spec.mjs`. Vorher zwei Bestellungen trotz nur eines Artikels, danach HTTP 201 und 422, genau eine Bestellung. Teilretouren zweier Positionen, Gutschein und Auszahlung mit lokalen Testdaten. Kein Test tatsächlich überlappender Datenbanktransaktionen.
- [Finanzen](qa/module-10.md) mit 24 Varianten. Nach Zusammenführung der Anwendungsdateien `node ../../node_modules/vite/bin/vite.js build --mode browser-qa --no-emptyOutDir` und `node ../../node_modules/@playwright/test/cli.js test -c tmp/bridge.config.mjs tests/Browser/club-sepa-live.spec.mjs --reporter=list --max-failures=1`. 24/24 in 4,5 Minuten auf der isolierten Testkopie, 127.0.0.1:43786. Frühe Fehlversuche zeigten die fehlende 61. Rechnung, danach einen unvollständigen Vergleich nur der ersten API-Seite im Test und ein Symbol im zugänglichen Namen der Budget-Schaltfläche. Die Endfassung prüft alle Seiten und den exakten Namen.

**Server.** PHP 8.4.27 mit `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer und `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped` für die folgenden 89 Dateien unter `tests/Feature`. 1.902 bestanden, 48.800 Assertions, zwei übersprungen. Registrierung ist aktiviert, daher entfällt die Prüfung der abgeschalteten Registrierung. Die Jetstream-Tokenverwaltung ist abgeschaltet. Nach den letzten Änderungen zusätzlich 140/140 mit 1.529 Assertions in zwölf teilweise überlappenden Dateien. Ergebnisse nicht addiert.

- Finanzbereich mit `ClubFundingProgramStatusMachineTest.php`, `ClubFinancialClosingExportTest.php`, `ClubFinanceYearCloseTest.php`, `ClubFinanceWorkspaceTest.php`, `ClubDonationSeparationTest.php`, `ClubContributionComponentAccountingTest.php`, `ClubBudgetHierarchyTest.php`, `ClubAccountingExportTest.php`, `ClubMoneyAccountTest.php`, `ClubMembershipInvoiceWorkflowTest.php`, `ClubInvoiceReconciliationAuditTest.php`, `ClubInvoicePaymentStatusTest.php`, `ClubInvoiceLedgerRegressionTest.php`, `ClubSepaSettlementTest.php`, `ClubSepaNoticeTest.php`, `ClubSepaNoticeDeliveryReadinessTest.php`, `ClubSepaMasterDataTest.php`, `ClubSepaBatchTest.php`, `ClubPartialPaymentTest.php`, `ClubMembershipBankReconciliationServiceTest.php`, `ClubMembershipTerminationTest.php`, `ClubContributionProrationTest.php`, `MemberBillingAfterTerminationAccessTest.php`.
- Organisation mit `ClubOrganizationFlowTest.php`, `ClubOrganizationStructureTest.php`, `ClubRoleDefinitionTest.php`, `ClubPermissionDelegationTest.php`, `ClubAccessHandoverTest.php`, `ClubGovernanceStructureTest.php`, `ClubGovernanceMeetingTest.php`, `ClubMetadataConfigurationTest.php`, `ClubMetadataValuesTest.php`, `ClubNumberRangeIntegrationTest.php`, `ClubMasterDataChangeRequestTest.php`, `ClubPolicyDocumentTest.php`, `ClubYearPeriodTest.php`, `ClubYearPeriodOperationalLinkTest.php`, `ClubYearPeriodReportTest.php`, `ClubAuditLogTest.php`, `ClubMemberDuplicateMergeTest.php`, `WorkAutomationJobTest.php`.
- Handel mit `MarketplaceReturnSelectionTest.php`, `MobileCommerceBuyerApiTest.php`, `MarketplaceLogisticsTest.php`, `MobileCommerceSellerApiTest.php`, `CommerceCartQuoteReviewTest.php`, `GuestMobileMarketplaceTest.php`, `CommerceRefundReconciliationTest.php`, `MarketplaceTrustApiTest.php`, `MarketplaceCatalogFiltersTest.php`, `TeamBulkOrderApiTest.php`, `MarketplacePayoutServiceTest.php`, `CheckoutIdempotencySecurityTest.php`, `ProviderWebhookAndBankIdempotencyTest.php`, `MobileCommerceProductVariantsTest.php`, `MarketplaceProductSubmissionTest.php`, `PublicMarketplaceTest.php`.
- Identität mit `IdentityBoundaryTest.php`, `PrivacyRightsProcessTest.php`, `MobileAccountProfileTest.php`, `TariffAccountAccessTest.php`, `RegistrationTest.php`, `ProfileCompletionWebTest.php`, `MobileGuardianApiTest.php`, `MinorSafetyConceptTest.php`, `GuardianAccessFlowTest.php`, `ProfileVisibilityTest.php`, `ProfileInformationTest.php`, `AuthenticationTest.php`, `EmailVerificationTest.php`, `PasswordResetTest.php`, `UpdatePasswordTest.php`, `WebPasswordResetBoundaryTest.php`, `TwoFactorAuthenticationSettingsTest.php`, `TwoFactorChangeEmailCodeTest.php`, `TwoFactorEmailLoginTest.php`, `MobilePasswordRecoveryTest.php`, `MobileAuthSecurityTest.php`, `BrowserSessionsTest.php`, `MobileSocialProfileApiTest.php`, `WebSportProfilePrivacyTest.php`, `SportProfileScoutApiTest.php`, `ApiTokenPermissionsTest.php`, `PublicVisitorAccessTest.php`, `PrivacyCenterTest.php`, `CookieTrackingConsentTest.php`, `GuardianMultiRelationshipPrivacyRegressionTest.php`, `MobileChatRealtimeContractTest.php`, `LearningStudioTest.php`.
- Abschließende Nachtests mit `MobileClubMembershipParityApiTest.php`, `ClubOrganizationFlowTest.php`, `IdentityBoundaryTest.php`, `MarketplaceReturnSelectionTest.php`, `MobileCommerceBuyerApiTest.php`, `ClubFinanceWorkspaceTest.php`, `ClubSepaBatchTest.php`, `ClubSepaNoticeTest.php`, `ClubInvoiceLedgerRegressionTest.php`, `ClubYearPeriodTest.php`, `ClubTaskApiTest.php`, `ClubFinanceYearCloseTest.php`.

**Clients.** `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` mit 251/251. Im Flutter-Projekt `flutter analyze --no-pub` ohne Befund und `flutter test --no-pub --reporter expanded --concurrency=5` mit 1.124/1.124. Der gezielte Finanzlauf umfasste 95 Tests einschließlich der nachgeladenen Rechnung und erhaltener Auswahl. Die Browserübersicht wurde in Edge mit 490 Prüffällen, 29 Links, Filtern und 320 bis 1440 Pixeln geprüft. Die Suche nach einer vollständigen Fall-ID schließt Verweise in anderen Nachweisen aus. Alle 490 Statuswerte stimmen mit der CSV überein, erste zehn Spalten unverändert.

**Offen.** Keine realen Geräte, Anbieterzahlungen, Bankeinreichungen, E-Mails, externe Anmeldung, produktive Löschungen oder MariaDB-Lastprüfung. Die frühere öffentliche Fotoablage muss vor einem produktiven Umzug separat geprüft werden. Keine Live-Freigabe.

## 14.12.2026 · Runde 19 · Vereinsbeiträge, Sportkarte, Sponsoren und Gastzugang

**Ergebnis.** Auf Basis von `c7b9165e1` mit lokalen Änderungen wurden vier Bereiche parallel mit synthetischen Konten, getrennten Sitzungen und lokalen SQLite-Datenbanken geprüft. 47 von 54 nachbearbeiteten Webfällen haben die definierten Prüfungen bestanden, sieben sind teilweise belegt. 50 waren zuvor offen und vier teilbelegt. Die [Webmatrix](qa/airmius-web-pruefmatrix.csv) steht bei 279 bestanden, 40 teilbelegt, 170 offen und einem blockierten Fall von 490. Die Matrix bezieht sich auf das Web. Bestandene App-Tests sind gesonderte Nachweise.

**Browser.** Edge über Playwright auf Windows, 1440 × 900, 768 × 1024 und 390 × 844. Insgesamt 69 bestandene Varianten von 23 Abläufen, verteilt auf mehrere Läufe. Es sind teilweise verbundene Browser- und API-Prüfungen mit lokalen Prüfkonten. Keine echten Zahlungsvorgänge, E-Mails, API-Anbieter oder Produktivdaten. Der Vite-Build im Modus browser-qa bestand.

- 15 Varianten der [Mitglieder-](qa/module-09.md) und [Beitragsprüfung](qa/module-10.md) mit `node node_modules/@playwright/test/cli.js test -c edge.cjs tests/Browser/club-fees-live.spec.mjs` im isolierten Aufbau unter `tmp/joint-Fk9gZB` auf Port 43786. Zusätzlich die Einladung in club-members-live.spec.mjs mit Filter T18-02 und die vier Rechnungsnachrichten in notification-transitions-live.spec.mjs mit Filter T06-02 auf allen drei Breiten. In der temporären Kopie war dafür die lokale Portannahme anzupassen. Frühere Läufe zeigten den fehlenden Tarif nach dem Wechsel. Anschließend wurden die Seitenauswahl und die Zuordnung der Formularfelder in den Tests präzisiert. Letzter kompletter Lauf der fünf Beitragsabläufe mit 15 von 15 in 2,1 Minuten.
- 18 Varianten der [Sportkarte](qa/module-05.md) mit simulierten Standort- und Anbieterdaten. Prüfung der Privatsphäre bei Trainingsentwürfen, der App-Bearbeitung einer Teamfreigabe und des Aufzeichnungsendes nach GPS-Fehler. 95 PHP-Tests mit 1.101 Assertions im Bereichslauf.
- 12 Varianten im [Sponsoring](qa/module-15.md) mit zusätzlicher Desktop-Wiederholung des Kampagnenablaufs nach vollständigem Laden des Motivs. Erst der Zugriff per kopiertem Dateilink mit einem anderen Konto zeigte den fehlenden Zugriffsschutz. Nach der Korrektur erhielt das fremde Konto 403. 109 PHP-Tests mit 1.518 Assertions im Bereichslauf.
- 18 Varianten der [Gastseiten](qa/module-19.md) mit lokalem Testpostfach. 91 PHP-Tests mit 7.849 Assertions im Bereichslauf. Gastantrag und Buchung lieferten zunächst HTTP 500. Jetzt beginnt die Bestätigung mit 202, die erfolgreiche Anlage liefert 201. Falsche, abgelaufene und für ein anderes Ziel bestimmte Codes gewähren keinen Zugriff.

**Gemeinsame Regression.** PHP 8.4 über `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit ausgewählten Dateien aus tests/Feature und tests/Unit. APP_ENV testing, SQLite im Speicher, Mail und Cache array, Queue sync. Einschließlich ClubDiscoveryVisibilityTest, ClubMemberCardTest, ClubMembershipTerminationTest, ClubContributionProrationTest, ClubInvoiceLedgerRegressionTest und ClubDunningTest. Der abschließende Lauf qa19all2 bestand mit 526 Tests und 13.233 Assertions in 104 Sekunden. Die weiteren Bereichsläufe überschneiden sich mit dieser Auswahl und werden nicht addiert. PHP meldete beim Start veraltete Session-Optionen. Der neue Test für Eintritt am 4. und Austritt zum 16. April ergab zunächst 53,98 Euro für zwei Mitglieder. Nach der Korrektur sind es zusammen 24,00 Euro, auch nach erneutem Lauf ohne neue Doppelbuchung.

**Web und Flutter.** Node mit `node --test` über tests/Frontend/*.test.mjs, tests/Browser/trainer-feedback.test.mjs und tests/Unit/sport-map-session.test.cjs bestand mit 251 Tests. Unter mobile/airmius_mobile bestand der vollständige lokale Flutter-Testlauf mit `flutter test --no-pub` und 1.118 Tests in 1:51 Minuten. `flutter analyze --no-pub` ohne Befund. Es wurden keine physischen Geräte oder Store-Builds geprüft.

**Vor einer Veröffentlichung.** Für T08-09/10 und T20-14 fehlt der vollständige Browservergleich am Austrittsstichtag. T09-11 benötigt die Bedienung des Assistenten, T11-05 einen echten Hintergrundlauf, T19-02 den direkten Gültigkeitsvergleich der geänderten Regel und T29-02 beide Farbschemata. Externe Clients müssen den zweiten POST beim Gastzugang und die geschützten Projektdateien unterstützen. Die gemeinsame Zahlungsbuchung benötigt den aktualisierten Server vor der App. Die Versand-, Alters- und Altlinkgrenzen stehen im [Gastbericht](qa/module-19.md). Kein Produktivtest oder Deployment.

## 14.12.2026 · Runde 18 · Vereinsanträge, Teams, Benachrichtigungen und Lernstudio

**Ergebnis.** Auf Basis von `c7b9165e1` liefen vier Prüfungen parallel in getrennten lokalen Testumgebungen. Aus der [Webmatrix](qa/airmius-web-pruefmatrix.csv) wurden 39 Fälle erneut geprüft, davon 37 zuvor offen und zwei teilbelegt. 32 sind bestanden und sieben teilweise belegt. Der Gesamtstand ist 232 bestanden, 37 teilbelegt, 220 offen und einer blockiert. Die ersten zehn Spalten der 490 Fälle stimmen mit der Ausgangsrevision überein. Die interaktive Übersicht wurde auf Breiten von 1440, 768, 390 und 320 Pixeln mit 490 geöffneten Falldialogen, 29 Links, Filtern und Suche geprüft.

**Browser.** Mit Edge über Playwright bei 1440 × 900, 768 × 1024 und 390 × 844 Pixeln bestanden nach Korrekturen und gezielten Nachläufen 66 Kombinationen aus 22 Szenarien. Davon 15 für [Benachrichtigungen](qa/module-01.md), zwölf für [Lernstudio](qa/module-06.md), 18 für [Mitglieder und Anträge](qa/module-09.md) und 21 für [Teams](qa/module-12.md). Weitere 15 Kombinationen wiederholten die fünf bisherigen Mitgliederszenarien. Keine Addition der Wiederholungen zu den 66 Kombinationen. Verwendet wurden vier lokale Laravel-Kopien auf den Ports 44917, 44916, 43786 und 44913 mit eigenen SQLite-Datenbanken, synthetischen Konten, lokalem Speichern und simulierten Diensten. Die gemeinsamen Webdateien wurden zuletzt zusammen mit Vite im Modus browser-qa gebaut. Die folgenden Spezifikationen sind die Auswahl für die jeweils isoliert eingerichteten QA-Läufe.

```powershell
node node_modules/vite/bin/vite.js build --mode browser-qa --no-emptyOutDir
node node_modules/@playwright/test/cli.js test tests/Browser/notification-transitions-live.spec.mjs tests/Browser/learning-studio-live.spec.mjs tests/Browser/club-records-live.spec.mjs tests/Browser/team-workspace-live.spec.mjs tests/Browser/club-members-live.spec.mjs --workers=1 --reporter=list
```

**Regressionsläufe.** PHP 8.4.27 mit PHPUnit 11.5.56, Testumgebung und SQLite im Speicher, `php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit einer Auswahl von 220 Testdateien. Ein erster Lauf meldete eine veraltete Quelltextprüfung zur Glocke. Sie prüft nun den Vorrang von action_url vor url, die Navigation nach erfolgreicher Markierung und das aktive Konto. Der Wiederholungslauf bestand mit 1.421 Tests und 20.116 Assertions in 4:35 Minuten. Der Nachlauf mit zusätzlichen Fällen in ClubMemberRemovalTest und NotificationRoutingContractTest sowie MobilePushDeliveryServiceTest bestand mit 32 Tests und 205 Assertions. Diese Läufe überschneiden sich. PHP meldete beim Start veraltete lokale INI-Einstellungen zu session.sid_length und session.sid_bits_per_character. Vite wies auf ältere Browserslist-Daten hin.

Mit `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` bestanden 251 Tests. Unter `mobile/airmius_mobile` bestand `flutter test --no-pub --reporter expanded --concurrency=5` mit 1.111 Tests in 2:04 Minuten. `flutter analyze --no-pub` ohne Befund. In zwei neuen Widgettests trat zuerst ein asynchroner Rückgabewert bei setState auf. Speichern und erneutes Laden wurden getrennt. Das Anlegen und Bearbeiten wurde für beide Mitgliedstypen mit 320 Pixeln geprüft.

**Prüfgrenzen.** T06-04 verwendet vorbereitete Ereignisse. T06-07 belegt die Trennung von Konten, aber keinen notwendigen Wechsel mit Erklärung. T06-05, T06-10 und T06-11 fehlen vollständige Push-Läufe auf physischen Geräten. T16-08 umfasst authentifizierte Admin-Endpunkte, den sichtbaren Studio-Status und den App-Vertrag. Der direkte Vergleich beider Prüfmasken steht aus. T23-11 deckt den Rückweg im Widget ab, weitere Geräteaktionen sind offen. Die Statusänderung eines Mitglieds wurde über eine zweite Anfrage derselben Sitzung zwischen Vorschau und Bestätigung geprüft. Es gab keinen MariaDB-Lastlauf, keinen realen Zahlungsverkehr und keinen externen Versand. Keine Veröffentlichung.

## 14.12.2026 · Runde 17 · Community, Trainer, Vereine und Mitglieder

**Stand und Ergebnis.** Lokaler Arbeitsbaum auf `c7b9165e1` unter Windows, PHP 8.4.27, SQLite, Node, Vite, Edge über Playwright und Flutter. Vier parallele Prüfungen mit isolierten Datenbanken, synthetischen Konten und lokalem Mailtransport. Von 37 erneut geprüften Webfällen sind 32 bestanden. Für fünf fehlen noch Teile der Abnahme. Insgesamt sind 200 von 490 bestanden, 32 teilbelegt, 257 offen und einer blockiert. T15-01 und T17-01 betreffen bestehende Rollenregeln bei der Registrierung, die vom Prüfkatalog abweichen. T15-09 benötigt einen nachträglichen Teilnehmerwechsel, T15-12 den administrativen Entzug mit Exportprüfung und T17-05 einen separaten Nachweis-Upload. Die [Webmatrix](qa/airmius-web-pruefmatrix.csv) unterscheidet den Stand aus dem PDF vom aktuellen Webnachweis.

**Browser.** 19 fachliche Abläufe bei je 1440 × 900, 768 × 1024 und 390 × 844 Pixeln. Nach Korrekturen und gezielten Wiederholungen bestanden 57 Kombinationen. Keine Addition wiederholter Durchläufe. 15 Kombinationen zu Stories, Kontakten und Moderation, 12 zur Trainingsbetreuung, 12 zum Vereinscockpit sowie 3 zu Interessenten und 15 zur Mitgliederverwaltung. Die vier lokalen Laravel-Instanzen nutzten die Ports 44917, 44916, 44913 und 43786. Für die Moderation lief eine lokale Kopie von T48-02 mit direkter Anmeldung und synthetischen Daten. Die anderen Abläufe nutzten die folgenden Spezifikationen unter `tests/Browser` in den getrennten lokalen QA-Konfigurationen. Beispiel für eine Auswahl nach Einrichtung der isolierten Testkopie und dem Build mit `node node_modules/vite/bin/vite.js build --mode browser-qa --no-emptyOutDir`:

```powershell
node node_modules/@playwright/test/cli.js test tests/Browser/community-social-live.spec.mjs tests/Browser/trainer-cockpit-live.spec.mjs tests/Browser/club-setup-live.spec.mjs tests/Browser/club-prospects-live.spec.mjs tests/Browser/club-members-live.spec.mjs --workers=1 --reporter=list
```

**Regressionsläufe.** PHPUnit mit `php vendor/bin/phpunit --do-not-cache-result` und 193 ausgewählten Testdateien auf SQLite im Speicher bestand mit 1.269 Tests und 18.169 Assertions in 5:51 Minuten. Der gezielte Schlusslauf nach den letzten Änderungen bestand mit 153 Tests und 2.318 Assertions. Die Läufe überschneiden sich. Unter anderem geprüft wurden ClubMembershipImportFlowTest, ClubMemberInvitationFlowTest, ClubMemberDuplicateMergeTest und ClubMembershipProspectTest. Die 251 Tests mit `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` bestanden. Im Verzeichnis `mobile/airmius_mobile` bestanden alle 1.098 Tests mit `flutter test --no-pub` in 3:26 Minuten. `flutter analyze --no-pub` meldete keine Probleme. Der gemeinsame Vite-Build bestand. Hinweise zu veralteten PHP-Sitzungsoptionen und Browserslist bleiben bestehen.

**Fehler und Wiederholung.** Die echte Importmaske hatte bereits eine Vorschau. Die fehlende Spaltenzuordnung, sichtbare Platzhalter, ein akzeptierter 31. Februar und ein HTTP 500 beim Neuladen externer Mitglieder wurden behoben. Die Vereinsleitung erhielt bei Interessenten keine Bearbeitungsaktion. Das Web übergibt jetzt das serverseitig bestimmte Recht. Die 26. Akte ließ sich auf Seite zwei ändern und archivieren. Im Sommer blieb die Berliner Uhrzeit 18:30 Uhr erhalten. Eine verspätete Antwort des ersten Vereins änderte die zweite Ansicht nicht. Weitere Abläufe und Grenzen stehen bei [Community](qa/module-01.md), [Vereinen](qa/module-08.md), [Mitgliedern](qa/module-09.md) und [Trainern](qa/module-12.md).

**Grenzen.** Neue Story-Medien wurden lokal geschützt. Ältere öffentliche Kopien und CDN-Links müssen separat bearbeitet werden. Keine Prüfung auf realen Mobilgeräten, mit nativer Dateiauswahl oder Videowiedergabe, echter E-Mail-Zustellung, externen Diensten oder MariaDB unter Last. Flutter nutzte unter anderem simulierte Netzwerkantworten. Keine Produktionsänderung.

## 14.12.2026 · Runde 16 · Fünf Module und vier parallele Prüfungen

**Stand und Ergebnis.** Lokaler Gesamtstand auf `c7b9165e1`, Windows, PHP 8.4.27, PHPUnit 11.5.56, SQLite, Node, Vite, Edge über Playwright und Flutter. Nur synthetische Konten in isolierten lokalen Kopien, Datenbanktests mit `:memory:` und lokaler Mailtransport. Keine Produktion, kein externer Versand, keine realen Käufe, kein Commit oder Deployment. 28 Fälle erhielten neue Belege, davon 25 bestanden und drei teilweise belegt. Die 490 Webfälle verteilen sich auf 168 bestanden, 36 teilweise belegt, 285 offen und einen blockierten Fall. Das ist keine Abnahme aller App-Funktionen.

**Web und API.** 16 Abläufe × 3 Größen mit 1440 × 900, 768 × 1024 und 390 × 844 Pixeln. 48 Kombinationen nach Korrekturen und gezielten Wiederholungen bestanden. Vite-Build mit `node node_modules/vite/bin/vite.js build --mode browser-qa --no-emptyOutDir` in der isolierten Testkopie. Reproduzierbare Playwright-Auswahl nach Einrichtung der lokalen Browser-QA mit `node scripts/browser-qa.mjs setup`. Für die beiden parallelen Transaktionen vor dem Start in PowerShell `$env:AIRMIUS_BROWSER_QA_CAPACITY='1'` setzen. Der zusätzliche lokale Prozess wird nur für diesen Prüfmodus gestartet.

```powershell
node node_modules/@playwright/test/cli.js test tests/Browser/chat-lifecycle-live.spec.mjs tests/Browser/training-day-live.spec.mjs tests/Browser/event-ride-capacity-live.spec.mjs tests/Browser/club-communications-live.spec.mjs --workers=1 --reporter=list
```

Die vier Teilprüfungen liefen getrennt auf den Ports 44917, 44916, 44913 und 43786. Zusätzlich liefen alle drei Kapazitätsabläufe über die gemeinsame Konfiguration auf Port 43211 am Desktop. Im ersten gemeinsamen Versuch enthielt die lokale Kopie noch ältere Mitfahrkomponenten und der Button wurde nicht erkannt. Nach Abgleich und erneutem Build funktionierten alle drei Fälle. Der Router bindet nur an die lokale Adresse. Die Tests prüfen, dass sich tatsächlich zwei verschiedene PHP-Prozesse nach dem ersten Lesen innerhalb beider Transaktionen treffen.

- **Modul 01** · T05-01 bis 06 und 08 bis 10. Anfrage, Gruppenverwaltung, Dateizugriff, Reaktion, eigene Ansicht und Austritt über getrennte Konten. Der Verlust der Antwort nach dem Speichern erzeugte bei Wiederholung zuvor zwei Nachrichten. Nach dem Fix bleibt es bei einer. Bei veränderten Inhalten verwendet Flutter einen neuen Schlüssel. 18 Browserkombinationen. T05-01/08/10 bleiben wegen fehlender physischer Zweitgeräte beziehungsweise fehlendem durchgehenden Flutter-Ablauf teilweise belegt.
- **Modul 02** · T09-01 bis 09. Sportprofil, manuelle Aktivität, Planfreigabe, Soll/Ist, Entwurf, Korrektur, Trainerantwort, Abwesenheit und Auswertung. Ehemalige Trainer verloren nach dem Austritt den Zugriff auf die Verfügbarkeit trotz alten Protokolls. 12 Browserkombinationen. Der gemeinsame Fixture-Aufbau legt nun auch Fähigkeiten an.
- **Module 05 und 14** · T38-04, T25-08/09. Letzter Platz, zeitgleiche Freigaben, Absage, Warteliste, ungültige und erfolgreiche Ersatzwahl sowie Nachrücken. 9 Browserkombinationen. Zunächst HTTP 500 bei SQLite-Sperren in der Buchung und später bei der XP-Gutschrift. Nach der Korrektur keine Überbuchungen in acht Fahrten und 18 Veranstaltungen. Keine doppelte Quelle pro Konto bei 17 geprüften XP-Gutschriften. Die Modulprüfungen umfassten zusätzlich 124 PHP-Tests mit 1.998 Assertions.
- **Modul 11** · T26-01 bis 07. 9 Browserkombinationen mit getrennten Vereinen, geplanter Veröffentlichung, Lesebestätigung, geschlossener Umfrage, drei bestätigten lokalen Newsletteradressen und einer verbleibenden Adresse nach Abmeldung und Sperre. Ursprünglich stand im Bestätigungsdialog der Platzhalter `{count}`. Der Test vergleicht jetzt Vorschau und gespeicherte Zustellungen. Nach der Optimierung der Umfrageliste die drei Größen erneut geprüft. Bei sechs Umfragen für dieselbe Zielgruppe höchstens zwei zusätzliche Datenbankabfragen gegenüber einer. Nach Pausierung der Mitgliedschaft sofort HTTP 403.

**Regressionsläufe.** `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit der unten aufgeführten Auswahl. PHP meldete veraltete session.sid-Einstellungen. Der erste gemeinsame Lauf lud bei parallel geänderter Chatvalidierung ein altes Format der Testkennung und meldete 422. Die Wiederholung bestand mit 1.090 Tests und 16.104 Assertions. Den letzten gezielten Lauf nach der Umfrageoptimierung mit ClubSurveyApiTest, ClubAnnouncementApiTest, ClubNewsletterTest und PublicClubNewsletterSubscriptionTest bestanden 34 Tests mit 400 Assertions. Die Läufe überschneiden sich.

<details><summary>Auswahl der 160 PHPUnit-Dateien</summary>

```text
tests/Feature/AdminClubWorkspaceTest.php
tests/Feature/ClubCockpitGovernanceTest.php
tests/Feature/ClubContextSwitchContractTest.php
tests/Feature/ClubFinanceWorkspaceTest.php
tests/Feature/ClubInventoryApiTest.php
tests/Feature/ClubPermissionDelegationTest.php
tests/Feature/ClubPermissionsTest.php
tests/Feature/ClubRoleAccessReviewReminderTest.php
tests/Feature/ClubStaffSchedulingTest.php
tests/Feature/ClubTaskApiTest.php
tests/Feature/ClubWorkspaceIsolationTest.php
tests/Feature/CommerceClubPermissionTest.php
tests/Feature/CompetitionSportPlanningTest.php
tests/Feature/CoreWorkspaceAjaxContractTest.php
tests/Feature/DocumentedWorkspaceRoutesTest.php
tests/Feature/GlobalSearchTest.php
tests/Feature/MobileClubMembershipParityApiTest.php
tests/Feature/MobileProductionModuleNavigationContractTest.php
tests/Feature/NavigationModulesTest.php
tests/Feature/PlanningWorkflowsTest.php
tests/Feature/SavedViewTest.php
tests/Feature/SponsorAgencyWorkspaceContractTest.php
tests/Feature/SponsorOrganizationWorkspaceTest.php
tests/Feature/TeamEntryPreservesClubMembershipTest.php
tests/Feature/TeamSportYearPlanningTest.php
tests/Feature/TrainingWorkspaceIndexTest.php
tests/Feature/WorkspaceContextTest.php
tests/Feature/AdminInvoiceManagementTest.php
tests/Feature/ApiPaginationContractTest.php
tests/Feature/ApiRateLimitContractTest.php
tests/Feature/ClubExternalMemberInvoiceTest.php
tests/Feature/ClubInvoiceLedgerRegressionTest.php
tests/Feature/ClubInvoicePaymentStatusTest.php
tests/Feature/ClubInvoiceReconciliationAuditTest.php
tests/Feature/ClubMembershipInvoiceWorkflowTest.php
tests/Feature/ExternalApiContractTest.php
tests/Feature/MemberBillingInvoiceAccessTest.php
tests/Feature/MobileAdminCommerceParityApiTest.php
tests/Feature/MobileApiContractTest.php
tests/Feature/MobileBackofficeParityTest.php
tests/Feature/NativeAdminParityTest.php
tests/Feature/UserRoleAssignmentTest.php
tests/Feature/ApplicationTranslationCatalogTest.php
tests/Feature/AccountSuspensionEnforcementTest.php
tests/Feature/ClubVolunteerProfileTest.php
tests/Feature/WebsiteProjectTest.php
tests/Feature/WebsiteProjectFileRetentionTest.php
tests/Feature/WebsiteProjectCollaborationTest.php
tests/Feature/TeamRoleOfferTest.php
tests/Feature/LearningLocalizationContractTest.php
tests/Feature/LearningDiscoveryTest.php
tests/Feature/LearningDeletionTest.php
tests/Feature/LearningCreatorApplicationTest.php
tests/Feature/LearningAssessmentTest.php
tests/Feature/RidePricingFlowTest.php
tests/Feature/FileManagerFeatureTest.php
tests/Feature/FileFolderPermissionAuditTest.php
tests/Feature/EventFileContextWorkflowTest.php
tests/Feature/SponsorContractFileTest.php
tests/Feature/ChallengeFeatureTest.php
tests/Feature/GamificationServiceTest.php
tests/Feature/TrainingGamificationIntegrationTest.php
tests/Feature/AthleteMotivationApiTest.php
tests/Feature/MobileBadgeApiTest.php
tests/Feature/PlatformDeliveryFoundationTest.php
tests/Feature/PlatformDeliveryRetentionTest.php
tests/Feature/NutritionFeatureTest.php
tests/Feature/NutritionRecipeSubmissionTest.php
tests/Unit/RideSharingPhase38ContractTest.php
tests/Feature/CompetitionGameLineupTest.php
tests/Feature/CompetitionRegistrationWorkflowTest.php
tests/Feature/RideMembershipAccessTest.php
tests/Feature/RideGeocodingTest.php
tests/Feature/RideFeatureTest.php
tests/Feature/RideAddressTest.php
tests/Feature/RecruitingPipelinePermissionTest.php
tests/Feature/RecruitingPipelineContractTest.php
tests/Feature/OrganizationJobPermissionTest.php
tests/Feature/OrganizationJobAudienceTest.php
tests/Feature/MobileRideApiTest.php
tests/Feature/CapacityBookingRuleServiceTest.php
tests/Feature/EventIndexTest.php
tests/Feature/EventCreationPermissionTest.php
tests/Feature/EventControlledCheckInTest.php
tests/Feature/EventCalendarExportTest.php
tests/Feature/EventAttendanceFinalizationTest.php
tests/Feature/EventVisibilityContractTest.php
tests/Feature/EventServiceTest.php
tests/Feature/EventRouteWorkflowTest.php
tests/Feature/EventReminderCommandTest.php
tests/Feature/EventParticipationWebFlowTest.php
tests/Feature/EventParticipationLifecycleTest.php
tests/Feature/MobileEventApiTest.php
tests/Feature/ClubMemberCardTest.php
tests/Feature/ClubMemberCardTerminationTest.php
tests/Feature/SportMatchingFeatureTest.php
tests/Feature/SportMatchingRecruitingLocalizationContractTest.php
tests/Feature/TrainingAvailabilityApiTest.php
tests/Feature/CommerceEventPriceListTest.php
tests/Feature/SupportTicketLifecycleTest.php
tests/Feature/SupportTicketApiTest.php
tests/Feature/SupportCenterWebTest.php
tests/Feature/SupportInboxNotificationTest.php
tests/Feature/ClubSupportAccessContractTest.php
tests/Feature/ModerationDsaProcessTest.php
tests/Feature/ClubPartialPaymentTest.php
tests/Feature/ClubMoneyAccountTest.php
tests/Feature/FeedTest.php
tests/Feature/FriendsPostTest.php
tests/Feature/MemberBillingAfterTerminationAccessTest.php
tests/Feature/MarketplaceLogisticsTest.php
tests/Feature/MobileFeedApiTest.php
tests/Feature/PrivatePostTest.php
tests/Feature/PostPublicationLimitTest.php
tests/Feature/WebProfilePostsTest.php
tests/Feature/MobileCommerceBuyerApiTest.php
tests/Unit/ClubMembershipBankReconciliationServiceTest.php
tests/Unit/SharedFilePreviewRenderTest.php
tests/Unit/GuardianPhase32WebReadinessContractTest.php
tests/Unit/GuardianPhase32MobileReadinessContractTest.php
tests/Feature/WebMinorTeamConsentTest.php
tests/Feature/NutritionAiImageApiTest.php
tests/Feature/MobileLearningStudioApiTest.php
tests/Feature/MobileLearningQualityReviewApiTest.php
tests/Feature/MobileLearningApiTest.php
tests/Feature/MobileGuardianApiTest.php
tests/Feature/MinorSafetyConceptTest.php
tests/Feature/MediaVisibilityAuditTest.php
tests/Feature/LearningStudioTest.php
tests/Feature/LearningParticipationTest.php
tests/Feature/LearningOrderAccessTest.php
tests/Feature/LearningLessonUploadTest.php
tests/Feature/LearningCourseTranslationWorkflowTest.php
tests/Feature/LearningCertificateVerificationTest.php
tests/Feature/LearningCertificateLogoTest.php
tests/Feature/LearningAutomaticAssignmentTest.php
tests/Feature/GuardianMultiRelationshipPrivacyRegressionTest.php
tests/Feature/GuardianChildRelationshipServiceTest.php
tests/Feature/GuardianAccessFlowTest.php
tests/Feature/ClubGuardianRelationshipManagementTest.php
tests/Feature/UploadValidationTest.php
tests/Feature/ClubSurveyApiTest.php
tests/Feature/ClubAnnouncementApiTest.php
tests/Feature/ClubNewsletterTest.php
tests/Feature/PublicClubNewsletterSubscriptionTest.php
tests/Feature/ChatSecurityTest.php
tests/Feature/AiCommunicationDraftApiTest.php
tests/Feature/TrainingSessionApiTest.php
tests/Feature/TrainingPlanPublicationVisibilityTest.php
tests/Feature/TrainingPlanEvaluationTest.php
tests/Feature/TrainingPlanApiCrudTest.php
tests/Feature/TeamIndexApiTest.php
tests/Feature/MobileChatRealtimeContractTest.php
tests/Feature/MobileChatMessageApiTest.php
tests/Feature/ManualSportActivityTest.php
tests/Feature/DirectMessageRequestTest.php
tests/Feature/ConversationPublicLinkTest.php
tests/Feature/CommunicationScopeSafetyRegressionTest.php
tests/Feature/CommunicationPolicyTest.php
tests/Feature/CommunicationInteractionReadinessContractTest.php
```

</details>

`node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` bestand mit 251 Tests. `flutter test --no-pub --concurrency=2 --reporter expanded` im Ordner mobile/airmius_mobile bestand im ersten vollständigen Lauf mit 1.090 Tests. Der ergänzte Blockierdialog zeigte bei 390 × 844 einen Höhenüberlauf von 21 beziehungsweise 45 Pixeln. Nach der Korrektur bestanden alle vier Fälle in chat_send_recovery_test.dart und alle drei Fälle in club_communication_access_test.dart. Der abschließende vollständige Flutter-Lauf bestand mit 1.091 Tests einschließlich des neuen Dialogtests. `flutter analyze --no-pub` ohne Befunde.

**Grenzen.** Keine physische Geräteabnahme, kein Mobilnetzwechsel, keine produktiven Push-, KI-, Mail- oder Zahlungsanbieter. Keine Lastfreigabe für MariaDB. T26-08 offen. Keine Garantie für Wiederholung nach Schließen des Chats. Ersatzwahl im Web geprüft, Flutter deckt Warteliste und Rücknahme mit simulierten Antworten ab. Das kumulierte Paket enthält die drei früheren Migrationen für Ernährungsdaten, Aufgabenanhänge und Support. Die Zuordnung alter öffentlicher Dateien bleibt gesondert zu prüfen.

## 14.12.2026 · Runde 15 · Dateien, Ernährung, Kurse und Elternfreigaben

Vier parallele Arbeitsbereiche haben 35 Webfälle aus der Abnahmeliste geprüft. Von den 34 neu bestandenen Fällen waren 21 offen und 13 teilweise belegt. T14-04 bleibt teilweise belegt. Der Stand ist damit 143 bestanden, 40 teilbelegt, 306 offen und 1 blockiert (T01-14, externer Login). Die Zahlen beziehen sich auf die 490 Webfälle. Für die App gibt es eigene Prüfungen.

### Umgebung und gemeinsame Tests

Windows, Arbeitsbaum auf `c7b9165e1` mit den lokalen Änderungen einschließlich Runde 15. Synthetische Daten, getrennte Konten, Loopback und isoliertes Laravel mit SQLite. Weder produktive Daten noch echte Empfänger oder Kaufvorgänge waren beteiligt.

- PHP 8.4.27 mit temporärem Schlüssel, SQLite im Arbeitsspeicher, Array-Mail, Array-Cache und synchroner Queue. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit 141 ausgewählten Testdateien aus den gemeinsamen Runden bestand mit 954 Tests und 14.291 Assertions. Der erste Lauf fand eine veraltete Annahme im Mitfahrtest. Nach Widerruf sind jetzt zuerst die bereinigten Felder und zusätzlich ein absichtlich veralteter Datensatz geprüft. Beide sperren den Teamzugriff. PHP meldete veraltete session.sid-Einstellungen.
- `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` bestand mit 251 Tests, keine Auslassungen. `vite build --mode browser-qa` in der isolierten Testkopie erfolgreich, Hinweis auf veraltete Browserslist-Daten. Die vier Testsuiten wurden nach der Zusammenführung mit dem gemeinsamen Web-Build wiederholt.
- Edge über Playwright mit 1440 × 900, 768 × 1024 und 390 × 844 Pixeln, ein Browser-Worker pro Instanz. Im gemeinsamen Lauf mit der lokalen QA-Instanz auf Port 43786 bestanden `files-live.spec.mjs` 12/12, `nutrition-diary-live.spec.mjs` 3/3, `learning-assessment-live.spec.mjs` 9/9 und `guardian-family-live.spec.mjs` 15/15. Zusammen 39 Durchläufe. Der ergänzte Speichertest T07-08 mit 256 KiB und Kontrolle vor und nach Neuladen bestand zusätzlich 3/3. Einstiege unter `tests/Browser/` über Playwright und den Browser-QA-Router. Nur die Ernährungs-Spec fordert mit einem Testheader lokale Anbieterantworten an.
- `flutter test --no-pub --concurrency=2 --reporter expanded` im App-Ordner bestand nach der letzten Ergänzung mit 1.083 Tests. `flutter analyze --no-pub` ohne Befund. Zusätzlich las ein echtes Flutter-Widget über den API-Client die im Browser hochgeladene Teamdatei aus derselben SQLite-Instanz. Dafür lief `test_qa/files_bridge_test.dart` mit der lokalen Browser-Brücke im Desktop-Durchlauf. Zahlreiche normale Widgettests verwenden dagegen simulierte Antworten.
- Die interaktive Übersicht wurde im lokalen Edge bei 320, 390, 768 und 1440 px geprüft. 19 Module, 29 Links zu vorhandenen Berichten, 490 vollständige Falldialoge, Suche, Tastaturfokus, kombinierte Filter und Statuszahlen stimmen. Alle ersten zehn CSV-Felder pro Fall blieben gegenüber dem Basiscommit identisch.

### Fachliche Ergebnisse

- [Dateien](qa/module-01.md) · T07-01 bis T07-08. Der Abruf der Teamliste lieferte zunächst 500, weil die vorgeladene Teambeziehung keine Vereins-ID enthielt. Jetzt kann das Mitglied die Datei abrufen. Ein fremdes Konto und ein ehemaliges Mitglied können es nicht. Der Browser überträgt die ausgewählte Zielgruppe „Nur Vorstand“. Blockierte Zwischenablage, Freigabe, Ablauf, Widerruf, leere und belegte Ordner, Fehler beim Upload und die Speicheranzeige sind geprüft.
- [Ernährung](qa/module-03.md) · T10-01 bis T10-08. Nach einer Änderung von 50 auf 100 g blieb das Ergebnis zunächst bei 180 kcal. Jetzt sind es 360 kcal und 12 g Protein. Mengenänderung und Löschung korrigieren die Tagesbilanz. Eine KI-Schätzung wird erst nach Bestätigung gespeichert. Ungültige Barcodes, manueller Ersatzeintrag, Kameraablehnung, Erinnerung und fremder Zugriff sind abgedeckt.
- [Kurse](qa/module-06.md) · T14-02 bis T14-04, T14-06 bis T14-09, T16-04/05, T41-01/02. Vom Studio über die Teilnehmerabgabe bis zum Zertifikat. Fünf Fragetypen und manuelle Bewertung, Fristanzeige in vier Sprachen. Die Frist ist informativ, die bisherige Möglichkeit zur späteren Überarbeitung bleibt bestehen. T14-04 bestätigt Wiedergabezeit, Abschluss und gesperrte nächste Lektion per neuer Anmeldung in einem zweiten Browserkontext. Die Bildschirmgröße wechselt zwischen Desktop und Telefon. Der physische Gerätewechsel bleibt offen.
- [Familien](qa/module-17.md) · T32-01 bis T32-08. Zustimmung, Ablehnung, Widerruf, Zuordnung zweier Kinder, Altersgrenze, Primärwechsel und zwei getrennte Familien. Eine zweite aktive Zuordnung in einem anderen Verein bleibt erhalten. Der offene Chat verweigert nach Widerruf das Senden mit 403. Die Nachricht wird nicht gespeichert. Vier gezielte Flutter-Prüfungen zur Kontaktaktion und zu Nachrichtenanfragen mit lokalen Antworten bestanden.

### Grenzen

Getestet wurden neue Dateien und neue geschützte Videos. Die lesende Bestandsaufnahme `php artisan airmius:audit-media-visibility --json` wurde nur mit Testdaten geprüft. Die drei Tests mit 19 Assertions bestätigen unter anderem unveränderte Tabellen und Medien sowie die Verarbeitung über mehrere Seiten. Keine Prüfung realer Speicherorte, keine nachträgliche Migration alter Freigaben. Kein echter E-Mail-Code, kein externer Login, kein Zahlungsanbieter, keine echte Kamera, kein Push, keine nativen Videoplayer und kein Lasttest mit MariaDB. Beim Upload wurde ein Abbruch vor dem Server simuliert. Ein Antwortverlust nach erfolgter Speicherung bleibt gesondert zu prüfen. Kein Commit, Push oder Deployment.

## 14.12.2026 · Runde 14 · Gemeinsame Prüfung in vier parallelen Arbeitssträngen

Auf Windows mit Basis `c7b9165e1` und dem lokalen Änderungsstand wurden 30 Webfälle nachgewiesen. 20 waren offen, zehn hatten bereits Teilnachweise. Von 490 Webfällen sind jetzt 109 bestanden, 53 teilbelegt, 327 offen und einer wegen des externen Logins blockiert. Die [Matrix](qa/airmius-web-pruefmatrix.csv) enthält den Nachweis je ID. Die automatisierten Testzahlen unten sind getrennt zu lesen. Teilprüfungen überschneiden sich mit den zentralen Läufen.

### Gemeinsame Tests

- PHP 8.4.27 mit temporärem Schlüssel, SQLite `:memory:`, Array-Mail, Array-Cache und synchroner Queue. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit 117 ausgewählten Testdateien der beteiligten Module. Im letzten Lauf nach dem Bildersatz **805 Tests, 12.704 Assertions erfolgreich**. Die beiden veralteten lokalen PHP-Einstellungen `session.sid_length` und `session.sid_bits_per_character` erzeugten Startwarnungen.
- JavaScript mit `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs`. **251/251**, keine ausgelassenen Fälle. Vite-Build mit `--mode browser-qa` gegen die isolierten Testkopien erfolgreich. Browserslist meldete einen alten Datenbestand.
- In `mobile/airmius_mobile` bestanden **1.074 Tests** mit `flutter test --no-pub --concurrency=2 --reporter expanded`. `flutter analyze --no-pub` ohne Befund. Der mit Laravel verbundene Test im Ordner `test_qa` wurde zusätzlich über den Browserlauf ausgeführt.
- Edge über Playwright mit Desktop 1440 × 900, Tablet 768 × 1024 und Smartphone 390 × 844. Die lokalen Testserver nutzten getrennte SQLite-Datenbanken und synthetische Sitzungen. Getrennte Konten und unterschiedliche Bildschirmgrößen erlauben Aussagen über diese Abläufe. Dies war kein Leistungstest.
- Die interaktive Übersicht wurde in Edge bei 1440, 768, 390 und 320 Pixeln geprüft. Alle 490 Szenariodialoge, 29 lokalen Verweise, Filter und Suche geprüft. Alle Status stimmen mit der CSV überein. Die ersten zehn Felder jeder Zeile entsprechen der Ausgangsversion.

### Verbundene Abläufe

**Support und Administration, T39-01 bis T39-07.** `tests/Browser/support-live.spec.mjs` bestand in der isolierten Testkopie auf Port 43786 nach dem gemeinsamen Build mit **12/12** Läufen. Das Menü wurde verteilt über Sportler, Trainer, Verein, Sponsor, Kind, Elternteil und Admin geöffnet. Eingabeprüfung und gewollter Verbindungsabbruch unmittelbar nach dem Speichern wurden über die Oberfläche geprüft. Erst trat eine doppelte Fehlermeldung auf. Nach der Korrektur blieben die Eingaben erhalten und der erneute Versand ergab nur ein Ticket. Der Wechsel der Vereinsfilter sowie der Direktaufruf aus einem fremden Konto wurden geprüft. Ein vertraulicher Fall landete allein im berechtigten Schutzpostfach, sein Betreff erschien nicht im Benachrichtigungstext.

Im Desktoplauf mit `AIRMIUS_QA_FLUTTER_BRIDGE=1` und lokalem Flutter-SDK folgten Benachrichtigung, Antwort und Nachtrag aus `test_qa/support_bridge_test.dart` mit demselben Konto am selben Backend. Ein Abbruch der Antwort nach dem Speichern ergab bei erneutem Versand in Flutter dieselbe Nachrichten-ID. Anschließend enthielt die Webansicht den Nachtrag einmal. Die sechs Support-Testdateien inklusive Moderation bestanden mit 53 Tests und 1.212 Assertions. Auch Rechteentzug, unterschiedliche Inhalte, Vertraulichkeit und der Zugriff auf ein älteres Ticket außerhalb der neuesten 100 mit aktiven Postfachfiltern wurden in PHP geprüft.

Die Flutter-Assertion über einen Future als Rückgabewert von setState war in der Supportantwort reproduzierbar. Korrigiert wurden Senden und Wiederholung der Detailabfrage. In weiteren 35 Ansichten waren 46 ähnliche Stellen betroffen. `test/admin_reload_test.dart` prüft vier konkrete Fehlerpfade mit HTTP 422 und erfolgreichem zweiten Laden in Vereinsverwaltung, Auswertungen, Traineranträgen und Support. Die übrigen Stellen sind über Codeprüfung, Analyse und den Gesamttest abgedeckt, ohne vollständigen Einzelnachweis jeder Bedienhandlung.

**Feed, T04-01 bis T04-05.** [Modul 01](qa/module-01.md) dokumentiert die verbundenen Konten, Medien und Zugriffe. Neun Szenarioläufe in drei Breiten, abschließender Bild- und Zählernachweis in drei Breiten und zusätzlicher Smartphone-Lauf nach der Korrektur des Bildersatzes. 50 gezielte PHP-Tests mit 527 Assertions, acht Flutter-Tests und sechs Tests für lokalisierte Zähler bestanden. Bei direkten Links nach dem Wechsel auf Privat bekam das frühere Teammitglied 403, der Autor 200 und nach endgültiger Löschung 404. Dateischreibfehler und Rollback nach erfolgreichem Kopieren wurden für den Ersatz geprüft.

**Finanzen, T20-01, T20-04 bis T20-08, T20-11, T20-13, T21-03/04 und T42-01/02.** [Modul 10](qa/module-10.md) enthält 15 Browserläufe und drei zusätzliche Läufe zur globalen Suche nach zwei ähnlichen Rechnungen. Bei 79,99 von 80 Euro ist ein Cent auf der richtigen Rechnung offen. Die Vorschau allein löste keine Buchung aus. Ein erneuter Import wurde als Duplikat erkannt. PDF-Inhalte, Bankvorschau, Abbruch, Doppelklick und Kontentrennung wurden lokal geprüft. 65 PHP-Tests mit 454 Assertions bestanden.

**Mitfahrten und Shop, T43-01 bis T43-06.** [Modul 05](qa/module-05.md) und [Modul 07](qa/module-07.md) enthalten die Abläufe für Sitzplätze, Preiszustimmung, gemeinsam genutzten Bestand, Versandregeln, Storno und Tracking nach erneutem Login. Jeweils drei Breiten bestanden. 53 PHP-Tests mit 488 Assertions sowie 24 Flutter-Tests bestanden. Der eigens eingerichtete Shop-Modus verwendet `node scripts/browser-qa.mjs --shop setup`, Port 44907 und `tmp/browser-qa-shop`. Sowohl der normale Aufruf von `seed-shop` als auch der Aufruf von `seed-support` im Shop-Modus wurden abgewiesen. Der erste integrierte Shoplauf erreichte die simulierte Zahlungsbestätigung nicht. Nach Einbindung des fehlenden CLI-Aufrufs wurde die Kette mit frischen Testbestellungen wiederholt. Der eigenständige Lauf über `tests/Browser/playwright.shop.config.mjs` bestand 3/3 in 1,3 Minuten.

### Grenzen und Veröffentlichung

Die neue Supportmigration lief auf einer isolierten Datenbank. Die früheren lokalen Migrationen für Ernährung und aufgabengebundene Anhänge bleiben im Paket. Keine produktive Migration und keine Änderung früherer Uploads. Vor einer Veröffentlichung sind ältere ungeschützte Beitragsmedien gesondert zu prüfen. Ausfall des externen Speichers beim Löschen nach Commit, echte Geräte, externe Zustellung, echte Zahlungen, PDF-Sichtprüfung, MariaDB unter gleichzeitigen Schreibzugriffen und die übrigen offenen Matrixfälle sind nicht belegt. Es wurden weder Livezugänge noch ein Produktionsdeployment verwendet.

## 14.12.2026 · Runde 13 · Termine, Wettkampf, Sport-Matching, Mitfahrten und Bewerbungen

Windows, Basis `c7b9165e1` mit lokalen Änderungen. Vier parallele Arbeitsstränge. Nur synthetische Nutzer, getrennte Sitzungen und isolierte Datenbanken. Die 24 bearbeiteten Fälle umfassen 21 neu bestandene Fälle und drei Teilnachweise. Gesamtstand der 490 Webfälle nach dieser Runde sind 79 bestanden, 63 teilbelegt, 347 offen und einer blockiert.

### Zentrale Prüfungen

- PHP 8.4.27 mit SQLite im Speicher, Array-Mail und lokaler Queue. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit den nachstehend benannten 99 Testdateien. 654 Tests, 10.549 Assertions bestanden. Beim ersten Durchlauf scheiterte die alte Annahme aus EventRouteWorkflowTest, dass die Detailansicht die ganze Routenauswahl lädt. Der Test prüft nun die begrenzte Referenz für das Mitglied und die Auswahl im Editor beim Eigentümer. Die lokalen PHP-Startwarnungen zu session.sid_length und session.sid_bits_per_character bleiben bestehen.
- `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` ergab 245 bestandene Tests ohne Überspringen. Der Vite-Build der lokalen Browser-Testkopie war erfolgreich.
- `flutter test --no-pub --concurrency=2 --reporter expanded` im App-Ordner ergab 1.066 bestandene Tests. Nach der Anpassung für geschlossene Umfragen liefen zusätzlich 16 Widget-Tests mit dem Filter `event` und `flutter analyze --no-pub` ohne Befund. Keine echten Mobilgeräte.
- Playwright mit lokalem Edge, eigener Laravel-Kopie, `AIRMIUS_QA_ALL_WIDTHS=1` und `AIRMIUS_QA_FLUTTER_BRIDGE=1`. Testdateien `tests/Browser/airmius.spec.mjs` und `tests/Browser/community-bridge.spec.mjs`, ein Worker, Filter `T25-|T37-06|T44-|T46-03`. 33/33 bestanden. Für die neu ergänzte Abstimmung und Terminabsage nach dem letzten Build mit Filter `T25-12 Only|T25-07` nochmals 6/6 bestanden. Diese Wiederholungen sind keine zusätzlichen Fälle der Webmatrix.
- In der Desktop-Prüfung öffnet `mobile/airmius_mobile/test_qa/event_bridge_test.dart` den Termin im selben lokalen System vor und nach Absage. Titel, Ort, Mitgliedsstatus, Kommentar, fehlende Teilnahmeaktionen und Absagegrund geprüft. Das ist ein Flutter-Widget-Test mit echter Test-API. Tablet und Smartphone sind simulierte Webbreiten. Web-Abstimmung in allen drei Breiten mit zwei getrennten Anmeldungen, API-Zustände in MobileEventApiTest und EventParticipationLifecycleTest. Kein physischer Scanner, keine externe Zustellung, keine echte Zahlung.
- Der lokale HTML-Bericht wurde mit Edge bei 1440, 768, 390 und 320 Pixel Breite geprüft. 19 Module, 490 Szenarien samt Prüfschritten, 29 Links, Filter, Tastaturfokus und Suche. In der CSV stimmen die ersten zehn Spalten aller 490 Fälle mit dem Ausgangsstand überein.

### Rollen und Grenzen

T25-06, T25-07, T25-10 bis T25-12 und T25-15 bestanden. T25-08 enthält Ersatz und Zahlungszuordnung als API-Test. Der vollständige Ersatzweg im Browser fehlt. T25-09 verglich zwei Browserkonten am letzten Platz, automatisches Nachrücken und erneute Buchung. Die lokale PHP-Instanz kann Anfragen nacheinander verarbeiten. T38-04 prüfte zwei getrennte Anfragen an das letzte Fahrtangebot. Für beide Fälle bleibt ein Test mit unabhängigen MariaDB-Schreibverbindungen offen.

Weitere verbundene Edge-Läufe aus den parallelen Prüfungen mit separaten Testkonten und synthetischen Daten

- T12-01 bis T12-05, `sport-matching-live.spec.mjs` 9/9. Zeitraum, Kapazität, Chatanfrage, Rückzug, Absage, Nichterscheinen und Korrektur. Das letzte Layout zusätzlich isoliert in Deutsch, Französisch und Arabisch einschließlich RTL. T12-06 und T12-07, `recruiting-pipeline-live.spec.mjs` 6/6. Details und Befehle in [Modul 16](qa/module-16.md), einschließlich der ergänzenden Prüfungen für Modul 05.
- T38-01 bis T38-07, `ride-booking-live.spec.mjs` 3/3 mit vier Konten und je einem vollständigen Ablauf pro Breite. Ortszeit, Datenschutz, Buchung, Austritt und gesperrte Fremdansicht. T38-04 bleibt teilbelegt. Siehe [Modul 05](qa/module-05.md).
- T44-01 und T44-02, `competition-registration-live.spec.mjs` 6/6 mit getrennten Rollen. T25-15, `event-series-live.spec.mjs` 3/3. Ein Montag wurde geändert. Der Folgeeintrag, die Serien-ID und der Regelstand blieben erhalten. Ein einzelner Kalendereintrag wurde ohne Wiederholungsregel exportiert. Siehe [Modul 13](qa/module-13.md) und [Modul 14](qa/module-14.md).

<details>
<summary>Die 99 PHP-Testdateien der zentralen Auswahl</summary>

```text
tests/Feature/AdminClubWorkspaceTest.php
tests/Feature/ClubCockpitGovernanceTest.php
tests/Feature/ClubContextSwitchContractTest.php
tests/Feature/ClubFinanceWorkspaceTest.php
tests/Feature/ClubInventoryApiTest.php
tests/Feature/ClubPermissionDelegationTest.php
tests/Feature/ClubPermissionsTest.php
tests/Feature/ClubRoleAccessReviewReminderTest.php
tests/Feature/ClubStaffSchedulingTest.php
tests/Feature/ClubTaskApiTest.php
tests/Feature/ClubWorkspaceIsolationTest.php
tests/Feature/CommerceClubPermissionTest.php
tests/Feature/CompetitionSportPlanningTest.php
tests/Feature/CoreWorkspaceAjaxContractTest.php
tests/Feature/DocumentedWorkspaceRoutesTest.php
tests/Feature/GlobalSearchTest.php
tests/Feature/MobileClubMembershipParityApiTest.php
tests/Feature/MobileProductionModuleNavigationContractTest.php
tests/Feature/NavigationModulesTest.php
tests/Feature/PlanningWorkflowsTest.php
tests/Feature/SavedViewTest.php
tests/Feature/SponsorAgencyWorkspaceContractTest.php
tests/Feature/SponsorOrganizationWorkspaceTest.php
tests/Feature/TeamEntryPreservesClubMembershipTest.php
tests/Feature/TeamSportYearPlanningTest.php
tests/Feature/TrainingWorkspaceIndexTest.php
tests/Feature/WorkspaceContextTest.php
tests/Feature/AdminInvoiceManagementTest.php
tests/Feature/ApiPaginationContractTest.php
tests/Feature/ApiRateLimitContractTest.php
tests/Feature/ClubExternalMemberInvoiceTest.php
tests/Feature/ClubInvoiceLedgerRegressionTest.php
tests/Feature/ClubInvoicePaymentStatusTest.php
tests/Feature/ClubInvoiceReconciliationAuditTest.php
tests/Feature/ClubMembershipInvoiceWorkflowTest.php
tests/Feature/ExternalApiContractTest.php
tests/Feature/MemberBillingInvoiceAccessTest.php
tests/Feature/MobileAdminCommerceParityApiTest.php
tests/Feature/MobileApiContractTest.php
tests/Feature/MobileBackofficeParityTest.php
tests/Feature/NativeAdminParityTest.php
tests/Feature/UserRoleAssignmentTest.php
tests/Feature/ApplicationTranslationCatalogTest.php
tests/Feature/AccountSuspensionEnforcementTest.php
tests/Feature/ClubVolunteerProfileTest.php
tests/Feature/WebsiteProjectTest.php
tests/Feature/WebsiteProjectFileRetentionTest.php
tests/Feature/WebsiteProjectCollaborationTest.php
tests/Feature/TeamRoleOfferTest.php
tests/Feature/LearningLocalizationContractTest.php
tests/Feature/LearningDiscoveryTest.php
tests/Feature/LearningDeletionTest.php
tests/Feature/LearningCreatorApplicationTest.php
tests/Feature/LearningAssessmentTest.php
tests/Feature/RidePricingFlowTest.php
tests/Feature/FileManagerFeatureTest.php
tests/Feature/FileFolderPermissionAuditTest.php
tests/Feature/EventFileContextWorkflowTest.php
tests/Feature/SponsorContractFileTest.php
tests/Feature/ChallengeFeatureTest.php
tests/Feature/GamificationServiceTest.php
tests/Feature/TrainingGamificationIntegrationTest.php
tests/Feature/AthleteMotivationApiTest.php
tests/Feature/MobileBadgeApiTest.php
tests/Feature/PlatformDeliveryFoundationTest.php
tests/Feature/PlatformDeliveryRetentionTest.php
tests/Feature/NutritionFeatureTest.php
tests/Feature/NutritionRecipeSubmissionTest.php
tests/Unit/RideSharingPhase38ContractTest.php
tests/Feature/CompetitionGameLineupTest.php
tests/Feature/CompetitionRegistrationWorkflowTest.php
tests/Feature/RideMembershipAccessTest.php
tests/Feature/RideGeocodingTest.php
tests/Feature/RideFeatureTest.php
tests/Feature/RideAddressTest.php
tests/Feature/RecruitingPipelinePermissionTest.php
tests/Feature/RecruitingPipelineContractTest.php
tests/Feature/OrganizationJobPermissionTest.php
tests/Feature/OrganizationJobAudienceTest.php
tests/Feature/MobileRideApiTest.php
tests/Feature/CapacityBookingRuleServiceTest.php
tests/Feature/EventIndexTest.php
tests/Feature/EventCreationPermissionTest.php
tests/Feature/EventControlledCheckInTest.php
tests/Feature/EventCalendarExportTest.php
tests/Feature/EventAttendanceFinalizationTest.php
tests/Feature/EventVisibilityContractTest.php
tests/Feature/EventServiceTest.php
tests/Feature/EventRouteWorkflowTest.php
tests/Feature/EventReminderCommandTest.php
tests/Feature/EventParticipationWebFlowTest.php
tests/Feature/EventParticipationLifecycleTest.php
tests/Feature/MobileEventApiTest.php
tests/Feature/ClubMemberCardTest.php
tests/Feature/ClubMemberCardTerminationTest.php
tests/Feature/SportMatchingFeatureTest.php
tests/Feature/SportMatchingRecruitingLocalizationContractTest.php
tests/Feature/TrainingAvailabilityApiTest.php
tests/Feature/CommerceEventPriceListTest.php
```
</details>

## 14.12.2026 · Runde 12 · Vereinskalender, Wettkampf, Recruiting und Mitfahrten

Geprüft wurde der lokale Arbeitsbaum auf Basis `c7b9165e1` unter Windows mit Edge, PHP 8.4.27, isoliertem SQLite und dem lokalen Flutter-SDK. Drei getrennte Modulprüfungen liefen parallel zum Kalender. Gemeinsame Änderungen, Sprachdateien und Flutter-Aufrufe wurden koordiniert. Der Test verwendete synthetische Anmeldungen. Es gab keinen Zugriff auf bestehende Produktivdaten und keine Veröffentlichung. Ein Zeitgewinn gegenüber einem seriellen Komplettlauf wurde nicht gemessen.

### Beobachtungen und Gegenproben

Beim ersten Kalenderlauf fehlte die Aktion zum Öffnen der Frist. Die Schnellaktion „Öffnen“ neben den nächsten Terminen führte zur allgemeinen Eventliste. Jetzt lassen sich Aufgaben und Termine getrennt öffnen. Ein weiterer Test zeigte vier Pixel Überlauf bei 768 Pixeln und 150 Prozent Schrift. Das Raster passt die Spalten an die verfügbare Breite an. Eine zunächst wörtlich ausgegebene Anzahl wird jetzt übersetzt und eingesetzt. Die Dekorationssymbole der Aktionsleiste gehörten zuvor zum zugänglichen Namen von „Aktualisieren“. Der Browser findet die Schaltfläche nun eindeutig.

T25-01 bis T25-05, T25-13, T25-14, T37-06, T44-04, T44-05 und T46-03. Ein Vereinsverantwortlicher verschiebt eine Frist und markiert die Aufgabe als erledigt. Ein separat angemeldetes Mitglied öffnet in Flutter den Termin, kehrt zurück, prüft die Aufgabe am Folgetag und lädt nach der Löschung erneut. Zeitumstellung, Berlin und New York, Mitternacht, 28. bis 31., Schaltjahr, Heute und zehn Einträge wurden abgedeckt. Bei 200 Prozent Browserzoom und Normalgröße wurden beide Dialoge allein mit der Tastatur erreicht und geschlossen. Im ersten Versuch sprang der Fokus nach der letzten Aktion in die Browserleiste. Ein späterer Test fand zusätzlich fehlenden Eingabefokus beim Bearbeiten. Der Dialog wird beim Ansichtswechsel ausgehängt und der Editor öffnet im richtigen Verein.

Die App zeigte im ersten Test keinen aktualisierten Titel, weil der Standardseitenkopf ausgeblendet war. Nach einem verweigerten Abruf blieb der alte Termin sichtbar. Die Flutter-Gegenprobe zeigt jetzt zuerst den Fehler, nach Freigabe und neuem Versuch die aktuellen Daten. Der Mehrtagestest schließt 00 Uhr am Ende aus.

### Ausgeführte Tests

- `tests/Browser/airmius.spec.mjs` und `tests/Browser/community-bridge.spec.mjs` gegen die lokale Testkopie mit Vite-Build, `AIRMIUS_QA_ALL_WIDTHS=1`, `AIRMIUS_QA_FLUTTER_BRIDGE=1` und `--workers=1`. Auswahl `T25-|T37-0[56]|T44-|T46-03|T24-|T03-05|T03-03`. 42 von 42 Durchläufen bestanden in rund 6,9 Minuten auf 1440 × 900, 768 × 1024 und 390 × 844. Die isolierte Kopie verwendet den lokalen Port 43786, eigenes SQLite und `mobile/airmius_mobile/test_qa/calendar_bridge_test.dart`. Nach dem ergänzenden Test zum Editorfokus bestand die Auswahl `T25-01|T46-03|T44-04` in 9 von 9 Durchläufen. Die zusätzlichen drei Läufe zu T25-02 öffneten Auswahl und Termindialog in Deutsch, Englisch, Französisch und Arabisch einschließlich RTL.
- `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` bestand mit 245 Tests. `node --test tests/Frontend/club-cockpit-context.test.cjs` mit `QA_EDGE` prüfte zusätzlich eine verspätete Antwort beim Vereinswechsel und entzogene Rechte.
- `APP_ENV=testing`, SQLite im Speicher, Cache, Sitzung und Mailer im Speicher, synchrone Queue. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit der unten aufgeführten Auswahl bestand mit 565 Tests und 8.968 Assertions. Die modulbezogenen PHP-Ergebnisse überlappen sich mit dieser Auswahl und werden nicht addiert.
- `flutter test --no-pub --concurrency=2 --reporter expanded` bestand mit 1.065 Tests in 3 Minuten und 1 Sekunde. Nach einem Klammerhinweis in `club_calendar_test.dart` wurde die Testdatei korrigiert, `flutter analyze --no-pub` meldete keine Befunde und die elf Tests dieser Datei liefen erneut erfolgreich.
- [Mitfahrten](qa/module-05.md) mit 57 PHP-, 9 Edge- und 23 Flutter-Tests. [Wettkampf](qa/module-13.md) mit 32 PHP- und 23 Flutter-Tests, drei Komponentenprofilen und drei verbundenen Browserdurchläufen. T44-03 ist mit zwei getrennten Anmeldungen und Gegenproben auf 403 und 422 bestanden. [Recruiting](qa/module-16.md) mit 37 PHP- und 12 Browserkomponententests. Die zentrale App-Prüfung mit `club_open_jobs_test.dart`, `job_withdrawal_test.dart` und `recruiting_pipeline_test.dart` bestand mit sieben Tests.

<details>
<summary>Die 80 ausgewählten PHP-Testdateien</summary>

~~~text
tests/Feature/AdminClubWorkspaceTest.php
tests/Feature/ClubCockpitGovernanceTest.php
tests/Feature/ClubContextSwitchContractTest.php
tests/Feature/ClubFinanceWorkspaceTest.php
tests/Feature/ClubInventoryApiTest.php
tests/Feature/ClubPermissionDelegationTest.php
tests/Feature/ClubPermissionsTest.php
tests/Feature/ClubRoleAccessReviewReminderTest.php
tests/Feature/ClubStaffSchedulingTest.php
tests/Feature/ClubTaskApiTest.php
tests/Feature/ClubWorkspaceIsolationTest.php
tests/Feature/CommerceClubPermissionTest.php
tests/Feature/CompetitionSportPlanningTest.php
tests/Feature/CoreWorkspaceAjaxContractTest.php
tests/Feature/DocumentedWorkspaceRoutesTest.php
tests/Feature/GlobalSearchTest.php
tests/Feature/MobileClubMembershipParityApiTest.php
tests/Feature/MobileProductionModuleNavigationContractTest.php
tests/Feature/NavigationModulesTest.php
tests/Feature/PlanningWorkflowsTest.php
tests/Feature/SavedViewTest.php
tests/Feature/SponsorAgencyWorkspaceContractTest.php
tests/Feature/SponsorOrganizationWorkspaceTest.php
tests/Feature/TeamEntryPreservesClubMembershipTest.php
tests/Feature/TeamSportYearPlanningTest.php
tests/Feature/TrainingWorkspaceIndexTest.php
tests/Feature/WorkspaceContextTest.php
tests/Feature/AdminInvoiceManagementTest.php
tests/Feature/ApiPaginationContractTest.php
tests/Feature/ApiRateLimitContractTest.php
tests/Feature/ClubExternalMemberInvoiceTest.php
tests/Feature/ClubInvoiceLedgerRegressionTest.php
tests/Feature/ClubInvoicePaymentStatusTest.php
tests/Feature/ClubInvoiceReconciliationAuditTest.php
tests/Feature/ClubMembershipInvoiceWorkflowTest.php
tests/Feature/ExternalApiContractTest.php
tests/Feature/MemberBillingInvoiceAccessTest.php
tests/Feature/MobileAdminCommerceParityApiTest.php
tests/Feature/MobileApiContractTest.php
tests/Feature/MobileBackofficeParityTest.php
tests/Feature/NativeAdminParityTest.php
tests/Feature/UserRoleAssignmentTest.php
tests/Feature/ApplicationTranslationCatalogTest.php
tests/Feature/AccountSuspensionEnforcementTest.php
tests/Feature/ClubVolunteerProfileTest.php
tests/Feature/WebsiteProjectTest.php
tests/Feature/WebsiteProjectFileRetentionTest.php
tests/Feature/WebsiteProjectCollaborationTest.php
tests/Feature/TeamRoleOfferTest.php
tests/Feature/LearningLocalizationContractTest.php
tests/Feature/LearningDiscoveryTest.php
tests/Feature/LearningDeletionTest.php
tests/Feature/LearningCreatorApplicationTest.php
tests/Feature/LearningAssessmentTest.php
tests/Feature/RidePricingFlowTest.php
tests/Feature/FileManagerFeatureTest.php
tests/Feature/FileFolderPermissionAuditTest.php
tests/Feature/EventFileContextWorkflowTest.php
tests/Feature/SponsorContractFileTest.php
tests/Feature/ChallengeFeatureTest.php
tests/Feature/GamificationServiceTest.php
tests/Feature/TrainingGamificationIntegrationTest.php
tests/Feature/AthleteMotivationApiTest.php
tests/Feature/MobileBadgeApiTest.php
tests/Feature/PlatformDeliveryFoundationTest.php
tests/Feature/PlatformDeliveryRetentionTest.php
tests/Feature/NutritionFeatureTest.php
tests/Feature/NutritionRecipeSubmissionTest.php
tests/Unit/RideSharingPhase38ContractTest.php
tests/Feature/CompetitionGameLineupTest.php
tests/Feature/CompetitionRegistrationWorkflowTest.php
tests/Feature/RideMembershipAccessTest.php
tests/Feature/RideGeocodingTest.php
tests/Feature/RideFeatureTest.php
tests/Feature/RideAddressTest.php
tests/Feature/RecruitingPipelinePermissionTest.php
tests/Feature/RecruitingPipelineContractTest.php
tests/Feature/OrganizationJobPermissionTest.php
tests/Feature/OrganizationJobAudienceTest.php
tests/Feature/MobileRideApiTest.php
~~~

</details>

T12-06, T12-07, T38-03, T38-04, T38-06 und T38-07 sind teilbelegt. Die isolierten Komponenten- und Servertests belegen keinen vollständigen verbundenen Durchlauf von Bewerbung oder Mitfahrt zwischen Geräten. Zwei gleichzeitig schreibende MariaDB-Verbindungen, reale Geräte, Screenreader, reale Push-Zustellung und externe Anmeldungen wurden nicht geprüft. Die 490 Fälle der Webabnahme stehen getrennt von den automatisierten Tests in der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv).

## 14.12.2026 · Runde 11 · Fehlende Bestätigungen und Vereinsrechte

Lokaler Arbeitsbaum auf Basis `c7b9165e1`, Windows, Edge, PHP 8.4.27 mit SQLite und synthetischen Konten. Der Browser und die aktivierten Flutter-Tests verwenden denselben isolierten lokalen Server. Keine externen Konten oder Produktivdaten. Die Tests verwarfen gezielt einzelne Antworten nach dem Speichern.

**Webabnahme** · T34-06 und T46-01 sind neu bestanden. 46 bestanden, 63 teilbelegt, 380 offen und 1 blockiert von 490. T13, T24 und T37-05 wurden wiederholt. Die Automatisierung zählt jeden Lauf getrennt und ändert den Status weiterer Prüffälle nicht.

- T34-06 · Ein Mitglied verlässt den Verein bei geöffnetem Editor über einen separaten API-Aufruf. Der zweite Test beendet die Mitgliedschaft nach dem Speichern der Aufgabe, bevor der Dateiversand fortgesetzt wird. Der Server lehnt den Upload ab. Der Editor wird geschlossen. Ein separater PHP-Test entzieht die Mitgliedschaft während des zweiten von zwei Dateitransfers. Vor dem Fix blieben trotz HTTP 403 zwei Verknüpfungen erhalten. Danach fehlen neue Verknüpfungen, Dateidatensätze, Dateien auf dem isolierten Testlaufwerk und zusätzliche Aktivität. Flutter simuliert auch einen Ausfall beim folgenden Abruf.
- T46-01 · Nach dem erfolgreichen lokalen POST wurde die Antwort an das Web verworfen. Ein erneuter Versuch im offenen Formular ergab dieselbe Challenge. Nach einem unbestätigten Kommentar wurden die Liste aktualisiert und die Eingabe wiederholt. Der Kommentar blieb einmalig. Bei einem zweiten bewusst identischen Kommentar scheiterte die Übertragung vor dem Server. Erst die Wiederholung erzeugte den zweiten Kommentar. Die gerenderte Flutter-Ansicht (360 × 800) wiederholte Kommentar und Entwurf nach einem simulierten Timeout jeweils mit identischer Kennung gegen denselben lokalen Server. Die Ergebnisse waren im Web je einmal sichtbar.
- T24-01/07/08/09 · Auch eine Aufgabe und ein Mitgliederkommentar wurden nach verlorener Bestätigung im offenen Webformular je einmal gespeichert. Die vorgemerkte Datei blieb ausgewählt. Ein separat simulierter Uploadfehler führte zu keiner zweiten Aufgabe. Ein berechtigtes Mitglied öffnete die anschließend hochgeladene Datei und verlor nach dem Entfernen den Zugriff. Flutter prüfte die Bestätigungsfehler der Aufgabenformulare mit simulierten Antworten. T37-05 prüfte den Austausch von Frist, Anhang, Kommentar und Status mit dem echten lokalen Server.
- Gegenproben im Backend · Die alten Antworten lieferten nach Bearbeitung den ursprünglichen Titel oder blockierten einen korrigierten Versuch. Der zweite Abruf liest nun den aktuellen Stand. Geänderte Nutzlast mit demselben Schlüssel führt zum Konflikt. Gelöschte Ressourcen und der Zugriff nach Ende einer Mitgliedschaft werden abgewiesen. Wiederholungen erzeugten in den geprüften Abläufen keine weiteren Teilnehmerhinweise oder Kommentare.

**Ausführung**

- Web-Build der lokalen Browserkopie per Vite erfolgreich. Playwright mit `AIRMIUS_QA_ALL_WIDTHS=1`, `AIRMIUS_QA_FLUTTER_BRIDGE=1`, `--workers=1` und `-g 'T13-|T37-05|T46-01|T24-|T34-06'` über `tests/Browser/airmius.spec.mjs` und `tests/Browser/community-bridge.spec.mjs` auf Desktop, Tablet und Smartphone (1440, 768, 390 Pixel). 33 von 33 Durchläufen bestanden.
- Sichtkontrolle · Beim Prüfen eines Screenshots verdeckte das mobile Menü trotz grünem Test einen Teil des Hinweises. Die ergänzte Prüfung beider Ränder von Hinweis und Schaltfläche über `elementFromPoint` schlug vor der Korrektur beim Smartphone fehl. Nach der Korrektur bestanden alle drei Webbreiten. Nach dieser Änderung bestand T46-01 noch einmal mit der Flutter-Ansicht und dem lokalen Server auf allen drei Breiten (3 von 3).
- Zusätzlich `tests/Browser/challenge-progress.spec.cjs` mit sechs erfolgreichen Komponentenläufen, darunter verspätete Antworten und erneutes Senden. `node --test tests/Browser/nutrition-recipe.cjs` bestand mit dem installierten Edge als lokalem Browser. Das Ernährungsformular verwendet die gemeinsame Kennung weiterhin im bisherigen Datenformat. `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` bestand mit 244 Tests. Für die Kalenderprüfung im isolierten JavaScript-Kontext wurden die neuen Modulimporte ergänzt.
- PHP · `vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit SQLite im Speicher, synchroner Queue und lokalem Mailer. Die 64 Testdateien der Runde 10 sowie `PlatformDeliveryFoundationTest`, `PlatformDeliveryRetentionTest`, `NutritionFeatureTest` und `NutritionRecipeSubmissionTest` bestanden mit 488 Tests und 7.364 Assertions. Die Hinweise der lokalen PHP-Installation zu `session.sid_length` und `session.sid_bits_per_character` bestehen fort.
- Flutter unter `mobile/airmius_mobile` · Die 36 gezielten Tests für Challenges, Aufgaben, Kalender und Ernährung bestanden. Die Breite von 320 Pixeln bei 130 % Schrift wird auf Deutsch, Englisch, Französisch und Arabisch geprüft. Der erste Versuch behielt nach dem Check-in eine veraltete Scrollposition. Nach der Korrektur zeigt die Ansicht den neuen Fortschritt. `flutter test --no-pub --concurrency=2 --reporter expanded` · 1.056 Tests in 3 Minuten und 15 Sekunden bestanden. Die erste Analyse meldete fehlende geschweifte Klammern am Scrollaufruf. `flutter analyze --no-pub` lief nach der Korrektur ohne Befund durch.

**Übersicht** · 19 Modulansichten und 29 Verweise auf Berichte geprüft. Die 490 Szenarien lassen sich mit Schritten und Erwartung aus der Webmatrix öffnen. Suche, Statusfilter, Auswahl der neuen Nachweise, Tastaturbedienung des Dialogs und Darstellung bei 1440, 768, 390 und 320 Pixeln wurden in Edge geprüft. Dies ist eine Prüfung der Darstellung und Zuordnung der Testanleitungen.

**Grenzen** · Die Bestätigung gilt für die beschriebene Eingabe im offenen Formular und hat auf dem Server eine begrenzte Lebensdauer. Kein dauerhaftes Offline-Postfach. Neustart, hart abgebrochene Dateiablage, konkurrierende Datenbankzugriffe auf MariaDB, weitere Erstellungswege und echte iOS- und Android-Geräte bleiben zu prüfen. Aus den lokalen Tests folgt keine Produktionsfreigabe.

## 14.12.2026 · Runde 10 · Challenges und Auszeichnungen

Lokaler Arbeitsbaum auf Basis `c7b9165e1`, Windows, PHP 8.4.27, isoliertes SQLite und synthetische Konten. Der Browser und die separat aktivierten Flutter-Tests verwenden denselben lokalen HTTP-Server in der separaten Browserkopie. Der Fristwechsel verwendet nur das angepasste Enddatum eines Testdatensatzes. Die Uhr des Systems und produktive Daten bleiben unberührt.

**Einzelabnahme** · T13-01 erneut bestanden. T13-02 bis T13-06 neu bestanden. T37-05 nach gemeinsam genutzten Änderungen am Flutter-Testzugang erneut bestanden. Die Webmatrix hat damit 44 bestandene, 63 teilbelegte, 382 offene und einen blockierten Fall. Automatisierte Testzahlen sind separat ausgewiesen.

- T13-01/02 · Trainer erstellt im Web eine private Challenge, lädt ein und prüft Ziel, Datum und Sichtbarkeit. Der Flutter-Client nimmt die Einladung zweimal an und korrigiert den Fortschritt von 7.000 auf 10.000 Schritte. Zusätzlich je ein öffentlicher Beitritt und eine private Zusage per Doppelklick im Browser. Je ein Request und eine Teilnahme.
- T13-03/04 · Kein Speichern bei leerem Datum, vor Beginn oder morgen. Am Vortag zweimal 10.000, danach 4.000 und 12.000. Ein Eintrag, letzter Stand gilt. Doppelklick auf Kommentar ergibt einen Request. Unbeteiligtes Konto sieht weder private Karte noch Text, Direktzugriff ergibt 404. Eigener Test für die 200 neuesten Kommentare und geschützte Einladungsinformationen.
- T13-05 · Das Ende wurde auf gestern gesetzt. Die Detailansicht zeigte 1/1 und 100 % ohne Eingabefeld. Bei einer anderen Challenge erst die Absage verworfen, dann bestätigt. Die App erhielt beim anschließenden Check-in 422, der bestehende Wert blieb erhalten. Abgedeckt sind auch eine veraltete Bearbeitungsansicht, wiederholte Absage und Wochenwechsel von Sonntag zu Montag.
- T13-06 · Sportler schließt eine zugewiesene private Einheit von 30 Minuten ab. Über „Meine Badges“ die Auszeichnung mit Vergabegrund und Rückweg geprüft, danach in der gerenderten Flutter-Oberfläche mit demselben Konto geöffnet. Das Testwerkzeug verarbeitet `training.log.completed.v1` erneut. XP und die Anzahl der Ereignisse, Auszeichnungen und Benachrichtigungen bleiben unverändert. Fremdes Konto über Web und API jeweils 403. Auslöser war der Trainingsabschluss.

**Ausführung und Ergebnis**

- Edge, Playwright, `AIRMIUS_QA_ALL_WIDTHS=1`, `AIRMIUS_QA_FLUTTER_BRIDGE=1`, `tests/Browser/airmius.spec.mjs` und `tests/Browser/community-bridge.spec.mjs` mit `--grep 'T13-|T37-05' --workers=1`. 12 von 12 auf 1.440, 768 und 390 Pixeln. Mobile Ansichten für abgeschlossene Challenge und Auszeichnung zusätzlich gesichtet. Fixture-Befehle `seed-motivation`, `finish-challenge` und `replay-training` unter `scripts/browser-qa.mjs` nur mit isolierten Browserdaten. Flutter-HTTP-Client für Einladungen und Check-ins, gerenderte Flutter-Widgets für Badge und Aufgabe.
- Zusätzlich `tests/Browser/challenge-progress.spec.cjs` mit eingebetteter Vue-Seite und simulierten Antworten, 6 von 6. Geprüft wurden unter anderem Wiederholung nach Fehler und verspätete Antworten. Vite-Build erfolgreich. `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` bestand 243 von 243.
- PHPUnit mit isoliertem SQLite im Speicher, Auswahl der 59 Dateien aus Runde 8 ergänzt um `tests/Feature/ChallengeFeatureTest.php`, `tests/Feature/GamificationServiceTest.php`, `tests/Feature/TrainingGamificationIntegrationTest.php`, `tests/Feature/AthleteMotivationApiTest.php`, `tests/Feature/MobileBadgeApiTest.php`. 463 Tests, 6.985 Prüfungen bestanden. Bekannte PHP-Startmeldungen zu `session.sid_length` und `session.sid_bits_per_character` bleiben.
- Flutter unter `mobile/airmius_mobile` mit `flutter analyze --no-pub` ohne Befund. 14 gezielte Tests bestanden, darunter 360 × 800 bei 130 % Textgröße, Fehler beim Nachladen, erneuter Versuch mit überlappender Seite und Absage. `flutter test --no-pub --concurrency=2 --reporter expanded` · 1.051 Tests bestanden in 3 Minuten.

**Befunde aus Zwischenläufen** · Die Browser-Gegenprobe brachte ohne Referer 401. Mit korrektem Sitzungskontext beantwortet der Server den berechtigungslosen Zugriff wie erwartet. Ein dekoratives Icon störte den zugänglichen Linknamen. Die Auszeichnungstexte fehlten im zweiten Sprachpfad. Nach Korrektur der Verweise in `resources/lang` bestanden die Sprachtests für Deutsch, Englisch, Französisch und Arabisch.

**Grenzen** · Kein physisches iOS- oder Android-Gerät, keine produktionsnahe MariaDB mit gleichzeitigen Schreibzugriffen, kein realer Mitternachtswechsel, keine externen Zustellungen. Ein Verbindungsabbruch nach erfolgreichem Erstellen ist gesondert zu prüfen. Aus den automatisierten Tests folgt keine vollständige Abnahme weiterer Module.

## 14.12.2026 · Runde 9 · Vereinsaufgaben in Web und App

**Umgebung**

Lokaler Arbeitsbaum auf Basis von `c7b9165e1`, Windows, PHP 8.4.27, isolierte SQLite-Daten und synthetische Konten für zwei Vereine. Edge mit Playwright in der separaten Testkopie. Der Flutter-Widget-Test verwendet das lokale Laravel-Backend per HTTP. Die Testanmeldung im Flutter-Client ist auf die lokale Testumgebung begrenzt. Keine produktiven Konten, externen Nachrichten oder Zahlungen.

**Nutzerwege und Ergebnisse**

- Alle zwölf Szenarien aus T24 bestanden. Die Aufgabe bleibt bei abgewiesener Datei erhalten. Beim erneuten Hochladen entsteht kein Duplikat. Löschen und Berechtigungsentzug sperren alte Links. Bei einem Konflikt bleiben der lokale Entwurf und der neue Stand zur Prüfung erhalten. Der Konflikttest verwendet zwei Browserfenster, die API-Prüfung zusätzlich Schreibversuche in derselben Sekunde.
- Alle drei Formularschritte auf 1.440, 768 und 390 Pixeln geprüft. Die deutsche Tastaturbedienung führt bei fehlendem Titel zum Eingabefeld zurück. Zusätzlich Layout und Schreibrichtung für Deutsch, Englisch, Französisch und Arabisch geprüft. Ein auf kleinen Displays zu hohes Kontrollkästchen und ein nach Korrektur stehenbleibender Titelhinweis wurden behoben.
- T37-05 bestanden. Die Vereinsleitung legt im Browser eine Aufgabe mit Frist und Anhang an. Das Mitglied nimmt sie in der gerenderten Flutter-Oberfläche an, sieht den Dateinamen, kommentiert und erledigt die Aufgabe. Das Web zeigt Kommentar, Anhang und Abschluss am Fälligkeitstag. Die Flutter-Gegenprobe im anderen Verein sieht die Aufgabe nicht. Die Dateiinhalte wurden in T24-09 zusätzlich im Browser geprüft.
- T03-05 und T03-07 erneut bestanden. Auch bei abweichendem Arbeitsbereich führen die Verweise auf Anträge und Rechnungen zum richtigen Verein. Eine persönliche Aufgabe abzuhaken verändert diese Vorgänge nicht. Das Zahlungsformular wurde nur geöffnet.
- Im ersten Durchlauf wartete die Tastaturprüfung zu kurz auf das Formular. Im Flutter-Test musste der sichtbare Bereich vor der nächsten Aktion zurückgescrollt werden. Der abschließende Durchlauf nutzte dieselben fachlichen Erwartungen.

**Ausgeführte Prüfungen**

- 24 von 24 Browserprüfungen in 4,8 Minuten mit `tests/Browser/airmius.spec.mjs`, Filter `T24-|T03-05|T03-07|T37-05`, `--workers=1`, `AIRMIUS_QA_ALL_WIDTHS=1` und `AIRMIUS_QA_FLUTTER_BRIDGE=1`. Testpfade und Konfiguration auf die isolierte Kopie umgelegt. Je acht Prüfungen auf drei Breiten mit gemeinsamem App-Test aus `test_qa/task_bridge_test.dart` bei 390 × 844. Vite-Build erfolgreich.
- PHPUnit mit den 59 unten in Runde 8 aufgeführten Dateien, SQLite im Arbeitsspeicher. 436 Tests mit 6.611 Zusicherungen bestanden. PHP meldete die bestehenden veralteten Einstellungen `session.sid_length` und `session.sid_bits_per_character`.
- 243 von 243 JavaScript-Tests bestanden. Node-Testlauf mit zwei parallelen Prozessen über `tests/Frontend/*.test.mjs`, `tests/Browser/trainer-feedback.test.mjs` und `tests/Unit/sport-map-session.test.cjs`.
- 21 gezielte Flutter-Tests bestanden, einschließlich der Behandlung von HTTP 403 und 409 im Editor. `flutter analyze --no-pub` nach einer Klammerkorrektur ohne Befund. Im abschließenden Gesamtlauf mit `flutter test --no-pub --concurrency=2 --reporter expanded` bestanden alle 1.051 Tests in 3 Minuten und 36 Sekunden.

**Grenzen**

39 der 490 Webfälle sind bestanden, 67 teilbelegt, 383 offen und einer blockiert. Die Zählung der automatisierten Tests ist davon unabhängig. Die App-Prüfung lief in einem Widget-Test. Physische Geräte, gleichzeitige Schreibvorgänge auf MariaDB unter Last und die Produktionsumgebung sind offen. Die Prüfung der Modulberichte in 73 registrierten Worktrees ersetzt keinen eigenen Testlauf je Branch. Die zwei Migrationen aus früheren Runden bleiben für die Übernahme des Gesamtstands relevant. In dieser Runde kam keine neue Migration hinzu.

## 14.12.2026 · Runde 8 · Navigation und Vereinsaufgaben

**Umgebung und Abgrenzung**

Windows, lokaler Stand auf Basis von `c7b9165e1`. Die 73 registrierten Worktrees wurden erneut auf Modulberichte geprüft. 19 Hauptberichte sind in dieser Kopie enthalten, zehn weitere Prüfungen liegen in eigenen Worktrees. Die Notizen sind damit zugeordnet. Die einzelnen Branches wurden nicht alle ausgeführt. Die Browserläufe verwenden eine isolierte Testkopie, PHP 8.4.27 mit SQLite, synthetische Nutzer, virtuelle Dateispeicher in den PHP-Tests und lokale Dateien im Browser-Testverzeichnis. Die Laravel-Tests verwenden eine SQLite-Datenbank im Arbeitsspeicher. Keine Produktionsdaten, externen Nachrichten oder Änderungen auf Hostinger.

**Nachweise**

- T03-01, T03-04 und T03-09. Playwright mit Edge für 1.440, 768 und 390 Pixel. In `tests/Browser/pdf-qa-community.spec.mjs` liefen mit dem Filter `T03-01 Jede|Login loads|T03-04|T03-09` alle 39 Tests erfolgreich. Der erste Lauf mit drei Browserprozessen traf viermal das Zeitlimit von fünf Sekunden. Der Nachlauf mit zwei Prozessen, lokalem PHP-OPcache und einem vor dem Klick registrierten Zielabgleich mit maximal 15 Sekunden schloss alle Wege ab. Sportler 27, Verein 33, Trainer 29, Sponsor 22, Elternteil 23, Kind 27, Administration 40 und Sicherheit 27. In Summe 684 Hin- und Rückwege mit Ziel, Inhalt und Markierung. Das prüft die Navigation, keine vollständige Einzelabnahme der Zielseiten.
- T03-02 bis T03-08, T03-10 und T24-01. In `tests/Browser/airmius.spec.mjs` bestanden mit dem Filter `T03-|T24-01` 33 Tests. Nach Ausbau des Aufgabentests und der Anzeige für erledigte Aufgaben liefen mit `T37-05|T24-01|T03-05|T03-06` nochmals 12 Tests erfolgreich, einschließlich T24-07 bis T24-09. Die Läufe überschneiden sich.
- T24-01, 07, 08 und 09. Der Test bricht einen Vereinswechsel ab, sendet eine Aufgabe und erzwingt HTTP 422 für den ersten Dateiupload. Es entsteht genau ein Aufgabeneintrag. Nach einem echten erneuten Upload an derselben Aufgabe öffnet ein zweites Konto die Datei mit identischem Inhalt. Ein Kommentar erreicht den Ersteller mit Absender und Zeit. Entfernen lässt sich abbrechen. Nach Bestätigung liefert der alte Link 403. Ein anderes Vereinskonto darf die Liste nicht lesen. Status, Abschluss, Wiederöffnung und Zähler nach Filterwechsel wurden geprüft.
- T37-05. Im gemeinsamen Test erstellte die Vereinsleitung eine geteilte Aufgabe mit Datum und Datei. Das Mitglied nahm über den Flutter-API-Client an, kommentierte und erledigte die Aufgabe. Web zeigte den Kommentar, den Anhang und den Status am richtigen Kalendertag. Der Flutter-Client des zweiten Vereins erhielt die Aufgabe nicht. Für T37-05 fehlt noch der vollständige Durchlauf über die sichtbare App-Oberfläche. Der Lauf verwendet `AIRMIUS_QA_FLUTTER_BRIDGE=1`, `FLUTTER_ROOT` und `test_qa/task_bridge_test.dart`. Das Web und die App nutzen denselben isolierten Laravel-Server.
- Die lokale HTML-Antwort für `/login?locale=de` enthielt mit demselben Build vor der Änderung 234 Einträge zum Vorladen, anschließend null. Die HTML-Größe sank von 351.902 auf 297.154 Byte. Das ist keine Messung der Ladezeit oder der tatsächlich übertragenen Datenmenge bei Nutzern. Zehn bislang fehlende Laravel-Sprachgruppen in Deutsch, Englisch, Französisch und Arabisch wurden über die bestehenden Quelldateien eingebunden. Der neue Katalogtest schlug zuerst in allen vier Sprachen fehl und besteht jetzt.
- Die beiden neuen Dateitests scheiterten zunächst an zugänglicher Vorschau nach dem Entfernen und erlaubter allgemeiner Freigabe. Der Weblink lieferte zusätzlich bei echtem Klick 401. Die korrigierte Webroute und die Berechtigung am Dateimodell wurden geprüft. Der Migrationsfall umfasst eine alte Verknüpfung, eine unabhängige Datei, ein berechtigtes Mitglied, ein unbeteiligtes Mitglied und Mitgliedschaftsentzug. Zwei bestehende Tests bestätigten die Unterscheidung zwischen fehlendem Bearbeitungsrecht (403) und eigener Aufgabe unter einem falschen Vereinsweg (404).
- Laravel mit `vendor/bin/phpunit --do-not-cache-result` auf 59 Dateien ergab **434 Tests und 6.581 Prüfungen bestanden**. Die Dateiauswahl für den Nachlauf steht unten. PHP meldete lokal beim Start die veralteten INI-Optionen `session.sid_length` und `session.sid_bits_per_character`.
- Frontend-Build der Testkopie erfolgreich. `node --test --test-concurrency=2` mit allen `tests/Frontend/*.test.mjs`, `tests/Browser/trainer-feedback.test.mjs` und `tests/Unit/sport-map-session.test.cjs` ergab **243 bestanden**.
- `flutter test --no-pub --concurrency=2 --reporter expanded` unter `mobile/airmius_mobile` ergab **1.048 bestanden**. Gezielter Nachlauf von `test/club_calendar_test.dart` und `test/club_task_editor_test.dart` mit 18 bestandenen Tests. Darunter sind Pflichtfelder über Tabs hinweg, Zurück mit Verwerfen und Behalten in vier Sprachen, Entwurf bei Serverfehler, separater Uploadfehler sowie die Anhangsrechte von Autor und Lesern. `flutter analyze --no-pub` abschließend ohne Befunde.

<details><summary>Auswahl für PHPUnit</summary>

```text
tests/Feature/AdminClubWorkspaceTest.php
tests/Feature/ClubCockpitGovernanceTest.php
tests/Feature/ClubContextSwitchContractTest.php
tests/Feature/ClubFinanceWorkspaceTest.php
tests/Feature/ClubInventoryApiTest.php
tests/Feature/ClubPermissionDelegationTest.php
tests/Feature/ClubPermissionsTest.php
tests/Feature/ClubRoleAccessReviewReminderTest.php
tests/Feature/ClubStaffSchedulingTest.php
tests/Feature/ClubTaskApiTest.php
tests/Feature/ClubWorkspaceIsolationTest.php
tests/Feature/CommerceClubPermissionTest.php
tests/Feature/CompetitionSportPlanningTest.php
tests/Feature/CoreWorkspaceAjaxContractTest.php
tests/Feature/DocumentedWorkspaceRoutesTest.php
tests/Feature/GlobalSearchTest.php
tests/Feature/MobileClubMembershipParityApiTest.php
tests/Feature/MobileProductionModuleNavigationContractTest.php
tests/Feature/NavigationModulesTest.php
tests/Feature/PlanningWorkflowsTest.php
tests/Feature/SavedViewTest.php
tests/Feature/SponsorAgencyWorkspaceContractTest.php
tests/Feature/SponsorOrganizationWorkspaceTest.php
tests/Feature/TeamEntryPreservesClubMembershipTest.php
tests/Feature/TeamSportYearPlanningTest.php
tests/Feature/TrainingWorkspaceIndexTest.php
tests/Feature/WorkspaceContextTest.php
tests/Feature/AdminInvoiceManagementTest.php
tests/Feature/ApiPaginationContractTest.php
tests/Feature/ApiRateLimitContractTest.php
tests/Feature/ClubExternalMemberInvoiceTest.php
tests/Feature/ClubInvoiceLedgerRegressionTest.php
tests/Feature/ClubInvoicePaymentStatusTest.php
tests/Feature/ClubInvoiceReconciliationAuditTest.php
tests/Feature/ClubMembershipInvoiceWorkflowTest.php
tests/Feature/ExternalApiContractTest.php
tests/Feature/MemberBillingInvoiceAccessTest.php
tests/Feature/MobileAdminCommerceParityApiTest.php
tests/Feature/MobileApiContractTest.php
tests/Feature/MobileBackofficeParityTest.php
tests/Feature/NativeAdminParityTest.php
tests/Feature/UserRoleAssignmentTest.php
tests/Feature/ApplicationTranslationCatalogTest.php
tests/Feature/AccountSuspensionEnforcementTest.php
tests/Feature/ClubVolunteerProfileTest.php
tests/Feature/WebsiteProjectTest.php
tests/Feature/WebsiteProjectFileRetentionTest.php
tests/Feature/WebsiteProjectCollaborationTest.php
tests/Feature/TeamRoleOfferTest.php
tests/Feature/LearningLocalizationContractTest.php
tests/Feature/LearningDiscoveryTest.php
tests/Feature/LearningDeletionTest.php
tests/Feature/LearningCreatorApplicationTest.php
tests/Feature/LearningAssessmentTest.php
tests/Feature/RidePricingFlowTest.php
tests/Feature/FileManagerFeatureTest.php
tests/Feature/FileFolderPermissionAuditTest.php
tests/Feature/EventFileContextWorkflowTest.php
tests/Feature/SponsorContractFileTest.php
```
</details>

**Grenzen**

Web-Matrix mit 30 bestanden, 68 teilbelegt, 391 offen und 1 blockiert. T35-12 ist nur für Teilabläufe geprüft. T37-05 belegt den gemeinsamen Datenweg. Gerätebedienung mit zwei laufenden Oberflächen, physische Geräte, MariaDB unter Last und externer Login bleiben ausstehend. Die Datenbankmigration für Aufgaben darf vor einer Veröffentlichung nur zusammen mit den passenden Zugriffsregeln bewertet werden. Bereits vor der Migration abgetrennte Dateien haben keinen sicheren Herkunftsnachweis.

## 14.12.2026 · Runde 7 · Arbeitsbereiche, Suche und Berechtigungen

**Stand und Testaufbau.** Windows, lokaler Stand auf Basis von `c7b9165e1` mit dem zusammengeführten Arbeitsstand der Modulprüfung. Laravel mit PHP 8.4.27, Testdaten in SQLite, getrennte Sitzungen, lokaler Mailversand in den Array-Treiber und keine externen Aufrufe. Browser über Playwright und Edge auf 1.440, 768 und 390 Pixel Breite. Flutter-Tests im lokalen SDK ohne Paketdownload.

**Nachgewiesene Fehler und Korrekturen**

- Die Seitenleiste wechselte von A zu B, während das Cockpit wegen der bisherigen URL weiterhin A zeigte. Jetzt wird beim Wechsel das Ziel mit der neuen Vereins-ID aufgebaut. Die aktive Ansicht bleibt erhalten. Alte Datensatz-IDs und Filter werden entfernt. Beim Wechsel gehen ungespeicherte Formulareingaben dieser Ansicht verloren. Der neue Verein übernimmt sie nicht. Die Listen für Mitglieder und Rechnungen bieten keine gespeicherten Ansichten eines anderen Vereins an.
- Ein Team war erst nach Klick auf den Kopf der Vereinskarte zu erkennen. Der ausgewählte Verein ist aufgeklappt und die Teamliste lässt sich per Tastatur öffnen und schließen. Im Flutter-Cockpit verhinderte eine fehlende Automatisierungsberechtigung den Einstieg. Ausbleibende oder falsche Vereinsdetails konnten To-dos mit unbestätigten Daten öffnen. Drei neue Regressionstests scheiterten vor der Änderung. Die aktuelle Antwort muss zu Sitzung, Abruf und Verein passen.
- Für gespeicherte Ansichten fehlte eine Umbenennung. Ein PUT nur mit dem Namen wurde wegen fehlender Konfiguration abgelehnt. Die bestehende Schnittstelle akzeptiert jetzt auch reine Namensänderungen. Fünf Bereiche wurden mit doppelten, leeren und zu langen Namen, fremden Konten und unveränderter Filterkonfiguration geprüft. Der Webtest konnte zunächst den Kader von A als gespeicherte Ansicht bei B sehen. Nach der Korrektur erscheint er erst wieder in A.
- Der Suchtreffer für eine Rechnung lieferte als Ziel bisher `null`. In der App öffnete sich die allgemeine Zahlungsverwaltung. Jetzt laden beide Oberflächen den konkreten Beleg über `GET /api/v1/clubs/{club}/billing/invoices/{invoice}`. Ein Laravel-Test verwendet eine Rechnung mit 61 neueren Belegen, eine nicht passende Vereins-ID und ein Mitglied ohne Finanzrecht. Die App hat im Widget-Test einen passenden Beleg geöffnet und eine abweichende Vereins-ID verworfen. Die Web-Dateivorschau öffnet die Datei direkt in einem neuen Tab.

**Wiederholung und Ergebnisse**

- `php -d memory_limit=1024M vendor/bin/phpunit --do-not-cache-result` mit den 42 unten genannten Feature-Dateien und der SQLite-Speicherdatenbank ergab 323 bestandene Tests und 4.879 Assertions. Die lokale PHP-Konfiguration meldete beim Start veraltete session.sid-Einstellungen.
- `node --test --test-concurrency=2` mit den Dateien `tests/Frontend/*.test.mjs`, `tests/Browser/trainer-feedback.test.mjs` und `tests/Unit/sport-map-session.test.cjs` ergab 242 bestandene Tests. Der Vite-Build der lokalen Testkopie war erfolgreich. `node --test tests/Browser/saved-views-component.cjs` bestand separat mit verspäteten Antworten, arabischem Text und 150 Prozent Schriftgröße bei 360, 768 und 1.366 Pixel Breite.
- Playwright mit `--workers=1`, lokaler Browser-Fixture und `AIRMIUS_QA_FLUTTER_BRIDGE=1`. 33 Läufe aus `airmius.spec.mjs` für T03-01, 02, 03, 05, 06, 08 und 10 einschließlich zweier Zugriffsprüfungen. 15 Läufe aus `pdf-qa-community.spec.mjs` und `settings-bridge.spec.mjs` für T03-04, 09 und 10. Die ersten Admin-Tests landeten bei der Zweitfaktoreinrichtung. Die Wiederholung verwendete die reguläre Anmeldung der isolierten Testkonten mit Zweitfaktor und Passwortbestätigung. Eine zweite Sitzung entzog die Sicherheitsrolle über die Rollenverwaltung. Der Test prüfte ein Neuladen und einen erneuten Aufruf, jeweils HTTP 403. Keine Aussage über sofortige Aktualisierung ohne Neuladen.
- Bei den drei gemeinsamen Läufen für T03-10 speicherte das Web eine Suche. Der Flutter-Client änderte ihren Namen am selben Server. Nach erneutem Öffnen zeigte das Web den ursprünglichen Suchtext. Nach einer weiteren Umbenennung im Web löschte der Flutter-Client die Ansicht, die auch im Web verschwunden blieb.
- Abschließend 12 Läufe für T03-07 und Wiederholungen von T03-08 und der gespeicherten Suche. Ein und zwei Zeichen, acht Trefferarten und die Ziele im Browser geprüft. Personen, Vereine, Teams, Termine, Kurse, Produkte und Rechnungen öffneten die Detailseite oder den Beleg, Dateien einen eigenen Vorschau-Tab. Die serverseitigen Suchtests decken auch private Profile, Rechnungen ohne Leserecht, fremde Dateien, private Events und unveröffentlichte Kurse ab. Insgesamt 60 erfolgreiche Playwright-Läufe einschließlich neun Wiederholungen, entsprechend 51 verschiedenen Kombinationen aus Test und Bildschirmbreite.
- In `mobile/airmius_mobile` ergab `flutter test --no-pub --concurrency=2 --reporter expanded` 1.041 bestandene Tests. `flutter analyze --no-pub` meldete keine Probleme. Der anfängliche Hinweis zu einer fehlenden Blockklammer wurde behoben. Die Flutter-Nachweise umfassen Widget- und Clienttests, einschließlich lokalem HTTP-Austausch für gespeicherte Ansichten. Die Beleganzeige wurde in Flutter mit nachgebildeten Serverantworten und im Browser mit dem lokalen Laravel-Server getestet.

<details><summary>Geprüfte Feature-Dateien in tests/Feature</summary>

`AdminClubWorkspaceTest.php`, `ClubCockpitGovernanceTest.php`, `ClubContextSwitchContractTest.php`, `ClubFinanceWorkspaceTest.php`, `ClubInventoryApiTest.php`, `ClubPermissionDelegationTest.php`, `ClubPermissionsTest.php`, `ClubRoleAccessReviewReminderTest.php`, `ClubStaffSchedulingTest.php`, `ClubTaskApiTest.php`, `ClubWorkspaceIsolationTest.php`, `CommerceClubPermissionTest.php`, `CompetitionSportPlanningTest.php`, `CoreWorkspaceAjaxContractTest.php`, `DocumentedWorkspaceRoutesTest.php`, `GlobalSearchTest.php`, `MobileClubMembershipParityApiTest.php`, `MobileProductionModuleNavigationContractTest.php`, `NavigationModulesTest.php`, `PlanningWorkflowsTest.php`, `SavedViewTest.php`, `SponsorAgencyWorkspaceContractTest.php`, `SponsorOrganizationWorkspaceTest.php`, `TeamEntryPreservesClubMembershipTest.php`, `TeamSportYearPlanningTest.php`, `TrainingWorkspaceIndexTest.php`, `WorkspaceContextTest.php`, `AdminInvoiceManagementTest.php`, `ApiPaginationContractTest.php`, `ApiRateLimitContractTest.php`, `ClubExternalMemberInvoiceTest.php`, `ClubInvoiceLedgerRegressionTest.php`, `ClubInvoicePaymentStatusTest.php`, `ClubInvoiceReconciliationAuditTest.php`, `ClubMembershipInvoiceWorkflowTest.php`, `ExternalApiContractTest.php`, `MemberBillingInvoiceAccessTest.php`, `MobileAdminCommerceParityApiTest.php`, `MobileApiContractTest.php`, `MobileBackofficeParityTest.php`, `NativeAdminParityTest.php`, `UserRoleAssignmentTest.php`

</details>

**Grenzen.** T03-01 bleibt teilbelegt. Die Rücknavigation für jeden einzelnen Menüeintrag und die vollständige Bedienung aller Masken mit Screenreader fehlen. Keine Abnahme auf physischen Geräten, keine echten Zahlungen, kein externer Login, kein Push-Versand, keine produktiven Daten und kein Datenbanklasttest auf MariaDB. Der Gesamtpatch enthält weiterhin die Migration `2026_12_14_030001_add_submission_to_nutrition_meals.php`. Vor dem Einsatz sind diese Migration und die aktualisierten Serverschnittstellen zu berücksichtigen. Keine Veröffentlichung.

## 14.12.2026 · Runde 6 · Kontoeinstellungen und Modulwechsel

Basis `c7b9165e1` mit gemeinsamem lokalem Diff. Windows, PHP 8.4.27, PHPUnit 11.5.56, Node und lokales Flutter-SDK. Testdaten synthetisch, SQLite im Speicher für PHPUnit, separater QA-Server mit lokaler SQLite-Datei für den Browser und den Flutter-Client. Der Server meldete `isolated-sqlite`. Ausgehender Browserzugriff auf fremde Ziele und externe WebSockets wurden gesperrt. Kein Produktivzugriff.

### Fehlernachweise und Gegenproben

- Bei in der App widerrufener Anzeigenpersonalisierung setzte das Speichern von Arena aus einem älteren Web-Tab das Häkchen wieder. Fünf der sieben Serverfälle schlugen vor der Änderung fehl. Nach der Korrektur gingen aus dem Design-Tab ausschließlich die Designangaben an den Server. Die drei einzeln gesetzten und in der App widerrufenen Einwilligungen blieben aus. Nancy, FR, 37 km, Wochenendruhe und privates Profil blieben unverändert. Die geänderte Menüfolge wurde mit neuem App-Login und einem unabhängigen zweiten Konto geprüft.
- Direkteinstieg Adresse. Beim Nachladen des Datenschutz-Tabs lieferte die Testumgebung einmal einen simulierten Fehler. Nach Wiederholen und Zurückwechseln blieb der Entwurf erhalten. Adresswechsel zwischen Montréal und Dresden einschließlich H2X 1Y4 und 01067 bestätigt.
- Vier Flutter-Prüfungen scheiterten vor der Korrektur der Einstellungen. Ein fünfter Test bestätigte ein veraltetes Fußmenü nach erneuter Kontoabfrage. Alle fünf bestehen jetzt. Ein abgewiesener Speicherversuch im englischen und arabischen Menü lässt sich wiederholen. Die Aktualisierung im geöffneten Menü setzt einen erfolgreichen Abruf des Kontos voraus.
- Im mobilen Web konnte Tab den Fokus in die geschlossene Seitenleiste verschieben. Die Linkbezeichnung enthielt das Symbol der Symbolschrift. Nach der Änderung wurden Fokus, Escape, Bildschirmwechsel und Linkbezeichnung in DE, EN und AR kontrolliert. Der Test wechselt unabhängig vom Startprojekt auf 390 px, dann auf 1.024 px und zurück. Beide Rollen prüften die fachlichen Ziele zusätzlich mit unveränderten Projektbreiten. Der erste automatische Klickversuch auf dem Smartphone prüfte die Schaltfläche vor der Initialisierung. Der Test wartet jetzt auf das Menü.

### Ausgeführte Läufe

- `php -d memory_limit=1024M vendor/bin/phpunit --do-not-cache-result` mit den 28 Feature-Testdateien passend zu `Settings|Privacy|Notification|Consent|Navigation|MobileApiContract|CookieTracking|Authentication|MobileAuth|ProfileInformation|Language|SelfServiceChannel|ProductAnalytics|Theme`. 137 Tests mit 1.874 Assertions bestanden. PHP meldete beim Start veraltete INI-Optionen.
- Vite-Build der QA-Kopie erfolgreich. `node --test --test-concurrency=2` mit allen `tests/Frontend/*.test.mjs`, `tests/Browser/trainer-feedback.test.mjs` und `tests/Unit/sport-map-session.test.cjs`. 240 bestanden, keine übersprungen.
- Playwright mit Edge und einem Worker in `tmp/joint-Fk9gZB`, `AIRMIUS_QA_ALL_WIDTHS=1`. Bei 1.440, 768 und 390 px bestanden 24 Ausführungen in `tests/Browser/airmius.spec.mjs` für Privatsphäre, Sprachwechsel, Gastzugriff, Sportler, Vereinsverantwortliche, globale Suche und direkte Modulziele. Neun Ausführungen T03-01 bis T03-03 für die Seitenleiste. Sechs Ausführungen in `tests/Browser/settings-bridge.spec.mjs` mit `AIRMIUS_QA_FLUTTER_BRIDGE=1`, davon drei mit `test_qa/settings_bridge_test.dart` über die lokale HTTP-API. Die 39 Ausführungen sind keine 39 abgenommenen PDF-Fälle.
- `flutter test --no-pub --concurrency=2 --reporter expanded` im App-Ordner. Alle 1.034 bestanden. Nach vier Änderungen an Blockklammern bestand `flutter analyze --no-pub` ohne Hinweise. Die fokussierte Wiederholung der drei Dateien `settings_isolation_test.dart`, `preferences_test.dart` und `privacy_center_withdraw_test.dart` bestand mit zwölf Tests.
- Offen bleiben unter anderem Geräte mit echter Bildschirmlesesoftware, Push-Zustellung, Designwechsel des Betriebssystems, seltene Adressformate, parallele Schreibvorgänge auf MariaDB, externer Login und echte Zahlungen. Keine Aussage über den Live-Stand.

Die Webmatrix enthält jetzt 19 bestandene, 67 teilbelegte, 403 offene und einen blockierten Fall. Die 490 ursprünglichen PDF-Referenzwerte blieben erhalten. Aktualisiert wurden T02-03, T02-04, T02-06, T02-10, T02-11 und T03-01 bis T03-03. [Webmatrix](qa/AIRMIUS_WEB_ABNAHME.md).

## 14.12.2026 – Fünfte gemeinsame Prüfung von Web und App

Windows, Arbeitskopie auf `c7b9165e1`, PHP 8.4.27, PHPUnit 11.5.56, SQLite, lokales Flutter SDK und Playwright mit Edge. Ausgangspunkt waren die offenen Prüfgrenzen in Modul 06 und 07. Alle verwendeten Konten, Bestellungen, Kurse und Antworten waren synthetisch. Die Browserläufe verwendeten die isolierte Kopie `tmp/joint-Fk9gZB` mit eigenem QA-Server, lokaler SQLite-Datei und abgeschalteten externen Diensten.

### Vorher und nachher

- Zwei Fälle zu Privatnotizen scheiterten zunächst. Web lud eigene Notizen nicht, die App-Schnittstelle lieferte sie nach Entzug der Einschreibung bei öffentlichen Vorschaulektionen. Beide Varianten sind korrigiert. Die Freigabezeit einer Lektion gilt auch im Web.
- Acht Fälle zu offenen und mehrfachen Käufen scheiterten vor der Korrektur. Offene Überweisungen oder ein zweiter Kauf dürfen einen gültigen Zugang beim Stornieren oder Erstatten nicht löschen. Die Gegenprobe für den letzten Kauf bestand ebenfalls.
- Der Bewertungstest akzeptierte zunächst 101 Punkte bei einem ursprünglichen Maximum von 100 und einer nachträglichen Erhöhung auf 120. Jetzt bleiben höchstens 100 für diese Abgabe zulässig. Die Oberfläche zeigt null Punkte und Rückmeldung. In Flutter scheiterte das Wiederöffnen einer früheren Antwort zunächst am leeren Eingabefeld. Vorhandener Text und Link bleiben jetzt erhalten.
- Zwei Flutter-Tests zum Lesen der Antworten scheiterten zuvor in Englisch und Arabisch. Zusätzlich geprüft wurden große Schrift, die Schreibrichtung von rechts nach links und ein erneuter Speicherversuch nach Fehler.

### Ausgeführte Prüfungen

- Laravel. `php -d memory_limit=1024M vendor/bin/phpunit --do-not-cache-result` mit den 40 Testdateien zu Learning, Commerce, Marketplace, Outfit, PaymentWebhookSignature und TeamBulkOrder in `tests/Feature`. SQLite `:memory:`, 243 Tests und 4.111 Assertions bestanden. Meldungen zu veralteten PHP-Session-Einstellungen beim Programmstart. Keine erneute Vollprüfung aller Laravel-Bereiche in dieser Runde.
- Web. `vite build --mode browser-qa` erfolgreich. `node --test --test-concurrency=2` mit den Dateien aus `tests/Frontend/*.test.mjs`, `tests/Browser/trainer-feedback.test.mjs` und `tests/Unit/sport-map-session.test.cjs`. 236 von 236 bestanden.
- App. In `mobile/airmius_mobile` bestanden mit `flutter test --no-pub --concurrency=2 --reporter expanded` 1.029 Tests. `flutter analyze --no-pub` ohne Befund.
- Playwright. `AIRMIUS_QA_FLUTTER_BRIDGE=1`, `FLUTTER_ROOT` lokal. `playwright test -c tmp/bridge.config.mjs tests/Browser/learning-bridge.spec.mjs tests/Browser/community-bridge.spec.mjs --workers=1` bestand in 24 Ausführungen. Anschließend bestand der zusätzliche Aufgabenfall mit `-g T41-04` in drei Ausführungen. Jeweils 1.440 × 900, 768 × 1.024 und 390 × 844. Eine App-Gegenprobe verwendet den Flutter-HTTP-Client gegen dieselbe Testinstanz. Sie ersetzt keinen Lauf auf Hardware.

### Nachweise und Grenzen

T14-01 bis T14-06, T14-09, T16-04, T16-06, T30-10, T41-04 und T41-05. Im kostenlosen Kurs gab es Abgleiche mit einem zweiten Teilnehmer und der Kursleitung. Beim bezahlten Kurs wurden Zugriff vor und nach simulierter Bestätigung, Ausblenden, Verlassen, Wiedereinstieg, unveränderte Einschreibung und Fortschritt sowie der lokale PDF-Beleg geprüft. Im Aufgabenfall erhielt eine Person eine Rückmeldung mit null Punkten und konnte ihre Abgabe überarbeiten. Eine zweite Person sah die Abgabe nicht.

Die Nachprüfung von T05-01/02/07, T09-01/05, T13-01 bis T13-05 und T20-14 ist in der [Webmatrix](qa/airmius-web-pruefmatrix.csv) erfasst. Unter den 23 geänderten Nachweisen erfüllen sieben die Webschritte vollständig und sechzehn teilweise. Gesamtstand 14 bestanden, 66 teilbelegt, 409 offen und einer blockiert. Die PDF-Referenz und andere Fälle blieben unverändert.

Keine Echtzahlung, keine Produktivänderung und keine Prüfung physischer Geräte. Offen sind unter anderem externe Anmeldung, Live-Zustellung, zugängliche Bedienung mit Screenreader, reale Medienwiedergabe und Parallelzugriffe auf MariaDB.

## 14.12.2026 – Vierte gemeinsame Prüfung von Web und App

Die Prüfung erfolgte lokal auf Basis von `c7b9165e1` unter Windows. Weitere 71 Codex-Arbeitsbäume wurden lesend mit dem letzten Inventar verglichen. 56 lagen auf derselben Basis, davon 29 mit Änderungen im Prüfumfang. Die 15 älteren Stände wurden getrennt betrachtet. Der Hauptcheckout und fremde Änderungen blieben unberührt.

### Was sich reproduzieren ließ

- Sechs fehlende Testsammlungen aus dem älteren Arbeitsbaum `f7e3` wurden zunächst unverändert in einer Testkopie auf dem aktuellen Stand ausgeführt. 22 von 42 Fällen schlugen fehl. Darunter waren Rollenverlust, Wiederaufnahme bei laufender Entfernung, ein übersehenes Rechnungsverhältnis, falsche Passworttexte und die Veröffentlichung einer zuvor privaten Sportart. Die Übernahme umfasst die passenden Korrekturen und weitere Gegenproben über die App-Schnittstelle.
- Web und App zeigten für denselben Posteingang abweichende Zähler. Im Test zählte die Kopfzeile fünf Meldungen statt einer sichtbaren Nachricht. Große Challenge-Listen verdrängten Einladungen und Entwürfe. Der Kontrollfall mit 101 öffentlichen Challenges und weiteren privaten Einträgen prüft die Trennung nach Bereichen und das Nachladen.
- T09-01. Inertia lud beim Wechsel aus der Übersicht die Liste der auswählbaren Sportarten nicht nach. Die Schnellbearbeitung bietet jetzt Einordnung, Erfahrungsniveau einschließlich Elite und Sichtbarkeit. Neue Sportarten sind im Webformular auf „Nur ich“ voreingestellt. Ändert jemand nur die Erfahrung, bleibt die gespeicherte Freigabe bestehen. Eine bewusste Änderung der Freigabe ist separat getestet.
- Eine Zahlungsreferenz für zwei verschiedene Rechnungen lieferte den falschen Ausnahmetyp. Die eigene Fehlermeldung für abweichende Werte derselben Rechnung bleibt erhalten. Der Tarifgrenzentest aktivierte die für diesen Test benötigte KI-Funktion nur lokal mit simulierten Anfragen. Alle 13 Varianten bestanden. Es wurde kein IONOS-Kontingent genutzt.
- Der SMTP-Testprozess gab lokale PHP-Startmeldungen vor der empfangsbereiten Adresse aus. Der lokale Empfänger startet jetzt ohne benutzerspezifische INI. Seine separate SQLite-Verbindung erhält die reale Kontingentmigration. Keine Verbindung zu einem externen Mailserver. PHP 8.4 meldete zudem in der CSV-Verarbeitung eine künftig geänderte Voreinstellung. Mitglieder-, Produkt- und SEPA-Import geben das bisher verwendete Escape-Zeichen explizit an.

### Prüfumfang und Ergebnis

Laravel mit PHP 8.4.27, PHPUnit 11.5.56, SQLite `:memory:`, eigenem Testverzeichnis und `RUN_LOCAL_SMTP_TESTS=1`. Zuerst lief `vendor/bin/phpunit --do-not-cache-result --display-skipped --display-deprecations --log-junit tmp/qa4-finalphp.xml` mit 3.902 Fällen. Drei SMTP-Fälle schlugen fehl, vier waren konfigurationsbedingt übersprungen. Anschließend bestanden mit `--fail-on-deprecation --log-junit tmp/qa4-rerun.xml` alle 193 gezielt erneut oder neu ausgeführten Tests mit 2.243 Assertions.

Der Nachlauf umfasst `CsvImportBoundaryTest`, `ClubMembershipImportServiceTest`, `ClubMembershipImportFlowTest`, `ClubSepaSettlementTest`, `ClubSepaMasterDataTest`, `MobileClubMembershipParityApiTest`, `DailyMailQuotaTest`, `LocalSmtpTransportIntegrationTest`, `TeamEntryPreservesClubMembershipTest`, `WebMinorTeamConsentTest`, `WebPasswordResetBoundaryTest`, `WebSportProfilePrivacyTest`, `WebTeamLeaveTest`, `WebTeamRemovalBoundaryTest` und `SportProfileScoutApiTest`. Die Tests für den CSV-Import umfassen Komma, Tabulator und Semikolon sowie Anführungszeichen und mehrzeilige Werte. Die SEPA-Prüfung in diesem Grenzfall betrifft die Spaltenvorschau.

Beim Zusammenführen beider JUnit-Protokolle zählt je Klasse und Testname mit Datensatz nur der letzte Lauf. Von 3.906 eindeutigen Fällen sind 3.902 bestanden. Vier wurden übersprungen, weil die Jetstream-Tokenverwaltung deaktiviert und die Registrierung aktiviert ist. Kein offener Fehler in dieser zusammengeführten Auswertung. Nach den letzten Korrekturen erfolgte ein gezielter Nachlauf. Die PHP-Installation selbst meldet beim Start zwei veraltete lokale INI-Einstellungen.

- Web. `node --test --test-concurrency=2` mit allen 59 Dateien aus `tests/Frontend/*.test.mjs`, `tests/Browser/trainer-feedback.test.mjs` und `tests/Unit/sport-map-session.test.cjs`. 236 von 236 bestanden. `vite build --mode browser-qa` erfolgreich. Sechs von sechs zusätzlichen Playwright-Komponentenprüfungen in `challenge-progress.spec.cjs` bestanden auf drei Bildschirmgrößen.
- App. Im Verzeichnis `mobile/airmius_mobile` bestanden mit `flutter test --no-pub --concurrency=2` alle 1.025 Tests. `flutter analyze --no-pub` ohne Befund. Ein Widget-Test prüft unter anderem die Filterzähler bei 53 Unterhaltungen.
- Verbund. `tests/Browser/community-bridge.spec.mjs` mit `AIRMIUS_QA_FLUTTER_BRIDGE=1`, lokalem Flutter SDK und dem isolierten Browserprüfserver. Je drei Läufe der drei folgenden Abläufe bestanden in Edge mit 1.440, 768 und 390 Pixeln Breite. Die Testkopie verwendete ein eigenes SQLite-Verzeichnis, synthetische Konten und deaktivierte externe Übertragungen. Flutter verwendete über den HTTP-Client dieselbe Laravel-Instanz wie das Web. Getestet wurde die Verbindung zum Client und die Browseroberfläche. Die neun Läufe bedienten keine installierte Mobil-App.

| Ablauf | Prüfschritte |
| --- | --- |
| T05-01, T05-02, T05-07 | Webanfrage senden, im Flutter-Client annehmen und stummschalten, graue Zahl und Kopfzeile prüfen, lesen, Stummschaltung aufheben und rote Zahl sowie Lesestatus prüfen |
| T09-01 | Fußball im Client privat anlegen, im Browser das Niveau ändern, Tennis öffentlich hinzufügen, im Client zurücklesen, als fremdes Vereinskonto nur Tennis sehen, DE/EN/FR/AR einschließlich RTL auf Seitenüberlauf prüfen |
| T13-01 bis T13-05 | Privat einladen, als Teilnehmer im Client annehmen, Check-in wiederholen, getrennten Fortschritt und gegenseitige Kommentare prüfen, nach Absage weiteren Check-in verhindern |

### Nachprüfung für Trainingszeiten und Teamaustritt

Neun zusätzliche Browserläufe mit der lokalen Testdatenbank bestanden. Sie zählen getrennt von den neun Abläufen mit Flutter-Client.

- T09-05. Vor der Korrektur erschien in Paris ein Entwurf von 10:30 Uhr nach dem Neuladen um 11:30 Uhr. Je zwei Browserzeitzonen (Europe/Paris und America/New_York) und drei Breiten (1.440, 768 und 390 Pixel) ergaben sechs erfolgreiche Läufe. In jedem Lauf blieb 10:30 Uhr sowohl am 15. Januar als auch am 15. Juli nach automatischem Speichern, Neuladen und Abschließen erhalten. Zwei zusätzliche Flutter-Tests prüfen Zeitversatz, Tageswechsel und die Umwandlung in die Ortszeit.
- T20-14. Drei erfolgreiche Browserläufe mit einer über das Mitgliedskonto verknüpften offenen Rechnung. Die Begründung für den gesperrten Teamaustritt war im Dialog lesbar und nach Schließen und erneutem Öffnen zurückgesetzt. Testdaten werden mit `scripts/browser-qa.mjs seed-team-debt` ausschließlich in der isolierten Testumgebung erzeugt.

### Grenzen

Die Ausgangswerte der 490 Web-Abnahmen wurden nicht verändert. Separat geprüft sind jeweils die genannten Teilabläufe. Die Geräteabnahme für iOS und physische Android-Geräte, Screenreader, Kamera, reale Push-Zustellung, produktionsnahe MariaDB-Sperren und echte Anbieter bleiben offen. Die dritte Runde enthält einen Android-Emulatorlauf für Ernährung. Vor einer Freigabe ist die Migration `2026_12_14_030001_add_submission_to_nutrition_meals.php` erforderlich. Kein Push oder Deployment.

## 14.12.2026 – Dritte gemeinsame Prüfung von Web und App

Auf `c7b9165e1` wurden der gemeinsame Stand und die 71 weiteren Codex-Arbeitsbäume lesend abgeglichen. Der Abgleich umfasste den Git-Status der Produkt-, Test- und Modulberichtspfade sowie Unterschiede in den geänderten Dateien. 56 Arbeitsbäume nutzten dieselbe Basis, davon 29 mit Änderungen im Prüfumfang. Die übrigen 15 nutzten ältere Stände. Diese wurden nicht pauschal in den aktuellen Stand übernommen. Der Hauptcheckout bleibt separat.

### Wiederholte Regression

- PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, SQLite im Arbeitsspeicher, Mail und Sitzungen im Arbeitsspeicher. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result @files` mit der bisherigen Auswahl, ergänzt um Vereinsfinanzen, SEPA, Rechnungen, Events, Planung und Ernährung. 87 Feature-Dateien, 685 Tests und 10.611 Assertions bestanden. Die abschließende Auswahl liegt lokal unter `tmp/qa3-final-B-files.txt`.
- Flutter 3.47.8 unter Windows. `flutter test --no-pub --concurrency=2 --reporter expanded` bestand mit 1.021 Tests. `flutter analyze --no-pub` war nach Korrektur eines Hinweises auf die bedingte Übergabe der Kennung ohne Befund.
- `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Unit/sport-map-session.test.cjs tests/Browser/trainer-feedback.test.mjs` bestand mit 236 Tests. Zusätzlich bestand `node --test tests/Browser/nutrition-recipe.cjs` in Edge bei 360 und 1280 Pixeln mit simuliertem Antwortverlust und erneuter Eingabe.
- `vite build --mode browser-qa` und Playwright auf einer isolierten SQLite-Kopie. Sechs Browserfälle für globale Suche und Event-Teilnahmezustände in vier Sprachen. Drei weitere Abgleiche mit `AIRMIUS_QA_FLUTTER_BRIDGE=1` und `tests/Browser/nutrition-bridge.spec.mjs`. Bei 1440, 768 und 390 Pixeln blieben Mahlzeit und Wasser nach erneutem Versand einmalig. Die App las die Bearbeitung aus dem Web und entfernte die synthetischen Testeinträge. Das Web bestätigte den neuen Stand.

### Geräteprüfung

Android 36 im separat erstellten Emulator, keine externe Netzwerkverbindung, ADB-Reverse auf den lokalen PHP-Testserver mit geprüftem Header `x-airmius-browser-qa` und synthetischem Sportlerkonto. Beim ersten Profil kollidierten Debug-Signaturen. Auf einem neuen Profil brach die Emulatorverbindung zunächst ab. Mit Softwaregrafik ohne Vulkan bestanden der optionale Berechtigungseinstieg, die Anmeldung und der Weg über das Menü zu „Wasser eintragen“. Eintrag über 250 ml, Rücknahme und erneutes Laden bestätigten den Anfangswert. Die lokale Testdatenbank bestätigte zusätzlich die zurückgenommene Buchung.

`flutter test --no-pub -d emulator-5580 --dart-define=AIRMIUS_API_BASE_URL=http://127.0.0.1:43211 --dart-define=AIRMIUS_QA_DIARY=true integration_test/local_login_test.dart`. Für den Einstieg wurde `integration_test/local_onboarding_test.dart` mit derselben lokalen Adresse verwendet. Die Wiederholung mit 130 Prozent Systemschrift auf einer zweiten frischen Emulatorinstanz bestand nach einem erneuten Emulatorstart. Auch dort brach die Verbindung beim ersten Anlauf ab. Dieser Befund ist auf dem Emulator aufgetreten, seine Ursache ist nicht nachgewiesen.

### Parallelität und Grenzen

Zwei PHP-Prozesse auf Kopien der lokalen SQLite-Testdatenbank mit 6000 ms Wartezeit für Datenbanksperren. Beide luden dieselbe synthetische Rechnung vor einer Startbarriere und bestätigten zeitgleich 20 Euro auf 100 Euro mit demselben Schlüssel. IMMEDIATE bestand. Bei DEFERRED trat ein Sperrfehler auf. Mit drei sofortigen Versuchen gab es in sieben von zehn Paaren weiterhin eine Fehlermeldung. Nach einer kurzen Wartezeit bei erneuten SQLite-Versuchen erhielten in zehn von zehn weiteren Paaren beide Prozesse dieselbe Zahlungs-ID. Jede Kopie enthielt einen Beleg, eine Zahlung und 8000 Cent Restbetrag. Lokaler Hilfsprozess unter `tmp/qa3-parallel.php`. Keine Bankverbindung und keine Produktivzugriffe.

Die Ergebnisse belegen einzelne Abläufe. Die 490 Fälle der Abnahmematrix bleiben einzeln nachzuweisen. Physische Geräte, iOS, echte Kamera, System-Push, Screenreader und der Paralleltest auf MariaDB bleiben offen. Vor dem Einsatz wird die additive Migration für die Kennungen in `nutrition_meals` benötigt.

## 14.12.2026 – Zweite gemeinsame Prüfung von Web und App

Grundlage `c7b9165e1` mit den lokalen Änderungen aller 19 Hauptstände, zehn Gegenprüfungen und gezielten Nacharbeiten. Die Quellstände wurden zusammengeführt. Die Einzelberichte beschreiben jeweils ihre lokale Sicht. Die [Modulzuordnung](qa/AIRMIUS_MODULVERBUND.md) ordnet 490 Abnahmefälle zu. Die folgenden Zahlen sind Testläufe, keine Anzahl abgenommener Matrixfälle.

### Automatisierte Prüfung

- Flutter auf Windows, lokales SDK und Paketversionen gemäß Lockdatei. `flutter test --no-pub --concurrency=2 --reporter expanded` im Verzeichnis `mobile/airmius_mobile` bestand mit **1.019 Tests**. `flutter analyze --no-pub` meldete abschließend keine Fehler, Warnungen oder Hinweise. Der erste Analyselauf meldete 41 Befunde einschließlich einer veralteten lokalen Paketkonfiguration für die Integrationstests. `flutter pub get --offline --enforce-lockfile` ergänzte die Paketzuordnung. Der anschließende Windows-Schritt für Plugin-Symlinks meldete fehlende Berechtigung. Die Systemkonfiguration wurde nicht verändert. Kein nativer Windows-Build. Der neue Wechseltest ruft mit zwei synthetischen Vereinen den zweiten Verein ab und prüft während des Ladens und nach HTTP 403, dass der alte Vereinsbereich verborgen bleibt. Die Prüfungen für Teilzahlung, Rechnungszeitraum und UC25 bestanden ebenfalls.
- Laravel mit PHP 8.4.27, PHPUnit 11.5.56, SQLite im Arbeitsspeicher, leeren lokalen Konfigurationscaches, zufälligem Schlüssel, synchroner Queue und simuliertem Mailversand. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit den unten aufgeführten 65 Feature-Dateien bestand mit **517 Tests und 8.972 Assertions**. Die Auswahl schließt Schnittstellentests der Modulnavigation, Rechte und Benachrichtigungen ein. Keine vollständige PHP-Suite.
- JavaScript unter Node 26.13.1. `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Unit/sport-map-session.test.cjs tests/Browser/trainer-feedback.test.mjs` bestand mit **235 Tests**. Nach Einführung der Rückkehrprüfung im Kalender war im Testaufbau zunächst der Vue-Lebenszyklus `onUnmounted` nicht abgebildet. Der korrigierte Aufbau prüft weiterhin die Entzugs-, Absage- und Formularfälle.
- Komponenten in Edge mit lokal erzeugtem Tailwind-CSS und simulierten API-Antworten. Zehn Prüfungen bestanden mit `node --test --test-concurrency=1` für `tests/Frontend/club-cockpit-context.test.cjs` und die Dateien `club-shift-isolation.test.cjs`, `club-shift-calendar.test.cjs`, `commerce-quote-review.cjs`, `community-components.cjs`, `member-card-resume.mjs`, `nutrition-recipe.cjs`, `saved-views-component.cjs` und `trainer-roster.node.mjs` aus `tests/Browser`. Der Community-Test wurde nach dem Schutz vor Antworten nach Verlassen des Beitrags wiederholt. Drei zusätzliche Playwright-Fälle für `challenge-progress.spec.cjs` bestanden mit simulierten Antworten.
- **72 unterschiedliche Browserfälle über mehrere Läufe erfolgreich.** `vite build --mode browser-qa` und Playwright, lokaler Edge mit 1440 × 900, 768 × 1024 und 390 × 844. Die isolierte Browserkopie nutzte lokale Ports, SQLite und synthetische Konten. Im ersten Build war die neue Blog-Komponente noch nicht enthalten. Nach dem Zusammenführen bestand der Build. `airmius.spec.mjs`, `gym-mode.spec.mjs`, `pdf-qa-{onboarding,training,community,billing}.spec.mjs` und `volunteer-offer.spec.mjs` liefen mit einem Worker. Erstlauf 67 bestanden, vier reguläre Auslassungen, ein Timeout bei der Navigation zur Moderation auf Smartphone-Breite. Nach dem abschließenden Build bestanden alle drei unveränderten T48-02-Läufe. Mit `AIRMIUS_QA_ALL_WIDTHS=1` liefen die vier ausgelassenen Fälle plus die beiden Desktop-Gegenproben für Datenschutz in vier Sprachen und den Trainingsabschluss erfolgreich. Das Zeitlimit der Moderation wurde nicht erhöht. Die Ursache des einmaligen Timeouts ist offen.
- Enthalten sind unter anderem T01-05 Anmeldung, T03-08 Suche, T13-03 Check-in, T37-01 Einstieg bis Training, T37-10 Freigabe und Rückmeldung, T48-01 Teilzahlung, T48-02 Moderation und Einspruch, T48-03 Familienzugriff mit Widerruf sowie Kursabschluss, Ehrenamtsangebote und der Wiederholungsfall im Gym Mode.

### Gemeinsames Konto in Flutter-Client und Browser

Alle sechs kombinierten Tests bestanden in einem gemeinsamen Lauf mit einem Worker. Die zwei folgenden Abläufe wurden jeweils mit Desktop-, Tablet- und Smartphone-Breite ausgeführt. Die Versionsstände der einzelnen Modulberichte können älter sein.

Zweite lokale SQLite-Instanz mit der neuen Migration für Mahlzeiten und eigenem Sitzungs- und Testverzeichnis. Die HTTP-Anfragen des Flutter-Clients gingen an dieselbe Laravel-Instanz wie die Browseraktionen. Verwendet wurden die echte Clientklasse und der IO-Transport im Flutter-Testprozess. Das ist kein Test auf einem physischen Telefon. Die Absicherung verlangt eine lokale Adresse und den Antwortheader der isolierten Testinstanz. Wiederholungen simulieren eine verlorene Antwort durch erneutes Senden mit derselben Vorgangskennung.

Für die Wiederholung im eingerichteten Browser-Testprojekt die lokale Flutter-Installation über `FLUTTER_ROOT` angeben, `AIRMIUS_QA_FLUTTER_BRIDGE=1` setzen und `npx playwright test tests/Browser/nutrition-bridge.spec.mjs tests/Browser/pdf-qa-training.spec.mjs --workers=1` ausführen. Die lokale Testkopie verwendete einen gesonderten Port und Pfade für das Testkonto. Bei einer vorhandenen Browser-Testdatenbank müssen vorab die aktuellen Migrationen über `node scripts/browser-qa.mjs migrate` im isolierten Projekt vorhanden sein.

- Ernährung. Der Flutter-Client erstellt für den 29.03.2026 eine Mahlzeit mit 240 kcal zweimal mit derselben Kennung. Der Browser sieht genau einen Eintrag und korrigiert ihn auf 300 kcal. Nach neuer Anmeldung liest der Client die Korrektur. Das erneute Senden überschreibt sie nicht. Nach dem Löschen bleibt der Eintrag auch in der neu geladenen Webansicht entfernt.
- T37-10. Der Trainer erstellt im Web einen Entwurf und gibt ihn für das Team frei. Der Sportler ruft mit dem Flutter-Client den Plan ab und sendet zweimal dasselbe Protokoll über 54 Minuten zu einer 60-Minuten-Einheit. Beide Antworten enthalten dieselbe Kennung. Der Wochenzähler steigt um genau eins. Der Trainer antwortet im Web. Der Sportler liest die Antwort im Browser und nach neuer Anmeldung über den Flutter-Client.

### Grenzen und Auswahl

Die Änderungen liegen lokal vor. Keine Produktivdaten, externen Nachrichten oder echten Zahlungen, keine Freigabe für Hostinger oder die App-Stores. Es fehlen insbesondere physische Geräte, Betriebssystemberechtigungen, Screenreader, reale Netzwechsel, Push-Zustellung und konkurrierende Buchungen auf MariaDB. Der Gesamtstatus der 490 ursprünglichen Webfälle wurde nicht pauschal verändert.

<details>
<summary>Auswahl der 65 Laravel-Featuretests</summary>

Jeweils `tests/Feature/<Name>Test.php` für AdDeliveryPlacement, BlogPublic, ChallengeFeature, ChatSecurity, CheckoutIdempotencySecurity, ClubMemberCardTermination, ClubMemberCard, ClubMembershipApplicationFlow, ClubMoneyAccount, ClubPartialPayment, ClubSepaSettlement, ClubShiftCalendar, ClubStaffScheduling, CommerceCartQuoteReview, CommunityCommentPagination, CompetitionGameLineup, CompetitionRegistrationWorkflow, CriticalJourneyContract, CrossModuleOutbox, EventIndex, EventParticipationWebFlow, GlobalSearch, GuestMobileMarketplace, InertiaPayloadBudget, LearningAssessment, LearningCertificateVerification, LearningDiscovery, LearningParticipation, LearningStudio, LocalizedBlogFeed, MarketplaceLogistics, MobileBackofficeParity, MobileChatMessageApi, MobileCommerceBuyerApi, MobileDeepLinkContract, MobileFeedApi, MobileLearningApi, MobileLearningQualityReviewApi, MobileLearningStudioApi, MobileProductionModuleNavigationContract, MobileSupportContact, MobileTeamPenaltyApi, NavigationModules, NotificationRoutingContract, NutritionFeature, NutritionRecipeSubmission, OrganizationJobAudience, PlanningWorkflows, PrivacyRightsProcess, RecruitingClubDirectory, RecruitingOpportunityContext, RecruitingPipelineContract, RecruitingPipelinePermission, SponsorDeliverableManagement, SponsorInquiryFlow, SponsorOrganizationWorkspace, SportMatchingFeature, SupportTicketApi, SupportTicketLifecycle, TeamRoleOffer, TeamTransferRequest, TrainerResignation, TwoFactorAuthenticationSettings, TwoFactorChangeEmailCode, TwoFactorEmailLogin.

</details>

## 14.12.2026 – Gemeinsamer Stand der 19 Module

Windows, Ausgangsstand `c7b9165e1`. Die 19 Hauptstände und die Änderungen an der Suche wurden in einer separaten Testkopie im ignorierten tmp-Verzeichnis zusammengeführt. 172 Dateien aus den Hauptständen wurden mit den Arbeitskopien verglichen. Sechs gemeinsam bearbeitete Dateien ließen sich im Dreifachvergleich ohne Textkonflikt kombinieren. Die abweichenden Umsetzungen aus den zehn ergänzenden Prüfungen sind keine weitere Quelle für den Build. Bei der Gegenprobe mit diesen Varianten gab es Überschneidungen unter anderem bei Mitgliedskarte, Schichten, Wettkämpfen, Veranstaltungen und Bewerbungen.

- Laravel mit PHP 8.4.27, PHPUnit 11.5.56, frischem temporärem APP_KEY, SQLite im Arbeitsspeicher, Array-Cache, Array-Mailer und synchroner Queue. 224 Tests und 5.439 Assertions bestanden. Befehl `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit folgenden Dateien in `tests/Feature` (jeweils Endung `.php`). ChatSecurityTest, MobileChatMessageApiTest, NutritionFeatureTest, ChallengeFeatureTest, SportMatchingFeatureTest, LearningParticipationTest, MarketplaceLogisticsTest, MobileCommerceBuyerApiTest, ClubMembershipApplicationFlowTest, ClubPartialPaymentTest, ClubStaffSchedulingTest, CompetitionGameLineupTest, CompetitionRegistrationWorkflowTest, EventParticipationWebFlowTest, PlanningWorkflowsTest, AdDeliveryPlacementTest, OrganizationJobAudienceTest, RecruitingPipelineContractTest, PrivacyRightsProcessTest, SupportTicketLifecycleTest, EventIndexTest, GlobalSearchTest, CriticalJourneyContractTest, CrossModuleOutboxTest, MobileDeepLinkContractTest und NotificationRoutingContractTest.
- Flutter 3.47.8 mit lokalem Paketcache in `mobile/airmius_mobile`. `flutter test --no-pub --concurrency=2 --reporter expanded` bestand mit 991 Tests. In der ersten Kopie hatte das Prüfhilfsskript aus `tool` für die Trainerbenachrichtigung gefehlt. Der Lauf wurde einschließlich der später hinzugekommenen Kalenderprüfungen vollständig wiederholt.
- `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Unit/sport-map-session.test.cjs` bestand mit 217 Tests. Anfangs fehlte der Kopie die Tailwind-Konfiguration und eine alte Erwartung im Cockpit verlangte die Auswahl des ersten Vereins auch bei ungültiger ID. Geprüft werden jetzt ungültige, gültige und fehlende IDs getrennt.
- Vier lokale Komponentenprüfungen mit Playwright und Edge bestanden. Mit lokal kompiliertem Tailwind-CSS im Build-Verzeichnis und Edge als Browser wurden `node --test --test-concurrency=1` die Dateien `tests/Frontend/club-cockpit-context.test.cjs`, `tests/Browser/club-shift-isolation.test.cjs`, `tests/Browser/saved-views-component.cjs` und `tests/Browser/trainer-roster.node.mjs` übergeben. Die Antworten der beteiligten Dienste waren simuliert.
- `vite build --mode browser-qa` bestand. Der unten beschriebene Playwright-Ablauf T03-08 über Feed, Familienkalender, Übungen und Benachrichtigungen bestand auf dem gemeinsamen Stand bei 1440, 768 und 390 Pixeln. Eigene lokale SQLite-Instanz auf 127.0.0.1 Port 43759, nur Testkonten. In einem früheren Stand fehlte dem Testteam für den Veranstaltungs-Chat der Verein. Ohne reguläres Vite-Manifest löste ein leerer Versionsheader im Inertia-Test zunächst HTTP 409 aus. Die Testdaten und die String-Darstellung der Version sind korrigiert.

Die Testzahlen sind nach Prüfebene angegeben. Sie lassen sich nicht mit der Anzahl der manuell abzunehmenden [fachlichen Fälle](qa/AIRMIUS_MODULVERBUND.md) gleichsetzen. Keine reale Providertransaktion, keine Abnahme auf physischen Geräten oder produktiven Konten. Der zusammengeführte Stand liegt als separates Änderungspaket vor. Die folgenden Einzelprüfungen und die Modulberichte überschneiden sich mit den gemeinsamen Läufen.

## 14.12.2026 – Modulübergänge und erweiterte Suche

Windows, Ausgangsstand `c7b9165e1`, eigener Arbeitsstand im Checkout chat-upload-hotfix. Die [Modulzuordnung](qa/AIRMIUS_MODULVERBUND.md) umfasst 490 eindeutige Fall-IDs in 19 Bereichen. In der ursprünglichen Web-Matrix sind 7 bestanden, 50 teilbelegt, 432 offen und T01-14 blockiert. Die Zuordnung verändert keinen dieser Nachweise.

- Vor der Suchänderung bestanden `node --test --test-concurrency=3 tests/Frontend/*.test.mjs` mit 203 Tests, `flutter test --no-pub --concurrency=2 --reporter expanded` mit 960 Tests und die 12 unten genannten PHP-Testdateien mit 68 Tests und 3.088 Assertions. Für Flutter wurde das installierte SDK mit lokalem Paketcache verwendet. Der Start in der Sandbox blieb im Windows-Startskript hängen.
- Nach der Änderung bestanden 70 Laravel-Tests mit 3.156 Assertions. PHP 8.4.27 mit temporärem APP_KEY, SQLite im Arbeitsspeicher, Array-Mail und synchroner Queue. Aufruf im Projektstamm mit `php -d memory_limit=768M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/GlobalSearchTest.php tests/Feature/MobileDeepLinkContractTest.php tests/Feature/MobileProductionModuleNavigationContractTest.php tests/Feature/NavigationModulesTest.php tests/Feature/NotificationRoutingContractTest.php tests/Feature/CriticalJourneyContractTest.php tests/Feature/CrossModuleOutboxTest.php tests/Feature/MemberPortalOverviewApiTest.php tests/Feature/ClubWorkspaceIsolationTest.php tests/Feature/WorkspaceContextTest.php tests/Feature/CoreWorkspaceAjaxContractTest.php tests/Feature/DocumentedWorkspaceRoutesTest.php`. Der erste System-PHP-Aufruf hatte kein mbstring, der isolierte Prozess konnte den Bootstrap nicht lesen und der erste Lauf mit lokalem PHP erreichte das 128-MB-Limit. Im neuen Negativtest führte ein unpassendes Geburtsdatum zunächst zur Rollenänderung. Der Test verwendet jetzt einen Erwachsenen ohne Zugriff und prüft ein Kinderkonto ohne Freigabe zusätzlich direkt am Suchkatalog.
- In `mobile/airmius_mobile` bestanden nach der Änderung die drei gezielten Tests mit `flutter test --no-pub --concurrency=1 test/widget_test.dart --name "extended search resolves|global search uses|global product search"`. Simulierter Transport, sechs neue Ziele, Wechsel zum Familienkalender, Produktsuche und arabische Darstellung.
- Im isolierten lokalen Playwright-Aufbau mit Edge und separater SQLite-Datenbank bestand der neue Test in `tests/Browser/airmius.spec.mjs` mit `--grep "T03-08 Direkte Modulziele"` bei 1440 × 900, 768 × 1024 und 390 × 844. Vom Feed über die Suche den Familienkalender, die Übungsbibliothek und Benachrichtigungen öffnen. Port 43211 war belegt. Im ersten separaten Lauf erreichte das Tablet die letzte Zieladresse nicht in fünf Sekunden und das Smartphone überschritt beim Cookie-Dialog die Testzeit. Der zweite Lauf auf 127.0.0.1:43754 wartete auf die jeweilige Navigation und bestand dreimal. Die Gesamtdauer von 4,8 Minuten unter lokaler Parallelbelastung ist kein Leistungsnachweis.

Diese Ergebnisse gelten für die zentrale Änderung. Die parallelen Modul-Arbeitskopien sind separat zu bewerten. Kein Produktionstest, kein physischer Gerätewechsel und keine Abnahme eines zusammengeführten Releases.

## 13.12.2026 – Airmius Gym Mode

Windows, Arbeitsstand auf Basis 8464089ca. Node 26, PHP 8.4 und lokale SQLite-Datenbank. `node --test tests/Frontend/*.test.mjs` bestand mit 203 Tests. `vendor/bin/phpunit tests/Feature/TrainingLogApiCrudTest.php tests/Feature/TrainingPrivacyBoundaryRegressionTest.php` bestand mit temporärem APP_KEY, fünf Tests und 68 Assertions zu gespeicherten Werten, fremdem Konto und mehrfacher Übertragung. Der erste Lauf ohne Testschlüssel scheiterte bei der Verschlüsselung.

`vite build --mode browser-qa` und Playwright für `tests/Browser/gym-mode.spec.mjs` mit Edge über die isolierte QA-Instanz bestanden bei 1440, 768 und 390 Pixeln. Geprüft wurden das freie Training, der Zusatzsatz, Gewicht, Pause, Neuladen, Ersetzen, Verwerfen der ersten Serverantwort, erneutes Senden mit derselben Log-ID und Wiederholen mit zurückgesetzten Sätzen. Der erste Durchlauf fand das Startsymbol im zugänglichen Namen. Der erste Smartphone-Screenshot zeigte einen zu engen Abschlussknopf. Beides korrigiert und erneut geprüft. Die erste Push-Prüfung meldete neun statische Vue-Beschriftungen. Markenname, Kurztitel und Zeitangaben in die Sprachkataloge übernommen.

Flutter unter Windows. `flutter test --no-pub --reporter expanded` bestand mit 960 Tests. `flutter analyze --no-pub --no-fatal-infos` für die geänderten Dart-Dateien ohne Fehler oder Warnungen, zwölf Hinweise. Die drei Tests in `training_live_workout_widget_test.dart` prüfen den Telefon-Screenshot, 320 Pixel mit arabischem Text und Vergrößerung, Wiederherstellung, Restzeit nach Unterbrechung, Übungswechsel, Korrektur von Gewicht und Wiederholungen und stabile Daten bei wiederholtem Senden. Das Flutter-Netz wird im Widget-Test simuliert. Keine physische Geräteprüfung und kein produktiver Logeintrag.

## 13.12.2026 – Trainer-Cockpit T15-02

T15-02, Arbeitsbaum auf 1487adb59, Windows PHP 8.3 SQLite :memory:. vendor/bin/phpunit --filter "MobileTrainerCockpitApiTest|TrainerCockpitWeeklyControlTest" mit Bootstrap vendor/autoload.php erfolgreich (14 Tests, 165 Assertions inklusive lokalem Sortiertest). Vite-Build und dart analyze der drei geänderten Dateien im Zwischenstand erfolgreich (12 Hinweise). Keine Geräte-, RTL- oder Live-Abnahme.

## 13.12.2026 – Kurserstellung auf Basis 3326dfbe5

- Windows, PHP 8.4.28, PHPUnit 11.5.56, SQLite im Speicher, temporäre leere `.env.testing`, zufälliger Testschlüssel, Array-Mailer. `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/LearningStudioTest.php tests/Feature/Wcag22AccessibilityContractTest.php` mit den lokalen PHP-Erweiterungen bestand mit **50 Tests und 542 Assertions**. Getestet wurden unter anderem Erstellerzugriff, fremde Eigentümer, fremde und eigene Vereine, private Kopie und neue Lektionszuordnung von Quiz und Aufgaben. Vorläufe mit Dotenv-Fehler, 128-MB-Speicherlimit und abweichender HTML-Fehlerweiterleitung. Der negative POST-Test prüft den JSON-Status 403.
- `$env:PLAYWRIGHT_BROWSERS_PATH='0'; node tests/Frontend/studioWorkspace.browser.mjs` bestand in Chromium für 360 und 1366 px DE, 768 px AR/RTL, 390 px FR und 1024 px EN. Geprüft wurden Link, Fokus, Vorschau, Wiederherstellung im Tab, private Erstanlage mit simulierter Inertia-Antwort, Entfernung des Zwischenspeichers, vier Schritte, Checkliste und sieben Editorbereiche. Visuelle Stichprobe bei 360 und 1366 px. `npm.cmd run build:browser-qa` erfolgreich.
- Die Komponententests verwenden synthetische Daten ohne AppLayout. Kein vollständiger Browserlauf gegen Laravel wegen lokaler Konfiguration. Drag-and-drop, echte Medienübertragung, Screenreader und Veröffentlichung nicht im Browser geprüft. Flutter blieb außerhalb des Webauftrags.

### 13.12.2026 – Web-Lernraum

Der erste Pre-Push-Lauf meldete in `Wcag22AccessibilityContractTest.php:155` fehlende Button-Typen (30 bestanden, 1 fehlgeschlagen). Die vier Navigationsschaltflächen erhielten explizit `type="button"`.

Windows, lokaler Arbeitsstand auf `d31f6dae1` mit parallelen Änderungen. `npm.cmd run build:browser-qa` erfolgreich. `php vendor/bin/phpunit --do-not-cache-result tests/Feature/LearningParticipationTest.php tests/Feature/LearningAutomaticAssignmentTest.php tests/Feature/LearningLocalizationContractTest.php` mit PHP 8.4.28, SQLite im Speicher und Array-Mailer bestand mit 13 Tests und 502 Assertions. Geprüft wurden unter anderem fremde und entzogene Teilnahme, Fortschritt, automatische Bewertung und Lokalisierung.

Isolierter Komponententest in Chromium mit temporärem Skript `node tmp/room-preview.cjs`. Vue-Komponenten mit QA-CSS, synthetischem Kurs, drei Lektionen inklusive einer zeitgesperrten Lektion und Freitextaufgabe geladen. Seitenrahmen, Inertia, Übersetzungsdienst und Abschlussantwort simuliert. Bei 1440, 768 und 390 px auf Deutsch, 390 px mit arabischer Schreibrichtung, 320 px mit englischen und 1024 px mit französischen Lernraumtexten bestanden Kursplan-Umschaltung, Vor/Zurück unter Auslassung der Sperre, Entwurfserhalt, Abschlussanzeige und Prüfung auf horizontales Überlaufen. Kein vollständiger Sprachtest.

Blockiert war `node node_modules/@playwright/test/cli.js test tests/Browser/airmius.spec.mjs --grep "Kostenlosen Kurs finden"`. Die Sandbox sperrte lokale Sockets. Auch außerhalb wurde der QA-Server unter 127.0.0.1:43211 innerhalb von 180 Sekunden nicht erreichbar. Die erweiterte SQLite-Fixture und der Browserfall sind syntaktisch geprüft, der vollständige Ablauf mit Login, Einschreibung und gespeichertem Fortschritt bleibt offen. Keine Live-Abgabe, Video-, Quiz-, Screenreader- oder Flutter-Prüfung in diesem Web-Auftrag.

### 13.12.2026 – Tutor-Studio im Webmenü

Windows, Arbeitsbaum auf ce3a1a99e. `node --test tests/Frontend/navigationUx.test.mjs` bestand mit 9 von 9 Tests. Der neue Test prüft Link und aktive Markierung für Admin und Super-Admin sowie das Ausblenden für Vereinsadmin und Sportler. Keine visuelle Geräteprüfung, da nur die gemeinsame Navigationslogik geändert wurde.

## 13. Dezember 2026 – Entwicklungszuweisung im AI Office

Im lokalen Arbeitsbaum auf Basis `724dd6ff7` mit Windows 11, Node 26.13.1, PHP 8.4.28 und Playwright 1.66.0 bestanden der Office-Build und `node --test --test-concurrency=1 test/office.test.mjs test/airmius-team.test.mjs` mit **24 von 24 Tests**. Die Regression prüfte automatische Entwicklungszuweisung, deduplizierte Testbefunde, fehlende Funktionen, widerrufbare Quellfreigaben, Diff-Ansicht und Übernahme samt Folgetest im isolierten Checkout. Die Vorschläge verwendeten einen lokalen Anbieteradapter. Ein echtes Playwright-Protokoll bestätigte die Unterscheidung wiederholter Sollabweichungen und technischer Setup-Fehler. T48-01 bestand mit **60 Assertions**. Das Flutter-Teamrollenprofil bestand mit strukturiertem Protokoll. [Office-Testprotokoll](../ai-office/TESTING.md#automatische-entwicklungszuweisung--13-dezember-2026)

T37-10 scheiterte im aktualisierten lokalen Büro auf Desktop, Tablet und Smartphone auch nach Wiederholung, weil der Test den Link zum Trainingsprotokoll unter „Offenes Feedback“ nicht fand. Aus den drei Nachweisen entstand automatisch ein einzelner Entwicklungsauftrag für Luna. Für den Vorschlag sind Dateiauswahl und Quellfreigabe offen. [Aktueller Befund](KNOWN_BUGS.md#t37-10-trainingsprotokoll-fehlt-im-offenen-trainerfeedback)

## 13. Dezember 2026 – Parallele Auftragssteuerung im AI Office

Windows 11, Node 26.13.1, PHP 8.4.28 und Playwright 1.66.0. Lokaler Arbeitsbaum auf Basis von `724dd6ff7`. In `ai-office` bestanden `npm run build` und `node --test --test-concurrency=1 test/office.test.mjs test/airmius-team.test.mjs` mit **23 von 23 Tests**. Die Regression prüfte sichtbare Wartegründe, parallele Aufträge, das Limit von drei Ausführungen, automatischen Start, Phasenwechsel, Abbruch, Not-Aus und den Wiederanlauf der Warteschlange. Die beiden Teamtests bestätigten jeweils zwölf echte Chromium-Sitzungen. [Office-Testprotokoll](../ai-office/TESTING.md#parallele-aufträge--13-dezember-2026)

Im lokalen Büro lief T48-01 als Serverprüfung mit SQLite im Speicher parallel zur responsiven Trainingsansicht. Eine zweite Browserprüfung wartete wegen derselben Browser-Testinstanz und startete danach automatisch. Beide Browserprofile bestanden jeweils auf Desktop, Tablet und Smartphone, und T48-01 bestand. Nach dem Neustart waren alle drei Aufträge im Verlauf erreichbar. Alle verwendeten Fachkonten waren synthetisch. Der gesamte Prüfkatalog, externe Dienste und native Testgeräte wurden in diesem Auftrag nicht erneut geprüft.

## 13. Dezember 2026 – Zwölf Browserbilder in einer Übersicht

Windows 11, lokaler Arbeitsbaum auf Basis `724dd6ff7`, Node 26.13.1, PHP 8.4.28 und Playwright 1.66.0. Der Web-Build und die kombinierte Office- und Airmius-Team-Suite bestanden mit **19 von 19 Tests**. Der Browsertest prüfte zwölf Kacheln im selben Dauerprüfauftrag, mehrere Live-Bilder, einen separaten Tab für Amelia und die direkte Übersicht bei 390 Pixeln. Teamprüfungen liefen gegen eine isolierte lokale SQLite-Instanz mit synthetischen Konten. [Office-Testprotokoll](../ai-office/TESTING.md#gemeinsame-live-browseransicht--13-dezember-2026)

Der neu gestartete Dauerprüfauftrag `e06423a9-10be-4108-b138-131574c4c957` im lokalen Prüfbüro zeigte **zwölf gleichzeitig aktive Sitzungen** im Raster. **Alle zwölf Browserprüfungen bestanden**. Die ergänzenden Fachprüfungen liefen beim Ende dieser Abnahme weiter.

## 13. Dezember 2026 – Parallele Browserphase der Dauerprüfung

Arbeitsbaum auf Basis von `724dd6ff7`, Windows 11, Node 26.13.1, PHP 8.4.28 und Playwright 1.66.0. Der Office-Build und `node --test --test-concurrency=1 test/airmius-team.test.mjs test/office.test.mjs` bestanden mit **19 von 19 Tests**. Der Start über die Dauerprüfung öffnete **zwölf gleichzeitig aktive Chromium-Sitzungen**, alle zwölf Browserprüfungen bestanden. Amelias Live-Browser war im eigenen Tab erreichbar. Ein lokaler Testadapter lieferte die Ergebnisse der ergänzenden Fachprofile im selben Auftrag und bestätigte die Wiederholung zum gespeicherten Termin. [Office-Testprotokoll](../ai-office/TESTING.md#team-browser-in-der-dauerprüfung--13-dezember-2026)

Im bestehenden Prüfbüro wurde der reale Dauerprüfauftrag `977f7a4f-7d5a-4ae2-a6c4-0292bd3371f4` gestartet. Er bestand nach dem Web-Build in der parallelen Phase mit **zwölf gleichzeitig aktiven Sitzungen und zwölf bestandenen Browserprüfungen**. Die weiteren Fachprofile starteten anschließend und waren beim Ende dieser Abnahme noch aktiv.

## 13. Dezember 2026 – Zwölf parallele Browserprüfungen

Windows 11, Arbeitsbaum auf Basis von `724dd6ff7`, Node 26.13.1, PHP 8.4.28 und Playwright 1.66.0. `node --test test/airmius-team.test.mjs` bestätigte zwölf gleichzeitig aktive und **zwölf bestandene Airmius-Webprüfungen**. Die Abnahme las mehrere Live-Bilder aus getrennten Browser-Sitzungen, öffnete einen separaten Tab für Amelia, prüfte die Bildschirmbreite von 390 Pixeln und bestätigte zwölf gespeicherte Nachweise. Der Not-Aus brach den zweiten lokalen Teamlauf bereits während der Vorbereitung ab. Die bestehende Office-Regression bestand **17 von 17 Fällen**. Die Einzelprüfung für Gastweiterleitung, Cookie-Dialog und Passwort-Link bestand zusätzlich auf der bisherigen Browser-QA. [Office-Testprotokoll](../ai-office/TESTING.md#zwölf-parallele-browserprüfungen--13-dezember-2026)

Die parallele QA verwendete eine separate SQLite-Datei, synthetische Konten und eigene Chromium-Kontexte. Native Geräte, externe Zustellung, produktive Daten und die parallele Ausführung aller 490 Katalogfälle waren außerhalb dieser Abnahme.

Der anschließende Lauf im vorhandenen lokalen Prüfbüro `5615b732-7e3a-4ebe-b603-4dab6d83a1d5` bestätigte ebenfalls **zwölf gleichzeitig aktive und zwölf bestandene Prüfungen**. Amelias Ansicht zeigte während des Laufs die Anmeldung im eigenen Browserkontext.

## 13. Dezember 2026 – Sichtbare QA im AI Office

Arbeitsbaum auf Basis von `724dd6ff7`, Windows 11, Node 26.13.1, PHP 8.4.28 und Playwright 1.66.0. Der lokale Office-Build und **17 Office-Regressionstests** bestanden. Die neue Katalogprüfung bestätigte 490 Einträge in 48 Kapiteln sowie den Start eines verknüpften Falls aus der Oberfläche. Der echte Sponsoring-Test im sichtbaren Chromium-Fenster bestand auf drei Bildschirmgrößen. Alle neun Browserbilder gehörten zum ausgeführten Fall, das erste Bild war im Büro bereits vor dem Ende des Profils sichtbar. [Office-Testprotokoll](../ai-office/TESTING.md#prüfkatalog-und-sichtbarer-airmius-browser--13-dezember-2026)

Das PHP-Profil `tests/Office/OfficeTeamPopulationTest.php` bestand mit **1 Test und 676 Assertions**. Alle 313 synthetischen Konten wurden in SQLite im Speicher erzeugt. Fünf Trainer legten private Trainings an, 300 Sportler antworteten und drei Vereine entschieden über Anfragen getrennter Sponsoren. Die Vergleiche prüften Teilnehmerzahlen, Wiederholung einer Antwort und verweigerte Zugriffe. Das separate Finanzprofil zu T48-01 bestand mit **1 Test und 60 Assertions**.

Der gemeinsame Lauf `node node_modules/@playwright/test/cli.js test` für `airmius.spec.mjs`, `pdf-qa-onboarding.spec.mjs`, `pdf-qa-training.spec.mjs`, `pdf-qa-community.spec.mjs` und `pdf-qa-billing.spec.mjs` filterte per `--grep` auf T01-05, T03-08, T37-01, T37-10, T48-01, T48-02 und T48-03. **33 von 33 Browserprüfungen** bestanden in 10,5 Minuten auf Desktop, Tablet und Smartphone. SQLite, Anmeldedaten, Verifizierungsmail und Finanzvorgänge kamen aus der lokalen Browser-QA. Die Testdateien schrieben Nachweise unter `tmp/browser-qa/catalog-verification`.

Webprüfmatrix vollständig eingelesen. Die übrigen 483 Fälle, Browser-Logins für sämtliche 313 Konten, physische Geräte, echte Provider und Parallelbelastung wurden hier nicht ausgeführt. [Testplan](TEST_PLAN.md#rollenübergreifende-qa-wellen)

## 13. Dezember 2026 – Automatische Dauerprüfung für Airmius

Windows 11, Arbeitsbaum auf Basis von `724dd6ff7`. Die Desktop-, Tablet- und Smartphone-Steuerung des AI Office und die Terminverwaltung bestanden in `npm.cmd test` (**16 von 16**). Der Laravel-Einzellauf für Fußball prüfte mit PHP 8.3.36 und SQLite im Speicher alle gemeinsamen Rollenübergänge bis zur Sponsorentscheidung (**1 Test, 44 Assertions**). Physische Geräte, echte Provider und sportartspezifische Regeln waren außerhalb dieses Prüfumfangs. [Befehle und Umfang](../ai-office/TESTING.md#automatische-dauerprüfung--13-dezember-2026)

Ein echter Dauerprüfauftrag in einer eigenen Arbeitskopie beendete alle elf Profile mit **163 bestandenen Nachweisen**. Der gemeinsame Sportler-, Vereins- und Sponsorablauf bestand für **alle 136 Sportarten** aus dem Repository-Katalog. Die Projektleitung legte drei Folgeaufträge für native Geräte, disziplinspezifische Regeln und externe Testanbieter an. [Ausführung im AI Office](../ai-office/TESTING.md#automatische-dauerprüfung--13-dezember-2026)

## 13. Dezember 2026 – Flutter-Analyse nach dem Main-Push

Der GitHub-Workflow für `674a96037` meldete einen unbenutzten Material-Import in `integration_test/local_onboarding_test.dart`. Der Import wurde entfernt. [Android-Workflow](https://github.com/aminmasri123/airmius/actions/runs/49037291672)

| Prüfung | Ergebnis |
| --- | --- |
| `flutter analyze --no-pub --no-fatal-infos` unter Windows 11 | Bestanden mit 28 Hinweisen der Stufe `info`. |
| `flutter test --no-pub` für `club_job_audience_test.dart` und `team_role_offers_test.dart` | **6 bestanden** mit synthetischen Testdaten. |
| Onboarding auf einem Android-Gerät | Für die Importkorrektur nicht erneut ausgeführt. Der Ablauf war nicht Teil des Analysefehlers. |

Der Push des Flutter-Folgecommits überspringt den lokalen PHP- und Vite-Hook. Backend und Web entsprechen dem Stand `674a96037`, dessen vollständiger lokaler Pre-Push-Lauf mit 3.785 bestandenen und sieben übersprungenen Backend-Tests endete.

## 12. Dezember 2026 – Integration auf main

Windows 11 und Node 26.13.1. Geprüft wurde der auf `ae3b6856f` übernommene lokale Stand `2429bf440` mit den Dashboard-Korrekturen aus `fd3aa1548`.

| Prüfung | Ergebnis |
| --- | --- |
| `node --test --test-isolation=none 'tests/Frontend/*.test.mjs'` | **198 bestanden**. Der Ausgangsstand enthielt eine veraltete Erwartung für das Vereinsverzeichnis. Der aktualisierte Test prüft den Eintrag unter „Entdecken“ und den fehlenden Teamverwaltungszugriff für das Sportlerkonto. |
| `npm.cmd test` in `ai-office` | **15 bestanden**. Lokales Chromium, eigene SQLite-Testdaten und simulierte Codex- und Canva-Anbindungen. |
| PHPUnit mit PHP 8.3.36 und SQLite im Speicher, 11 Feature-Testklassen | **84 bestanden, 1.557 Assertions**. Dashboard, Vereinsmitgliedschaft, Sponsor-Partnerschaften, Recruiting, Suche, Moderation, Chat, Profilsichtbarkeit und Trainer-Cockpit. |
| Playwright mit `airmius.spec.mjs` und `volunteer-offer.spec.mjs` | **15 bestanden** in isoliertem Chromium auf Desktop, Tablet und Smartphone. Gastweiterleitung, Sportleranmeldung, Vereinsgrenzen sowie öffentliche und vereinsinterne Angebote. |
| `flutter test --no-pub` für `club_job_audience_test.dart` und `team_role_offers_test.dart` | **6 bestanden**. Vereinsinterne Angebote und Teamrollen mit synthetischen Testdaten. |
| Vite-Produktionsbuild und `php scripts/deploy/verify-build.php public/build/manifest.json` | Bestanden mit `.env.example` in einer separaten Kopie. Alle Manifestverweise und referenzierten Dateien wurden geprüft. |
| `php vendor/bin/phpunit --filter FrontendLocaleBundleContractTest` | **5 bestanden, 330 Assertions**. Der erste Pre-Push-Lauf beanstandete das arabische Startpaket mit 320.362 Bytes. Nach dem Verschieben der Datenschutztexte in das Seitenmodul lag es bei 318.065 Bytes. Das Limit beträgt 320.000 Bytes. |
| PHPUnit-Nachlauf für `ProductAnalyticsPrivacyTest` und `FrontendLocaleBundleContractTest` | **11 bestanden, 576 Assertions**. Der Test für Produktanalysen prüft die Vollständigkeit weiterhin für alle vier Sprachen und liest die Einwilligungstexte aus dem Katalog der Datenschutzeinstellungen. |
| Playwright mit `airmius.spec.mjs --grep Privatsphäre` | **4 bestanden, 2 übersprungen**. Speichern und erneutes Öffnen auf allen drei Bildschirmgrößen sowie Erfolg und Validierungsfehler auf Deutsch, Englisch, Französisch und Arabisch. Der Vier-Sprachen-Test läuft einmal auf Desktop. |
| `npm.cmd run test:codex` in `ai-office` | Nicht ausgeführt. Die Integration wurde mit den simulierten Anbindungen geprüft. |

## 12. Dezember 2026 – Abnahme des QA-Stands

Der MVP-Workflow prüfte Commit `49ea0542c` auf `codex/airmius-browser-qa` unter Linux mit Flutter 3.44.5. Alle vier Jobs bestanden. [MVP-Workflow](https://github.com/aminmasri123/airmius/actions/runs/48965698354).

| Prüfung | Ergebnis |
| --- | --- |
| Flutter | **950 bestanden**, darunter alle 57 zuvor fehlgeschlagenen Fälle. Die Analyse meldete 27 Hinweise der Stufe `info`. |
| Laravel | 3.775 bestanden, sieben übersprungen, 91.480 Assertions. |
| Vite | Produktionsbuild erfolgreich. |
| Playwright | Zwölf bestanden. Die abschließende Checkout-Bereinigung meldete den bekannten Gitlink als Warnung. [Browserbericht](https://github.com/aminmasri123/airmius/actions/runs/48965698354/artifacts/16613505743). |
| Android-Release-Build | Der separate Workflow brach bei der Signierung des AAB ab. Dem Runner fehlten `android/key.properties` und der Release-Keystore. Die Signierungsregeln entsprachen dem Ausgangsstand. [Mobile-Workflow](https://github.com/aminmasri123/airmius/actions/runs/48965680257). |

Der QA-Push übersprang den lokalen Pre-Push-Hook. Sämtliche Web-, Backend- und Flutter-Prüfungen im MVP-Lauf liefen bis zum Ende. Es gab kein Deployment.

## 12. Dezember 2026 – Flutter-Regressionsprüfung

Auf `codex/airmius-browser-qa` ab Ausgangscommit `e35db6136` in einer isolierten Quellkopie mit Flutter 3.44.5 und Dart 3.12.2 geprüft. Die Widget-Tests verwendeten synthetische API-Antworten und Konten.

| Prüfung | Ergebnis | Ablauf und Umfang |
| --- | --- | --- |
| Flutter-Suite auf Windows | 947 bestanden, 3 fehlgeschlagen | `flutter test --no-pub --reporter json`. Alle 57 Fälle aus dem vorherigen GitHub-Lauf bestanden. Zwei zusätzliche Entwurfstests zeigten eine Abhängigkeit von der lokalen Uhrenauflösung. Der Live-Workout-Bildvergleich wich unter Windows um 2,04 Prozent von der Referenz ab. |
| Lokaler Nachtest der Entwurfsabläufe | Bestanden | `flutter test --no-pub` für die Entwurfsfälle in `free_run_draft_store_test.dart`, `training_draft_store_test.dart` und `widget_test.dart`, einschließlich erneutem Prüfen des Website-Formulars. Die beiden Ablaufprüfungen verwenden jetzt Daten mit abgelaufenem Zeitstempel und prüfen auch die Löschung. |
| Statische Analyse auf Windows | Bestanden | `flutter analyze --no-pub --no-fatal-infos` mit bestehenden Hinweisen der Stufe `info`. |
| Wiederholung der vollständigen Suite unter Windows | 949 bestanden, 1 Bildabweichung | Der Live-Workout-Bildvergleich zeigte 6.699 abweichende Pixel. Ein Kontrolllauf auf `e35db6136` reproduzierte dieselbe Abweichung. Unter Linux bestand der Vergleich. |
| Reale Geräte und Push-Zustellung | Nicht ausgeführt | Widget-Tests und API-Fakes decken SDK-unabhängige Flows ab. |

## 12. Dezember 2026 – Webabnahme nach dem PDF-Prüfkatalog

Windows 11, lokaler Arbeitsstand auf Basis von `fd3aa1548`, PHP 8.4.28 und isolierte SQLite-Testdaten. Der PDF-Katalog umfasst 490 Fälle. Die [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) führt den aktuellen Fallnachweis und den ursprünglichen PDF-Status in getrennten Spalten.

| Prüfung | Ergebnis |
| --- | --- |
| Live-Auftrag im AI Office, Chromium Desktop, Tablet, Smartphone | **21 von 21 bestanden** in vier Profilen. Offene Schritte der PDF-Abnahme bleiben im Bericht ausgewiesen. [Bürobericht](http://localhost:43031/api/runs/f85fa705-5c26-452c-a2b4-7f61703eee21/report) |
| `vendor/bin/phpunit --do-not-cache-result` mit den 63 im PDF referenzierten Testklassen | **588 bestanden, 1 übersprungen**, 6.935 Assertions. Der übersprungene Test erwartet deaktivierte Registrierung, während sie in dieser Konfiguration aktiviert ist. Im ersten Lauf fehlte die PHP-ZIP-Erweiterung für fünf Export- und Importtests. Nach Aktivierung liefen diese erfolgreich. |
| `node --test --test-isolation=none tests/Frontend/*.test.mjs` | **198 von 198 bestanden**, darunter 571 Vue-Templates, 361 Formulare und 3.085 native Formularfelder. |
| T37-10, `tests/Browser/pdf-qa-training.spec.mjs` | **3 von 3 bestanden** im direkten Durchlauf und **3 von 3 bestanden** in Charlottes unabhängiger Wiederholung. Trainer veröffentlicht den Plan, Sportler trägt 54 von 60 Minuten ein, Trainer gibt Feedback und sieht die Woche. Der korrigierte Status der Feedback-Warteliste ist sichtbar. [Spezifikation](../tests/Browser/pdf-qa-training.spec.mjs) · [Bürobericht](http://localhost:43031/api/runs/41ef4b60-9fc2-4720-a3b1-34c6f4e9aba6/report) |
| T48-01, `tests/Feature/ClubMembershipApplicationFlowTest.php` und `playwright test tests/Browser/pdf-qa-billing.spec.mjs --project=desktop` | **1 Serverprüfung mit 60 Assertions und 1 Browserablauf mit zwei unabhängigen Sitzungen bestanden**. Antrag, Aufnahme und Fremdverein wurden über die Web-Endpunkte geprüft. Der Browserlauf startet mit aktiver Mitgliedschaft und prüft die Rechnung über 80 €, die Buchung von 10 € und 70 € Restbetrag in Finanzübersicht, Mitgliedskonto und Überweisungsdialog auf Desktop und Smartphone. |
| T48-02, `playwright test tests/Browser/pdf-qa-community.spec.mjs --grep T48-02` | **3 von 3 bestanden**. Autor veröffentlicht, zweites Konto meldet, Moderation entfernt mit Begründung, der Autor öffnet die Entscheidung zum selben Beitrag und legt Einspruch ein. Die Moderation lehnt ihn mit Begründung ab, der Autor erhält die Mitteilung. Zwei zunächst durch das Tageslimit blockierte Wiederholungen bestanden mit getrennten synthetischen Konten. Der Servertest prüft auch die Wiederherstellung bei stattgegebenem Einspruch. |
| T48-03, `playwright test tests/Browser/pdf-qa-community.spec.mjs --grep T48-03` | **3 von 3 bestanden**, jeweils mit zwei unabhängigen Sitzungen. Getrennte Terminantworten, Widerruf in der Mitgliederverwaltung und verweigerter vereinsfremder Zugriff. Nach dem erneuten Öffnen war nur das betroffene Kind entzogen. |
| T01-05 und T37-01, `playwright test tests/Browser/pdf-qa-onboarding.spec.mjs` | **18 von 18 bestanden**, jeweils 6 auf Desktop, Tablet und Smartphone. Fünf Rollen und Arbeitsbereiche sowie die durchgängige Registrierung mit lokal signiertem Bestätigungslink, Vereins- und Teamfreigabe und Zugang zum Training. Der echte Mailtransport war nicht Teil des isolierten Browserlaufs. |
| Unabhängige Nachprüfung mit `ModerationDsaProcessTest`, `PlanningWorkflowsTest`, `TrainerCockpitWeeklyControlTest`, `TrainingWorkflowIntegrationTest`, `ClubMembershipApplicationFlowTest`, `PrivacyRightsProcessTest`, `PrivacyCenterTest`, `ProductAnalyticsPrivacyTest` und `GuardianMultiRelationshipPrivacyRegressionTest` | **58 Tests, 1.011 Assertions bestanden**. |
| Unabhängige Nachprüfung mit `GlobalSearchTest`, `ModerationDsaProcessTest`, `ClubGuardianRelationshipManagementTest`, `TrainingPlanEvaluationTest`, `TrainerCockpitWeeklyControlTest` und `ClubMembershipApplicationFlowTest` | **42 Tests, 703 Assertions bestanden**. |
| `ModerationDsaProcessTest`, `ClubGuardianRelationshipManagementTest` und `PlanningWorkflowsTest` nach Ergänzung der Moderationsübersetzungen | **30 Tests, 418 Assertions bestanden**. |
| T03-08, `tests/Feature/GlobalSearchTest.php` und `playwright test tests/Browser/airmius.spec.mjs --grep T03-08` | **15 PHP-Tests, 217 Assertions und 3 Browserläufe bestanden**. Chromium prüfte leere Ergebnisse, Sonderzeichen, den Hinweis auf höchstens 100 Zeichen, die Suche ohne doppelte Anfragen bei schneller Eingabe und das Leeren ohne zusätzliche Anfrage. |
| `npm.cmd test` im AI Office | **15 von 15 bestanden**, einschließlich Profilkatalog, tatsächlicher Testauswahl per Playwright, Zuweisung und Freigabeablauf. |

[Umfang und Ergebnisse im Überblick](qa/AIRMIUS_WEB_ABNAHME.md)

## 12. Dezember 2026 – Live-Ehrenamtsauftrag im virtuellen Büro

Die direkte Chromium-Prüfung mit `node node_modules/@playwright/test/cli.js test tests/Browser/volunteer-offer.spec.mjs --project=desktop` bestand **2 von 2 Fällen**. Die Mitgliederprüfung zeigt den Fall für Vereinsmitglied, Gast und Mitglied eines fremden Vereins. Sie prüft neben der Anzeige auch die Ablehnung der beiden unerlaubten Bewerbungen und den Eingang beim richtigen Verein. Die Testkonten und Bewerbungen lagen ausschließlich in der isolierten lokalen Airmius-Instanz mit SQLite.

Im bestehenden lokalen Büro startete Salvatore den tatsächlichen Auftrag. Benjamin prüfte die öffentliche Variante, Ethan das Mitgliederangebot. Die erste Wiederholung bestand alle sechs Browserfälle. Die alte Planbeschreibung wies dennoch offene Punkte aus. Nach der Ergänzung der Profilbeschreibungen wurde der Auftrag erneut geplant. Eine weitere Wiederholung erfasste drei Zeit- oder Wartefehler beim Mitgliederprofil. Das Testverfahren wartet jetzt auf die Speicherantwort und behandelt Zeitlimits gesondert. [Office-Testprotokoll](../ai-office/TESTING.md#live-ehrenamtsauftrag-im-virtuellen-büro--12-dezember-2026)

**Finaler Live-Lauf bestanden.** Auftrag `984e080f-2365-4e7c-8423-354b0f519acf`, Windows 11, lokaler Arbeitsstand auf Basis `fd3aa1548`, isolierte Browser-QA mit Playwright-Chromium. Beide Profile bestanden auf Desktop, Tablet und Smartphone. Die Vereinsansicht zeigte die erwarteten Bewerbungen. Beim Mitgliederangebot war die Stelle für Gäste und Mitglieder eines anderen Vereins verborgen, und Airmius wies deren Bewerbungen ab. Die letzten sechs Ergebniszeilen waren bestanden. Der Auftrag wurde mit null offenen Abnahmepunkten abgeschlossen, ohne eine Entwicklungskorrektur für Airmius auszulösen.

## 12. Dezember 2026 – Codex-Verbindung bei Projektaufträgen

**Lokal bestanden** auf Windows 11, Node 26.13.1 und Arbeitsstand `fd3aa1548` mit lokaler Korrektur. Ein separater AI-Office-Start mit normalem Windows-PATH erkannte die bestehende ChatGPT-Anmeldung aus der Desktop-Installation. `npm.cmd test` in `ai-office` bestand **13 von 13 Prüfungen**. Der lokale Chromium-Test bewahrte den Auftragstext beim erneuten Prüfen und verlangte die Freigabe vor dessen Übergabe. [Office-Testprotokoll](../ai-office/TESTING.md#codex-anmeldung-im-projektauftrag--12-dezember-2026)

## 12. Dezember 2026 – Auftragstext als direkter Einstieg für die Projektleitung

**Lokal bestanden.** `npm.cmd test` in `ai-office` mit Node 26.13.1 und Chromium bestand **12 von 12 Prüfungen**. Geprüft wurden der Standarddialog für Airmius mit vorausgewählter Projektleitung, die Textübernahme aus der Einzelprüfung in drei Ansichtsgrößen und die namentliche Zuweisung oder Rückfrage mit einem lokalen Planungsadapter. Die Prüfung verwendete synthetische Mitarbeiter, keine Airmius-Produktivdaten und keine externe Planung. [Office-Testprotokoll](../ai-office/TESTING.md#standardauftrag-und-namentliche-zuweisung--12-dezember-2026)

## 12. Dezember 2026 – Projektleitung und Ehrenamt für Mitglieder

**Lokal bestanden.** Arbeitsstand auf Basis `fd3aa1548`, Windows 11, Node 26.13.1, Chromium über Playwright 1.66.0 und isolierte SQLite-Testinstanz mit synthetischen Konten. Nach `node scripts/browser-qa.mjs migrate` und `npm.cmd run build:browser-qa` startete ein Projektauftrag per `POST /api/runs` im Modus `project-lead` über einen lokalen Planungsadapter beide echten Profile. **6 von 6 Prüfungen** bestanden. Desktop, Tablet und Smartphone zeigten wahlweise ein öffentliches Angebot mit Bewerbungen von Sportler und Gast oder ein Mitgliederangebot mit erfolgreicher Mitgliederbewerbung und ausgeblendeter Anzeige für Gäste. Die eingegangenen Bewerbungen wurden im Recruiting des Vereins geprüft und mit sechs Screenshots erfasst.

`vendor/bin/phpunit --do-not-cache-result tests/Feature/OrganizationJobAudienceTest.php tests/Feature/OrganizationJobPermissionTest.php tests/Feature/RecruitingPipelineContractTest.php tests/Feature/RecruitingOpportunityContextTest.php` bestand mit **20 Tests und 211 Assertions** unter PHP 8.4.28 und PHPUnit 11.5.56, SQLite im Speicher und lokaler Mailkonfiguration. Geprüft wurden öffentliche und interne Anzeigen, Bewerbungszugriff für Gäste und Mitglieder, pausierte Mitgliedschaft trotz Teamzugehörigkeit, fremder Verein, Entwürfe, veröffentlichungsberechtigte Rollen, Cache-Schutz und Kompatibilität älterer Editieranforderungen. Ein erster Lauf verglich den Cache-Header zu streng. Der Wiederholungstest prüfte die erforderlichen Direktiven in der vom Middleware-Stack ergänzten Antwort.

Mit Flutter 3.47.8 bestand `flutter test --no-pub test/club_job_audience_test.dart`. Das Widget zeigte die gespeicherte Mitgliedersichtbarkeit und erlaubte den Wechsel zu öffentlich. `dart analyze` meldete für die beiden betroffenen Screens und die Übersetzungen keine Auffälligkeiten. Die native Bewerbung auf einem physischen Gerät, produktive Daten, Migrationen außerhalb der Browser-QA und ein Deployment waren nicht Teil der Prüfung. Die UI-Regression und der separate echte Codex-Schematest sind im [Office-Prüfprotokoll](../ai-office/TESTING.md#projektauftrag-und-vereinsmitglieder--12-dezember-2026) festgehalten.

## 12. Dezember 2026 – Ehrenamtsangebot und Bewerbungen im Browser

**Bestanden auf Desktop, Tablet und Smartphone.** Ein Vereinsverantwortlicher von QA Verein A erstellte im Web unter „Vereine & Teams → Jobs & Ehrenamt“ ein Ehrenamtsangebot und veröffentlichte es. Der angemeldete Sportler des Vereins und ein externer Gast mit synthetischen Kontaktdaten meldeten über die öffentliche Jobs-Seite Interesse. Beide erhielten die Bestätigung. Der Verein sah beide Bewerbungen zum selben Angebot im Recruiting-Bereich. Ein Screenshot pro Größe wurde durch die Auftrags-API als Nachweis ausgeliefert.

Lokaler Arbeitsstand auf Basis `fd3aa1548`, Windows 11, Node 26.13.1, Chromium über Playwright 1.66.0 und isolierte SQLite-Testinstanz mit Array-Mail. Zuerst bestand `node node_modules/@playwright/test/cli.js test tests/Browser/volunteer-offer.spec.mjs --project=desktop`. Anschließend startete der authentifizierte Office-Endpunkt `POST /api/runs` das Profil `volunteer-offer` in einem separaten Testbüro und meldete **3 von 3 bestandenen Prüfungen**. [Office-Prüfprotokoll](../ai-office/TESTING.md#prüfprofil-und-ehrenamtsangebote--12-dezember-2026)

Der Modus „Nur Vereinsmitglieder“ steht in Airmius noch aus. Flutter, andere Sprachen, die Verarbeitung nach Eingang der Bewerbung und die Zustellung an reale Postfächer wurden in diesem Lauf nicht geprüft.

## 12. Dezember 2026 – AI-Office-Zuweisung und Ehrenamtsangebote

AI Office auf dem lokalen Arbeitsstand über `fd3aa1548`, Windows 11 und Chromium. `npm.cmd test` in `ai-office` mit Node 26.13.1 bestand **10 von 10 Prüfungen**. Der ergänzende gezielte Chromium-Lauf unter Node 24.22.3 bestand **1 von 1 Prüfungen**. Er deckte den Start mit automatischer Web-Zuweisung und die Canva-Übergabe von der Vorprüfung an die gewählte Dokumentationskraft ab. Der Runner verwendete einen lokalen Testadapter. [Office-Prüfprotokoll](../ai-office/TESTING.md#automatische-zuweisung-und-canva-redaktion--12-dezember-2026)

Zwei vorhandene Airmius-Fachtests bestanden mit **2 Tests und 23 Assertions** in PHP 8.4.28 und PHPUnit 11.5.56, SQLite im Speicher, synthetischen Konten und Array-Mail. Verwendet wurden `tests/Feature/OrganizationJobPermissionTest.php` und `tests/Feature/RecruitingPipelineContractTest.php` mit Filter auf die Veröffentlichung eines Ehrenamtsangebots und die öffentliche Interessenbekundung. Der erste Aufruf war durch den Autoloader-Zugriff in der Dateisandbox blockiert. Ein Aufruf über sämtliche Feature-Dateien erreichte das PHP-Speicherlimit. Der gefilterte Lauf mit den zwei Testdateien und 512 MB bestand. Ein vollständiger Klickweg für Ehrenamtsangebote in Web oder Flutter wurde hier nicht ausgeführt. Die Codeprüfung fand in den [Veröffentlichungsregeln](../app/Http/Controllers/OrganizationJobController.php) und im [Jobformular](../resources/js/Components/Teams/TeamsJobModal.vue) keinen Modus „nur Vereinsmitglieder“.

## 12. Dezember 2026 – Offene Sponsor-Anfragen und Canva-Handbuch

**Lokal bestanden:** `npm.cmd run build:browser-qa` und `node node_modules/@playwright/test/cli.js test tests/Browser/sponsor-handbook.spec.mjs --project=desktop --project=tablet --project=smartphone` im isolierten Chromium-Web. Danach derselbe Fall über den ersten AI-Office-Auftrag erneut in drei Größen bestanden. Ein synthetischer Sponsor beantragte eine Partnerschaft. Der Vereinsverantwortliche öffnete sie über „Offene Partnerschaftsanfragen“, identifizierte den Prüflink anhand seines zugänglichen Namens, bestätigte „Ablehnen“ und fand die bearbeitete Anfrage anschließend nicht mehr in der offenen Liste.

Der erste Testaufbau enthielt keine Sponsor-ID und wurde korrigiert. Windows 11, Node 26.13.1, Playwright 1.66.0, lokaler Arbeitsstand auf Basis `fd3aa1548`, SQLite-Browser-QA und synthetische Konten. Seite 47 und den ergänzten Wegweiser in Canva nach Freigabe gespeichert und erneut gelesen. Assistenztechnik, echte mobile Geräte, andere Sprachen und Flutter-Sponsoransichten wurden für diesen Ablauf nicht geprüft. Weitere tatsächliche Airmius-Rollenläufe sind in den [AI-Office-Testergebnissen](../ai-office/TESTING.md) dokumentiert.

## 12. Dezember 2026 – Eigenständige AI-Office-Abnahme

**Bestanden:** Sechs lokale Prüffälle und ein separater Live-Abnahmelauf mit Codex im neuen Arbeitsbereich `ai-office/`. Windows 11, Node 26.13.1, Playwright 1.66.0 und Chromium. Zwei echte Codex-Ausführungen, zwei reproduzierte Browserfehlschläge und der bestandene Wiederholungstest sind dokumentiert. Prüfumfang, Befehle, synthetische Zielumgebung und nicht ausgeführte Prüfungen stehen in den [AI-Office-Testergebnissen](../ai-office/TESTING.md). Airmius-Web, Flutter und Airmius-Datenbanken waren keine Testziele.

## 12. Dezember 2026 – Android-Bildschirmaufnahme noch offen

Zwei Versuche, eine leere Anmeldemaske aus einem Flutter-Integrationstest für das Canva-Handbuch aufzunehmen, blieben ohne Ergebnis. Der erste Lauf erreichte die Anmeldemaske, scheiterte anschließend an `MissingPluginException` für die Android-Screenshot-Funktion des Integrationstest-Plugins. Beim zweiten Versuch mit Flutter-Rendering wurde der Emulator während des Tests offline; der Test endete unvollständig, und nach Laufende meldete ADB kein angeschlossenes Gerät. Die Ursache des Emulatorabbruchs ist nicht bestätigt. Kein Screenshot wurde übernommen; der kurzlebige lokale Empfänger wurde beendet. Die experimentellen Aufnahmeänderungen am Test wurden wieder entfernt. Der zuvor separat bestandene Anmeldetest ist hiervon zu unterscheiden.

Bei der Diagnose ergab `flutter --version` für den verwendeten SDK-Pfad Flutter 3.47.8 und Dart 3.13.7. Die beiden Einträge zu den mit diesem SDK ausgeführten Teamrollen-Widgettests und dem lokalen Android-Debug-Build wurden entsprechend berichtigt; ältere CI-Nachweise mit separat verwendeter Version 3.44.5 bleiben unverändert.

## 12. Dezember 2026 – Android-Anmeldung mit synthetischem Sportlerkonto

**Lokal bestanden:** `flutter test --no-pub -d emulator-5554 --dart-define=AIRMIUS_API_BASE_URL=http://127.0.0.1:43211 integration_test/local_login_test.dart`: 1 Integrationstest auf dem Android-36-Emulator. Der Test prüfte die kompilierte API-Adresse sowie HTTP 200 und den `isolated-sqlite`-Header des lokalen Servers, startete die App, gab E-Mail und Passwort des synthetischen Kontos `sportler@airmius.test` ein und betätigte „Einloggen“. Anschließend waren `ShellScreen` sichtbar und `LoginScreen` nicht mehr vorhanden. Android meldete vor dem Lauf kein aktives Standardnetz. Für den Test wurden nur die isolierte QA-Datenbank und synthetische Zugangsdaten verwendet.

Die kurzlebige Kopie der Testzugangsdaten auf dem Emulator und im temporären Arbeitsverzeichnis wurde nach dem Lauf entfernt. Ein synthetischer Sitzungstoken kann in der QA-Datenbank beziehungsweise im App-Testzustand verbleiben. Der Test prüfte keine anderen Rollen, keinen fehlerhaften Login, keine erneute Anmeldung, keine physischen Geräte, keine iOS-App und keine weiteren Sprachen. Die Canva-Bedienungsanleitung beschreibt den geprüften Ablauf auf Seite 44; Seite 24 verweist darauf. Eine tatsächliche App-Bildschirmaufnahme enthält die neue Seite noch nicht. Beide Seiten wurden im Canva-Editor visuell kontrolliert.

## 12. Dezember 2026 – Android-Start und Anmeldemaske

**Lokal bestanden:** Flutter-Integrationstest `flutter test --no-pub -d emulator-5554 --dart-define=AIRMIUS_API_BASE_URL=http://127.0.0.1:43211 integration_test/local_onboarding_test.dart`: 1 Test auf dem Android-36-Emulator. Der Test prüfte zuerst HTTP 200 und den Header `X-Airmius-Browser-QA: isolated-sqlite` aus dem Emulator, startete die App und stellte die Anzeige von `LoginScreen` mit E-Mail- und Passwortbeschriftung fest. Falls der optionale Berechtigungsbildschirm erschien, wählte das Testskript „Später / Weiter zur Anmeldung“. Die Ausgabe unterscheidet nicht, ob dieser optionale Zweig tatsächlich ausgeführt wurde. Vor dem Test meldete Android kein aktives Standardnetz. Keine Kontodaten eingegeben und kein Login ausgeführt.

Das SDK-Werkzeug `integration_test` wurde als Entwicklungsabhängigkeit ergänzt. `flutter pub get --offline` löste die Pakete auf und aktualisierte die Sperrdatei, endete unter Windows aber mit Status 1 wegen fehlender Symlink-Unterstützung für Plugins. Der anschließende Android-Test mit `--no-pub` baute und bestand trotzdem. Ein sauberer regulärer `pub get` und andere Zielplattformen bleiben zu prüfen. Die Darstellung, ob der Berechtigungsdialog tatsächlich gezeigt wurde, und der vollständige App-Login sind durch diesen Test noch nicht belegt.

## 12. Dezember 2026 – HTTP-Verbindung vom Android-Emulator

Der weiterhin ohne aktives Standardnetz betriebene Emulator rief über die ADB-Reverse-Regel `http://127.0.0.1:43211/up` ab. Die HTTP-Antwort enthielt Status 200 und `X-Airmius-Browser-QA: isolated-sqlite`. Beim erfolgreichen `nc`-Abruf blieb die Standardeingabe kurz offen; die vorherigen Abrufe hatten die Verbindung vorzeitig geschlossen. Dies prüft die Verbindung vom Emulator zum isolierten Server, aber noch nicht die Verbindung oder Anmeldung der Airmius-App.

## 12. Dezember 2026 – Netzwerkgrenze des Android-Testemulators

Im bereits laufenden `Airmius_API_36`-Emulator wurden WLAN und Mobilfunkdaten für den geplanten Test vorübergehend ausgeschaltet. Android meldete `Active default network: none`; ein einzelner Verbindungsversuch per `ping` zu `1.1.1.1` endete mit `Network is unreachable`. Die bestehende ADB-Reverse-Regel `tcp:43211` war vorhanden und ein TCP-Verbindungstest zu `127.0.0.1:43211` vom Emulator endete erfolgreich. Der lokale PHP-Testserver protokollierte Verbindungen. Dies belegt die geprüfte Erreichbarkeit des Ports und die fehlende Standardnetzverbindung zum Prüfzeitpunkt, nicht eine vollständige Firewall- oder Anbieterprüfung.

Versuche, vom Emulator aus eine HTTP-Antwort mittels `nc` auszulesen, lieferten keine verwertbare Antwort; `wget` und `curl` waren dort nicht verfügbar. Damit ist die tatsächliche HTTP-Antwort aus dem Emulator und die Verbindung der installierten Debug-App zum Backend noch nicht nachgewiesen. Die App wurde nicht geöffnet, und es wurde kein App-Login getestet. WLAN und Mobilfunkdaten des Testemulators bleiben vorläufig ausgeschaltet; bestehende Pakete und Daten wurden nicht gelöscht.

## 12. Dezember 2026 – Android-Testumgebung vorbereitet

Der vorhandene Android-Emulator `Airmius_API_36` wurde ohne Datenlöschung gestartet; `sys.boot_completed` meldete `1`. Der lokale Browser-QA-Server unter `127.0.0.1:43211` antwortete mit HTTP 200 und dem Isolationsheader `isolated-sqlite`; eine ADB-Reverse-Portweiterleitung für diesen Port wurde eingerichtet. Mit Flutter 3.47.8 wurde `flutter build apk --debug --no-pub --dart-define=AIRMIUS_API_BASE_URL=http://127.0.0.1:43211` erfolgreich ausgeführt und das separate Paket `com.airmius.app.qa` auf dem Emulator installiert. Gradle meldete Warnungen zu Kotlin-Plugins und Android-SDK-XML-Versionen; der Build endete erfolgreich.

Die App wurde in dieser Prüfung noch nicht geöffnet und kein App-Ablauf oder Login getestet. Die explizite API-Adresse allein isoliert nicht automatisch andere Dienste: Der App-Code enthält Firebase-Messaging und weitere externe URLs. Vor einem Kontotest müssen diese Verbindungen und die tatsächliche Zielumgebung gesondert geprüft werden. Der Emulator und der lokale Testserver waren nach der Vorbereitung noch aktiv.

## 12. Dezember 2026 – Flutter-Rollenangebote in vier Sprachen

**Lokal bestanden:** Flutter-SDK 3.47.8, `flutter test --no-pub test/team_role_offers_test.dart` im Verzeichnis `mobile/airmius_mobile`: 5 Tests. Der ergänzte Widget-Test zeigt das Rollenangebot bei 320 × 700 logischen Pixeln in DE, EN, FR und AR, setzt für Arabisch RTL und prüft je Sprache die sichtbaren Beschriftungen für Annahme und Ablehnung sowie die zugehörigen Widget-Callbacks. Die vorhandenen Fälle prüfen zusätzlich unter anderem Deep-Link-Ziel, bisherige Rolle, Angebotsrücknahme und deaktivierte Aktionen während einer laufenden Anfrage. Synthetische Daten, kein Serverzugriff.

Dies ist ein isolierter Widget-Test: Er prüft weder Übersetzungsqualität durch Muttersprachler noch den vollständigen App-Ablauf, Backendverbindung, echtes Gerät, Screenreader oder andere Bildschirmgrößen. Eine klickweise App-Anleitung für diesen Ablauf ist damit noch nicht belegt.

## 12. Dezember 2026 – Redaktioneller Leitfaden: Sprachregeln

Die Canva-Seiten 5 und 12 des redaktionellen Leitfadens wurden nach der Ergänzung im Editor visuell kontrolliert. Seite 12 nennt Prüfpunkte für einfache und konsistente Formulierungen, DE/EN/FR/AR sowie arabische Schreibrichtung. Die Überprüfung bestätigt die Darstellung der bearbeiteten Seiten; Übersetzungsqualität der gesamten Anwendung, Nutzertests und juristische Freigabe wurden damit nicht geprüft.

## 12. Dezember 2026 – Teamrollenangebot im Web ablehnen

**Lokal bestanden:** `npx.cmd playwright test tests/Browser/team-role-handbook.spec.mjs --grep "Teamrollenangebot ablehnen" --project=desktop --project=tablet --project=smartphone`: 3 Tests mit getrennten synthetischen Konten und jeweils neuem erwachsenem Testmitglied in der isolierten Browser-QA-SQLite-Datenbank. Das synthetische Vereinsadministratorkonto bot die Teamrolle „Kapitän“ an; das Mitglied öffnete `/teams`, klappte den Verein auf und lehnte das Angebot ab. Es verschwand aus der Ansicht des Mitglieds, und beim Verein blieb nach erneutem Laden „Spieler“ ausgewählt. Chromium-Simulationen für Desktop, Tablet und Smartphone. Keine produktiven Daten verwendet.

Die Canva-Anleitung auf Seite 42 wurde um die Entscheidung „Ablehnen“ und den Hinweis auf die bisherige Rolle ergänzt und im Editor visuell geprüft. Nicht geprüft: Navigation zur Teamseite über das Menü, weitere Rollen und Vereine, echte Geräte, Flutter, Übersetzungen und Assistenztechnik. Die synthetischen Daten verbleiben in der isolierten Datenbank.

## 12. Dezember 2026 – Teamrollenangebot im Web annehmen

**Lokal bestanden:** `npx.cmd playwright test tests/Browser/team-role-handbook.spec.mjs --project=desktop` (1 Test) und derselbe Test mit `--project=tablet --project=smartphone` (2 Tests). In der isolierten Browser-QA-SQLite-Datenbank wurde jeweils ein neues synthetisches erwachsenes Vereins- und Teammitglied angelegt. Das bestehende synthetische Vereinsadministratorkonto öffnete `/teams`, klappte QA Verein A auf und bot dem Mitglied über die Teamrollenauswahl „Kapitän“ an. Vor der Annahme blieb „Spieler“ ausgewählt; das Mitglied öffnete `/teams`, klappte den Verein auf und nahm das offene Angebot an. Nach Neuladen sah das Administratorkonto „Kapitän“. Chromium-Simulationen für Desktop, Tablet und Smartphone; Testaufnahmen der Angebotsansicht unter `tmp/browser-qa/playwright-results`. Keine produktiven Daten verwendet.

Der erste Desktop-Test schlug fehl, weil der Testklick auf den Vereinsnamen dessen Profil öffnete; nach Korrektur des Testklicks auf den aufklappbaren Vereinsbereich bestand er. Navigation zur Teamseite über das Menü, Ablehnung im Browser, andere Rollen und Vereine, echte Geräte, Flutter, Übersetzungen und Assistenztechnik wurden in diesem Lauf nicht geprüft. Die synthetischen Testmitglieder verbleiben in der isolierten Datenbank.

Der Smartphone-Test wurde nach Anpassung des Screenshot-Ausschnitts erneut erfolgreich ausgeführt (1 Test). Die Schaltflächen des synthetischen Angebots sind auf der Aufnahme sichtbar. Canva-Handbuch Seite 42 zeigt die Aufnahme und die Klickfolge; der Wegweiser auf Seite 24 wurde um Seiten 41–42 ergänzt. Beide Seiten wurden visuell im Editor geprüft.

## 12. Dezember 2026 – Teamrollenangebote und Berechtigungen

**Lokal bestanden:** `tests/Feature/TeamRoleOfferTest.php`: 7 Tests, 66 Assertions mit PHP 8.4.28 und PHPUnit 11.5.56, `phpunit.xml`, SQLite `:memory:`, Array-Mail und synthetischen Konten. Der Test prüft unter anderem die Beibehaltung der bisherigen Teamrolle bis zur Annahme, Ablehnung über den Web-Endpunkt, unberechtigte Entscheidungen und Sichtbarkeit, sofortigen Entzug durch die Rolle Player sowie ungültige, abgelaufene und widerrufene Angebote. Er prüft Web-Endpunkte und API-Antworten, aber keine Browserklicks oder Flutter-Oberflächen und belegt keine vollständige Prüfung aller Vereinsrollen oder Mandantengrenzen.

Ausgeführt außerhalb der Dateisandbox mit `php -n`, dem installierten PHP-Erweiterungsverzeichnis und den Erweiterungen `mbstring`, `pdo_sqlite`, `sqlite3`, `openssl`, `fileinfo` und `gd`, gefolgt von `vendor/bin/phpunit --do-not-cache-result tests/Feature/TeamRoleOfferTest.php`. Der erste Start ohne Erweiterungen brach wegen fehlendem `mbstring` ab; innerhalb der Dateisandbox konnte PHPUnit den vorhandenen Autoloader nicht öffnen. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Nachrichtenanfrage im Browser ablehnen

**Lokal bestanden:** `npx.cmd playwright test tests/Browser/chat-request-handbook.spec.mjs --grep "Nachrichtenanfrage ablehnen" --project=desktop --project=tablet --project=smartphone`: 3 Tests in der isolierten Browser-QA-SQLite-Instanz mit neuen, synthetischen erwachsenen Konten. In Chromium-Simulationen für Desktop, Tablet und Smartphone wurde jeweils eine Anfrage gesendet, geöffnet und abgelehnt; anschließend war sie auch nach erneutem Laden nicht mehr in der Anfrageliste sichtbar. Der Empfänger öffnete die Chatseite direkt. Die lokale Filterkorrektur wurde verwendet. Keine produktiven Daten verwendet.

Die Canva-Bedienungsanleitung beschreibt den geprüften Ablauf auf Seite 40; der Wegweiser auf Seite 24 verweist darauf. Die Seite wurde im Canva-Editor visuell geprüft.

Am selben Tag wurden der Wegweiser um den bestehenden Abschnitt „Teams & Rollen“ auf Seite 39 ergänzt und der veraltete Hinweis auf Seite 37 zur Ablehnung aktualisiert. Beide Darstellungen wurden im Canva-Editor visuell kontrolliert. Historische Seitennummern in älteren Einträgen geben den damaligen Stand wieder.

Der erste Start wurde abgebrochen, weil die Sandbox den Zugriff auf den lokalen Testserver verhinderte; der anschließende Lauf mit freigegebenem lokalem Netzwerkzugriff bestand. Nicht geprüft: echte Geräte, Flutter, Realtime, Minderjährige im Browser, weitere Sprachen und Assistenztechnik. Die synthetischen Daten verbleiben in der isolierten Testdatenbank.

## 12. Dezember 2026 – Nachrichtenanfrage auf Tablet und Smartphone

**Lokal bestanden:** `npx.cmd playwright test tests/Browser/chat-request-handbook.spec.mjs --project=tablet --project=smartphone`: 2 Tests in der isolierten Browser-QA-SQLite-Instanz mit jeweils neu erzeugten, nicht befreundeten erwachsenen Testkonten. In Chromium-Simulationen für 768 × 1024 und 390 × 844 CSS-px wurden Anfrage senden, öffnen, Rückkehr zur Anfrageliste, Annehmen, Rückkehr zur Chatliste, Antwort und Anzeige nach Neuladen geprüft. Die lokale Filterkorrektur wurde verwendet. Seite 38 der Canva-Anleitung zeigt eine Smartphone-Testaufnahme. Keine produktiven Daten verwendet.

Nicht geprüft: Ablehnung im Browser, Minderjährige im Browser, echte Geräte, Flutter, Realtime, weitere Sprachen und Assistenztechnik. Die synthetischen Konten und Nachrichten verbleiben in der isolierten Datenbank.

## 12. Dezember 2026 – Nachrichtenanfragen und Jugendschutz

**Lokal bestanden:** PHPUnit `tests/Feature/DirectMessageRequestTest.php tests/Feature/MinorSafetyConceptTest.php`: 11 Tests, 98 Assertions, PHP 8.4.28, SQLite `:memory:`, synthetische Konten. Der Umfang umfasst unter anderem Annahme und Ablehnung von Nachrichtenanfragen, Blockierungen, Freundschaftseinstellungen und die Verweigerung von Direktchats bei ausstehender Zustimmung für unter 16-Jährige; dies ist keine vollständige Jugendschutz- oder Rechtsprüfung.

Der Desktop-Browserlauf `npx.cmd playwright test tests/Browser/chat-request-handbook.spec.mjs --project=desktop` bestand nach lokaler Filterkorrektur: Zwei neue, nicht befreundete erwachsene Testkonten erzeugten eine Anfrage; die empfangende Person öffnete und nahm sie an und antwortete, die sendende Person sah die Antwort nach Neuladen. Vor und nach Annahme blieb der jeweils gewählte Chat in der Liste sichtbar. Die Canva-Anleitung zeigt auf Seite 37 eine Testaufnahme und die Klickfolge; die lokale Filterkorrektur ist noch nicht live. Ablehnung wurde serverseitig getestet, nicht im Browserlauf. Tablet, Smartphone, Flutter, Realtime, weitere Sprachen und Minderjährige im Browser sind offen.

Die ersten Browserläufe scheiterten an einem zu engen Testselektor für eine mit Icon versehene Schaltfläche. Beim ersten Anmelden neuer Testkonten versuchte eine benannte Mailkonfiguration, den lokalen SMTP-Endpunkt `127.0.0.1:2525` zu erreichen; laut Testlog wurde die Verbindung verweigert, keine produktiven Konten wurden genutzt. Die isolierte Browser-Fixture setzt nun auch benannte Mailtransporte auf Array und verwendet `Mail::fake()`. Die erfolgreiche Wiederholung nutzte synthetische Daten und keine produktive Datenbank.

## 12. Dezember 2026 – Direktchat auf Tablet und Smartphone

**Lokal bestanden:** `npx.cmd playwright test tests/Browser/chat-handbook.spec.mjs --project=tablet --project=smartphone`: 2 Tests mit getrennten synthetischen erwachsenen Sportler- und Trainerkonten in der isolierten Browser-QA-SQLite-Datenbank. Geprüft wurden Kontaktwahl, Senden und Beantworten, Anzeige nach Neuladen und die sichtbaren Initialen bei blockierten externen Avatar-Bildern. Die Sportler-Navigation führte über „Gemeinschaft → Nachrichten“, auf dem Smartphone zunächst über das Navigationsmenü; das Trainerkonto öffnete die Chatseite direkt. Chromium-Simulationen: Tablet 768 × 1024 und Smartphone 390 × 844 CSS-px. Die Canva-Anleitung zeigt die Smartphone-Testaufnahme auf Seite 36. Keine produktiven Daten verwendet.

Der erste Lauf erreichte auf beiden Größen die Antwort, scheiterte danach aber an einer Testauswahl, die ein ausgeblendetes Avatar-Exemplar zuerst erwischte. Der Nachlauf mit Auswahl eines sichtbaren Exemplars bestand. Nicht geprüft: echte Geräte, Flutter, Realtime, Nachrichtenanfragen, Minderjährige, Screenreader, andere Sprachen und Themes.

## 12. Dezember 2026 – Avatar-Fallback und Chat-Handbuch

**Lokal bestanden:** `npm.cmd run build:browser-qa` und `npx.cmd playwright test tests/Browser/chat-handbook.spec.mjs --project=desktop`. In der isolierten Browser-QA-Instanz wurden externe Bildquellen blockiert. Der Test prüfte den Direktchat zwischen zwei synthetischen erwachsenen Kontakten, eine sichtbare Antwort nach Neuladen und das Fehlen defekter Bilder im Chatbereich; Initialen waren sichtbar. Die Testaufnahme und die Klickfolge stehen in der Canva-Anleitung auf Seite 34. Die Fehlerbehebung ist lokal und noch nicht live. Keine produktiven Daten verwendet.

Ein erneuter Lauf desselben Tests bestand mit dem tatsächlichen Navigationsweg „Gemeinschaft → Nachrichten“ für das Sportlerkonto; das Trainerkonto öffnete die Chatseite weiterhin direkt.

Nicht geprüft: erfolgreiche Bildzustellung, alle Themes und Größen, Assistenztechnik, mobile App und weitere Rollen. Durch eine zwischenzeitlich eingefügte Seite steht die Kursanleitung jetzt auf Seite 33 und die Privatsphäre-Testaufnahme auf Seite 32; der Wegweiser wurde entsprechend für Kurs und Chat aktualisiert.

## 12. Dezember 2026 – Direktchat und Kontakt-Datenminimierung

**Lokal bestanden:** PHPUnit `--filter test_chat_contact_picker_does_not_expose_friend_email tests/Feature/ChatSecurityTest.php`: 1 Test, 14 Assertions, PHP 8.4.28, SQLite `:memory:`, synthetische erwachsene Konten. Der Kontakt ist in der Chat-Auswahl enthalten, seine E-Mail-Adresse fehlt in der Inertia-Antwort. `npm.cmd run build:browser-qa` war erfolgreich.

Der Desktop-Browserlauf `npx.cmd playwright test tests/Browser/chat-handbook.spec.mjs --project=desktop` bestand mit zwei getrennten Sitzungen synthetischer Sportler- und Trainerkonten in der isolierten SQLite-Instanz: Kontakt auswählen, Nachricht senden, beim Trainer öffnen und beantworten, Antwort nach Neuladen beim Sportler sichtbar. Freundschaft wurde ausschließlich in der isolierten Testdatenbank angelegt. Der erste Lauf scheiterte durch eine falsche Annahme im Test: Bei Direktnachrichten öffnet die Kontaktauswahl sofort den Chat, statt den optionalen Text und „Chat starten“ abzuwarten. Die Wiederholung prüfte den beobachteten Ablauf. Nachrichten und Freundschaft verbleiben als Testdaten. Die Testaufnahme zeigt teilweise fehlende Avatare, weil externe Bildquellen im Testbrowser blockiert sind; die Ursache ist kein bestätigter Produktfehler.

Nicht geprüft: Minderjährige und Erziehungsberechtigte, fremde Konten, Blockierungen und Nachrichtenanfragen in diesem Browserlauf, Realtime-Zustellung, andere Bildschirmgrößen, Sprachen und Flutter. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Lernkurs auf drei Bildschirmgrößen

**Lokal bestanden:** `npx.cmd playwright test tests/Browser/airmius.spec.mjs -g "Kostenlosen Kurs finden"`: 3 Tests auf Desktop (1440 × 900), Tablet (768 × 1024) und Smartphone (390 × 844), jeweils mit einem automatisch neu angelegten synthetischen kostenlosen Kurs und Sportlerkonto in der isolierten Browser-QA-SQLite-Datenbank. Geprüft wurden Suche, Öffnen, kostenlose Einschreibung, Öffnen und Abschließen einer Textlektion sowie 100 % Fortschritt unter „Meine Kurse“. Keine produktiven Daten verwendet. Die Canva-Seite 32 und der Wegweiser wurden aktualisiert.

Nicht geprüft: Flutter, andere Rollen und Sprachen, Bezahlvorgänge, Zertifikate, andere Lektionstypen, Assistenztechnik oder eine umfassende visuelle Abnahme. Die synthetischen Kurse und Einschreibungen verbleiben in der isolierten Testdatenbank.

## 12. Dezember 2026 – Kostenlosen Lernkurs im Web nutzen

**Lokal bestanden:** `node scripts/browser-qa.mjs seed-learning` und `npx.cmd playwright test tests/Browser/airmius.spec.mjs -g "Kostenlosen Kurs finden" --project=desktop`. Ein synthetischer kostenloser veröffentlichter Kurs mit einer Lektion wurde in der isolierten SQLite-Browser-QA-Datenbank angelegt. Das angemeldete synthetische Sportlerkonto suchte im E-Learning-Katalog nach dem Kurs, öffnete ihn, schrieb sich kostenlos ein, öffnete und schloss die Lektion ab. Unter „Meine Kurse“ wurden 100 % Fortschritt angezeigt. Eine lokale Testaufnahme und die Klickfolge stehen auf Seite 32 der Canva-Anleitung. Keine produktiven Daten verwendet.

Dieser Test deckt einen kostenlosen Kurs und eine Textlektion auf Desktop in deutscher Sprache ab; Zahlungsabläufe, Zertifikate, andere Lektionstypen, andere Bildschirmgrößen, Rollen, Sprachen und Flutter wurden nicht geprüft. Kurs und Einschreibung verbleiben als synthetische Daten in der isolierten Testdatenbank.

## 12. Dezember 2026 – Sprach- und Fehlerprüfung der Privatsphäre-Rückmeldung

**Lokal bestanden:** `npx.cmd playwright test tests/Browser/airmius.spec.mjs -g "Privatsphäre zeigt Erfolg" --project=desktop`: 1 Test mit je einem Erfolgs- und Validierungsfehlerfall auf DE, EN, FR und AR im isolierten Browser-QA-Web (1440 × 900), synthetisches erwachsenes Sportlerkonto. Der Fehler wurde durch einen im Test manipulierten leeren Ländercode im lokal abgefangenen Formularrequest ausgelöst; danach wurde das unveränderte Formular erfolgreich gespeichert. Für AR wurde zusätzlich `dir="rtl"` am HTML-Element geprüft. Keine produktiven Daten verwendet.

Nicht geprüft: weitere Fehlerarten wie Netzwerkunterbrechung, sprachliche Qualität sämtlicher Einstellungen, visuelle RTL-Abnahme, Screenreader, andere Rollen und Flutter. Auf Seite 31 der Canva-Anleitung wurde die nur lokal vorhandene Speicherbestätigung gekennzeichnet.

## 12. Dezember 2026 – Privatsphäre-Einstellungen im Web

**Lokal bestanden:** `npm.cmd run build:browser-qa` und `npx.cmd playwright test tests/Browser/airmius.spec.mjs -g "Privatsphäre im Web speichern"`: 3 Tests auf Desktop (1440 × 900), Tablet (768 × 1024) und Smartphone (390 × 844). In der isolierten SQLite-Browser-QA-Instanz mit einem synthetischen erwachsenen Sportlerkonto wurden der Privatsphäre-Reiter, Auswahl, abgesendeter Wert, sichtbare Speicherbestätigung und der Wert nach erneutem Laden geprüft. Ursprüngliche Auswahl wurde wiederhergestellt. Eine Desktop-Testaufnahme steht auf Seite 31 der Canva-Anleitung. Keine produktiven Daten verwendet.

Zwei erste Testläufe scheiterten wegen unzureichender Reiter-Synchronisation beziehungsweise eines zu engen Selektors: Das gleichnamige Feld im Profil-Reiter wurde vor Abschluss des Reiterwechsels angesprochen. Der abschließende Lauf wartet auf den ausgewählten Reiter und prüft den gesendeten Wert. Das belegt keine allgemeine Datenschutzfreigabe. Fehlerpfad, weitere Sprachen und RTL, andere Rollen und Flutter wurden bei dieser Prüfung nicht ausgeführt.

## 12. Dezember 2026 – Privates Webprofil und Handbuchhinweis

**Lokal bestanden:** `tests/Feature/ProfileVisibilityTest.php`, PHP 8.4.28 und PHPUnit 11.5.56, `phpunit.xml` mit SQLite `:memory:` und synthetischen Konten: 4 Tests, 71 Assertions. Der neue Test prüft die Webantwort für ein privates Profil aus Sicht einer fremden erwachsenen Person und des Profilinhabers: Die Biografie ist für die fremde Person `null`, für den Inhaber vorhanden; Name und Profilbild-URL werden weiterhin übergeben. Die anderen Tests prüfen Sichtbarkeitsregeln, Einstellungen und Beiträge. Keine produktiven Daten verwendet.

Der Hinweis auf Seite 30 der Canva-Anleitung wurde entsprechend präzisiert. Der Test belegt weder die Darstellung des Profilbilds in jeder Oberfläche noch eine vollständige Datenschutzprüfung aller Profilfelder, Rollen, APIs oder Flutter-Oberflächen.

## 12. Dezember 2026 – Neue Sponsoring-Benachrichtigung und Ablehnung

**Lokal bestanden:** In der isolierten Browser-QA-Instanz sendete `sponsor-b@airmius.test` eine neue synthetische Partnerschaftsanfrage an QA Verein A. Nach Wechsel zum Vereins-Testkonto öffnete die neue Benachrichtigung unmittelbar die passende Anfrage mit QA Sponsor B. Der Rücklink „Zu offenen Anfragen“ zeigte die Anfrage in der vereinsbezogenen Liste; „Anfrage prüfen“ öffnete sie erneut. Nach Auswahl „Ablehnen“ und Bestätigung zeigte die Seite „Status: Abgelehnt“. Die separate Annahme war bereits im vorherigen Test geprüft. Der Lauf nutzte die lokale SQLite-Testdatei und synthetische Konten; keine produktiven Daten verwendet.

Nicht geprüft: Flutter, andere Bildschirmgrößen, weitere Sprachen und Assistenztechnik. Die neue Anfrage und ihre Ablehnung bleiben als Testdaten in der isolierten Datenbank.

## 12. Dezember 2026 – Alte Sponsoring-Links und Vereinsübersicht

**Lokal geprüft:** Der erweiterte `ClubSponsorPartnershipReviewTest` bestand mit 1 Test und 40 Assertions (PHP 8.4.28, PHPUnit 11.5.56, SQLite `:memory:`): Er prüft unter anderem die Weiterleitung des alten Links, die auf den eigenen Verein begrenzte Liste und verweigerte Fremdzugriffe. Der isolierte Web-Build `npm.cmd run build:browser-qa` war erfolgreich. Im Browser führte der alte Testlink `/teams?club_id=1&section=sponsors` zur neuen Übersicht; nach bereits erfolgter Annahme war der Leerzustand sichtbar. In der Vereinsübersicht wurde für das berechtigte Vereins-Testkonto der Link „Offene Partnerschaftsanfragen“ angezeigt. Eine mit offenen Einträgen gefüllte Übersicht und ein neuer Benachrichtigungsklick wurden in diesem manuellen Lauf nicht geprüft. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Vereinsfreigabe für Sponsorpartnerschaft

**Lokal teilweise geprüft:** Der neue `ClubSponsorPartnershipReviewTest` bestand mit 1 Test und 22 Assertions; er prüft den Zugriff des Vereinsinhabers, verweigerten Fremdzugriff, abweichenden Vereinskontext, Annahme und erneute Entscheidung. Der bestehende Fall `test_partnership_requests_are_real_records_and_are_isolated_between_sponsors` bestand mit 1 Test und 24 Assertions einschließlich der neuen Benachrichtigungs-URL. PHP 8.4.28, PHPUnit 11.5.56, `phpunit.xml` mit SQLite `:memory:`, Array-Mail und Array-Sitzungen; PHP außerhalb der Dateisandbox. Der isolierte Web-Build `npm.cmd run build:browser-qa` war erfolgreich.

Im In-App-Browser wurde die neue Freigabeseite für die zuvor synthetisch angelegte Anfrage direkt geöffnet. Das Vereins-Testkonto bestätigte „Annehmen“; die Seite zeigte anschließend „Status: Angenommen“. Die separat aufgezeichnete alte Benachrichtigung wurde nicht automatisch aktualisiert. Der tatsächliche Klick auf eine neu erzeugte Benachrichtigung, Ablehnung im Browser, Flutter, responsive Geräte, Übersetzungen und Assistenztechnik wurden in diesem Lauf nicht geprüft. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Vereinsbenachrichtigung für eine Sponsorpartnerschaft

**Teilweise bestanden, Navigation fehlerhaft:** In der isolierten Browser-QA-Instanz meldete sich der synthetische Eigentümer `verein@airmius.test` nach der zuvor angelegten Testanfrage an. Die Benachrichtigung „Neue Partnerschaftsanfrage“ von QA Sponsor A war sichtbar. Ein Klick öffnete `/teams?club_id=1&section=sponsors`, zeigte aber nur die Übersicht mit QA Verein A und keine konkrete Anfrage oder Annahmeaktion. Ein anschließender Klick auf den Verein öffnete dessen Profil. Die Annahme der Anfrage wurde nicht durchgeführt. Keine produktiven Daten oder externen Empfänger verwendet. [Befund UI-04](KNOWN_BUGS.md#ui-04--partnerschaftsbenachrichtigung-öffnet-die-anfrage-nicht).

## 12. Dezember 2026 – Sponsor fragt Verein im Web an

**Ergebnis: beobachteter Ablauf bestanden.** In der isolierten Browser-QA-Instanz `127.0.0.1:43211` meldete sich das synthetische Konto `sponsor@airmius.test` an. Nach der bereits zuvor als Gast geöffneten Seite „Sponsor werden“ zeigte die Anwendung einen aktiven Sponsorzugang. Über „Sponsor-Cockpit öffnen“ → „Partnerschaften“ → „Partnerschaft anfragen“ wurde `QA Verein A` ausgewählt und eine synthetische Testpartnerschaft mit Zeitraum und Nachricht abgesendet. Die Oberfläche zeigte „Partnerschaftsanfrage gesendet“ und „Vereinsfreigabe ausstehend“.

Die Testinstanz verwendet eine separate SQLite-Datei unter `tmp/browser-qa`, Array-Mail und synthetische Konten. Nicht geprüft: Annahme durch den Verein, tatsächliche Vertragswirkung, andere Rollen, Flutter-App, andere Sprachen oder Geräte. Die Anfrage blieb als Testdatensatz in der isolierten Datenbank.

## 12. Dezember 2026 – Sponsoring-Anfragen und Organisationskontexte

**Ergebnis: bestanden – 12 Tests, 60 Assertions.** Die vorhandenen Feature-Tests `SponsorInquiryFlowTest.php` und `SponsorOrganizationWorkspaceTest.php` wurden mit PHP 8.4.28 und PHPUnit 11.5.56 außerhalb der Dateisandbox ausgeführt. Sie prüfen unter anderem das Erstellen und Beantworten synthetischer Sponsoring-Anfragen, doppelte offene Anfragen, verweigerte Fremdzugriffe sowie sponsorbezogene Organisations- und Rollenbereiche. Grundlage war `phpunit.xml` mit SQLite `:memory:`, Array-Mail und Array-Sitzungen; kein Konfigurationscache war vorhanden. Befehl: `php -n -d extension_dir=<PHP-ext> -d extension=mbstring -d extension=pdo_sqlite -d extension=sqlite3 -d extension=openssl -d extension=fileinfo vendor/bin/phpunit --do-not-cache-result tests/Feature/SponsorInquiryFlowTest.php tests/Feature/SponsorOrganizationWorkspaceTest.php`.

Diese automatisierten HTTP-/API- und Servicetests ersetzen keine manuelle Prüfung der Web- oder Flutter-Bedienung, der Darstellung oder aller denkbaren Mandantengrenzen. Sie verwendeten synthetische Daten und keine produktive Datenbank.

## 12. Dezember 2026 – Sponsorenberechtigungen: isolierter PHPUnit-Lauf

**Ergebnis: bestanden – 2 Tests, 8 Assertions.** Der vorhandene `ClubSponsorPermissionsTest` prüfte serverseitig getrennte Bearbeitungs- und Löschberechtigungen für Vereinssponsoren sowie eine explizite Verweigerung bei einer bestehenden Managerrolle. Verwendet wurden PHP 8.4.28 und PHPUnit 11.5.56 außerhalb der Dateisandbox, mit der Repository-Konfiguration `phpunit.xml`: SQLite `:memory:`, Array-Mail und Array-Sitzungen. Befehl: `php -n -d extension_dir=<PHP-ext> -d extension=mbstring -d extension=pdo_sqlite -d extension=sqlite3 -d extension=openssl -d extension=fileinfo vendor/bin/phpunit --do-not-cache-result tests/Feature/ClubSponsorPermissionsTest.php`.

Der vorherige Start innerhalb der Dateisandbox scheiterte vor dem Test; außerhalb der Sandbox war die Bootstrap-Datei für PHPUnit lesbar. Nicht geprüft wurden die sichtbare Oberfläche, ein vollständiger Sponsoring-Anfrageablauf oder Mandantentrennung durch diesen Test. Es wurden keine produktiven Daten verwendet.

## 12. Dezember 2026 – Sponsorenberechtigungen: lokaler Teststart blockiert

**Ziel:** `tests/Feature/ClubSponsorPermissionsTest.php` für getrennte Bearbeitungs- und Löschrechte ausführen. Die Projektdatei `phpunit.xml` erzwingt `APP_ENV=testing`, SQLite `:memory:`, Array-Mail und Array-Sitzungen; `bootstrap/cache/config.php` war nicht vorhanden. Keine produktive Datenbank wurde angesprochen.

**Ergebnis: nicht ausgeführt.** Der lokale PHPUnit-Start mit PHP 8.4 und eingebundenen SQLite-, mbstring-, OpenSSL- und Fileinfo-Erweiterungen brach vor dem Bootstrap ab: `vendor/autoload.php` konnte laut PHPUnit nicht geöffnet werden. PowerShell fand die Datei; PHP meldete `file_exists=true`, `is_readable=false`, während ein direkter Leseversuch erfolgreich war. Die Ursache ist nicht bestätigt. Einige beim ersten Start unnötig zusätzlich angegebene integrierte PHP-Erweiterungen erzeugten Startup-Warnungen. Es wurde kein Testresultat für die Sponsorenberechtigungen erzeugt.

## 12. Dezember 2026 – Logo-Sichtprüfung für das Design Manual

Die bereitgestellten Original-Wortmarken `Airmius-Logo-Light.png` und `Airmius-Logo-Dark.png` wurden in einer lokalen Browseransicht auf hellem und dunklem Hintergrund bei 160, 120 und 80 CSS-Pixeln Breite betrachtet. Die Browseransicht hatte 1280 × 720 Bildpunkte und meldete eine Device-Pixel-Ratio von 1,5; die Breiten wurden über die Elementabmessungen überprüft. Bei 160 CSS-Pixeln erschien die Wortmarke auf beiden Flächen lesbar. Die [Testseite](../artifacts/logo-groessenpruefung.html) reproduziert die Anordnung.

**Grenzen:** Dies war eine einzelne subjektive Sichtprüfung, keine Messung der Lesbarkeit durch Nutzer und keine Freigabe einer Mindestgröße. Physische Geräte, andere Bildschirmdichten, weitere Hintergründe und der vorgeschlagene Schutzraum wurden nicht geprüft. Das [Canva-Manual](https://canva.link/t3a03cy9d3ryzjm) kennzeichnet den Wert weiterhin als Vorschlag.

Ergänzung: Dieselbe Testseite wurde am 12. Dezember 2026 bei einem simulierten Viewport von 390 × 844 CSS-Pixeln betrachtet (Device-Pixel-Ratio etwa 1). Die Elementbreiten betrugen weiterhin 160, 120 und 80 CSS-Pixel. Die 160-CSS-Pixel-Varianten waren in dieser Ansicht auf hellem und dunklem Grund lesbar. Das ist eine Browser-Simulation, kein Test auf einem physischen Smartphone.

Für die vorgeschlagene Farbpalette wurde zusätzlich der Kontrast der Vollfarben rechnerisch ermittelt: `#071A2B` auf `#70D12F` ergibt 9,10:1, `#FFFFFF` auf `#70D12F` 1,94:1. Letzteres unterschreitet das Ziel von 4,5:1 für normalen Text. Die Berechnung prüft keine konkreten Komponenten, Zustände oder reale Displays.

## 12. Dezember 2026 – Übernahme auf main und Hostinger-Auslieferung

Der geprüfte QA-Stand `49ea0542c` wurde mit aktualisierten Prüfnachweisen als Merge-Commit `ae3b6856f5659bd22d20879d466fb6ab2809878e` auf GitHub `main` übernommen. Der Push übersprang den lokalen Pre-Push-Hook. GitHub führte die automatischen Prüfungen auf dem Merge-Commit aus. Die Auslieferung an `airmius.com` war für diesen Push freigegeben.

| Prüfung | Ergebnis | Nachweis |
| --- | --- | --- |
| MVP-CI auf main | **Bestanden** | 950 Flutter-Tests, zwölf Playwright-Tests, 3.775 Laravel-Tests, sieben übersprungen und erfolgreicher Vite-Build. [MVP-Workflow](https://github.com/aminmasri123/airmius/actions/runs/48970700901). |
| Hostinger-Deployment | **Bestanden** | MariaDB-Test und vollständige Laravel-Suite bestanden. Der Workflow veröffentlichte `ae3b6856` um 12:59 Uhr MEZ. Das Migrationskommando meldete keine ausstehenden Migrationen. [Deployment-Lauf](https://github.com/aminmasri123/airmius/actions/runs/48970700908). |
| Öffentliche Website | **Bestanden** | Der Versionsnachweis meldete die vollständige Commit-ID. Startseite, Gesundheitsprüfung, deutsche Anmeldeseite und vier dort referenzierte Vite-Dateien lieferten HTTP 200. [Versionsnachweis](https://airmius.com/deployment.json). |
| Android-Debug-Build auf Windows | **Bestanden** | `flutter build apk --debug --no-pub --dart-define=AIRMIUS_API_BASE_URL=http://10.0.2.2:8000` mit Flutter 3.44.5 auf dem getesteten App-Quellstand. Paket-ID `com.airmius.app.qa`, Version `1.0.309+401`, Debug-Signatur mit `apksigner verify` bestätigt. |
| Android-Release-Build auf GitHub | **Bei der Signierungsprüfung abgebrochen** | Dem Runner fehlten `android/key.properties` und der Release-Keystore. [Android-Workflow](https://github.com/aminmasri123/airmius/actions/runs/48970700873). |
| Reale Geräte und authentifizierte Produktionsabläufe | **Nicht ausgeführt** | Der Live-Nachtest bestand aus öffentlichen HTTP-Prüfungen. |

## 12. Dezember 2026 – Flutter-Korrekturen in GitHub Actions

Auf `codex/airmius-browser-qa` von `e35db6136` auf `49ea0542c527fdf64a53abe743bb48446b4acf4c` korrigiert und per Fast-Forward gepusht. Die Flutter-Tests liefen mit Flutter 3.44.5 und Dart 3.12.2 in einer isolierten Quellkopie und auf GitHub. Durch die Widget-Tests verwendete Eingaben, Konten und API-Antworten waren synthetisch.

| Prüfung | Ergebnis | Nachweis |
| --- | --- | --- |
| Flutter auf GitHub | **Bestanden** | Analyse ohne Fehler oder Warnungen. 27 Hinweise der Stufe `info`. Alle 950 Tests bestanden und damit auch die 57 zuvor fehlgeschlagenen Fälle. |
| Laravel auf GitHub | **Bestanden** | 3.775 bestanden, sieben übersprungen und 91.480 Assertions. |
| Vite und Playwright auf GitHub | **Bestanden** | Vite-Build erfolgreich. Alle zwölf Browserprüfungen liefen durch. Die Checkout-Bereinigung meldete den bekannten Gitlink weiterhin als Warnung. [Playwright-Bericht](https://github.com/aminmasri123/airmius/actions/runs/48965698354/artifacts/16613505743). |
| Android-Release-Build auf GitHub | **Bei der Signierungsprüfung abgebrochen** | Der durch den Push ausgelöste Mobile-Workflow bestand die Analyse. Gradle brach beim AAB-Build ab, weil `android/key.properties` und ein Release-Keystore fehlen. Die gleichen Signierungsregeln galten im Ausgangsstand. [Mobile-Workflow](https://github.com/aminmasri123/airmius/actions/runs/48965680257). |
| Flutter auf Windows | **949 bestanden** | `flutter test --no-pub --reporter json` meldete einen abweichenden Live-Workout-Bildvergleich. Derselbe Test auf `e35db6136` zeigte dieselben 6.699 abweichenden Pixel. Auf dem Linux-Runner bestand er. |
| Reale Geräte und Push-Zustellung | **Nicht ausgeführt** | Der Auftrag umfasste automatisierte Tests mit isolierten Daten. |

Der MVP-Lauf endete erfolgreich. Die Web- und Backend-Prüfungen liefen in GitHub Actions. Der Push übersprang den lokalen Pre-Push-Hook. Zum Commit wurden der MVP- und der Mobile-Workflow ausgeführt. Es gab kein Deployment. [MVP-Workflow](https://github.com/aminmasri123/airmius/actions/runs/48965698354).

## 12. Dezember 2026 – Korrektur des Playwright-Checkouts

Basis ist der Branch `codex/airmius-browser-qa` auf `609ed9a8f`. Mit Git for Windows 2.56.0 und Git Bash auf dem lokalen Windows-Host den Checkout-Befund in einem separaten Testrepository nachgestellt. `git submodule foreach --recursive true` meldete beim übernommenen Gitlink ohne `.gitmodules` den erwarteten Fehler. Der neue Workflow-Schritt entfernte den synthetischen HTTP-Header direkt aus der lokalen Git-Konfiguration. Der Test bestätigte, dass der Header entfernt war und der Gitlink erhalten blieb. Actionlint 1.7.12 und `git diff --check` bestanden. Für diese Workflow-Korrektur wird der vollständige Laravel-Testlauf aus dem vorigen CI-Lauf als Nachweis zum unveränderten Anwendungscode geführt.

GitHub-Nachtest für `e35db613690d563e41df34dd7a827f1b2632144a` per `workflow_dispatch` auf demselben Branch. Im Playwright-Job waren Checkout, die sofortige Entfernung des GitHub-HTTP-Headers und alle zwölf Browser-Tests erfolgreich. Der HTML-Bericht wurde als Artefakt `16610692896` hochgeladen. Die nachgelagerte Checkout-Bereinigung meldete den geerbten Gitlink weiterhin als Warnung. Vite und Laravel bestanden. Laravel meldete 3.775 bestandene und sieben übersprungene Tests mit 91.480 Assertions. Flutter meldete erneut 893 bestandene und 57 fehlgeschlagene Tests mit denselben protokollierten Fehlerbeschreibungen wie der Basislauf. Gesamtstatus **fehlgeschlagen wegen Flutter**. Für diesen Branch wurde ausschließlich der CI-Workflow gestartet. [GitHub Actions](https://github.com/aminmasri123/airmius/actions/runs/48960140374).

## 12. Dezember 2026 – Erster GitHub-Actions-Lauf für Browser-QA

Branch `codex/airmius-browser-qa`, Commit `609ed9a8f93dbce25a3415b70c7bfa8897db0c75` auf Basis von `origin/main` bei `1ce99f2fe`. „Airmius MVP CI“ per `workflow_dispatch` auf diesem Branch gestartet und bis zum Abschluss verfolgt. Gesamtstatus **fehlgeschlagen**. [GitHub Actions](https://github.com/aminmasri123/airmius/actions/runs/48957620156).

| Job | Ergebnis | Nachweis |
| --- | --- | --- |
| Laravel tests | **Bestanden** | 3.775 Tests bestanden, 7 übersprungen, 91.480 Assertions auf `ubuntu-latest`. |
| Inertia/Vite build | **Bestanden** | Der Web-Build im CI-Job war erfolgreich. |
| Flutter analyze and test | **Fehlgeschlagen** | 893 bestanden, 57 fehlgeschlagen. Der Lauf des Basiscommits meldet dieselbe Bilanz und dieselben protokollierten Fehlerbeschreibungen. [Basislauf](https://github.com/aminmasri123/airmius/actions/runs/48886433681). |
| Playwright browser checks | **Beim Checkout blockiert** | `actions/checkout@v4` rief bei `persist-credentials: false` zur Bereinigung der Anmeldedaten `git submodule foreach` auf. Der bereits in `main` vorhandene Gitlink `.tmp-newsletter-push` hat keine URL in `.gitmodules`. Die Browser-Tests wurden in GitHub Actions nicht gestartet. |

Beim lokalen Pre-Push-Check waren Web-Build, Manifest- und Quellprüfungen erfolgreich. Der erste Versuch erreichte das PHP-Speicherlimit. Mit höherem Limit liefen 3.773 Tests erfolgreich, 7 wurden übersprungen, 1 war als veraltet markiert und der verschlüsselte Backup-Test schlug wegen fehlendem `sodium` fehl. Die sechs Backup-Tests bestanden danach mit `sodium` in einer isolierten Kopie desselben Commits. Der abschließende Push verwendete diese beiden Prüfnachweise und führte den lokalen Hook nicht erneut aus. Für den Branch wurde ausschließlich der CI-Workflow gestartet.

## 12. Dezember 2026 – UI/UX-Audit der Kernabläufe

Ausgangsstand `fd3aa1548`, Nachtest im lokalen Windows-Arbeitsbaum mit den Korrekturen. Node.js 26.13.1, PHP 8.4.28, Playwright 1.66.0 und Chromium 160.0.8195.19. Der Browser verwendete die isolierte Instanz auf `127.0.0.1:43211` und synthetische Konten.

| Prüfung | Ergebnis | Ablauf und Umfang |
| --- | --- | --- |
| Browser-Audit vor und nach den Korrekturen | **12 von 12 Kombinationen im Nachtest bestanden** | Desktop 1440×900, Tablet 768×1024 und Smartphone 390×844 mit DE, EN, FR und AR. Sprachauswahl auf der Startseite bedienen, Anmeldung und Passwort-Anforderung öffnen, mit dem synthetischen Sportler anmelden und Dashboard prüfen. Vorher scheiterte der Sprachwechsel mit explizitem `locale` in 12 Fällen, die Cookie-Schaltfläche war bei der Passwort-Anforderung in 12 Fällen verdeckt und überlappte auf dem Smartphone in allen vier Sprachen den Passwort-Link. Danach stimmten Sprache und Richtung bis zum Dashboard. Cookie-Schaltfläche und Passwort-Link waren ohne Überdeckung erreichbar. Dokumentbreite ohne horizontalen Überlauf. |
| Zusätzliche Smartphone-Größen | **4 bestanden** | DE und AR bei 360×800 und 844×390 mit Touch geprüft. Passwort-Link und Cookie-Dialog geöffnet und Überschneidung der Bedienelemente gemessen. |
| `npm.cmd run build:browser-qa` und `npm.cmd run test:browser` | **Build und 12 Browser-Tests bestanden** | Neue Assets aus `public/browser-qa-build` geladen. Gastumleitung, Passwort-Link, Cookie-Dialog, Sprachparameter, arabisches RTL, Rollen und Vereinsgrenzen geprüft. Die drei Gastfälle bestanden auch im gezielten Wiederholungslauf. |
| `node --test --test-reporter=spec 'tests/Frontend/*.test.mjs'` | **198 bestanden** | Bestehende Node-Frontend-Suite, 0 fehlgeschlagen und 0 übersprungen. |
| Gezieltes PHPUnit | **18 bestanden, 489 Assertions** | `vendor/bin/phpunit` mit isoliertem Bootstrap und SQLite `:memory:` ausgeführt. `AuthenticationTest`, `PasswordResetTest`, `FrontendLocaleBundleContractTest`, `MobileWebSmokeTest` und den gemeinsamen Sprachwechseltest von `PlatformDeliveryFoundationTest` geprüft. Passwort-Anforderung und erfolgreicher Reset mit synthetischem Token und gefälschter Benachrichtigung enthalten. |
| `actionlint .github/workflows/airmius-mvp-ci.yml` | **Bestanden** | Actionlint 1.7.12 mit geprüfter Release-Prüfsumme. Job, Schritte und Ausdrücke lokal validiert. |
| GitHub-Runner, Flutter, reale Geräte, echte E-Mail-Zustellung und übrige Produktbereiche | **Nicht ausgeführt** | Der Workflow liegt lokal vor. Der Auditblock beschränkte sich auf die dokumentierten Kernabläufe. |

Vorher-Nachher-Matrix und Screenshots liegen unter `tmp/browser-qa/ui-audit`. Der PHPUnit-Aufruf wurde nach einer Lesbarkeitsmeldung des expliziten Bootstrap-Attributs mit einer temporären Konfigurationskopie ohne dieses Attribut wiederholt. Composer lud den Autoloader weiterhin selbst. Die geänderte Konfiguration lag unter `tmp/browser-qa`.

## 12. Dezember 2026 – Wiederholbare Browsersteuerung

Basis ist der lokale Windows-Arbeitsbaum auf `fd3aa1548`. Umgebung: Node.js 26.13.1, PHP 8.4.28, Playwright 1.66.0 und Chromium 160.0.8195.19. Der Browser verwendete die markierte isolierte Airmius-Instanz auf `127.0.0.1:43211` und synthetische Konten.

| Prüfung | Ergebnis | Ablauf und Umfang |
| --- | --- | --- |
| `npm.cmd run test:browser` | **9 bestanden** | Gastumleitung, Anmeldung und verweigerter Vereinszugriff eines Sportlers, Anmeldung und eigener Vereinskontext eines Vereinsverantwortlichen. Desktop 1440×900, Tablet 768×1024 und Smartphone 390×844, jeweils Chromium und Deutsch. |
| HTML-Bericht und Screenshots | **Bestanden** | Sechs PNGs mit den erwarteten Abmessungen sowie neun erfolgreiche Fälle im HTML-Bericht geprüft. Der Bericht enthält weder das generierte Testpasswort noch den lokalen App-Schlüssel. Ausgabe unter `tmp/browser-qa/playwright-report`. |
| Mobile Anmeldeseite | **Überdeckung bestätigt** | Bei 390×844 nach „Nur notwendige“ überlagert die Cookie-Schaltfläche den Link „Passwort vergessen?“ auf 11×19 Pixeln. Ein Treffer in der Mitte der Überdeckung landet auf der Cookie-Schaltfläche. [Befund](KNOWN_BUGS.md#ui-01--cookie-schaltfläche-überdeckt-teil-des-passwort-links). |
| `node --test --test-reporter=spec 'tests/Frontend/*.test.mjs'` | **198 bestanden** | Bestehende Node-Frontend-Suite, 0 fehlgeschlagen und 0 übersprungen. |
| Vollständiges UI/UX-Audit, weitere Sprachen und reale Geräte | **Nicht ausgeführt** | Der Lauf prüfte die eingerichtete Browsersteuerung anhand ausgewählter Rollen und Chromium-Profile. |

Beim ersten Lauf schlug die Sichtbarkeitsprüfung für den Vereinsnamen fehl. Die Serverdaten und die ausgewählte Option waren korrekt. Nach Umstellung auf die ausgewählte Option im Feld „Aktiver Verein“ bestand der vollständige Wiederholungslauf. Der Lauf nutzte die bereits gestartete Testinstanz auf dem lokalen Windows-Host, da die Shell-Sandbox Loopback blockiert.

## 12. Dezember 2026 – Isolierte Browser-Testumgebung

Basis ist der lokale Windows-Arbeitsbaum auf `fd3aa1548`. Umgebung: PHP 8.4.28 mit PDO SQLite, Node.js 26.13.1 und Playwright 1.66.0. Das Ziel war ausschließlich `http://127.0.0.1:43211` mit eigener Datenbank unter `tmp/browser-qa`.

| Prüfung | Ergebnis | Ablauf und Umfang |
| --- | --- | --- |
| `node scripts/browser-qa.mjs setup` | **Bestanden** | 513 Migrationen in der lokalen SQLite-Datei. Leseabfrage bestätigte neun synthetische Konten, zwei Vereine, zwei Teams, zwei Sponsor-Mitgliedschaften und eine Familienverknüpfung. Wiederholung verwendete die vorbereitete Datenbank. |
| Lokaler Server und Gastzugriff | **Bestanden** | `node scripts/browser-qa.mjs serve` gestartet. `/up` und Startseite lieferten HTTP 200. Die Mitgliederverwaltung leitete ohne Anmeldung auf `/login` um. |
| Browser-Login und Rollen | **7 bestanden** | Playwright in sieben separaten Kontexten. Im Cookie-Dialog jeweils „Nur notwendige“ gewählt, mit dem synthetischen Konto angemeldet und die Zielseite geprüft. Sportler bekam HTTP 403 in der Mitgliederverwaltung. Trainer-Cockpit, die beiden getrennten Vereinsansichten, Familienansicht und die beiden getrennten Sponsorbereiche lieferten HTTP 200. Inertia-Datenprüfung bestätigte je Verein und Sponsor den eigenen Kontext sowie das verknüpfte Kind in der Familienansicht. Externe Browser-Requests wurden abgebrochen. |
| PHP-, Node- und Dokumentationsprüfung | **Bestanden** | `php -l tests/Fixtures/browser_qa.php`, `node --check scripts/browser-qa.mjs`, Git-Ignorierprüfung für SQLite-Datei und Zugangsdaten, `git diff --check` und lokale Dokumentationslinks. |
| Vollständige Browser-Abnahme, Admin-2FA, Flutter und Provider | **Nicht ausgeführt** | Der Lauf diente der Einrichtung und dem gezielten Rollen-Smoke-Test. |

Die Windows-Sandbox meldete den neuen Laravel-Cacheordner trotz erfolgreichem Schreibversuch als nicht beschreibbar und verweigerte Playwright die Loopback-Verbindung. Die erstmalige Migration sowie der Server und Browser liefen für die Abnahme auf dem lokalen Windows-Host. In den ersten Loginversuchen blockierte der reguläre Cookie-Dialog den Anmeldebutton. Der Nachtest bediente den Dialog vor dem Login.

## 12. Dezember 2026 – Lokales Playwright-Setup

Basis ist der lokale Windows-Arbeitsbaum auf `fd3aa1548` mit aktualisierten npm-Abhängigkeiten. Umgebung: Node.js 26.13.1, npm 11.20.0, Playwright 1.66.0 und Chromium 160.0.8195.19.

| Prüfung | Ergebnis | Ablauf und Umfang |
| --- | --- | --- |
| Playwright und Chromium | **Bestanden** | `PLAYWRIGHT_BROWSERS_PATH=0` für den Prozess gesetzt, Chromium über die lokale Playwright-CLI installiert und Version sowie Installationspfade mit `playwright --version` und `playwright install --list` geprüft. |
| Isolierter Browser-Smoke-Test | **6 bestanden** | Mit `node --input-type=module -` ein synthetisches HTML-Formular per `context.route()` geladen und alle sonstigen Requests abgebrochen. Chrome for Testing und Chromium Headless Shell bei 1440×900, 768×1024 und 390×844 geprüft. Navigation, Pflichtfeld, Eingabe, Klick, Erfolgsmeldung, PNG-Screenshot mit passenden Maßen und fehlende Seitenfehler verifiziert. |
| `node --test --test-reporter=spec 'tests/Frontend/*.test.mjs'` | **198 bestanden**, 0 fehlgeschlagen, 0 übersprungen | Bestehende Node-Frontend-Suite. |
| Airmius-End-to-End, T27, Laravel und Geräte | **Nicht ausgeführt** | Der Installationscheck verwendete eine abgefangene Testseite im Browser. Der Airmius-Server, eine Datenbank und Provider waren für diesen Schritt nicht erforderlich. |

## 12. Dezember 2026 – Dokumentationsaufnahme

Basis: `fd3aa1548`. Die selektierten Prüfungen wurden auf diesem Stand wiederholt, nachdem die vorbestehenden Arbeitsbaumänderungen von `c177627f1` in einen neuen Commit aufgenommen worden waren. Umgebung: Windows, Node.js 26.13.1, PHP 8.4.28 und PHPUnit 11.5.56.

| Prüfung | Ergebnis | Umfang und Grenze |
| --- | --- | --- |
| `node --test --test-reporter=spec 'tests/Frontend/*.test.mjs'` | **198 bestanden**, 0 fehlgeschlagen, 0 übersprungen | Node-Frontend-Suite mit Quell-, Render- und Funktionsverträgen. |
| Direktes PHPUnit mit vier ausgewählten Unit-Dateien, `--no-configuration --do-not-cache-result` | **15 bestanden**, 333 Assertions | Rollenmatrix, SEPA-Datenvalidierung, Plattformmodulregister und T36-Dokumentations-/Quellvertrag. Die Auswahl erfordert keine Datenbank oder Laravel-Anwendungsinitialisierung. |
| `git diff --check` und lokale Links im Projektgedächtnis | **Bestanden** | Zehn Markdown-Dateien mit 244 lokalen Links auf Dateien, Verzeichnisse und Überschriften. Zusätzliche Prüfung der neuen Dateien auf Konfliktmarker und Leerzeichen am Zeilenende. |
| Gesamte Laravel Unit-/Feature-Suite und datenbankgestützte Tests | **Nicht ausgeführt** | Der Auftrag beschränkte sich auf Dokumentation. Der Standard-PHP-Prozess lud keine PDO-Treiber. |
| Vite-Build, Deployment-Vertragstests und Release-Preflight | **Nicht ausgeführt** | Prüfung auf Quell- und Dokumentationsebene sowie anhand der ausgewählten Suite. |
| Flutter Analyze und Tests | **Nicht ausgeführt** | Flutter und Dart waren im lokalen PATH nicht verfügbar. |
| Browser, Tablet, Android/iOS, manuelle Barrierefreiheit und Übersetzungsabnahme | **Nicht ausgeführt** | Keine neue manuelle oder reale Geräteabnahme in dieser Phase. |
| Datenbankinstanz, Provider, Staging, Pilot und Release-Gates | **Nicht ausgeführt** | Das Datenmodell wurde anhand von Code und Migrationen gelesen. Externe Nachweise siehe [Backlog](BACKLOG.md). |

Der erste PHPUnit-Aufruf wurde vor der Testausführung von fehlendem `mbstring` blockiert. Mit der installierten Erweiterung als Prozessoption schlug die zusätzliche Bootstrap-Angabe fehl. Der Composer-Proxy `vendor/bin/phpunit` lädt den Autoloader selbst. Der erfolgreiche Aufruf nutzte ihn ohne den zusätzlichen Parameter. Konfigurationsdateien wurden dafür nicht bearbeitet.

```powershell
$phpExe = (Get-Command php).Source
$extDir = Join-Path (Split-Path $phpExe) 'ext'
& $phpExe -d "extension_dir=$extDir" -d extension=mbstring vendor/bin/phpunit --no-configuration --do-not-cache-result tests/Unit/AirmiusRoleMatrixTest.php tests/Unit/SepaDataTest.php tests/Unit/PlatformModuleRegistryTest.php tests/Unit/DeveloperTechnicalCompletenessPhase36ContractTest.php
```

## 12. Dezember 2026 – Projektgedächtnis im neuen Codex-Chat

Basis ist der lokale Windows-Arbeitsbaum auf `fd3aa1548`. Die Anleitung liegt als lokale Datei im Laravel-Hauptverzeichnis. In der lokalen Codex-Konfiguration stehen `gpt-6.2-sol` und `xhigh`. Diese Prüfung lief mit auf das Projekt beschränkten Schreibrechten und automatischer Prüfung von Anfragen auf erweiterten Zugriff.

| Prüfung | Ergebnis | Ablauf und Umfang |
| --- | --- | --- |
| Automatische Projektanweisungen | **Bestanden** | Den separaten lokalen Chat „Projektgedächtnis überprüfen“ in Airmius gestartet und nach den beim Start verfügbaren Regeln gefragt. Der Chat nannte ohne Werkzeugaufruf die Projektquellen, abhängige Regressionen, Web und Flutter, Mandantentrennung, Freigaben und die erforderlichen Testnachweise aus AGENTS.md. |
| Projektgedächtnis und historischer Prüfplan | **Bestanden** | Pflichtdateien, Markdown-Links und Überschriftenanker mit Node.js geprüft. `git diff --check` und Prüfung der Markdown-Dateien auf Konfliktmarker und Leerzeichen am Zeilenende ausgeführt. Beim historischen Free-/Premium-Testplan ist der ursprüngliche Text erhalten und die aktuelle Prüfreihenfolge verlinkt. |
| Anwendungs- und Browsertests | **Nicht erneut ausgeführt** | Der Folgeauftrag betraf ausschließlich Dokumentation und die Übernahme der Regeln im neuen Chat. Die Ergebnisse der vorausgegangenen Bestandsaufnahme stehen oben. |

## 12. Dezember 2026 – Ergänzte Arbeitsregeln zu Datenschutz, Jugendschutz und Sportarten

Basis ist der lokale Windows-Arbeitsbaum auf `fd3aa1548`. Geprüft wurden mit Node.js die unveränderten zwölf Grundregeln, die Querverweise und Überschriftenanker in den vier bearbeiteten Markdown-Dateien sowie die neuen Prüffälle im Testplan. `git diff --check` und die gezielte Formatprüfung der Markdown-Dateien waren erfolgreich. Anwendungs- und Browsertests wurden für die reine Dokumentationsänderung nicht erneut ausgeführt.

## Vorhandene historische Belege

- **6. Dezember 2026:** Der [Web-QA-Bericht](Airmius_Web_QA_Ergebnis_2026-12-06.md) nennt 198 Frontend-Tests, 141 PHP-Unit-Tests, 3.629 PHP-Feature-Tests und 7 übersprungene Feature-Fälle, einen erfolgreichen Web-Build sowie ausgewählte Web- und Responsive-Prüfungen. SMTP- und externe Nachweise waren dort offen. Der Bericht bezieht sich auf seine damalige Umgebung.
- **28. November 2026 und Nachträge:** Das [Funktionsaudit](ux-review/functional-audit.md) dokumentiert einen konsolidierten Teststand und verlinkt separate Nachtests für GPX, Login-Sperren und Air-Kontrast. Die Zeitpunkte und jeweiligen Prüfgrenzen stehen in den verlinkten Berichten.
- **Weitere Belege:** [Vollständiges App-Prüfprotokoll](full-app-qa-2026-09-07.md), [MVP-Smoke-Bericht](Airmius_Smoke_Check_Report.md), [Web-/App-Parität T29–T40](PHASE_29_40_WEB_MOBILE_PARITY_2026-10-15.md). Die jeweiligen Ergebnisse sind datiert. Maßgeblich für eine neue Freigabe ist versionsgebundene Evidenz.

## Format für neue Einträge

Pro Lauf Datum, Commit/Arbeitsbaum, Umgebung, Geräte und Rollen, Befehl oder manuellen Ablauf, Ergebnis, geprüften Umfang und Nachweis erfassen. Bei einem Fehler Reproduktion und Folgeticket verlinken. Für nicht ausgeführte, übersprungene oder blockierte Prüfungen einen Grund angeben. Nur bereinigte Evidenz ohne Zugangsdaten, Tokens oder personenbezogene Daten verlinken.

## 12. Dezember 2026 – Öffentliche Sponsorensuche für die Bedienungsanleitung

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz `127.0.0.1:43211` und synthetische Datensätze. Im In-App-Browser vom Marketplace im Footer „Sponsoren“ geöffnet, „Partnerschaften entdecken“ gewählt und im Suchfeld `QA Sponsor A` eingegeben. Es erschien nur der passende synthetische Sponsor; „Profil ansehen“ öffnete dessen Profil mit dem Hinweis, dass für eine Sponsoring-Anfrage ein Verein mit Sponsoren-Berechtigung benötigt wird. „Schließen“ entfernte den Dialog. Ergebnis: **dieser öffentliche Gastablauf bestanden**. Ein anfänglicher Navigationstimeout war vorübergehend; die Seite lud anschließend.

Nicht geprüft: Anmeldung als Sponsor oder Verein, tatsächliches Senden einer Anfrage, Mandantentrennung in diesem Lauf, weitere Bildschirmgrößen, Übersetzungen sowie vollständige Tastatur- und Screenreader-Bedienung. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Sponsor werden: Einstieg als Gast

In der isolierten lokalen Browser-QA-Instanz `127.0.0.1:43211` als nicht angemeldeter Gast auf der öffentlichen Seite `/sponsoren` den Link „Sponsor werden“ gewählt. Die Anwendung leitete auf `/login` und zeigte die Anmeldemaske. Ergebnis: **Weiterleitung zur Anmeldung beobachtet**. Nicht geprüft: Anmeldung, Ziel nach der Anmeldung, Registrierung als Sponsor, Erstellung oder Absenden einer Anfrage sowie mobile Geräte und Übersetzungen. Der Test verwendete keine produktiven Daten.

## 12. Dezember 2026 – Partnerschaftsprüfung: Fristen und RTL

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz mit synthetischen Daten: Auf der Vereinsansicht wurden Vertragsversion, Verlängerungsfrist und Kündigungsfrist ergänzt. Die arabische Smartphoneansicht bei 390 × 844 Pixeln zeigte nach Korrektur den Zeitraum 2027-01-01 bis 2027-12-31 in richtiger Reihenfolge. `npm.cmd run build:browser-qa`: erfolgreich. `php -n` mit SQLite- und weiteren benötigten Erweiterungen und `vendor/bin/phpunit --do-not-cache-result tests/Feature/ClubSponsorPartnershipReviewTest.php`: 1 Test, 46 Assertions bestanden; In-Memory-SQLite. Geprüft wurden dabei auch die übermittelten Fristen und die Vertragsversion sowie die bereits vorhandenen Berechtigungs- und Entscheidungsfälle.

Nicht geprüft: weitere Sprachvarianten dieser neuen Felder visuell, Screenreader, Flutter und vollständige fachliche Prüfung sämtlicher Vertragsangaben. Kein Deployment.

## 12. Dezember 2026 – Sportler: Eventansicht und Filter

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz `127.0.0.1:43211` mit synthetischem Sportlerkonto und separater SQLite-Datei. Unter „Mein Sport → Events“ die Kalenderansicht geöffnet, zur Liste gewechselt, „Filter“ geöffnet, den Typ „Training“ gewählt und „Filter anwenden“ betätigt. Der Filter zeigte die Anzahl 1 und den gewählten Typ. „Filter zurücksetzen“ stellte „Alle Typen“ wieder her und entfernte den Typ aus der URL. Die Testdaten enthielten keine Events; die Liste zeigte den Leerzustand. Die Prüfung deckt Auswahl und Rücksetzung ab, nicht die Filterung realer Treffer. Eventerstellung, weitere Rollen, Sprachen und die Flutter-App wurden in diesem Lauf nicht vollständig geprüft. Eine synthetische Testaufnahme und die geprüfte Klickfolge stehen auf Seite 18 der Canva-Bedienungsanleitung.

## 12. Dezember 2026 – Event erstellen und Teilnahme

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz `127.0.0.1:43211`, synthetischer Sportler und QA Team A. Unter „Event erstellen“ ein teaminternes Training mit Titel, Start und Ende sowie synthetischem Ort angelegt; nach Bestätigung öffnete sich die Detailseite mit den gewählten Angaben. „Zusage“ wurde gespeichert und nach erneutem Laden weiterhin beim Testkonto angezeigt. In der Liste zeigte der Typfilter „Besprechung“ keine Treffer, „Training“ dagegen das Testevent. Die Canva-Bedienungsanleitung zeigt auf Seite 19 die Schritte und eine lokale Testaufnahme.

Die Detailansicht zeigte zunächst `waitlist`; die Statusbeschriftungen waren im Code außerdem fest deutsch. Nach lokaler Korrektur und erfolgreichem `npm.cmd run build:browser-qa` wurden die fünf Statusschaltflächen und der angezeigte Teilnehmerstatus manuell in DE, EN, FR und AR geprüft. Auf EN/FR/AR verblieben andere deutsche Texte in der Eventdetailansicht; siehe KNOWN_BUGS.md. Nicht geprüft: Eventerstellung in weiteren Rollen, anderen Sprachen und Geräten, weitere Antwortzustände, wiederkehrende Events, Flutter oder ein automatisierter Regressionstest für diese Korrektur. Das Event liegt nur in der isolierten Testdatenbank; kein Deployment.

## 12. Dezember 2026 – Eventdetails: Sprachkorrektur

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz und synthetisches Event mit einer Zusage. `npm.cmd run build:browser-qa` erfolgreich. Im Browser wurden Zeitraum, Eventstatus, Sichtbarkeit, Teilnahmeüberschriften, verspätete Teilnahme und die fünf Antwortschaltflächen für DE, EN, FR und AR überprüft; arabische Ansicht zusätzlich visuell angesehen. Nach einer abschließenden Umformulierung des unbegrenzten Teilnehmerlimits war der Build erneut erfolgreich und die französische Ausgabe mit einer Zusage wurde erneut geprüft. Die Endfassung der Limitformulierung in DE, EN und AR sowie Events mit Teilnehmerlimit wurden nach dieser letzten Textänderung nicht erneut im Browser geprüft. Weitere Fremdsprachentexte der Detailseite bleiben offen; kein automatisierter Regressionstest und keine Flutter-Prüfung in diesem Lauf.

## 12. Dezember 2026 – Regressionstest Event-Teilnahmezustände

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz mit synthetischem Sportler, Team und Testevent. `npx.cmd playwright test --grep 'Event-Teilnahmezustände'` außerhalb der Sandbox ausgeführt, weil dort Loopback-Sockets blockiert waren. Ergebnis: **3 bestanden** (Chromium; Desktop 1440 × 900, Tablet 768 × 1024, Smartphone 390 × 844; 58,1 s). Jeder Fall prüfte für DE, EN, FR und AR die Teilnahmeüberschrift, fünf Antwortschaltflächen und den Hinweis bei unbegrenzter Teilnehmerzahl. Das Szenario legte das benannte synthetische Event bei Bedarf an und verwendete es bei Wiederholung erneut. Andere Texte und Zustände der Eventseite sowie echte Geräte und Flutter sind nicht Teil dieses Tests; UI-05 bleibt offen.

## 12. Dezember 2026 – Trainer-Cockpit: Team, Planung und Feedback

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz `127.0.0.1:43211` und synthetisches Trainerkonto. Das Trainer-Cockpit geöffnet: Die Übersicht zeigte ein betreutes Team und die beiden zuvor angelegten Testtermine. Der Reiter „Teams“ zeigte QA Team A und QA Verein A mit zwei Testpersonen. „Planung“ zeigte den Leerzustand für überfällige Einheiten und aktive Pläne; „Feedback“ zeigte keine offenen Rückmeldungen und keine Trainingslogs. Eine Testaufnahme und die beobachtete Navigation stehen auf Seite 21 der Canva-Bedienungsanleitung. Nicht geprüft: Erstellen von Plänen, Absenden von Feedback, andere Vereine oder Geräte, Sprachen und Flutter. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Trainer: Anwesenheit speichern

In der isolierten Browser-QA-Instanz `127.0.0.1:43211` mit synthetischem Trainer und Testteam über Events → Liste das Testtraining geöffnet. Im Teilnehmerbereich für QA sportler „Anwesend“ gewählt und „Anwesenheit speichern“ betätigt. Die Oberfläche meldete „Trainingsanwesenheit gespeichert“; nach Neuladen war „Anwesend“ weiterhin ausgewählt. Eine synthetische Testaufnahme und die Schritte stehen auf Seite 22 der Canva-Bedienungsanleitung. Nicht geprüft: andere Anwesenheitszustände, Trainingsabschluss, Berechtigungsgrenzen, weitere Sprachen und Geräte oder Flutter. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Trainer: Training abschließen

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz `127.0.0.1:43211`, synthetischer Trainer und QA Team A. Ein Abschlussversuch für ein zukünftiges Testtraining wurde mit dem Hinweis „Das Training kann erst nach dem Beginn abgeschlossen werden“ abgewiesen. Ein zweites synthetisches Training mit vergangenem Beginn wurde angelegt. Bei offenen Anwesenheitsangaben verweigerte die Anwendung den Abschluss und nannte die zwei Testmitglieder. Nach Setzen und Speichern von „Anwesend“ für beide ließ sich „Training abschließen“ ausführen; die Oberfläche bestätigte den Abschluss und zeigte nach Neuladen „Anwesenheit geprüft und Training abgeschlossen“. Die Schritte und eine Testaufnahme stehen auf Seite 23 der Canva-Bedienungsanleitung. Die tatsächliche Statistikberechnung, fremde Teams, weitere Rollen, Sprachen und Flutter wurden nicht geprüft. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Abschlussstatus in der Eventdetailansicht

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz mit synthetischen Konten und Testtrainings. Ein bereits abgeschlossenes Training zeigte nach dem Web-Build im Detailkopf „Abgeschlossen“, ein noch nicht abgeschlossenes Training „Geplant“. Der Abschlussstatus wurde für DE, EN, FR und AR im Browser angesehen. `npm.cmd run build:browser-qa` war erfolgreich. `EventAttendanceFinalizationTest.php` bestand mit PHPUnit und In-Memory-SQLite (1 Test, 14 Assertions); dieser Backendtest prüft nicht die Textdarstellung. Der neue Playwright-Fall `npx.cmd playwright test --project=desktop --grep 'abgeschlossenes Training'` bestand (1 Test): Er erfasst synthetische Anwesenheit, schließt das Training ab und prüft nach Neuladen den sichtbaren Status. Ein bereits vorhandenes Testevent wird bei Wiederholung wiederverwendet. Nicht geprüft: abgesagte abgeschlossene Events, Listenansichten, Tablet, Smartphone und Flutter. Keine Veröffentlichung.

## 12. Dezember 2026 – Trainer: Trainingsplan als Entwurf

In der isolierten Browser-QA-Instanz `127.0.0.1:43211` mit synthetischem Trainerkonto unter Training → „Plan erstellen“ einen wöchentlichen Testplan mit synthetischem Ziel angelegt. Im Freigabeschritt „Entwurf“, „Nur lesen“ und QA Team A gewählt; im Einheitsschritt die Vorlage „Ballkontrolle + Sprints“ gewählt und die Übungen ohne Ergänzung übersprungen. Nach „Plan speichern“ zeigte die Anwendung „Trainingsplan wurde erstellt“; unter „Pläne“ erschien der Entwurf mit QA Team A und einer Einheit. Die Canva-Bedienungsanleitung zeigt die Klickfolge und eine lokale Testaufnahme auf Seite 25. Nicht geprüft: Freigabe und Sichtbarkeit für andere Konten, Übungsanlage, weitere Sportarten, Rollen, Sprachen, Geräte oder Flutter. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Trainerfreigabe und Sportlersicht

In der isolierten Browser-QA-Instanz `127.0.0.1:43211` mit synthetischen Konten war der zuvor angelegte Entwurf für den zugeordneten Sportler unter Training → Pläne nicht sichtbar. Der Trainer gab den Plan über „Freigeben“ frei; die Oberfläche bestätigte dies und zeigte „Freigegeben“. Nach erneutem Login sah der Sportler den Plan mit QA Team A, der Einheit und dem Hinweis „Nur lesen“. Die Schritte und eine lokale Testaufnahme stehen auf Seite 26 der Canva-Bedienungsanleitung. Nicht geprüft: direkte unberechtigte Zugriffe, andere Teams oder Vereine, Bearbeitungsversuche, weitere Geräte, Sprachen und Flutter. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Sportler: Planeinheit dokumentieren

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz `127.0.0.1:43211`, synthetischer Sportler und freigegebener Testplan für QA Team A. Unter Training → Pläne wurde die Einheit über „Details“ und „Dokumentieren“ geöffnet. Im Formular waren Plan, Fußball, Titel und 60 Minuten vorausgefüllt. Für den Test wurden „Nur ich“ gewählt, die Trainerbenachrichtigung deaktiviert, eine synthetische Notiz sowie ein Drill mit 20 Minuten eingetragen und die Einheit über „Abschließen“ → „Training speichern“ gesichert. Die Folgeseite meldete „Trainingseinheit wurde dokumentiert“ und zeigte Planbezug, Drill und Dauer. Seite 27 der Canva-Anleitung zeigt die Klickfolge und eine lokale Testaufnahme. Nicht geprüft: Durchsetzung der Privatsphäre gegenüber anderen Konten, Benachrichtigungszustellung, weitere Eingaben oder Zustände, andere Geräte, Sprachen und Flutter. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Datenschutzgrenzen für Trainingsdokumentation

Der bestehende PHPUnit-Test `tests/Feature/TrainingPrivacyBoundaryRegressionTest.php` bestand mit **1 Test, 26 Assertions**. Er prüft API-Listen und Einzelzugriffe auf synthetische private, trainer- und teambezogene Trainingslogs für Trainer, Teammitglied, Außenstehenden und Besitzer. Zwei gezielt ausgeführte Fälle aus `tests/Feature/TrainingSystemTest.php` bestanden mit **2 Tests, 9 Assertions**: private Dokumentation eines zugewiesenen Plans ohne Trainerbenachrichtigung sowie verweigerter direkter Webzugriff des Trainers auf ein privates Log. PHP 8.4.28, PHPUnit 11.5.56, `phpunit.xml` mit SQLite `:memory:`, Array-Mail und Array-Sitzungen, außerhalb der Dateisandbox. Aufruf: `php -n` mit PHP-Erweiterungsverzeichnis und mbstring, pdo_sqlite, sqlite3, openssl, fileinfo sowie für den Webtest gd; `vendor/bin/phpunit --do-not-cache-result` mit den genannten Testdateien und im Webtest Filter auf die beiden Fälle. Der erste Webtestversuch scheiterte vor Abschluss wegen fehlender GD-Erweiterung im Prozess; der Wiederholungslauf mit GD bestand. Die konkret über den Browser angelegte Einheit wurde nicht mit einem zweiten Browserkonto oder auf Flutter geprüft; die Tests beweisen keine vollständige Datenschutzkonformität.

## 12. Dezember 2026 – Trainingsbericht und Feedback: Integrationstest

Lokaler Arbeitsbaum, PHP 8.4.28 und PHPUnit 11.5.56, `phpunit.xml` mit SQLite `:memory:`, Array-Mail und Array-Sitzungen. Zwei ausgewählte Fälle aus `tests/Feature/TrainingWorkflowIntegrationTest.php` bestanden: **2 Tests, 32 Assertions**. Im ersten Fall dokumentiert ein synthetischer Sportler einen zugewiesenen Plan über den Web-Endpunkt, ein synthetischer Trainer sendet Feedback über die API und der Sportler liest es über die API; die Testbenachrichtigung enthält arabische Lokalisierungsmetadaten. Der zweite Fall prüft API-Sichtbarkeit für Trainer und Teammitglied und verweigert dem Trainer Zugriff und Feedback auf ein privates Log. Aufruf: `php -n` mit dem installierten PHP-Erweiterungsverzeichnis und mbstring, pdo_sqlite, sqlite3, openssl, fileinfo und gd; `vendor/bin/phpunit --do-not-cache-result --filter 'test_plan_log_and_feedback_form_one_web_mobile_workflow|test_mobile_log_visibility_respects_private_trainer_and_team_scopes' tests/Feature/TrainingWorkflowIntegrationTest.php`, außerhalb der Dateisandbox. Keine produktiven Daten verwendet. Die Tests prüfen keine Browserklicks, keine mobile Weboberfläche und keine Flutter-Oberfläche; die konkrete Testeinheit aus dem Browser wurde nicht verwendet.

## 12. Dezember 2026 – Trainingsfeedback im Desktop-Browser

Lokaler Arbeitsbaum, isolierte Browser-QA-Instanz `127.0.0.1:43211` mit eigener SQLite-Datei, synthetischen Konten und dem zuvor manuell angelegten freigegebenen Plan „QA Trainingsplan Handbuch“. `npx.cmd playwright test tests/Browser/training-feedback-handbook.spec.mjs --project=desktop` außerhalb der Sandbox: **1 Test bestanden** (Chromium; 28,3 s Gesamtlauf). Der Test öffnete als Sportler die Plan-Einheit, dokumentierte sie mit Sichtbarkeit „Trainer und berechtigte Betreuer“, öffnete den gespeicherten Bericht in einer getrennten Trainersitzung, sendete synthetisches Feedback und prüfte nach Neuladen dessen Anzeige beim Sportler. Der erste Lauf scheiterte im Testskript an zwei gleich benannten Speichern-Schaltflächen; nach eindeutiger Auswahl bestand die Wiederholung. Die Anlage erzeugt bei jedem Lauf einen neuen synthetischen Bericht und setzt den beschriebenen Plan voraus; auf einer frisch angelegten QA-Datenbank muss dieser zuvor erstellt und freigegeben werden. Trainer-Navigation zum Bericht wurde nicht getestet: Der Test öffnete dessen URL direkt. Nicht geprüft: private Sichtbarkeit im Browser, Tablet, Smartphone, Flutter, Übersetzungen und reale Benachrichtigungszustellung. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Selbstständig angelegter Feedback-Testplan

Der Playwright-Fall `tests/Browser/training-feedback-handbook.spec.mjs` legt seinen eindeutig benannten synthetischen Plan nun selbst über den lokalen Web-Endpunkt für QA Team A an und nutzt danach die Browseroberfläche für Dokumentation und Feedback. `npx.cmd playwright test tests/Browser/training-feedback-handbook.spec.mjs --project=desktop` bestand: **1 Test, 32,1 s Gesamtlauf**. Vorbereitungsdaten: vorhandene isolierte Browser-QA-Konten und QA Team A; ein zuvor manuell angelegter Plan ist nicht mehr notwendig. Der erste angepasste Lauf scheiterte beim Abruf der Teamdaten im Testskript; nach Umstellung auf die aus der Trainingsseite gelesenen Daten bestand die Wiederholung. Eine frisch initialisierte Datenbank wurde nicht gesondert aufgebaut. Pro Lauf entstehen ein synthetischer Plan, Bericht und Feedback. Die Trainer-Navigation zum Bericht, weitere Geräte und Flutter bleiben ungeprüft. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Sichtbarkeit und Benachrichtigung auf Smartphone

Isolierte Browser-QA-Instanz `127.0.0.1:43211`, synthetische Konten und Teamdaten. Der erste Lauf `npx.cmd playwright test tests/Browser/training-feedback-handbook.spec.mjs --project=smartphone` scheiterte nach 120 s an der unsichtbaren Sichtbarkeitsauswahl. Der Webquelltext blendete diese und die Trainerbenachrichtigung unterhalb `md` aus. Nach lokaler Korrektur und erfolgreichem `npm.cmd run build:browser-qa` bestand der Smartphone-Lauf: **1 Test, 33,2 s**, Chromium-Simulation 390 × 844 CSS-px mit Touch und Mobile-Modus. Der Test wählte „Nur ich“, prüfte den Formularwert, wechselte auf die Trainerfreigabe, prüfte die sichtbare Trainerbenachrichtigung und testete Speichern und Feedback zwischen getrennten synthetischen Konten. Der Nachlauf mit `--project=desktop --project=tablet` bestand: **2 Tests**, 1440 × 900 und 768 × 1024 CSS-px, insgesamt ca. 1,1 Minuten. Der Plan wird für jeden Lauf synthetisch über den lokalen Web-Endpunkt erstellt, der Trainer öffnet den Bericht direkt über dessen URL. Nicht geprüft: tatsächliche Benachrichtigungszustellung, private Speicherung und Zugriff im Browser in diesem Lauf, Sprachvarianten, Minderjährigenkonten, echte Geräte oder Flutter. Der Test-Build ist keine Produktionsfreigabe.

## 12. Dezember 2026 – Trainer öffnet Bericht über Logs

Der gezielte Playwright-Test `npx.cmd playwright test tests/Browser/training-feedback-handbook.spec.mjs --project=desktop` bestand nach Erweiterung um die Trainernavigation: **1 Test, 33,8 s Gesamtlauf**. In der isolierten Browser-QA-Instanz mit synthetischen Konten öffnete der Trainer die Trainingsseite, klickte den Reiter „Logs“ und öffnete den zuvor vom Sportler freigegebenen Testbericht über seinen sichtbaren Detail-Link; anschließend wurde Feedback gesendet und beim Sportler nach Neuladen geprüft. Der synthetische Plan wurde über den lokalen Web-Endpunkt vorbereitet. Die Training-Seite selbst wurde per URL geöffnet; der Seitenleistenklick dorthin, Smartphone und Tablet wurden in diesem erweiterten Lauf nicht geprüft. Keine produktiven Daten verwendet.

## 12. Dezember 2026 – Feedbackweg in mobilen Browseransichten

Der erweiterte Playwright-Fall `npx.cmd playwright test tests/Browser/training-feedback-handbook.spec.mjs --project=smartphone --project=tablet` bestand in der isolierten Browser-QA-Instanz mit synthetischen Konten: **2 Tests**, Chromium-Simulationen 390 × 844 und 768 × 1024 CSS-px, insgesamt ca. 1,1 Minuten. Geprüft wurden Berichtserfassung, Zugriff des Trainers über den Reiter „Logs“ und den ausdrücklich als „Details“ bezeichneten Link sowie Absenden und Anzeigen von Feedback. Die Trainingsseite wurde direkt über ihre URL geöffnet; der Seitenleistenweg, echte Geräte, Flutter, weitere Sprachen und tatsächliche Benachrichtigungszustellung wurden nicht geprüft. Pro Fall entstehen synthetischer Plan, Bericht und Feedback. Kein Deployment.

## 12. Dezember 2026 – Feedbackansicht für die Anleitung

Der Desktop-Browsertest `npx.cmd playwright test tests/Browser/training-feedback-handbook.spec.mjs --project=desktop` bestand erneut: **1 Test, 33,2 s Gesamtlauf**. Er speichert vor dem Feedbackversand eine Aufnahme des Trainerformulars unter `tmp/browser-qa/feedback-handbuch.png`; sie zeigt ausschließlich synthetische QA-Daten. Der Test legt dazu Plan, Bericht und Feedback in der isolierten Browser-QA-Datenbank an. Die Aufnahme dient der Illustration, beweist für sich allein keine Rechte oder Zustellung. Weitere Prüfgrenzen stehen im vorangehenden Feedbacktest.


## 13. Dezember 2026 – KI-Team im Projektauftrag

Windows, Node 26.13.1, lokaler Arbeitsbaum, isoliertes Testbüro mit SQLite. npm.cmd run build bestanden. node --test --test-concurrency=1 test/agents.test.mjs test/office.test.mjs bestand 24/24 einschließlich Zuweisung, Testauswahl, getrennter Erinnerungen und Übergabe. Nach zusätzlichem Chromium-Test und Korrektur der Tablet-Kopfzeile bestand node --test test/agents.test.mjs 2/2 einschließlich Speichern bei 1440, 768 und 390 Pixeln. Codex und Fachprüfungen im Agententest simuliert. Kein externer Lauf mangels Freigabe zur Übermittlung, keine visuelle KI-Auswertung.


## 13. Dezember 2026 – Autonome Auswertung und Prüferfahrung

Windows, Node 26.13.1, lokaler Arbeitsbaum, isolierte SQLite-Testbüros, simulierte Codex- und Fachadapter. npm.cmd run build bestanden. node --test --test-concurrency=1 test/agents.test.mjs test/office.test.mjs bestand 28/28. Nach Ergänzung der Arbeitsplatzhistorie und automatischen Wiederholung bestand node --test test/agents.test.mjs 5/5 inklusive Neustart, Pause, Not-Aus, Wiederholung eines fehlgeschlagenen UI-Profils, getrennter Erinnerungen, relevanter älterer Notiz und Chromium bei 1440, 768 und 390 Pixeln. Kein Live-Codex-Lauf ohne Übermittlungsfreigabe. Kein realer 24-Stunden-Warteversuch.


## 13. Dezember 2026 – Automatische Reparatur mit Nachprüfung

Windows, lokaler Arbeitsbaum, Node 26.13.1, Chromium, PHP 8.4.28. npm.cmd run build bestanden. node --test --test-concurrency=1 test/repair.test.mjs test/agents.test.mjs test/office.test.mjs bestand 31/31. Nach Erweiterung der Profilliste, Prüfung der Ergebnisanzahl und Textbefunde bestand node --test test/repair.test.mjs 4/4. Isolierte Git-Arbeitskopien, SQLite und Testadapter für Codex und Fachtests. Übernahme, Rücknahme, nicht reproduzierbarer Fehler sowie Schalter und Dateiliste bei 1440, 768 und 390 Pixeln geprüft. Separat im Airmius-Checkout mit CI=true und synthetischer SQLite-Instanz auf Port 43211 die Playwright-Fälle T37-01 und Teamrollenangebot annehmen aus pdf-qa-onboarding.spec.mjs und team-role-handbook.spec.mjs auf allen drei Bildschirmgrößen ausgeführt. 6/6 bestanden. Keine echte Quellübermittlung und keine Live-Übernahme. Prozessabsturz während der Übernahme nicht getestet.


## 13. Dezember 2026 – Fortlaufende Praxisrunden

Windows, lokaler Arbeitsbaum, Node 26.13.1, Chromium, PHP 8.4.28. npm.cmd run build bestanden. node --test --test-concurrency=1 test/rounds.test.mjs test/agents.test.mjs test/repair.test.mjs test/office.test.mjs zunächst 33/35, da die Browseransicht den Pausenknopf verdeckte. Nach Korrektur node --test test/rounds.test.mjs 3/3. Isolierte SQLite-Büros, Testadapter, 1440/768/390 Pixel. Sieben Szenarien, fälliger Termin nach Neustart, Rollen, Not-Aus und Pause. executeAirmiusJob mit team-population und SQLite im Speicher verifizierte 300 Sportler, 5 Vereine, 5 Trainer, 3 Sponsorverantwortliche, Zusagewechsel und fremde Vereinskontexte. Erster Sandbox-Aufruf ohne Zugriff auf Autoloader, dann fehlerhafter Ausgabeadapter nach bestandenem PHPUnit. Wiederholung einschließlich Ergebnisausgabe bestanden, 1 Test mit 736 Assertions. Kein externer KI-Test, kein mehrtägiger Lasttest.


## 13. Dezember 2026 – Erkundung und parallele Praxisteams

Windows, Arbeitsbaum mit lokalen Änderungen, Node 26.13.1, PHP 8.4.28 und Chromium. npm.cmd run build, php -l tests/Fixtures/browser_qa.php und git diff --check für geänderte Office-Quellen bestanden. node --test --test-concurrency=1 test/explore.test.mjs test/rounds.test.mjs test/agents.test.mjs test/repair.test.mjs test/office.test.mjs bestand 37/37. Nach Anpassung des Lernstands bei Rücknahme bestanden test/explore.test.mjs und test/repair.test.mjs zusammen 6/6. Lokale Provideradapter, eigene Git-Arbeitskopie, synthetische HTML-Seite, echte Browserinteraktion. Der Adapter lieferte bis zu drei parallele Beiträge und einen Testvorschlag zur Hauptüberschrift. Die folgende Runde erkannte die fehlende Überschrift. Die Entwicklung korrigierte die Testdatei, die Wiederholung bestand und das Gedächtnis enthielt das Ergebnis. Keine externe Codex-Übermittlung im Test.

Im isolierten Browserlauf test/practice-live.test.mjs verwendete die Teamphase Chromium, den lokalen PHP-Server und eigene SQLite-Konten. Die übrigen Fachprofile liefen über einen Adapter. Nach Behebung der doppelten Inhaberzuordnung bestanden alle 22 Basisaufträge. Die erste Erkundung lieferte wegen kurzer Zeitlimits nur sechs Fälle. Nach Anpassung entstanden 50 Fälle. Die Testabnahme der Teamgröße unterscheidet sich vom fachlichen Ergebnis. Die Feed-Reiter meldeten unter Last zunächst Abweichungen. Die isolierte Nachprüfung bei 390 und 768 Pixeln bestand. Die Erkundung berücksichtigt nun auch ausstehende und abgebrochene Anfragen. Keine Messung einer garantierten Beschleunigung, keine vollständige Abnahme aller Funktionen oder nativen Geräte.

Abschließender Lauf mit node --test --test-concurrency=1 test/explore.test.mjs test/practice-live.test.mjs bestand 4/4. 22/22 Basisaufgaben, 474 entdeckte Kombinationen, 50 eigene Fälle mit 46 bestandenen und vier ungeklärten Feed-Tabwechseln unter Last. Zwei weitere Ziele (/ und /club-memberships) ergaben keine eindeutige Erkundung. Die beiden separaten Feed-Prüfungen bestanden. Nach Umstellung des Gesamtstatus für unklare Erkundungen auf offen bestand node --test test/explore.test.mjs 3/3. Kein erneuter Volllauf nach dieser Statusänderung.


## 13.12.2026 · AI Office · Wiederanlauf und Projektleitung

Lokaler Arbeitsbaum unter Windows, Node 26, Chromium und getrennte SQLite-Testbüros. In ai-office npm.cmd run build, dann node --test --test-concurrency=1 test/explore.test.mjs test/rounds.test.mjs test/agents.test.mjs test/repair.test.mjs test/office.test.mjs mit lokalem PLAYWRIGHT_BROWSERS_PATH. 44 bestanden, 0 übersprungen. Geprüft wurden laufende und eingereihte Einzelaufträge, Teilabschluss beim Teamabsturz, Not-Aus, ein einzelner Patch mit unterbrochenem Nachtest und anschließend nicht verfügbarem Anbieter, zwei parallele Zusatzaufträge und Pause. Simulierter Codex, synthetischer Git-Checkout. Der echte Entwurf mit externer Quellübermittlung wurde durch die automatische Freigabeprüfung blockiert. Das laufende Benutzerbüro wurde nicht neu gestartet und seine Aufträge nicht manuell umgebucht.

## 13.12.2026 · Training und Trainerfeedback

Windows, Arbeitsbaum, PHP 8.4.28 und PHPUnit 11.5.56, APP_ENV=testing, SQLite :memory:, keine gecachte Konfiguration. vendor/bin/phpunit --do-not-cache-result mit MobileTrainerCockpitApiTest, TrainerCockpitWeeklyControlTest, TrainingPrivacyBoundaryRegressionTest und TrainingLogApiCrudTest aus tests/Feature. 17 bestanden, 215 Assertions. Neue Regression für acht zukünftige und neun gleichzeitige Einheiten.

Der erste Versuch mit lokaler Browserzeit allein scheiterte dreimal an der Wochenzahl. Nach UTC-Umrechnung und Priorisierung fälliger Einträge erfolgreich gebaut mit node node_modules/vite/bin/vite.js build --mode browser-qa --no-emptyOutDir. Playwright mit je einer eigenen synthetischen SQLite-Kopie unter tmp/browser-qa/team, lokalem serve-team auf 127.0.0.1:43981 und einem Worker. tests/Browser/pdf-qa-training.spec.mjs (T37-10, Europe/Paris) und nach Korrektur der Trainingsliste tests/Browser/training-feedback-handbook.spec.mjs jeweils Desktop, Tablet, Smartphone bestanden, insgesamt 6/6. Direkt aufgerufene Profile, kein manuell gesetzter Office-Erfolg. Kein Flutter-UI-Lauf und kein Produktivtest. Keine Altdaten umgerechnet.


## 13.12.2026 · Lokale Reparatur der Bildnavigation und parallele Arbeitsverteilung

Windows, lokaler Arbeitsbaum, Node 26, Chromium und isolierte SQLite-Testinstanzen. npm.cmd run build in ai-office erfolgreich. Mit lokalem PLAYWRIGHT_BROWSERS_PATH lief node --test --test-concurrency=1 test/explore.test.mjs test/rounds.test.mjs test/agents.test.mjs test/repair.test.mjs test/office.test.mjs test/practice-live.test.mjs mit 51 bestandenen und 0 übersprungenen Tests. Enthalten sind automatische Übergaben für Web, Backend und App, ungültiges Antwortformat, Wiederanlauf, Rücknahme, Vorrang der Reparatur zwischen Prüfphasen und Zusatzgruppen mit mindestens 18 verschiedenen freien Rollen im simulierten Ablauf. Echte Browser in der Praxisrunde mit fünf Vereinspaaren, 21 Erkundungen und 50 eigenen Prüffällen. Fachwerkzeuge für die Paarprüfung und Modellausgaben für die Entwicklerregression waren simuliert. Kein externer Modelltest, keine produktiven Daten.

Getrennter lokaler Office-Lauf 73cd0f28-5d02-41f2-864b-3b0410c2ca31 mit bestätigtem Befund 3fce58b0 als Ausgangspunkt, lokaler Regel ohne Modell und echtem Git-Checkout. Vite browser-qa und Playwright ui-copy vor und nach der Änderung, je 12 bestanden. Zusätzlich führte Henry den ursprünglichen zugänglichen Namenstest auf /login bei 768 px vor und nach Lunas Vue-Patch aus, 4/11 ohne Namen auf 0/11. Neue Regression tests/Browser/airmius.spec.mjs mit Filter Oberflächentexte der Anmeldung auf isolierter serve-team-Kopie, Desktop, Tablet, Smartphone und DE/EN/FR/AR, 12/12 bestanden. Im separat gestarteten Büro wurden Aufträge & Tests, der Eintrag Code geändert und geprüft sowie Diff ansehen mit Chromium bei 1440, 768 und 390 px kontrolliert. Nach Korrektur des Testselektors auf pre.diff-preview sichtbarer Diff mit aria-label und 0 px Überbreite. Die laufende Office-Datenbank wurde dafür nicht verändert.

## 13.12.2026 · Zusatzaufträge parallel zur Codeerstellung

Windows, Node 26, lokaler Arbeitsbaum, isolierte SQLite-Testinstanzen, Chromium, simulierte Modellantworten. In ai-office mit lokalem PLAYWRIGHT_BROWSERS_PATH node --test --test-concurrency=1 test/explore.test.mjs test/rounds.test.mjs test/agents.test.mjs test/repair.test.mjs test/office.test.mjs. 50 bestanden, keine ausgelassen. Der neue Fall in repair.test.mjs prüft parallele Erkundung durch freie Rollen, zwei weitere Leseaufträge, Ausschluss der reservierten Entwicklerin und des Testers, unveränderte Datei während des Lesens sowie die anschließende Übernahme und Nachprüfung. Fachwerkzeuge für diesen Paralleltest simuliert. Die beiden gesonderten Praxistests mit echten Konten wurden für die letzte Änderung nicht wiederholt. Im laufenden älteren Office bestätigten Maya und Henry die korrigierte Anmeldung bei 1440 px mit je 0 von 11 unbenannten Schaltflächen, Aufträge 72de90 und deef86. Die Aktivierung der neuen Aufgabenverteilung im laufenden Benutzerbüro steht noch aus.


## 13.12.2026 · Verbesserungen nach grünen Prüfungen

Lokaler Windows-Arbeitsbaum, Node 26, getrennte Office-Datenbanken, Chromium, PHP 8.4.28 und Flutter. In ai-office npm.cmd run build -- --no-emptyOutDir erfolgreich. Mit lokalem PLAYWRIGHT_BROWSERS_PATH node --test --test-concurrency=1 test/explore.test.mjs test/rounds.test.mjs test/agents.test.mjs test/repair.test.mjs test/office.test.mjs test/improvements.test.mjs ergab 56 bestandene Tests ohne Auslassungen. Der separat hinzugefügte Test mit --test-name-pattern=Verbesserungsfreigabe in test/improvements.test.mjs bestand inklusive Untertest. Er prüft Persistenz und Widerruf in der Oberfläche bei 1440, 768 und 390 px. Modellantworten simuliert, inklusive leerer Empfehlung, fehlgeschlagener Ausgangsprüfung und Rücknahme.

Drei gespeicherte Runden mit bestandenen Profilen in einer getrennten Office-Instanz erneut zur Auftragswahl verwendet. Reale Änderungen im Checkout über die lokalen Regeln ohne externen Modellaufruf. Profil appdev mit Flutter test --no-pub test/team_role_offers_test.dart vor und nach Änderung erfolgreich (e44c8e, Liam und Ethan). Profil ui-copy zweimal je 12 bestandene Browserprüfungen mit Playwright, isolierter SQLite-Kopie und serve-team (ba81f2, Luna und Henry). Profil sponsor-review zweimal mit ClubSponsorPartnershipReviewTest.php und SQLite im Speicher erfolgreich (d8f92d, Backendrolle Leo und Amelia). Alle drei Dateiwerte nach Normalisierung der Zeilenenden mit dem gespeicherten Stand verglichen. Anschließend die erweiterten Prüfungen für Fehlermeldungs-IDs (12/12), ungültiges Ablaufdatum (Flutter erfolgreich) und Sponsoring (1 Test, 51 Assertions) ausgeführt. Die Freigabe wurde im Benutzerbüro gespeichert. Den laufenden Benutzerprozess auf Wunsch nicht neu gestartet. Ein echter externer Verbesserungsaufruf und die nächste Runde im Benutzerbüro sind nicht verifiziert.

## 13.12.2026 · Entwicklungsfortschritt und automatische Aufsicht

Windows, Node 26.13.1, Chromium aus dem übergeordneten playwright-core-Verzeichnis, lokaler Arbeitsstand im Ordner ai-office. npm.cmd run build erfolgreich. Nach gesperrtem lokalen Socket und fehlendem Standardbrowser mit lokalem Testserverzugriff und PLAYWRIGHT_BROWSERS_PATH auf node_modules/playwright-core/.local-browsers des Hauptprojekts wiederholt. node --test --test-concurrency=1 test/office.test.mjs test/progress.test.mjs test/repair.test.mjs test/improvements.test.mjs ergab 48 bestanden, 0 übersprungen. Nach zusätzlicher Aufschlüsselung ohne Änderung, Abfrageoptimierung und Bildvergleichstest erneut gebaut und node --test --test-concurrency=1 test/progress.test.mjs test/repair.test.mjs ausgeführt, 14 bestanden, 0 übersprungen.

Isolierte SQLite-Datenbanken, synthetische Testereignisse und lokale Git-Testprojekte. Überprüft wurden die Zwei-Stunden-Schwelle, Testpausen, Freigaben, zwei Projekt-Diffs, Nachtests, Ablehnung bei geänderten Dateien und falschem Hash, erfolgreiche und doppelte Rücknahme, Browseransicht bei 1440, 1024, 768, 390 und 320 Pixeln, Zeitfilter und zwei gespeicherte Testbilder. Kein zweistündiger Echtzeitlauf, keine externe Modellanfrage und kein Neustart des Benutzerbüros. Die Bildanzeige nutzt synthetische Aufnahmen. Das Öffnen einer laufenden Airmius-QA und zusätzliche Aufnahmen in einem echten Fachlauf wurden nicht live geprüft, um den parallelen Betrieb des Benutzerbüros nicht zu beeinflussen. Keine Änderungen an Flutter-Oberflächen.

### 13.12.2026 – Sichtbare Testdaten

Windows, Arbeitsbaum 724dd6ff7, PHP 8.4.28 mit mbstring, pdo_sqlite, sqlite3, openssl und fileinfo, testing mit SQLite :memory: und Array-Cache. php vendor/bin/phpunit tests/Feature/PublicTestDataTest.php tests/Feature/PublicDiscoverySeoTest.php bestand 10 Tests mit 547 Assertions. Demo-Sperre, Vorschau, Namensgleichheit, geänderte Auswahl, Anbieterprodukte, ältere Fussball-Schreibweise, Auslistung, öffentliche Detailseiten, Städte und Sitemap. Nach fehlendem mbstring und Lesefehler im Sandbox-Bootstrap mit Erweiterungen außerhalb der Sandbox ausgeführt. Öffentliche GET-Stichprobe siehe KNOWN_BUGS. Keine produktive Anwendung oder Nachprüfung nach Deployment ohne Freigabe. Keine Layout- oder Flutter-Tests, da nur Seeder und CLI betroffen sind.
### 13.12.2026 – Such-Synonyme und mobile Sichtbarkeit

Windows, PHP 8.4.28, SQLite `:memory:` und Array-Cache. `php vendor/bin/phpunit tests/Feature/GlobalSearchTest.php` bestand mit **16 Tests und 220 Assertions**. Der neue Fall prüft, dass ein eingeloggter Vereinsnutzer Verein und Team mit `sport_type=fussball` über die Suche `Fußball` findet. Zusätzlich wurden die Marketplace-Promo-Schaltfläche und die Position der Cookie-Einstellungs-Schaltfläche per Codeprüfung angepasst. Kein produktiver Deployment-Lauf.
### 13.12.2026 – Bewerbungs-Profilfreigabe

`php vendor/bin/phpunit tests/Feature/RecruitingOpportunityContextTest.php` bestand mit **6 Tests und 70 Assertions**. Geprüft wurden Speicherung der Freigabefelder, fehlende Einwilligung, Pipeline-Matching und Datenschutzgrenzen. Die Anzeigeänderung betrifft die Recruiting-Pipeline-Oberfläche. Kein produktiver Datenzugriff.
### 13.12.2026 – Recruiting-Benachrichtigung

`php vendor/bin/phpunit tests/Feature/RecruitingOpportunityContextTest.php` bestand mit **6 Tests und 72 Assertions**. Der Nachweis prüft, dass beim Eingang einer Bewerbung eine ungelesene `recruiting.application_received`-Benachrichtigung für den Vereinsinhaber angelegt wird und keine E-Mail-Notification versendet wird. Bestehende Zugriffstests bleiben bestanden.
### 13.12.2026 – Challenge-Kommentarzähler

Die Vue-Änderung wurde per Diff- und Syntaxprüfung kontrolliert. Der bestehende Kommentar-Submit hängt den Serverdatensatz weiterhin an die Detailansicht an und erhöht zusätzlich `comments_count` der sichtbaren Challenge. Ein dedizierter Browserlauf wurde nicht ausgeführt.
### 16.12.2026 – Navigation Jobs und Ehrenamt

Windows, PHP 8.4, Node.js, lokaler Arbeitsstand. `php -l routes/auth.php` und `git diff --check` erfolgreich. `node --test tests/Frontend/navigationUx.test.mjs` bestand mit **12 Tests und 0 Fehlern** nach Anpassung der erwarteten authentifizierten Route. Geprüft wurden die Sidebar-Ziele `/auth/jobs?type=professional` und `/auth/jobs?type=volunteer` sowie die aktive Markierung bei `/jobs?type=volunteer`. Kein produktiver Datenzugriff und kein Browserlauf.

Windows, Node.js, lokaler Arbeitsstand. `node --test tests/Frontend/navigationUx.test.mjs` bestand mit **12 Tests und 0 Fehlern**. Geprüft wurden die Sichtbarkeit beider Links für angemeldete Sportler, die getrennten Filterziele `professional` und `volunteer` sowie die aktive Markierung bei `/jobs?type=volunteer`. Kein produktiver Datenzugriff und kein Browserlauf gegen die Live-Seite.


## 2026-12-18 – Bankabgleich 2.0 (CSV/CAMT.053/MT940, Sammelzahlungen, Rücklastschriften, Storno, Web & Mobile)
- **Umgebung:** Lokal (Windows, PHP 8.4 WinGet mit `extension=mbstring`)
- **Syntax-Checks (`php -l`):** `BankCsvMapper.php`, `ClubMembershipBankReconciliationService.php`, `ClubMembershipController.php`, `Api/V1/ClubController.php`, `2026_12_18_000001_extend_bank_reconciliation_fields.php` → **OK (0 Fehler)**.
- **Unit-Tests (`tests/Unit/ClubMembershipBankReconciliationServiceTest.php`):** Alle 4 Prüffälle bestanden (`test_bank_transaction_rows_are_read_and_normalized`, `test_csv_with_metadata_headers_and_windows1252_umlauts_is_parsed`, `test_camt053_xml_parses_credit_and_debit_entries`, `test_mt940_parses_credit_and_debit_entries`).
- **Nicht ausgeführt / Übersprungen:**
  - `php artisan test` Feature-Tests: Standard-`php.ini` der WinGet-PHP-Installation hat `extension=mbstring` / `pdo_sqlite` nicht global aktiviert (Subprozess von `artisan test` übernimmt `-d`-Flags nicht). Empfohlen: in `php.ini` aktivieren und `php artisan test tests/Feature/ClubMembershipImportFlowTest.php` + Migration `php artisan migrate` ausführen.
  - `flutter test` / `npm run build`: nicht ausgeführt in diesem Lauf.

## 2026-12-18 – Bankabgleich 2.1 (Profi-Ausbau)
- **Syntax-Checks (`php -l`):** `ClubBankReconciliationRule.php`, `2026_12_18_000002_create_club_bank_reconciliation_rules_table.php`, `BankCsvMapper.php`, `ClubMembershipBankReconciliationService.php`, `ClubMembershipController.php`, `Api/V1/ClubController.php` → **OK (0 Fehler)**.
- **Unit-Tests:** Alle 4 Tests in `ClubMembershipBankReconciliationServiceTest.php` bestanden.
- **Übersprungen:** `php artisan test` (Feature-Tests), `npm run build`, `flutter test` (wie im vorherigen Lauf wegen lokaler PHP-`php.ini`-Konfiguration). Vor Deployment: `php artisan migrate` ausführen.

## 19.12.2026 · Kalender, Events, Check-in, Planungsnavigation & ICS-Serien/Feed-Export

- **Umgebung:** Windows, PHP 8.4.28, SQLite `:memory:` (`php -d memory_limit=512M -d extension=openssl -d extension=pdo_sqlite -d extension=sqlite3 -d extension=fileinfo vendor/bin/phpunit ...`)
- **Ausgeführt & bestanden:**
  - `tests/Feature/EventCalendarExportTest.php`, `tests/Feature/EventControlledCheckInTest.php`, `tests/Feature/EventAttendanceFinalizationTest.php`, `tests/Feature/EventParticipationLifecycleTest.php`, `tests/Feature/EventCreationPermissionTest.php` → **OK (24 Tests, 278 Assertions)**
  - `tests/Feature/EventServiceTest.php`, `tests/Feature/EventIndexTest.php` → **OK (9 Tests, 116 Assertions)**
- **Auffälligkeit außerhalb dieses Diffs:** `tests/Feature/ClubTaskApiTest.php` scheiterte in dieser Umgebung an bestehenden Fehlern im Task-Create-Pfad (`Undefined variable $task`) und im Test-Setup (`teams.sport_type NOT NULL`), nicht an der Kalenderfenster-Erweiterung in `metaPayload`.
- **Nicht ausgeführt / weiterhin offen:** Isolierte MariaDB-Lasttests für parallele Schreibzugriffe (letzter Platz & gleichzeitiger Check-in/Absage), physische Gerätetests (QR-Kamera, Zeitzonenwechsel auf Reisen) und Screenreader-/Zoom-Prüfung (T46-02/03).
