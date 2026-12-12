# Airmius – Architektur

Stand: 12. Dezember 2026. Die Beziehungen und Tabellen sind aus dem lokalen Quellstand abgeleitet. Der tatsächliche Migrationsstand einer laufenden Datenbank wurde nicht abgefragt.

## Anwendungs- und Auslieferungspfade

- **Web** verwendet Laravel-Routen und Sitzungen über [web.php](../routes/web.php), [guest.php](../routes/guest.php), [auth.php](../routes/auth.php) und [admin.php](../routes/admin.php). Controller liefern Inertia-Props. [HandleInertiaRequests](../app/Http/Middleware/HandleInertiaRequests.php) stellt gemeinsame Props bereit. [AppLayout.vue](../resources/js/Layouts/AppLayout.vue) bildet den Rahmen der angemeldeten Weboberfläche.
- **Flutter und JSON** nutzen `/api/v1` aus [api.php](../routes/api.php) und die eingebundenen [Planungsrouten](../routes/planning-api.php). [API-Client](../mobile/airmius_mobile/lib/core/airmius_api_client.dart), [Repositories](../mobile/airmius_mobile/lib/core/airmius_api_repositories.dart) und [API-Modelle](../mobile/airmius_mobile/lib/core/airmius_api_models.dart) vermitteln zwischen HTTP und Screens. Der API-Vertrag definiert Antwort- und Fehlerformate, Authentifizierung und Header. [API-Vertragscode](../app/Support/Api/V1), [externe API](EXTERNAL_API_V1.md).
- **Gemeinsame Fachlogik** liegt in Eloquent-Modellen, Services, Support-Klassen und Policies. Einige Web-Einstiege rufen dieselben API-Aktionen auf, etwa [SportMatchingController](../app/Http/Controllers/SportMatchingController.php). Für Änderungen vom konkreten Routeneintrag über Middleware, Controller und Policy zum Service und anschließend zu Web-Props bzw. API-DTOs verfolgen.
- **Asynchrone Folgen** laufen über [Jobs](../app/Jobs), [Listener](../app/Listeners), [DomainEventPublisher](../app/Services/DomainEventPublisher.php) und [Scheduler](../routes/console.php). Der Scheduler deckt unter anderem Beitritts- und Austrittsprozesse, Beitragsläufe, Mail, Push, Trainings-KI und Outbox ab. Echtzeitkanäle sind in [channels.php](../routes/channels.php) definiert. Änderungen an Zustandswechseln können Erinnerungen, Outbox oder Zustellung betreffen.

## Relationales Datenmodell

Der Stand enthält 513 PHP-Migrationen und 316 PHP-Dateien unter `app/Models` einschließlich Modell-Concerns. Stichtag und Pfade sind die Bezugsgröße der Zählung. Beim Ändern eines Modells die Erstellungs- und Folgemigrationen sowie die fachlichen Indizes, Fremdschlüssel und Eindeutigkeitsregeln prüfen. [Migrationen](../database/migrations), [Modelle](../app/Models), [Factories](../database/factories), [Seeder](../database/seeders).

| Domäne | Zentrale Tabellen und Beziehungen |
| --- | --- |
| Konten und Berechtigungen | `users`, `personal_access_tokens` und Spatie-Tabellen `roles`, `permissions` und Zuordnungen. `guardian_child_relationships` verknüpft Eltern bzw. Erziehungsberechtigte mit Kindern. |
| Vereine und Teams | `clubs`, `club_user` und `teams`, `team_user` bilden Organisation und Mitgliedschaften ab. `club_departments` strukturiert Vereine. `club_membership_requests` und `club_external_members` sind eigene Datensätze. `club_role_definitions`, `club_role_assignments` und `club_permission_delegations` ergänzen Mitgliedschaftsrollen. |
| Verwaltung und Finanzen | `club_contribution_rules`, `invoices`, `payments`, `bank_transactions`, `club_payment_allocations`, `club_sepa_batches` und Positionen bilden verschiedene Schritte ab. `club_year_periods`, `club_finance_entries` und `club_accounting_accounts` gehören zur Vereinsbuchhaltung. Aufgaben, Inventar und Gremien haben eigene Tabellenfamilien. |
| Kalender, Training und Wettkampf | `events` mit Teilnehmern, Serien, Ausnahmen und Check-in-Tokens. `training_plans` mit Positionen, Zuweisungen und Übergaben. `training_sessions` und `training_logs` mit Einträgen und Feedback. `competitions` mit Wettbewerbsregistrierungen, Aufstellungen und Ergebnissen. |
| Community, Dateien und Lokales | `posts`, `post_publications`, `conversations`, `conversation_users`, `messages`, `folders`, `files`, `file_shares`, `sport_matchings` und Bewerbungen, `sport_routes` und Tracks sowie `rides` und `ride_users`. |
| Lernen, Handel und Partner | `learning_courses`, Abschnitte, Lektionen, Einschreibungen, Fortschritt, Assessments und Zertifikate. `marketplace_products`, `commerce_orders`, Positionen, Retouren und Erstattungen. `user_subscriptions` und `club_subscriptions`. `sponsors` mit eigenen Mitgliedschaften, Anfragen, Partnerschaften und Leistungen. |
| Verarbeitung und Zustellung | `api_idempotency_keys`, `provider_webhook_events`, `domain_outbox_events`, `jobs`, `mail_deliveries` und `mobile_push_deliveries`. Bei Änderungen an wiederholbaren Schreibvorgängen Idempotenz, Transaktionsgrenzen und Fehlerszenarien prüfen. |

