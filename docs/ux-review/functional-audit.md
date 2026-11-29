# AIRMIUS – Funktionsaudit

**Nachtrag zur Fortsetzung:** Die unten dokumentierten Ausgangsbefunde F-01 und Q-01 wurden inzwischen gezielt behoben und erneut geprüft: [GPX-Endpunkte](gpx-fix.md), [Login-Sperrentests](lockout-test-fix.md). Die historischen Gesamtlaufzahlen bleiben unverändert; es wurde kein neuer vollständiger Gesamtlauf behauptet. Zusätzlich wurde der [Air-Buttonkontrast](air-contrast-fix.md) im Web korrigiert.

Stand: 28.11.2026, Europe/Paris. Ausgangscommit `580ae18fcb6b57ed912ba58c3417e24e2a25dd39`. Prüfung lokaler Quellen und isolierter Testumgebung; keine Aussage über den deployten Produktionsstand. **Keine vollständige Funktionsfreigabe.**

**Abschlussergebnis:** 160 Frontendtests und der Web-Build bestehen. Die vollständige Backend-Suite wurde bis zum Ende ausgeführt; nach gezielter Gegenprüfung ergibt sich über die 3.699 eindeutigen Testfälle ein konsolidierter Stand von **3.690 bestanden, 2 Fehlern im Testaufbau und 7 übersprungenen Fällen**. Das ist eine Zusammenführung zweier Läufe, **kein einzelner grüner Gesamtlauf**. Zusätzlich reproduziert ein eigener Audit-Test den Produktfehler F-01: beworbene GPX-Importendpunkte antworten mit 405. Keine visuelle oder vollständige Browserabnahme erfolgt.

## Auftrag, Regeln und sichere Ausführung

Reihenfolge: Admin, Vereinsverwaltung/Mitglieder, Sponsoren, Sportler sowie gemeinsame und öffentliche Bereiche. Gelesen: `README.md`, `docs/TEST_ACCOUNTS.md`, `docs/MVP_SMOKE_TEST_CHECKLIST.md`, `docs/Airmius_Testinventar_2026-09-29.md`, `docs/Airmius_Testcheckliste_Web_App_2026-09-29.md`, ergänzend `docs/full-app-qa-2026-09-07.md`, `composer.json`, `package.json`, `phpunit.xml`, `tests/TestCase.php`. Im Repository einschließlich versteckter Verzeichnisse sowie den geprüften übergeordneten Verzeichnissen wurde keine `AGENTS.md` gefunden. Historische Testprotokolle sind keine aktuellen Prüfnachweise.

Eigene Quell-/Artefaktänderungen liegen in dieser Datei und `artifacts/ux-review/qa/`. Vorhandene Tests verwenden zusätzlich PHP-Systemtemporärdateien; spätere Gegenprüfungen leiten auch diese in die QA-Kopie um. Keine Produktdatei geändert. Die parallel bearbeitete Admin-Operations-Seite gehört nicht zu diesem Audit. Während der Prüfung wurde außerdem `tests/Feature/MobileClubMembershipParityApiTest.php` durch andere Arbeit verändert. Diese späteren Änderungen sind nicht durch den kopierten Prüfstand abgenommen. `qa/source-hashes.json` und `qa/snapshot-drift.json` halten die Prüffassung und Abweichungen fest; die weitere Abweichung `tests/TestCase.php` ist die erläuterte Schutzergänzung innerhalb der Kopie. Kein Produktionslogin, keine externen Nachrichten, keine echten Zahlungen. Die vorhandene `.env` wurde weder gelesen noch kopiert.

Backend: isolierte Quell-/Vendor-Kopie unter `artifacts/ux-review/qa/sandbox`, eigene `.env.testing`, SQLite `:memory:`, Mail `array`, Queue `sync`, Cache/Session `array`, Broadcasting `null`, lokale Uploads. Ausschließlich in der kopierten `tests/TestCase.php` wurde `Http::preventStrayRequests()` ergänzt. Damit scheitern ungefake­te Laravel-HTTP-Aufrufe statt externe Provider zu kontaktieren. Providerintegration wird dadurch nicht live bestätigt. Keine echten Provider-Zugangsdaten in die Kopie übernommen.

PHP 8.4.28 benötigt lokal explizite Erweiterungen; die QA-eigene `php.ini` aktiviert SQLite, mbstring, fileinfo, openssl, gd, intl und zip; für die Backup-Gegenprüfung zusätzlich sodium. Die normale Sandbox meldete für lesbare Dateien `is_readable=false`, während `file_get_contents` funktionierte. PHPUnit musste deshalb mit automatisch genehmigter Ausführung außerhalb dieser fehlerhaften Dateiprüfung laufen. Das ist ein Umgebungsproblem, kein AIRMIUS-Produktfehler. Eine lokale `.gitignore` schließt `sandbox/`, `web-build/`, die maschinenspezifische PHP-Konfiguration und Kopierlogs vom Versionieren aus.

## Inventar und Nachweisgrenzen

Aktuell registriert: **1.772 HTTP-Routen**, davon **750 außerhalb `api/`**; **138 Vue-Dateien unter Pages**, einschließlich Teilkomponenten. **511 Testdateien** in `tests` (PHP/JavaScript einschließlich Deployment). 445 der 750 Webrouten besitzen eine direkte literale Referenz in vorhandenen Tests. Dies ist ausdrücklich **keine 59-%-Funktionsabdeckung**: Referenzen können mehrere Varianten auslassen, dynamische Aufrufe fehlen bei der Textsuche, und API-/Quelltexttests ersetzen keine Browserprüfung.

- [Vollständige Seiten- und Webroutenmatrix](../../artifacts/ux-review/qa/inventory.md): jede gefundene Vue-Seite und jede Webroute, Renderquellen und direkte Testreferenzen.
- [Alle registrierten Routen mit Middleware](../../artifacts/ux-review/qa/routes.json).
- [Routen/Test-Zuordnung einschließlich API](../../artifacts/ux-review/qa/route-test-map.json).
- [Seiten/Test-Zuordnung](../../artifacts/ux-review/qa/page-test-map.json).
- [Statische Navigationstreffer](../../artifacts/ux-review/qa/navigation-missing-routes.json).
- [Konsolidierte Ergebnisse für alle 3.699 Backend-Testfälle](../../artifacts/ux-review/qa/test-results.json), mit Testdatei und Herkunftslauf; [verbleibende Fehler und Skips](../../artifacts/ux-review/qa/remaining-results.json).

Die nachstehende Matrix ordnet die Fachbereiche zusammenfassend zu; die verlinkte Einzelmatrix ist maßgeblich für sämtliche gefundenen URLs und Teilseiten. „Vorhandene Tests“ bedeutet Prüfquelle, nicht pauschales Bestehen sämtlicher Abläufe. Endergebnisse stehen separat unter Testergebnisse.

## Abdeckungsmatrix nach Fachbereich