## Rollen, Mandanten und Sichtbarkeit

| Ebene | Maßgebliche Stellen |
| --- | --- |
| Plattform | Spatie-Rollen und globale Grants aus [Roles](../app/Support/Roles.php) und [RolesPermissionsSeeder](../database/seeders/RolesPermissionsSeeder.php). Adminoberflächen haben zusätzliche Middleware. Rollenbezeichnungen allein reichen für die Beurteilung einer Aktion nicht aus. |
| Verein | [ClubPermissions](../app/Support/ClubPermissions.php) löst Rechte am konkreten Verein auf. Aktive Mitgliedschaft, Rollen, Einzelrechte, konfigurierbare Zuweisungen und gültige Delegationen werden berücksichtigt. Ein ausdrücklicher negativer Override hat im dokumentierten Umfang Vorrang. [Vereinsdelegationen](CLUB_PERMISSION_DELEGATIONS.md). |
| Abteilung und Team | Vereinsweite Grants und `allowsInScope` bzw. `allowsForTeam` prüfen unterschiedliche Kontexte. Die Teamzugehörigkeit wird zusätzlich durch `team_user` und [TeamPolicy](../app/Policies/TeamPolicy.php) abgebildet. Neue Zielzuordnungen beim Verschieben einer Mannschaft ebenfalls prüfen. |
| Familie und Sponsor | [GuardianChildRelationshipService](../app/Services/GuardianChildRelationshipService.php) und die Consent-Middleware regeln Familienbeziehungen. Sponsorzugriff hängt vom Sponsor-Arbeitsbereich und dessen Mitgliedschaft ab. [Sponsor-Workspace-Test](../tests/Feature/SponsorOrganizationWorkspaceTest.php). |
| Objekt und Tarif | [EventPolicy](../app/Policies/EventPolicy.php), [FilePolicy](../app/Policies/FilePolicy.php), [FolderPolicy](../app/Policies/FolderPolicy.php) und [TrainingLogAccessService](../app/Services/Training/TrainingLogAccessService.php) sind Beispiele für fachbezogene Sichtbarkeit. [AccountAccess](../app/Support/AccountAccess.php) und [Subscription-Entitlements](../app/Models/Concerns/HasSubscriptionEntitlements.php) sind zusätzliche Prüfstellen. |

Die aktuelle [technische Rollenmatrix](../app/Support/AirmiusRoleMatrix.php) ordnet Sportler, Trainer, Vereinsadmin, Elternteil, Sponsor und Plattformadmin als sechs Personas ein. Sie wird über `/api/v1/meta` ausgeliefert. Die ältere [MVP-Rollenmatrix](AIRMIUS_ROLE_MATRIX_MVP.md) dokumentiert einen früheren Stand mit fünf Personas. Für effektive Rechte pro Aktion sind die Serverregeln maßgeblich.

[WorkspaceContextService](../app/Services/WorkspaceContextService.php) verwaltet die Auswahl des Arbeitsbereichs. Jede Fachaktion muss den konkreten Mandanten und die Zugehörigkeit des Objekts unabhängig von der UI-Auswahl prüfen. Für Listen, Suche, Detailansicht, Download, Export und Schreibaktionen jeweils prüfen, was eigene und fremde Kontexte sehen oder ändern dürfen. Die [externe Mitglieder-API](EXTERNAL_API_V1.md) verlangt zusätzlich passende Sanctum-Tokenfähigkeiten für den Verein im Pfad.

## Schnittstellen mit Betriebswirkung

Die [Bootstrap-Konfiguration](../bootstrap/app.php) definiert Locale, Kontosperren, Consent, API-Cache, Datenschutz-Zweck und Fehlerbehandlung zusammen mit den Routen-Middlewares. Uploads laufen über konfigurierbare Speicherziele, sensible Dateien über die vorgesehenen Zugriffspfade. Zahlungen und Provider-Webhooks, Kartenrouting, Mail und Push sind auf passende Konfiguration und externe Nachweise angewiesen. Release-Evidenz, Backup und Rollout sind in [Betriebshandbuch](AIRMIUS_PLATFORM_DELIVERY_RUNBOOK.md), [Backup und Restore](BACKUP_RESTORE_RUNBOOK.md) und den [Release-Gates](../resources/release/platform_release_gates.json) hinterlegt.