| Bereich / Rollen | Seiten und Routenfamilien | Vorhandene Tests / geprüfte Aspekte | Offene Bedien- und Variantenprüfung |
|---|---|---|---|
| Admin: Zugang und Rollen | `/admin/role-assignments`, Nutzer, Rollen/Rechte | `AdminAreaSecurityTest`, `UserRoleAssignmentTest`, `RoleUserCountTest`: E-Mail-Verifikation, 2FA, Step-up, geschützte Rollen, Eskalationsschutz | eingeschränkte Adminrollen im Browser, 2FA-Gerätefluss |
| Admin: Nutzer/Vereine | `/admin/users`, `/admin/clubs`, Verifizierung, Traineranträge | `AdminCreatedUserProvisioningTest`, `AdminClubManagementTest`, `AdminClubWorkspaceTest`, `PlatformAdminListsTest` | Pagination, Suchkombinationen, Formulare im Browser |
| Admin: Finanzen/Commerce | Rechnungen, Zahlungen, Abos, Aborechnungen, Commerce, Auszahlungen, Outfit-Abos | `AdminInvoiceManagementTest`, `AdminSubscriptionManagementTest`, `AdminCommerceListsExportTest`, `MobileAdminCommerceParityApiTest`, `NativeAdminParityTest` | echte Provider, Bankabgleich, Downloads im Browser |
| Admin: Betrieb/Inhalte | Operations, Settings, MailCenter, Moderation, ProviderCosts, OperatingContracts, ProductAnalytics, Blogs, Kategorien, Badges, GamificationRules, Sports, MediaGuidelines | `AdminOperationsCenterTest`, `SportAdminControllerTest`, `MobileAdminBackofficeApiTest`, `PlatformAdminPhase33SecurityContractTest`; direkte Einzelzuordnung im Inventar | Live-Telemetrie, tatsächliche Zustellung, sämtliche Rollen-/Formularvarianten |
| Rollenstart und Kontext | `/dashboard`, `/home`, `/workspaces`, `/settings`, `/saved-views` | `PersonaPermissionMatrixTest`, `RoleExperienceTest`, `MobileFullQaRoleBoundaryTest`; Navigationstest | Wechsel mehrerer Vereine/Teams über Browser, entzogene Sitzung |
| Verein: Cockpit und Stammdaten | `/club-cockpit`, `/clubs`, Vereinsprofil | `ClubPermissionsTest`, `ClubProfileSplitPermissionsTest`, Frontendtests für Kontakt, Recht, Branding, Metadaten, Organisation | vollständiges Speichern/Neuladen jeder Stammdatensektion im Browser |
| Verein: Mitglieder | `/club-memberships`, `/club-membership-requests`, `/club-member-invitations`, `/club-external-members`, `/member-removals` | `ClubMembershipAccessTest`, `ClubMembershipApplicationFlowTest`, `ClubMembershipLifecycleIntegrationTest`, `ClubMembershipImportFlowTest`, `ClubMembershipChangeRequestTest`, `ClubMembershipTerminationTest` | CSV mit realistischen Randfällen, Doppelmitglieder, A/B-Verein im UI |
| Verein: Beiträge und Buchhaltung | `/membership-invoices`, `/membership-bank-transactions`, vereinsbezogene Finanz-API | Rechnungs-/SEPA-/Korrektur-/Recharge-Tests, `ClubMembershipInvoiceWorkflowTest`; Frontend-SEPA-Render-/Zustandstests | echte Bankformate, Providerantworten, komplette Kassen-/Buchungsperioden |
| Verein: Governance/Perioden/Dokumente | Vereinsgremien, Sitzungen, Geschäftsjahre, Richtlinien, Zustimmung | Frontend `clubGovernance*`, `clubYearPeriodsRender`, `clubPolicyDocumentsRender`; PHP-Zuordnung im Inventar | komplette Beschluss-/Fristen-/Freigabeverfahren im Browser |
| Verein: Ressourcen und Personal | `/club-inventory`, `/club-staff-scheduling`, `/club-work-automation` | Inventar-/ServiceHour-/Scheduling-/Automation-Tests; `workAutomation.test.mjs` | Scanner, Terminüberschneidung, tatsächlicher Jobversand |
| Verein: Newsletter/Löschung/Shop | Club Newsletter, DeletionSettings, ClubCockpit Shop | `ClubDeletionLifecycleTest`, `CommerceClubPermissionTest`, Newslettertests | echte Zustellung ausdrücklich nicht durchgeführt, Löschfrist-Ende zu Ende offen |
| Teams und Einladungen | `/teams`, `/team-invitations`, `/team-join-requests`, `/team-role-offers` | `TeamRoleOfferTest`, Team-/Mitgliedschaftstests, `ClubPermissionsTest` | Rollenangebote und Widerruf mit mehreren Browserkonten |
| Sponsoren | `/sponsor-cockpit`, `/sponsor-werden`, `/sponsoren`, `/role-applications` | `SponsorOrganizationWorkspaceTest`, `SponsorInquiryFlowTest`, `SponsorDeliverableManagementTest`, `SponsorAgencyWorkspaceContractTest`, `SponsorProfileParityTest`, `ClubSponsorPermissionsTest` | getrennte Sponsoren A/B, Angebots-/Partner-/Kampagnenkette im Browser |
| Werbung und Agentur | `/ads`, `/werbeagentur-fuer-vereine`, `/website-projects` | `AgencyAdsOptimizationContractTest`, `WebsiteProjectTest`, `WebsiteProjectCollaborationTest`, `WebsiteProjectFileRetentionTest`, `adDelivery.test.mjs` | reale Kampagnenausspielung, Website-Freigabe, externe Dateien |
| Sportler/Trainer: Profil und CV | `/profile`, `/users`, `/trainer-cockpit`, `/trainer-resignation` | `ProfileVisibilityTest`, `ProfileInformationTest`, `UserSportCvProfileTest`, `PersonaPermissionMatrixTest` | Nachweise, Trainerfreigaben, komplexe Sichtbarkeitskombinationen |
| Training | `/training`, Trainingspläne, Übungen, Planpositionen, Logs | `TrainingWorkflowIntegrationTest`, `TrainingPrivacyBoundaryRegressionTest`, `TrainingPlanPublicationVisibilityTest`, `TrainingExerciseContentTest`, `TrainingAiSafetyProofTest` | echtes Workout, Offline-/Reload-Verhalten, Geräte-/Sensorbezug |
| Sportkarte und Integrationen | `/sport-map`, `/sport-places`, `/sport-routes`, `/sport-tracks`, `/sport-route-proposals` | `SportMapFeatureTest`, Integrations-API-Tests; zusätzlicher GPX-Audit reproduziert 405 | GPS, Routenanbieter, reale Sportanbieter; GPX siehe F-01 |
| Sportmatching/Fahrten | `/sport-matching`, `/rides` | RideFeature/Pricing/Address/Geocoding-Tests, Matchingtests; `ridePricing`, `rideLocations` | Geocodinganbieter, Plätze-Rennen und Kontaktaufnahme im Browser |
| Events und Kalender | `/events`, `/veranstaltungen`, `/planning`, `/family-calendar` | `EventParticipationWebFlowTest`, `EventParticipationLifecycleTest`, `EventCreationPermissionTest`, `EventVisibilityContractTest`, `PlanningWorkflowsTest`, `clubCalendar.test.mjs` | Zeitzonen, wiederkehrende Events, Kalenderimporte, Mobile-Web |
| Challenges/Gamification/Badges | `/challenges`, `/gamification`, `/badges` | Challenge-/Gamificationtests, `TrainingGamificationIntegrationTest` | Tageswechsel, Wiederholungen und Fortschritt über mehrere Konten |
| Ernährung | `/nutrition` | `NutritionFeatureTest`, `NutritionAiImageApiTest` | Barcode/Kamera, Bildanbieter, Eingabekette im Browser |
| Feed/Stories/Kommentare | `/feed`, `/posts`, `/stories`, `/comments`, `/reports`, `/top-inhalte` | `FriendsPostTest`, Feed-/Moderationstests | Medienwiedergabe, Uploadabbruch, Sichtbarkeitswechsel im Browser |
| Freunde/Chat | `/friends`, `/conversations`, `/conversation-invitations`, `/messages`, `/broadcasting` | `FriendInvitationTest`, `ChatSecurityTest`, `BroadcastChannelAuthorizationTest` | echter Reverb-/Mehrbrowserbetrieb und Zustellanzeige |
| Dateien und Freigaben | `/files`, `/folders`, `/shared-files`, `/documents`, `/storage` | `FileManagerFeatureTest`, `FileFolderPermissionAuditTest`, `EventFileContextWorkflowTest` | Browserdownloads, große Dateien, externer Storage |
| Benachrichtigungen/Support | `/notifications`, `/support` | `NotificationCenterFeatureTest`, `NotificationRoutingContractTest`, `SupportCenterWebTest`, `SupportTicketLifecycleTest` | reale Push-/Mailzustellung, Supportbearbeitung über mehrere Konten |
| Lernen/Kursstudio/Zertifikat | `/e-learning`, `/learning`, MyCourses, Studio, öffentliche Kurs-/Zertifikatsseiten | LearningStudio/Participation/Assessment/Deletion/Discovery/CertificateVerification-Tests; Learning-Frontendtests | vollständiger Lernabschluss inkl. Medien und Zertifikatsdownload |
| Recruiting | `/jobs`, `/organization-jobs`, `/recruiting-pipeline` | `OrganizationJobPermissionTest`, `RecruitingPipelinePermissionTest` | Bewerbungsstatus, Anhänge, tatsächliche Kommunikation |
| Shop/Marketplace | `/marketplace`, `/commerce`, `/cart`, `/checkout`, `/card`, `/outfit-subscriptions`, `/outfit-deliveries` | PublicCommerceCatalog, CheckoutIdempotencySecurity, PaymentCancellationSecurity, CommerceRefundReconciliation | Zahlungen bewusst nur lokal gefakt, keine echte Bestellung |
| Tarife/Abrechnung | `/abos`, `/preise`, `/billing`, `/subscription-invoices`, `/user-subscriptions` | GuestPricingCheckoutSecurity, PaymentWebhookSignature, ProviderWebhookAndBankIdempotency; `pricingUx.test.mjs` | echte Abos, steuerliche Belegprüfung, Paymentprovider |
| Anmeldung/Sicherheit | Login/Register/Logout, Passwortreset, Verifizierung, ProfileCompletion, TwoFactor, SessionStatus, Account | `AuthenticationTest`, `ProfileCompletionWebTest`, `MobileAuthSecurityTest`, `TwoFactorAuthenticationSettingsTest`; `sessionGuard.test.mjs` | echte E-Mail-Links, OAuthprovider, vollständige Browser-Sitzung |
| Eltern/Minderjährige | `/eltern-login`, `/eltern`, `/guardian-consent`, Maturity | `GuardianAccessFlowTest`, `GuardianMultiRelationshipPrivacyRegressionTest`, `GuardianChildRelationshipServiceTest`, `MaturityWebSessionApiTest` | reale Zustimmungskette, mehrere Erziehungsberechtigte im Browser |
| Öffentliche Inhalte/Discovery | Welcome, Vereine, Sportarten, Sponsoren, Blog, Discovery, Sportstädte, Suche, Newsletter | öffentliche Routen-/Contenttests, einzelne direkte Referenzen im Inventar | SEO, Suchqualität, leere und mehrseitige Ergebnisse |
| Recht/Datenschutz/System | AGB, Datenschutz, Impressum, Widerruf, Cookies, Jugend-/Communityrichtlinien, Kontakt/Melden, Daten-/Kontolöschung, Fehler/Maintenance, Manifest/Sitemap/RSS/Robots, Health, Sanctum, Webhooks, API/Profile-Teilseiten | SecurityHeaders, SecurityPrivacyAcceptanceContract, LocalizedWebManifest, Maintenance-/Erasure-/Webhooktests | rechtliche Inhaltsabnahme, tatsächlicher Betriebszustand; deaktivierte Jetstreamseiten nicht als erreichbare Produktflächen gewertet |

## Priorisierte reproduzierbare Befunde

### F-01 – P2: Sportintegrations-API bewirbt nicht vorhandene GPX-Importendpunkte

`GET /api/v1/sport-integrations` liefert in `data.gpx` die Endpunkte `/api/v1/sport-routes/import-gpx` und `/api/v1/sport-tracks/import-gpx`. Beide fehlen in den registrierten Routen. Authentifizierte POST-Aufrufe mit leerem Payload liefern **405**, statt einen Importhandler mit Validierung zu erreichen. Ein zusätzlicher isolierter Test reproduziert beide Antworten; eine GPX-Datei kann den fehlenden Handler nicht beheben.

Reproduktion: im Sandbox-Verzeichnis `php -c ../php.ini vendor/phpunit/phpunit/phpunit ../GpxAuditTest.php --do-not-cache-result`. Erwartung im Test: 422 für ungültige Eingabe; tatsächlich zweimal 405. Belege: [Test](../../artifacts/ux-review/qa/GpxAuditTest.php), [Log](../../artifacts/ux-review/qa/gpx-audit.log), [JUnit](../../artifacts/ux-review/qa/gpx-audit.xml). Quellen: `app/Http/Controllers/Api/V1/SportIntegrationController.php:235`, `resources/js/composables/useSportMapRoutePlanner.js:166`, `resources/js/composables/useSportMapTrackingSession.js:341`.

Die beiden Web-Composables referenzieren ebenfalls fehlende Routennamen. In der SportMap-Seite werden die Funktionen zwar importiert, aber es wurde keine aktive Template-Anbindung für GPX-Import gefunden. Daher **kein behaupteter reproduzierter Klickfehler**. Ebenso sind die beworbenen GPX-Exporttemplates im Routensnapshot nicht vorhanden; hierfür wurde kein eigener objektbezogener Exportdurchlauf ausgeführt. Empfehlung: Contract/ungenutzte UI-Funktionen entfernen oder Import/Export mit Rechte- und Dateivalidierung implementieren und absichern.

### Keine Fehlerbehauptung aus deaktivierten oder dynamischen Routen

Der statische Scan meldet zusätzlich Jetstream-Team-/API-Tokenrouten und `security.two-factor.`. Team/API-Features sind in `config/jetstream.php` deaktiviert; der 2FA-Name wird dynamisch vervollständigt. Diese Treffer werden nicht als bestätigte Navigationsfehler geführt.

### Q-01 – P2 Prüfblocker, kein nachgewiesener Produktfehler: Login-Sperrentests ohne Datenbankfixture

`ProgressiveLoginLockoutTest::test_escalation_cooldowns_and_reset` und `::test_password_reset_removes_an_active_lockout` scheitern im vollständigen Lauf und erneut in der ergänzten Gegenprüfung mit `SQLSTATE[HY000]: no such table: users`, Abfrage auf ID 0. Die Tests erzeugen ein nicht persistiertes `new User(...)`, verwenden kein `RefreshDatabase` und lösen `PasswordReset` aus (`tests/Feature/ProgressiveLoginLockoutTest.php:36` bzw. `:50`). Der zusätzliche reale Eventlistener in `app/Providers/AppServiceProvider.php:353` versendet eine `AccountSecurityNotice`; die Queue-/Notification-Verarbeitung benötigt dabei den Datenbanknutzer.

Reproduktion in der dokumentierten QA-Umgebung: `php -c ../php.ini vendor/phpunit/phpunit/phpunit --filter ProgressiveLoginLockoutTest --do-not-cache-result`. Beleg: `backend-full.xml` und `backend-recheck.xml`, beide Fälle erneut rot. Empfehlung für einen separaten Fix: Testgrenze festlegen, entweder Notification-Nebenwirkung gezielt faken oder persistierte User mit migrierter Testdatenbank verwenden. **Aus diesem Testaufbaufehler folgt nicht, dass Passwortreset oder Login-Sperren in einer migrierten Produktionsdatenbank ausfallen.** Die beiden Szenarien bleiben als fehlerhafter Prüfnachweis offen.

## Testergebnisse

Abgeschlossene Auswertung. Logs und JUnit liegen unter `artifacts/ux-review/qa/`.

| Lauf | Ergebnis | Beleg |
|---|---|---|
| Frontend, gesamte vorhandene Node-Suite | 160 bestanden, 0 Fehler, 0 übersprungen | `frontend.log` |
| Vite-Produktionsbuild der isolierten Webquellen | erfolgreich, 17,01 Sekunden | `build.log`, `web-build/` |
| Admin-Filter, zuerst | 152 Tests, 2.390 Assertions; 4 Fehler nur wegen fehlender Mobile-Quellen der Kopie, 6 Warnungen | `admin.log`, `admin.xml` |
| Darin Admin-Featuretests | **143 bestanden, 2.319 Assertions, keine Fehler oder Skips**; die vier Fehler betreffen ausschließlich Quelltext-Unitverträge | `admin.xml` |
| Unit-Gegenprüfung nach Ergänzung der Kopie | 138 Tests, 1.998 Assertions, keine Fehler; 1 Deprecation | `unit-confirmation.log`, `unit-confirmation.xml` |
| Event-/Katalog-/Rechnungs-Gegenprüfung | 17 Tests bestanden, 455 Assertions; erste Auffälligkeiten nicht bestätigt | `functional-confirmation.log`, `functional-confirmation.xml` |
| GPX-Audit | 1 gezielt fehlschlagender Regressionstest, 2 Assertions; zweimal 405 bestätigt | `gpx-audit.log`, `gpx-audit.xml` |
| Vollständige Backend-Suite | **3.699 Tests, 88.453 Assertions**, 20 Errors, 44 Failures, 44 Warnings, 1 Deprecation, 7 Skips; 14:06,415 Minuten | `backend-full.log`, `backend-full.xml` |
| Alle zunächst betroffenen Testklassen erneut | **128 Tests, 3.831 Assertions**, 126 bestanden, 2 Errors, 0 Failures, keine gemeldeten Warnungen; 22,413 Sekunden laut PHPUnit-Log (JUnit misst nur Testlaufzeit) | `backend-recheck.log`, `backend-recheck.xml`, `rechecked-classes.txt` |
| Konsolidierte eindeutige Backend-Testfälle | **3.690 bestanden, 2 Errors, 7 Skips**; kein zusätzlicher Gesamtlauf, keine Addierung wiederholter Assertions | `test-results.json`, `run-summary.json` |

**Einordnung des ersten roten Laufs:** 62 der 64 roten Fälle bestehen nach Ergänzung der Kopie und Laufzeit. Fehlende Mobile-Quellen, Länderassets, Release-Skripte, Icons, `.env.example` und Buildmanifest waren Prüfkopierartefakte. Die Verschlüsselungsprüfung benötigte die zuvor nicht aktivierte PHP-Erweiterung `sodium`. Event-/Katalog-/Billingtests bestehen mit vorhandenen Buildassets auch separat (17 Tests/455 Assertions). Diese Befunde werden nicht als Produktfehler ausgegeben. Verbleibend: Q-01.

**Sieben Skips:** drei Jetstream-API-Tokenfälle wegen deaktivierter API-Token-Verwaltung; drei lokale SMTP-Integrationstests, weil `RUN_LOCAL_SMTP_TESTS=1` nicht gesetzt wurde; ein Negativfall „Registrierung deaktiviert“, während Registrierung aktiviert ist. Die API-Token-Skips betreffen Jetstream-Verwaltung, nicht die gesamte AIRMIUS-API. Echte Zustellung bleibt unbestätigt. Eine Unit-Deprecation bleibt als technische Testmeldung dokumentiert, ohne daraus einen Funktionsdefekt abzuleiten.

## Exakte Hauptbefehle und Wiederholung

Arbeitsverzeichnis für Backendbefehle: `C:/Users/pcc/Documents/Codex/airmius/artifacts/ux-review/qa/sandbox`. Zuerst Quellen und Vendor per `robocopy <Ordner> artifacts/ux-review/qa/sandbox/<Ordner> /E /NFL /NDL /NJH /NJS /NP` kopiert, ohne ursprüngliche `.env`, Datenbank, Storage oder Git. Zunächst fehlende Mobile-/Public-/Doc-Quellen wurden ergänzt (siehe `copy-supplement.log`). Die nachträglichen Unit-Gegenprüfungen sind deshalb maßgeblicher als die bekannten Kopierartefakte im ersten Gesamtlauf.

```powershell
# Im ursprünglichen Repository, ausschließlich Ausgabe im QA-Verzeichnis:
node --test tests/Frontend/*.test.mjs *> artifacts/ux-review/qa/frontend.log
node artifacts/ux-review/qa/inventory.mjs
node artifacts/ux-review/qa/navigation-scan.mjs

# In artifacts/ux-review/qa/sandbox:
php -c ../php.ini artisan route:list --json > ../routes.json
php -c ../php.ini vendor/phpunit/phpunit/phpunit --filter 'Admin|PlatformAdmin|UserRoleAssignment|RoleUserCount' --log-junit ../admin.xml --do-not-cache-result *> ../admin.log
php -c ../php.ini vendor/phpunit/phpunit/phpunit --testsuite Unit --log-junit ../unit-confirmation.xml --do-not-cache-result *> ../unit-confirmation.log
php -c ../php.ini vendor/phpunit/phpunit/phpunit --log-junit ../backend-full.xml --do-not-cache-result *> ../backend-full.log
php -c ../php.ini vendor/phpunit/phpunit/phpunit --list-tests > ../test-list.txt
php -c ../php.ini vendor/phpunit/phpunit/phpunit ../GpxAuditTest.php --log-junit ../gpx-audit.xml --do-not-cache-result *> ../gpx-audit.log
node ../../../../node_modules/vite/bin/vite.js build --configLoader runner --outDir ../web-build *> ../build.log

# Nach Abschluss des Gesamtlaufs, aus artifacts/ux-review/qa:
./recheck-failures.ps1
./summarize-results.ps1
```

`recheck-failures.ps1` liest die tatsächlich fehlgeschlagenen Klassen aus dem vollständigen JUnit, setzt `AIRMIUS_TEST_FRONTEND_BUILD_DIR` auf `qa/web-build` und leitet `TMP`/`TEMP` in die Kopie um. Der ergänzte Build liegt für Webtests zusätzlich in `sandbox/public/build`. Vor dem Gegenlauf wurden fehlende versionierte Mobile-/Public-/Doc-/Release-Dateien lesend aus dem Checkout ergänzt; Produktquellen wurden nicht gepatcht. Die PHP-Erweiterung sodium wurde nur in der QA-Konfiguration aktiviert.

`--configLoader runner` verhindert temporäre Vite-Konfigurationsdateien im gemeinsam genutzten `node_modules`. Die bestehenden Node-Abhängigkeiten werden lesend genutzt. Der Build schreibt nur nach `qa/web-build`.

## Nicht geprüft / keine Freigabe

Keine vollständige Desktop-/Mobile-Web-Klickprüfung mit realen getrennten Rollenaccounts, keine Produktionsdatenprüfung, kein Live-WebSocket-/Push-/Mail-/OAuth-/Payment-/Cloudstorage-/Kartenanbieter-Nachweis. Eine durch den koordinierenden Chat versuchte lokale Dateivorschau wurde von dessen Browser-URL-Policy blockiert; daraus entsteht keine visuelle Verifikation. Flutter wurde nicht gebaut oder als App bedient; PHP-Vertragstests, die Dart-Quellen lesen, sind kein Flutterlauf. Die separaten Deployment-Shell-/Node-Tests wurden nicht ausgeführt. Keine Behauptung über 100-%-Routen-, Rollen- oder Eingabeabdeckung. Prüffälle aus der historischen 444-Szenarien-Checkliste wurden nicht pauschal als erledigt markiert.

Formular-/Navigationsnachweise reichen hier von Vue-Kompilierung und Zustands-/Renderprüfungen bis zu Laravel-HTTP-Tests mit Inertia-Assertions. Sie belegen konkrete Validierungs-, Zugriffsschutz- und Zustandswechselvarianten, nicht die gesamte Bedienkette. Für jede Fachbereichszeile bleiben Browser-Speichern/Neuladen, Leerzustände, Fehleranzeige, Zurücknavigation sowie A/B-Mandanten- und Rollenwechsel separat abzunehmen.

