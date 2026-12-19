# Airmius – Changelog

## 19.12.2026 · Vereins-Kalender (`ClubCockpit/Index.vue`): Monats-, Wochen- & Jahresansicht modernisiert

- **Web (`resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`):**
  - **Monatsansicht:** Klassisches 7-Spalten-Wochenraster (Mo–So) mit Spaltenköpfen, kompakten Tageszahlen, Heute-Markierung, leicht abgesetztem Wochenende, dezentem `+`-Quick-Add beim Hover (vorbelegt auf den jeweiligen Tag) und automatischem Wechsel auf eine kompakte Agenda-Liste auf Mobilgeräten.
  - **Wochen- & Jahresansicht:** 7-Spalten-Wochenansicht (Desktop) bzw. gestapelte Tage (Mobile/Tablet) sowie aufgeräumte 12-Monate-Karten ohne redundante Jahreszahl.
  - **Weniger visuelles Rauschen:** Leere Tage zeigen keine `0`-Badge, keinen gestrichelten Rahmen und keinen wiederholten Platzhaltertext mehr; stattdessen erscheint ein einziger ruhiger Leerhinweis, wenn der gesamte Zeitraum leer ist.

## 19.12.2026 · Kader-Rollen für externe Mitglieder & saubere Platzierung von Rollenangeboten im Team-Profil

- **Backend & Datenbank (`database/migrations/2026_12_19_180000_add_roles_to_club_external_member_team_table.php`, `app/Models/Team.php`, `app/Http/Controllers/TeamController.php`, `routes/auth.php`, `app/Services/TeamRoleOfferService.php`):**
  - Pivot-Tabelle `club_external_member_team` um das JSON-Feld `roles` (inkl. Backfill bestehender Einträge) erweitert und `Team::externalMembers()` auf `withPivot(['role', 'roles'])` umgestellt.
  - Externe Kader-Mitglieder können jetzt beim Hinzufügen (`POST /teams/{team}/external-members`) und nachträglich (`PUT /teams/{team}/external-members/{externalMember}`, berechtigt über `updateMemberRole`) beliebige einzelne oder mehrere Teamrollen erhalten.
  - `TeamController::show()` liefert `external_members` (inkl. Rollen) und die kombinierte Mitgliederzahl im Team-Profil aus.
  - Benachrichtigungs-Link für Rollenangebote in `TeamRoleOfferService` auf `/teams/{id}#role-offers` ergänzt.
- **Web (`resources/js/composables/useTeamsWorkspace.js`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/Components/Teams/TeamRoleOffers.vue`):**
  - Rollen-Auswahl beim Hinzufügen externer Kader-Mitglieder freigeschaltet und `TeamMemberRolesEditor` auch für externe Mitglieder in `Teams/Index.vue` und `TeamsClubTeamGrid.vue` eingebunden.
  - `TeamRoleOffers` im Team-Profil (`Teams/Profile.vue`) von ganz oben (über Navigation und Hero-Banner) entfernt und stattdessen als kompakte Karte (`#role-offers`) direkt über der Mitgliederliste in der rechten Spalte platziert; zusätzlich werden dort nun auch externe Mitglieder mit ihren Rollen angezeigt.
- **Tests (`tests/Feature/TeamMemberRolesImprovementTest.php`):**
  - Feature-Test für Rollenvergabe, Multi-Rollen-Update, Berechtigungsprüfung (403) und Anzeige externer Kader-Mitglieder im Team-Profil ergänzt.

## 19.12.2026 · Team-Alltag (`TeamDailyHomeWidget`): Vom Team-Profil in den Bereich „Vereine & Teams“ verschoben

- **Web (`resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/i18n/teamLifecycleLocalization.json`):**
  - `TeamDailyHomeWidget` aus dem Team-Profil (`Teams/Profile.vue`) entfernt.
  - Neuen Tab **Team-Alltag** (`daily_life`, DE/EN/FR/AR) im Team-Arbeitsbereich auf der Seite **Vereine & Teams** (`Teams/Index.vue`) für Teammitglieder und Team-Verantwortliche (`team.viewer_is_member || team.can_manage`) ergänzt und `TeamDailyHomeWidget` dort eingebunden.
- **Tests (`tests/Feature/TeamDailyLifeApiTest.php`, `tests/Unit/TeamLifecycleWorkspaceContractTest.php`):**
  - Vertragstests auf den neuen Einbindungsort (`Teams/Index.vue` statt `Teams/Profile.vue`) und den neuen Tab `daily_life` aktualisiert.

## 19.12.2026 · Landingpage (`Welcome.vue` & `WelcomeHeroScrollytelling.vue`): Kino-Scrollytelling-Hero für Mobile & Desktop

- **Web (`resources/js/Components/Guest/WelcomeHeroScrollytelling.vue`, `resources/js/Pages/Welcome.vue`):**
  - Neuer interaktiver 3-Phasen-Scrollytelling-Hero im dunklen Kino-Look (`#060c18` mit sanftem Übergang in die helle Seite) für Handy, Tablet und Desktop:
    1. **Phase 1 (Einstieg):** Dunkles Stadion-Visual mit Zoom/Parallax, kontrastreicher Headline, CTAs, Trust-Leiste und animiertem Scroll-Hinweis.
    2. **Phase 2 (3D-App-Showcase):** 3D-gekipptes Smartphone-Mockup mit echter Airmius-Oberfläche, Live-Karten und Team-Statistiken.
    3. **Phase 3 (Interaktive Rollen):** Umschaltbare Zielgruppen-Vorschau (*Sportler, Trainer, Vereine, Sponsoren*) mit echten Sport-Fotos und direktem Sprung zu den Vorteilen/Registrierung.
  - Robustes Scroll-Pinning (funktioniert unabhängig von globalem `overflow-x: hidden`), respektiert `prefers-reduced-motion` sowie den Motion-Pause-Schalter.

## 19.12.2026 · Vereins-To-dos (`/club-cockpit?panel=tasks`): Team-Validierungsfehler behoben & UI/UX modernisiert

- **Backend & Lokalisierung (`app/Http/Controllers/Api/V1/ClubTaskController.php`, `lang/de.json`, `lang/fr.json`, `lang/ar.json`):**
  - Team-, Zuweisungs- und Sichtbarkeitsprüfungen in `ClubTaskController` von `abort_unless(..., 422, ...)` auf strukturierte, lokalisierte `ValidationException::withMessages(...)` (`team_id`, `participant_ids`, `visibility`) umgestellt, sodass Feldvalidierungen sauber zugeordnet und in DE/EN/FR/AR übersetzt werden.
- **Web (`resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `ClubTaskControls.vue`, `ClubTaskDiscussion.vue`):**
  - **Bug behoben:** Team-Auswahl erscheint jetzt direkt in Schritt `1 · Grunddaten`, sobald `Sichtbarkeit = Team` gewählt wird (inkl. Auto-Auswahl bei genau 1 Team, Pflichtfeld-Hinweis, fehlendem HTML5-Versteck-Konflikt und clientseitiger Vorprüfung mit Fokus).
  - **Neues UI/UX:** Fortschritts- & KPI-Leiste (Offen, In Bearbeitung, Überfällig, Erledigt, Prozentbalken), Erfolgs-Toast-Meldungen, Schnell-Anlegen mit Inline-Priorität und Fälligkeit (Heute/Morgen), interaktive Prioritäts-Pills im Editor, umschaltbare **Liste / Kanban-Board**-Ansicht, farbcodierte Prioritäts-Akzentlinien, aufgeräumte Karten-Metadaten, einklappbare Diskussionen & Aktivitäten sowie modernisierte Checklisten- und Anhangs-Komponenten.

## 19.12.2026 · Frontend-Tests & UI-Inventar: Planungs-, Familienkalender-, Vereinsprofil- und Inventarprüfungen repariert

- **Frontend-Tests & Fixtures (`tests/Frontend/planningWorkflows.test.mjs`, `tests/Frontend/clubMemberCardRender.test.mjs`, `tests/Frontend/clubMetadataRender.test.mjs`, `tests/Fixtures/ui_surfaces.csv`, `tests/Fixtures/ui_responses.csv`, `tests/Fixtures/route_observations.csv`):**
  - `planningWorkflows.test.mjs` um Stub für `@/composables/useConfirmDialog` in SSR-Render und State-Harness ergänzt (alle 17 Tests wieder grün).
  - `clubMemberCardRender.test.mjs` auf den Mitgliedsausweis-Abschnitt vor `resolveRequestedProfileTab` begrenzt und VM-Kontext aktualisiert.
  - `clubMetadataRender.test.mjs` an die neue Tab-Einbindung (`#club-metadata` mit `activeProfileTab === 'management' && viewer.can_view_metadata`) in `Clubs/Profile.vue` angepasst.
  - UI-Inventar (`ui_surfaces.csv`, `ui_responses.csv`, `route_observations.csv`) nach realer PHPUnit-Verifikation von `ClubAdministrationMembersPayloadTest` und `ClubMemberInvitationFlowTest` für `Clubs/Administration.vue` und `Clubs/ExternalInvitation.vue` aktualisiert (alle 318 Frontend-Tests bestehen).

## 19.12.2026 · Landingpage (`Welcome.vue` & `WelcomeShowcase.vue`): UX-, Conversion- und Mobile-Optimierungen

- **Web (`resources/js/Pages/Welcome.vue`, `resources/js/Components/Guest/WelcomeShowcase.vue`):**
  - Hero aufgeräumt: Doppelte Trust-Kartenzeile entfernt, auf Smartphones 3. Live-Vorschaukarte zugunsten kompakterem Above-the-Fold ausgeblendet und Motion-Pause-Zustand zentral an alle `WelcomeShowcase`-Instanzen durchgereicht (doppelter Pause-Button entfernt).
  - Vorteile-Sektion geschärft: Zielgruppen-Tabs mobil als horizontal scrollbarer Streifen (`overflow-x-auto flex-nowrap`), einheitliches 1-spaltiges Mobile-Grid für alle Rollen, ausgewogene Kartenanzahl (8 für Sportler/Trainer, 6 für Vereine/Sponsoren) sowie fehlenden Primär-CTA („Als Sportler starten“) im Sportler-Tab ergänzt.
  - Blog-Vorschaukarten als klickbare Inertia-Links auf `/blog` verlinkt.
  - Kontaktformular um sichtbare Feld-Fehlermeldungen (`role="alert"`) und `aria-invalid`/`aria-describedby`-Verknüpfung ergänzt.
  - Dezente Sticky-Mobile-CTA-Leiste (`sm:hidden`) nach dem Hero ergänzt (mit entsprechendem Footer-Abstand).
  - `WelcomeShowcase.vue` mobil verbessert: Smartphone-Vorschau gerade ausgerichtet (`transform: none`) und sehr kleine Schriftgrößen (`8px–10px`) auf `10.5px–12px` angehoben.

## 19.12.2026 · Teams-Seite: Teamkasse / Strafen als eigener Tab auf `/teams`

- **Web (`resources/js/Components/Teams/TeamCashBoxPanel.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/i18n/teamLifecycleLocalization.json`):**
  - Bestehende Teamkasse-/Strafen-Oberfläche (`#team-cash-box`) aus `Teams/Profile.vue` in die wiederverwendbare Vue-Komponente `TeamCashBoxPanel.vue` ausgelagert (inkl. RTL-logischer Abstände `ms-*` und sauberem Reload-Aufruf).
  - `TeamCashBoxPanel.vue` in `Teams/Profile.vue` (weiterhin unter `#team-cash-box`) sowie als neuen Tab `cashbox` („Teamkasse / Strafen“) pro Team in `Teams/Index.vue` eingebunden (sichtbar für `team.viewer_is_member || team.can_manage`).
  - Übersetzungen für `tabs.cashbox` in `resources/js/i18n/teamLifecycleLocalization.json` für `de`, `en`, `fr` und `ar` (RTL) ergänzt.

## 19.12.2026 · Teams-Seite: Mehrfachrollen pro Teammitglied (z. B. Spieler + Kassenwart + Kapitän)

- **Backend (`database/migrations/2026_12_19_000001_add_roles_to_team_role_offers_table.php`, `app/Models/TeamRoleOffer.php`, `app/Services/TeamRoleOfferService.php`, `app/Http/Controllers/Api/V1/TeamController.php`):**
  - `team_role_offers` um die JSON-Spalte `roles` erweitert, damit Rollenangebote mehrere Zielrollen gleichzeitig (z. B. `Player`, `Captain`, `Treasurer`) vollständig abbilden und bei Annahme alle angebotenen Rollen auf `team_user.roles` aktivieren.
  - Teilweiser Rollenentzug (z. B. Kassenwart entfernen, Spieler + Kapitän behalten) greift weiterhin sofort ohne neues Rollenangebot.
  - `Api\V1\TeamController::updateMember()` akzeptiert analog zum Web-Controller nun ebenfalls ein `roles`-Array.
- **Web (`resources/js/Components/Teams/TeamMemberRolesEditor.vue`, `resources/js/composables/useTeamsWorkspace.js`, `resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`, `resources/js/Components/Teams/TeamRoleOffers.vue`):**
  - Neue wiederverwendbare Komponente `TeamMemberRolesEditor.vue` ersetzt das Einzel-Dropdown auf der Teamseite und im Team-Grid durch Rollen-Badges sowie eine Mehrfachauswahl (Checkboxen) pro Mitglied (mindestens eine Rolle bleibt aktiv).
  - `TeamRoleOffers.vue` und `Teams/Profile.vue` zeigen nun alle angebotenen bzw. aktiven Rollen eines Mitglieds an.
- **Tests (`tests/Feature/TeamMemberRolesImprovementTest.php`):** Regressionstest für gleichzeitige Zuweisung von Spieler + Kapitän + Kassenwart, Angebotsannahme, Berechtigungsprüfung (403 für Unbefugte) und sofortigen Teilentzug ergänzt.

## 19.12.2026 · Teams-Seite: Externe Vereinsmitglieder ohne Konto & Seitentitel „Teams“

- **Web (`resources/js/Pages/Auth/Dashboard/Teams/Index.vue`, `resources/js/Components/Auth/Layouts/AppLayout.vue`):**
  - Seitentitel im App-Header für `Auth/Dashboard/Teams/Index` von „Vereine & Teams“ auf „Teams“ geändert.
  - Externe Vereinsmitglieder ohne Konto (`team.external_members` / `club.external_members`) in der Kader-Ansicht von `/teams` ergänzt: Umschalter „Intern (mit Konto)“ / „Extern (ohne Konto)“ samt Suchfeld im Hinzufügen-Formular (nutzt `member.key` für `addTeamMember`), Anzeige im Kader inkl. „Ohne Konto“-/„Eingeladen“-Badges, Entfernen-Button (`removeTeamMember(team, member, true)`) sowie Berücksichtigung in den Mitglieder- und Kader-Zählern.

## 19.12.2026 · Vereins- & Team-Aufgaben (To-dos): Rechte, Checklisten, Kommentare, Anhänge, Priorität & Cockpit-UX

- **Backend (`app/Http/Controllers/Api/V1/ClubTaskController.php`, `routes/api.php`):**
  - Vereins-Manager (`canManageClub`) dürfen nun auch fremde `club`- und `team`-Aufgaben bearbeiten und löschen (`personal`-Aufgaben bleiben privat geschützt).
  - Team-Mitglieder dürfen `team`-Aufgaben für ihre eigenen Teams erstellen und Teamkollegen zuweisen; `visibility: 'team'` erfordert serverseitig eine gültige `team_id`.
  - Neuer Endpunkt `PATCH /api/v1/clubs/{club}/tasks/{task}/checklist/{index}` (`toggleChecklistItem`) erlaubt zugewiesenen aktiven Teilnehmern das Abhaken von Checklistenpunkten ohne volle Bearbeitungsrechte (`can_toggle_checklist`).
  - Neue Kommentar-Endpunkte `PUT/DELETE /api/v1/clubs/{club}/tasks/{task}/comments/{comment}` für Bearbeiten/Löschen eigener Kommentare sowie Admin-Moderation auf `club`/`team`-Aufgaben.
  - Uploader dürfen eigene Dateianhänge selbst lösen (`can_detach`); neue Anhänge benachrichtigen Beteiligte (`notifyAttachmentRecipients`).
  - Optionale Sortierung `?sort=due|priority|newest` in `index()` und `mine()`.
- **Web (`resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `ClubTaskControls.vue`, `ClubTaskDiscussion.vue`):**
  - Schnell-Anlage (Quick-Add) + einklappbares Formular, Tab-Zähler, Zurück/Weiter-Buttons, `start_at`-Feld, Zuweisung pro Checklistenpunkt und durchsuchbare Personen-Auswahl statt `<select multiple>`.
  - Strukturierte Link-Eingabe statt `Titel | URL`-Textarea, Prioritäts-Farbcodierung + Sortier-Auswahl, `open`-Schnellstatus, `Verlassen`-Button (`can_leave`), Kommentar-Bearbeitung/-Löschung, Aktivitätsdetails (`from → to`) und korrigiertes `404`-Handling (sperrt nicht mehr das gesamte Aufgaben-Panel).
  - System-Hinweise in „Nächste Aufgaben“ lassen sich per Ein-Klick-Button direkt als vorbefüllte Aufgabe übernehmen.
- **Tests (`tests/Feature/ClubTaskApiTest.php`):** Feature-Tests für Team-Aufgaben, Checklisten-Toggle durch Zugewiesene, Kommentar-Bearbeitung/-Löschung, Manager-Rechte und Prioritäts-Sortierung ergänzt.

## 19.12.2026 · Teamkasse & Strafen: Bugfixes, Ausgaben/Kassenstand, Filter/Pagination, Sammelbuchung, Benachrichtigungen & Flutter-Parität

- **Datenbank & Models (`database/migrations/2026_12_19_000001_add_cancel_reason_to_team_fees_table.php`, `app/Models/TeamFee.php`):** Neues Feld `team_fees.cancel_reason` für optionale Stornogründe.
- **Backend (`app/Http/Controllers/Api/V1/TeamPenaltyController.php`):**
  - Filter (`status`, `category`, `user_id`, `search`) und Pagination (`page`, `per_page`) statt hartem `limit(100)`.
  - Teamkassen-Ausgaben (`category: 'expense'`), Einzahlungen (`category: 'deposit'`) sowie `expense_amount` und `cashbox_balance` (Kassenstand) in `summary`; Ausgaben buchen bei Vereins-Teams automatisch einen `ClubFinanceEntry`.
  - Sammelbuchung über `user_ids` (abwärtskompatibel zu `user_id`), Währungskonsistenz (`EUR`), `ClubAuditLog` für Regel-CRUD, Buchungsanlage und Stornierung sowie optionaler `cancel_reason`.
  - In-App-/Push-Benachrichtigungen (`AppNotification::send`, Typ `team.penalty_assigned`) an betroffene Mitglieder und aktive Erziehungsberechtigte (`GuardianChildRelationship`), sowie Guardian-Leserechte für Strafen zugeordneter Kinder.
- **Web (`resources/js/Pages/Auth/Dashboard/Teams/Profile.vue`):**
  - 4-Spalten-Übersicht inkl. Kassenstand & Ausgaben, Filterleiste (Status, Art, Mitglied, Suche) und Pagination.
  - Buchungsformular mit Art (`Strafe`, `Einzahlung`, `Ausgabe`) und optionaler Sammelbuchung (Multi-Select Mitglieder).
  - Inaktive Regeln einblendbar & reaktivierbar, Sachstrafen-Badge statt `0,00 €`, Stornogrund-Abfrage/Anzeige und vollständige i18n-Anbindung zuvor hartcodierter Texte.
- **Flutter (`mobile/airmius_mobile/lib/core/airmius_api_client.dart`, `mobile/airmius_mobile/lib/screens/team_detail_screen.dart`):**
  - Bugfix für gescopte Kassenwarte (`canManage = payload['can_manage'] == true` statt Verknüpfung mit `widget.canManageTeam`).
  - Regel-Dialog erweitert um `threshold_minutes`, `max_amount` und `unit_label`; Buchungsdialog erweitert um Art (`penalty`/`deposit`/`expense`), Regelauswahl, Minuten und Sachstrafen; Kassenstand in Metriken ergänzt.
- **Tests (`tests/Feature/MobileTeamPenaltyApiTest.php`):** Feature-Test für Sammelbuchung, Ausgaben/Kassenstand, Filter/Pagination, Stornogrund, Währungskonsistenz (`USD` -> `422`) und Guardian-Sicht ergänzt.

## 19.12.2026 · Teamalltag: Bugfix (`$viewerRole`), Aufgaben-Zähler, Sportarten-Logik & Interaktivität im Widget

- **Backend (`app/Services/TeamDailyLifeService.php`):**
  - Undefinierte Variable `$viewerRole` behoben (`$viewerRole = $viewerRoles[0] ?? null`).
  - `today.open_tasks` zählt den Fallback-Eintrag `team_routine_stable` nicht mehr als offene Aufgabe mit (`status: 'done'`, Zähler `0` wenn alles im Plan ist).
  - Jede Aufgabe in `tasks.items` erhält nun direkt `href` und `icon` aus einer zentralen Routen-Zuordnung (`taskRoutes()`).
  - `materials()` ist sportartbewusst: Nicht-Ballsportarten (z. B. `running`, `swimming`, `athletics`, `cycling`, `martial_arts`) erhalten keine unpassenden `balls`-/`jerseys`-Vorschläge.
- **Web (`resources/js/Components/Teams/TeamDailyHomeWidget.vue`, `public/build/*`):**
  - 1-Klick-Zu-/Absage-Buttons (`yes`, `late`, `maybe`, `no`) direkt in der „Nächster Termin“-Karte für Teammitglieder über `POST /api/v1/events/{event}/participation`.
  - Alle 4 KPI-Kacheln (Rückmeldequote, Offene Aufgaben, Freie Plätze, Offene Gebühren) sowie alle Einträge in der Aufgabenliste sind nun direkt klickbar; das Aufgaben-Badge zeigt `flow.today.open_tasks`.
- **Tests (`tests/Feature/TeamDailyLifeApiTest.php`):** Regressionstest für `open_tasks === 0` bei stabilem Teamalltag, `href` pro Aufgabe und sportartabhängige Materialvorschläge ergänzt.

## 19.12.2026 · Team-Beitrittsmodus (Vereinsstandard + Team-Override) & API-Chat-Sync

- **Datenbank & Models (`2026_12_19_140000_add_team_join_mode_settings.php`, `Club.php`, `Team.php`):** Neues Feld `clubs.team_join_mode` (`approval_required` als Standard, optional `direct_join`) sowie `teams.join_mode` (`inherit_club` als Standard, optional `approval_required` oder `direct_join`) mit `Team::effectiveJoinMode()` und `Team::allowsDirectJoin()`.
- **Backend & API (`TeamController.php`, `Api/V1/TeamController.php`, `ClubProfilePermissions.php`, `ClubProfileRules.php`, `ClubService.php`, `ClubResource.php`, `TeamResource.php`):**
  - Vereinsmitglieder können Teams im Modus `direct_join` direkt als `Player` beitreten (inkl. `ClubActiveMembership::assertTeamEntryAllowed`, Team-Chat-Sync, Gamification und Info-Benachrichtigung an Team-Manager).
  - Paritäts-Fix in `Api/V1/TeamController::approveJoinRequest`: Auch bei Freigabe über die API/Flutter-App wird der neue Team-Nutzer nun automatisch in den Team-Chat (`syncTeamChatMembers`) aufgenommen.
- **Web & Übersetzungen (`TeamsClubEditForm.vue`, `ClubManageDetailsPanel.vue`, `Clubs/Profile.vue`, `Teams/Profile.vue`, `TeamsClubTeamGrid.vue`, `useTeamsWorkspace.js`, `lang/{de,en,fr,ar}/organization.php`):** Auswahlfeld für den Vereinsstandard unter Sichtbarkeit/Vereinsdetails, Team-Override im Team-Bearbeiten-Dialog sowie kontextabhängige Button-Beschriftung (**„Direkt beitreten“** vs. **„Beitritt anfragen“**).
- **Tests (`tests/Feature/TeamJoinModeTest.php`):** Feature-Tests für Default-Anfrage, Direktbeitritt (Web & API), Team-Overrides, Team-Chat-Sync und API-Freigabe-Parität.

## 19.12.2026 · CI-Fix für Hostinger-Deployment #420 (Lokalisierung & Routen-Inventar)

- **Lokalisierung (`resources/js/Components/Teams/TeamsClubTeamGrid.vue`, `public/build/*`):** Alle 9 zuvor hartcodierten deutschen UI-Texte und Platzhalter für externe Kader-Mitglieder, Einladungen und Team-Rundmails in die mehrsprachige `copy`-Tabelle (`de`, `en`, `fr`, `ar`) überführt, sodass `LocalizationIntegrityTest` und `ReleasePreflightTest` wieder grün sind.
- **Routen-Inventar (`tests/Fixtures/route_cases.csv`):** Die 4 neuen Team-Routen (`auth.teams.broadcast-mail.store`, `auth.teams.external-members.store`, `auth.teams.external-members.destroy`, `auth.teams.external-members.invite`) mit ihren Prüffällen (`T23-03`, `T23-04`, `T23-07`) im Routen-Inventar für `RouteCaseInventoryTest` nachgetragen.
- **Backend-Tests (`tests/Feature/TeamExternalMemberTest.php`, `tests/Feature/TeamMemberRolesImprovementTest.php`):** Doppeltes `attach($owner->id)` auf `club_user` nach `Club::factory()->create(['owner_id' => $owner->id])` auf `syncWithoutDetaching(...)` umgestellt, damit SQLite-Unique-Constraint-Fehler (`UNIQUE constraint failed: club_user.club_id, club_user.user_id`) in Shard 4 behoben sind.

## 19.12.2026 · Externe Vereinsmitglieder ohne Konto im Team-Kader verwalten (Backend & Web)

- **Datenbank & Models (`2026_12_19_132000_create_club_external_member_team_table.php`, `Team.php`, `ClubExternalMember.php`):** Neue Zuordnungstabelle `club_external_member_team` und `externalMembers()`/`teams()`-Relationen, damit bestehende externe Vereinsmitglieder ohne Airmius-Konto Team-Kadern zugeordnet werden können.
- **Backend & Datenschutz (`TeamController.php`, `routes/auth.php`, `ClubProfilePayloadService.php`, `ClubExternalMemberMergeService.php`):** Neue Endpunkte `auth.teams.external-members.store`, `auth.teams.external-members.invite`, `auth.teams.external-members.destroy` und `auth.teams.broadcast-mail.store` (Team-Rundmail an interne und externe Kader-Mitglieder) mit `manageMembers`/`removeMember`-Policies, Mandantentrennung, fester Rolle `Player`, E-Mail-Maskierung für Nicht-Manager sowie automatischer Übernahme der Team-Zuordnungen beim Konto-Merge (`ClubExternalMemberMergeService::transferRecords`).
- **Web (`TeamsClubTeamGrid.vue`, `useTeamsWorkspace.js`, `public/build/*`):** Im Kader-Formular auf `/teams` gibt es nun einen Umschalter zwischen **Intern (mit Konto)** und **Extern (ohne Konto)**, einen **Suchfilter** (Name oder E-Mail), optionale **Einladungsoptionen** (für externe Mitglieder nur per E-Mail mit UI-Schutz bei fehlender E-Mail; für interne Mitglieder wahlweise App, E-Mail oder beides), ein **„Eingeladen“**-Badge inkl. **„Einladen / Erneut einladen“**-Button an externen Kader-Mitgliedern sowie ein **„E-Mail an Team senden“**-Rundmail-Formular für interne und externe Kader-Mitglieder.
- **Tests (`tests/Feature/TeamExternalMemberTest.php`):** Feature-Tests für Hinzufügen/Entfernen, Mandantentrennung, Rollen-Berechtigung und automatische Merge-Übernahme ergänzt.

## 19.12.2026 · Profilbild-Vorschau mit Zoom & Verschieben für Nutzer, Vereine und Teams (Web)

- **Neue Komponente (`resources/js/Components/ImageCropModal.vue`):** Wiederverwendbarer, barrierefreier Zuschneide-Dialog (`role="dialog"`, Tastatur-, Maus-, Touch-, Pinch-to-Zoom-, Doppelklick- & Mausrad-Steuerung, Ausrichtungsraster beim Verschieben, Zoom-Regler 100 %–300 %, Zurücksetzen, runde Vorschau-Maske, DE/EN/FR/AR, RTL-kompatibel), der das ausgewählte Bild vor dem Upload quadratisch (`512×512`) zuschneidet.
- **Integration (`UpdateProfileInformationForm.vue`, `Clubs/Profile.vue`, `Teams/Index.vue`, `Teams/Profile.vue`, `public/build/*`):** Profilbild- und Logo-Uploads für Nutzer, Vereine und Teams öffnen nun zuerst die Vorschau zum Zoomen und Positionieren, bevor das Bild übernommen bzw. hochgeladen wird.

## 19.12.2026 · T30-01 bis T30-23: Marketplace, Checkout, Überweisung & Teamsammelbestellung – Jugendschutz-, GiroCode-, Multi-Vendor- & All-in-One-Ausbau (Backend, Web & Flutter)

- **Backend (`app/Support/EpcQrPayload.php`, `CommerceCheckoutController.php`, `TeamBulkOrderResource.php`):**
  - **Jugendschutz-Guard (T30-18):** `checkoutCart()` prüft bei angemeldeten Nutzern `GuardianConsentState::sync()` und blockiert kostenpflichtige Käufe für `minor_pending_consent` serverseitig mit HTTP 403 (`server.guardian.consent_required`).
  - **SEPA / GiroCode (T30-07):** Neuer Helper `EpcQrPayload::make()` erzeugt standardkonforme EPC069-12-SEPA-Überweisungsdaten und liefert `epcQrPayload` an `Auth/Dashboard/Commerce/BankTransfer` sowie `Guest/MarketplaceBankTransfer`.
  - **Teamsammelbestellung (T30-16):** `TeamBulkOrderResource` liefert zusätzlich `team_members_count`, `completion_percent` und `viewer.defaults.name` für Live-Fortschritt und Profil-Vorbelegung.
- **Web (`BankTransfer.vue`, `Guest/MarketplaceBankTransfer.vue`, `Cart.vue`, `TeamBulkOrders.vue`):**
  - Ein-Klick-Kopierbuttons mit barrierefreiem `aria-live="polite"`-Feedback für Betrag, Verwendungszweck, Kontoinhaber, IBAN, BIC und SEPA/GiroCode-Daten auf beiden Überweisungsseiten.
  - Multi-Vendor-Hinweis (`distinctProviderCount > 1`) im Warenkorb (`Cart.vue`) bei gemischten Anbietern (T30-19).
  - Live-Fortschrittsbalken (`Rückmeldungen im Team`), Vorbelegung des Mitgliedsnamens und Widerrufsrechts-Hinweis bei personalisierten Artikeln (`Name`/`Nummer`) in `TeamBulkOrders.vue` (T30-16, T30-22).
- **Flutter (`team_bulk_orders_screen.dart`):** Paritätischer Fortschrittsbalken (`LinearProgressIndicator`, `Rückmeldungen im Team`) auf Sammelbestellungs-Karten und Namens-Vorbelegung aus `viewer['defaults']['name']`.
- **Tests (`EpcQrPayloadTest.php`, `MarketplacePhase30WebReadinessContractTest.php`, `MarketplacePhase30MobileReadinessContractTest.php`):** Neue Unit- und Vertragstests für EPC069-12, Jugendschutz-Guard, GiroCode/Copy-Ergonomie, Multi-Vendor-Hinweis sowie Web/Flutter-Parität.

## 19.12.2026 · T29-07 bis T29-12: Sponsor-Cockpit & Kampagnen – Budget-, Freigabe-, Consent-, Jugendschutz- & Ergonomie-Ausbau (Backend, Web & Flutter)

- **Backend (`SponsorWorkspaceService.php`):** Das Sponsor-Workspace-Payload liefert jetzt pro Kampagne `review_note`, `target_url`, `creative_image_url`, `daily_budget_cents`, `budget_progress_percent`, `budget_alert_level` (`ok` / `warning` ab 80 % / `exhausted` ab 100 %) und `youth_safe`; in `summary` kommen Gesamtbudget-Auslastung, Warnzähler sowie `consent_privacy_mode` (`consent_required_deduplicated`) hinzu; bei Partnerschaften wird `renewal_soon` (Verlängerungsfrist innerhalb von 60 Tagen) ausgewiesen.
- **Web (`SponsorWorkspace/Index.vue`, `public/build/*`):** Im Kampagnen-Tab wurden eine Gesamtbudget-Auslastungsleiste mit 80 %-/100 %-Warnhinweisen, ein transparenter DSGVO- & Jugendschutz-Hinweis, ein **CSV-Export** für Kampagnen-Kennzahlen, Prüfhinweis-Boxen (`review_note`), kampagnenbezogene Budgetbalken inkl. Tageslimit, sichere `http(s)://`-`Link testen`-Buttons, `Jugendschutz konform`-Badges sowie ein CTR-Erklär-Tooltip ergänzt. Im Material-Tab gibt es Format-Filterchips (`Alle`, `16:9`, `1:1`, `9:16`) für Creative-Assets; bei Partnerschaften erscheint ein `Frist bald`-Badge.
- **Flutter (`sponsor_cockpit_screen.dart`, `airmius_l10n.dart`):** Paritätische Umsetzung im mobilen Sponsor-Cockpit inkl. DSGVO-/Jugendschutz-Hinweis, `review_note`-Banner, Budget-Fortschrittsbalken mit 80 %-/100 %-Status, `Jugendschutz konform`-Pill, sicherem `Link testen`-Button, `Frist bald`-Anzeige bei Partnerschaften und DE/EN-Lokalisierung.

## 19.12.2026 · T28 & T29: Verein · Löschung/Rücknahme & Sponsor · Profil/Partnerschaften – All-in-One-Verzahnung & UX-Ausbau (Backend, Web & Flutter)

- **Vereinslöschung & Sponsoring-Brücke (`ClubDeletionService.php`, `resources/lang/de/club_deletion.php`, `resources/lang/en/club_deletion.php`, `ClubDeletionLifecycleTest.php`):** Aktive Sponsoring-Partnerschaften (`SponsorPartnership::STATUS_ACTIVE` mit offenem oder zukünftigem Laufzeitende) greifen nun serverseitig als echte Löschsperre (`blocker`), inkl. `active_sponsor_partnerships_count`, `days_remaining`-Countdown und strukturierter `preflight_checks`-Checkliste (Abo, Sponsoring-Partnerschaften, Finanzarchiv) im Status-Payload.
- **Vereinslöschung Web & Flutter (`DeletionSettings.vue`, `club_deletion_screen.dart`):** Beide Oberflächen zeigen nun paritätisch die **Vorab-Prüfung (Pre-Flight-Ampel)** mit klaren Status-Indikatoren sowie einen prominenten **Countdown-Badge** während der 30-tägigen Bedenkzeit an.
- **Sponsor-Cockpit & Logo-Validierung (`SponsorWorkspaceService.php`, `SponsorFormModal.vue`):** Im Sponsor-Cockpit liefern Partnerschafts-Deals nun `days_until_end` und `renewal_due_soon` (30-Tage-Verlängerungsfenster) mit. Im Sponsor-Profilformular prüfen die Hell-/Dunkel-Logo-Vorschauen kaputte URLs/Pfade live per `@error` und zeigen statt defekter Icons eine barrierefreie Fehlermeldung (`role="alert"`).

## 19.12.2026 · T27: Verein · Inventar, Beschaffung, Ehrenamt & Jugendschutz – UX-, UI- & All-in-One-Verzahnung (Backend & Web)

- **Inventar, QR, Schaden & Ersatzbeschaffung (`ClubInventoryController.php`, `routes/api.php`, `ClubInventory/Index.vue`, `ClubInventoryProcurementChainTest.php`, `public/build/*`):** Neuer Endpunkt `POST /api/v1/clubs/{club}/inventory/maintenance/{maintenance}/procurement` verbindet Schadens- und Wartungsfälle direkt mit dem Beschaffungsworkflow (`ClubProcurementRequest` inkl. Verknüpfung auf `club_inventory_item_id`, Mandantentrennung, `FINANCE_EDIT`-Prüfung und Audit-Log). Im Web-UI (`ClubInventory/Index.vue`) wurden ein **QR-Code-/Artikelcode-Prüffeld** (`api.v1.clubs.inventory.scan`), ein **Schadensmeldungs-Formular mit Schweregrad & Buchungssperre** (`api.v1.clubs.inventory.damage-reports.store`), ein **1-Klick-Button „Ersatz beschaffen“** an offenen Wartungs-/Schadensfällen sowie ein **Überfällig-Badge** bei aktiven Ausleihen ergänzt.
- **Ehrenamt & Jugendschutz (`ClubStaffSchedulingController.php`):** Serverseitige Alters-/Jugendschutzprüfung (`assertYouthProtectionEligibility`) in `signupAssignment` und `waitlistAssignment` verhindert, dass minderjährige Mitglieder (unter 18 Jahren) sich auf als Ü18/Ausschank markierte Schichten (`adult_18_plus`, `min_age_18`, `u18_restricted`, `bar_service`, `alcohol_service`) anmelden oder auf die Warteliste setzen können (nicht durch `force` übersteuerbar).
- **Flutter-Parität & Genehmigungs-Postfach (`airmius_api_client.dart`, `club_asset_inventory_checkout_suite_screen.dart`, `ClubCockpitController.php`, `ClubCockpit/Index.vue`, `public/build/*`):** Im Flutter-API-Client (`createClubProcurementFromMaintenance`) und im Inventar-Screen wurde der 1-Klick-Button **„Ersatz beschaffen“** an offenen Wartungs-/Schadensfällen ergänzt. Im **Vereins-Cockpit** bündelt das neue **Genehmigungs-Postfach (`approval_inbox`)** berechtigungsgeprüft alle offenen Ausleihanfragen, Schäden/Wartungen, Beschaffungsanträge und unbestätigten Dienststunden mit Direktlinks.

## 19.12.2026 · T26: Verein · Mitteilungen, Newsletter & Umfragen – UX-, UI-, Ergonomie- & Fach-Ausbau (Backend, Web & Flutter)

- **Mitteilungen (`ClubAnnouncement.php`, `ClubAnnouncementController.php`, `Communication.vue`, `communicationLabels.js`, `airmius_api_models.dart`):** Dringlichkeitsstufen (`normal`, `important`, `urgent`), ausdrückliche Lesebestätigung (`requires_read_confirmation`), Erziehungsberechtigten-Einbezug bei Jugendlichen (`include_guardians`), Live-Empfänger-Vorschau (`GET /api/v1/clubs/{club}/announcements/audience-preview`), Bestätigungsdialog vor sofortigem Veröffentlichen, Zeitzonen-Anzeige bei geplanter Zustellung, 1-Klick-Erinnerung an Ungelesene mit 15-Minuten-Cooldown (`POST /api/v1/clubs/{club}/announcements/{announcement}/remind-unread`) sowie KI-Schnellvorlagen (Spielabsage, JHV, Helferaufruf, Beitrag) mit sicherer Vorschau-Übernahme ergänzt.
- **Umfragen (`ClubSurvey.php`, `ClubSurveyController.php`, `Communication.vue`, `communicationLabels.js`, `airmius_api_models.dart`, `2026_12_19_000001_enhance_club_communications_and_surveys.php`):** Mehrfachauswahl (`allow_multiple`, `option_ids`), anonyme Abstimmung (`is_anonymous`), konfigurierbare Ergebnissichtbarkeit (`always`, `after_vote`, `after_close`), optionales Sperren nachträglicher Stimmänderungen (`allow_vote_change`), barrierefreie Prozent-/Stimmenbalken (RTL-tauglich) sowie CSV-Export für Berechtigte (`GET /api/v1/clubs/{club}/surveys/{survey}/export`) umgesetzt und per Regressionstest (`ClubCommunicationEnhancementsTest.php`) abgesichert.

## 19.12.2026 · T24: Vereins-To-dos – UX-, UI- & Ergonomie-Ausbau (Web & Flutter)

- **Vereins-Cockpit & Flutter-To-dos (`ClubCockpit/Index.vue`, `ClubTaskControls.vue`, `club_tasks_screen.dart`, `public/build/*`):** Im Web-Aufgabenpanel (`/club-cockpit?panel=tasks`) wurden ein **Live-Sichtbarkeitshinweis** im Klartext direkt unter der Sichtbarkeitsauswahl, **Schnell-Frist-Chips** (*Heute*, *Morgen*, *+7 Tage*, *Entfernen*), eine **Suchzeile** sowie **Schnellfilter-Chips mit Live-Zählern** (*Alle*, *Mir zugewiesen*, *Überfällig*, *Hohe Priorität*, *Ohne Verantwortlichen*) und ein **Überfällig-Badge** auf offenen Aufgabenkarten ergänzt. In `ClubTaskControls.vue` und `club_tasks_screen.dart` zeigen Checklisten nun einen visuellen **Fortschrittsbalken mit Prozent- und Zähleranzeige** (`X/Y`) sowie größere Touch-Ziele (`min-h-11` im Web); im Flutter-Editor erscheint ebenfalls der Live-Sichtbarkeitshinweis.

## 19.12.2026 · T23-02: Teamprofil bearbeiten, Beschreibung & öffentliche Team-Visitenkarte

- **Teamprofil (`Team.php`, `TeamPolicy.php`, `TeamController.php`, `Teams/Profile.vue`, `2026_12_19_120000_add_profile_fields_to_teams_table.php`, `TeamProfileVisibilityTest.php`, `public/build/*`):** Teams besitzen nun eine optionale **Beschreibung** (`description`) sowie eine **Sichtbarkeitsstufe** (`visibility`: `club` als datenschutzfreundlicher Standard oder `public` als öffentliche Team-Visitenkarte). Auf dem Teamprofil (`GET /teams/{team}`) steht Berechtigten (`can_manage`) jetzt ein direkter **„Bearbeiten“-Button** (Modal für Name, Sportart, Sportjahr, Beschreibung und Sichtbarkeit) sowie eine **„Öffentliche Vorschau“** zur Verfügung. Bei aktivierter öffentlicher Sichtbarkeit (`visibility = 'public'`) sehen vereinsfremde Nutzer über `TeamPolicy::viewProfile` ausschließlich freigegebene Basisdaten und öffentliche Beiträge; Mitgliederliste (Jugendschutz), Dateien, Events-Zähler, Trainingsbeteiligung, Teamkasse, Finanzen und team-interne Beiträge bleiben serverseitig und im Frontend strikt verborgen.

## 19.12.2026 · Teams-Seite: UX-, UI- & Ergonomie-Optimierung

- **Teams-Übersicht (`Teams/Index.vue`, `public/build/*`):** Die Teams-Seite wurde klarer auf Mannschaften ausgerichtet und entschlackt: Seitentitel und Beschreibung fokussieren auf **Teams**, **`+ Team erstellen`** ist nun die Primäraktion oben rechts (während *Verein registrieren* als sekundäre Aktion geführt wird), die redundante horizontale `ClubWorkspaceNav`-Leiste wurde entfernt, der Vereins-Switcher erscheint nur noch bei mehreren Vereinen, der erste sichtbare Verein wird standardmäßig direkt aufgeklappt (Teams sofort sichtbar), eine schnelle Suche inkl. **„Meine Teams“**-Filter und Trefferzähler wurde ergänzt, und sekundäre Vereinsaktionen (*Vereinsverwaltung*, *Daten bearbeiten*, *Kommunikation*, *Partnerschaftsanfragen*, *Mitgliedskarte*) wurden im Vereins-Header in ein kompaktes **„Verein“**-Menü gebündelt.

## 19.12.2026 · Vereins-Audit-Log in Vereinsverwaltung und Vereins-Cockpit integriert

- **Vereinsverwaltung & Vereins-Cockpit (`ClubController.php`, `ClubCockpitController.php`, `Clubs/Administration.vue`, `ClubCockpit/Index.vue`, `ClubAuditLogPlacementTest.php`, `public/build/*`):** Das Vereins-Audit-Protokoll (`ClubAuditLog`) ist jetzt als eigener Tab **„Audit-Log“** (`?tab=audit`) direkt in der Vereinsverwaltung verfügbar — inklusive Suche nach Aktion/Akteur, Bereichsfilter (Mitglieder & Rollen, Organisation & Stammdaten, Sport/Teams/Events, Finanzen & Beiträge, Sonstige) sowie serverseitiger Rechteprüfung (`canViewAuditLogs`, Finanz-Logs nur bei Finanzrecht). Im **Vereins-Cockpit** erscheint zusätzlich eine kompakte Übersicht **„Letzte Vereinsaktivitäten“** (bis zu 8 Einträge) mit Direktlink zum vollständigen Audit-Log in der Vereinsverwaltung.

## 19.12.2026 · Bugfix: Leere Seite auf `/club-memberships` behoben

- **Mitgliederverwaltung (`ClubMemberships/Index.vue`, `clubMembershipsInitOrder.test.mjs`, `public/build/*`):** Ein `watch([selectedClub, showAddMemberModal], ...)`-Aufruf in `<script setup>` stand vor der Deklaration von `const selectedClub = computed(...)` und löste beim Laden von `/club-memberships` einen `ReferenceError` (Temporal Dead Zone) aus, wodurch kein Inhalt gerendert wurde. Der Watcher wurde hinter die Deklaration von `selectedClub` verschoben und durch einen Frontend-Regressionstest abgesichert.

## 19.12.2026 · T22-09: Oberfläche für Stammdaten-Änderungsanträge (Web & Flutter)

- **Vereinsstammdaten & Vieraugenprinzip (`ClubMasterDataChangeRequestsPanel.vue`, `clubMasterDataChangeRequestLocalization.json`, `Clubs/Profile.vue`, `Clubs/Administration.vue`, `airmius_api_client.dart`, `club_master_data_change_requests_card.dart`, `club_profile_editor_screen.dart`):** Berechtigte Vereinsverantwortliche können sensible Stammdaten-Änderungsanträge (Register-, Steuer- und SEPA-Felder) jetzt direkt über die Oberfläche im Vereinsprofil (`?tab=management`), in der Vereinsverwaltung (Tab *Stammdaten & Metadaten*) sowie im Flutter-Vereinseditor stellen, einsehen und nach dem Vieraugenprinzip mit optionaler Prüfnotiz genehmigen oder ablehnen. Eigene offene Anträge zeigen einen Vieraugen-Hinweis statt Selbstfreigabe; nach Genehmigung werden die Vereinsdaten automatisch neu geladen.

## 19.12.2026 · Nummernkreise: Automatische Mitgliedsnummern-Vergabe bei Erstellung

- **Vereins-Nummernkreise (`Club.php`, `ClubMemberNumberService.php`, `ClubMetadataController.php`, `ClubMetadataSection.vue`, `clubMetadataLocalization.json`, `ClubAutoAssignMemberNumberTest.php`):** Vereine können im Tab **„Nummernkreise“** unter *Eigene Daten und Nummernkreise* jetzt die Option **„Mitgliedsnummer bei Erstellung automatisch vergeben“** (`auto_assign_member_number`) aktivieren. Ist die Option aktiv, erhalten neu angelegte interne und externe Mitglieder ohne manuell eingetragene Nummer automatisch die nächste Nummer aus dem Standard-Nummernkreis (oder dem Standardformat). Manuell angegebene Mitgliedsnummern bleiben unverändert.

## 19.12.2026 · Vereinsverwaltung (Rollen & Zugriffe): Profilbilder, zugewiesene Rollen & aktive Vertretungen direkt sichtbar

- **Vereinsverwaltung (`ClubController.php`, `Clubs/Administration.vue`, `ClubAdministrationMembersPayloadTest.php`):** Im Tab **„Rollen & Zugriffe“** (`Rollen, Delegation & Übergabe`) werden jetzt pro Mitglied das Profilbild (`profile_photo_thumb`/`profile_photo_url` mit Initialen-Fallback), die übersetzte Basisrolle (z. B. *Inhaber*, *Mitglied*, *Trainer*), die zugewiesenen aktiven benutzerdefinierten Vereinsrollen (bis zu 3 Badges + `+N`-Überlauf mit Tooltip) sowie aktive befristete Vertretungen direkt in der Liste angezeigt. Die Mitgliedersuche filtert nun auch nach Basis- und zugewiesenen Rollennamen, und beim Schließen des Rollen-Modals wird die Liste automatisch aktualisiert.

## 18.12.2026 · 10 Verbesserungen für Verein, Mitglied und Finanzen (UX, UI & Cybersecurity)

- **Sicherheit & Finanzen (`ClubFinanceSecurityService.php`, `FinanceNoStore.php`, `financePrivacy.js`):** Vier-Augen-Schwellenwert (Standard 500 €) und 15-Minuten-Step-Up-Passwortbestätigung für sensible Finanz-/SEPA-Aktionen, strikte `Cache-Control: no-store`- und `Vary`-Header (`Cookie, Authorization, X-Club-Id`) sowie Frontend-Helfer für IBAN-Maskierung, Inaktivitäts-Timer und Session-Bereinigung.
- **Mitglieder & Jugendschutz (`MemberVisibilityPreviewService.php`, `ClubMemberHubService.php`, `ClubOnboardingPreviewService.php`):** Granulare Sichtbarkeitsvorschau („Was sieht wer?“) mit Minderjährigen- und Elternfreigabe-Hinweisen, 1-Klick-Mitglieds-Hub mit signiertem 24h-Offline-QR-Code und Beitrags-Ampel sowie geführte Onboarding-/Tarifwechsel-Vorschau inkl. taggenauer Anteilberechnung und Familien-Bündelung.
- **Vereinsfinanzen, Rollen & Barrierefreiheit (`ClubInvoiceSearchService.php`, `ClubReceiptExtractionService.php`, `ClubRolePresets.php`, `ClubSepaDryRunService.php`, `AccessibleFinanceCardList.vue`, `ClubEnhancementsController.php`, `routes/api.php`):** Serverseitige Rechnungs-Freitextsuche inkl. Mitgliedsnamen und Schnellfiltern, Beleg-OCR-Textanalyse mit Konfidenz- und Duplikatprüfung, Least-Privilege-Rollen-Presets mit Hochrisiko-Warnung, SEPA-Dry-Run-Konfliktampel sowie barrierefreie, RTL-fähige Mobile-Card-Komponente.

## 18.12.2026 · Ersatzrechnungen: Mehrfach-Auslösung im Web, in der API und in Flutter verhindert

- **Vereinsfinanzen (`ClubMembershipController.php`, `InvoiceResource.php`, `lang/{de,en,fr,ar}/organization.php`, `ClubMemberships/Index.vue`, `resources/js/lang/{de,en}.json`, `club_membership_management_screen.dart`, `ClubInvoiceLedgerRegressionTest.php`):** Stornierte Rechnungen liefern nun `replacement_invoice_id` und `replacement_invoice_number` aus `contribution_snapshot` im Web- und API-Payload mit. In `/club-memberships?tab=invoices` wird der Button **„Ersatzrechnung erstellen“** ausgeblendet, sobald eine Ersatzrechnung existiert, und stattdessen ein Hinweis-Badge mit der Ersatzrechnungsnummer angezeigt; in der Flutter-App wird die Aktion ebenfalls nur noch angeboten, solange keine Ersatzrechnung existiert. Serverseitig weisen Web- und API-Endpunkt wiederholte Ersatzrechnungs-Anfragen für dieselbe stornierte Rechnung nun sauber mit `422` (`invoice_replacement_already_exists`) ab, während `ClubInvoiceCancellationService::replaceAccidentalCancellation` für direkte Service-Aufrufe idempotent bleibt.

## 18.12.2026 · Vorauszahlungen automatisch auf offene & künftige Monatsrechnungen anrechnen (Web & App)

- **Vereinsfinanzen (`ClubInvoiceCreditService.php`, `Api/V1/ClubController.php`, `ClubInvoiceLedgerRegressionTest.php`):** Manuell über **„Vorauszahlung erfassen“** (`POST /api/v1/clubs/{club}/prepayments` – genutzt von Web und Flutter-App) gebuchte Vorauszahlungen werden nun über `ClubInvoiceCreditService::paymentBeneficiary()` dem jeweiligen Mitglied zugeordnet. Bereits offene Rechnungen des Mitglieds werden beim Erfassen sofort per `applyForMember()` (älteste Fälligkeit zuerst) ausgeglichen; das verbleibende Guthaben wird bei den nächsten Beitragsläufen bzw. neuen Monatsrechnungen automatisch verrechnet, ohne andere Mitglieder zu beeinflussen.

## 18.12.2026 · Admin-Step-Up: Rücksprung auf vorherige Admin-Seite nach Passwortbestätigung

- **Admin-Sicherheit (`HardenAdminArea.php`, `AdminAreaSecurityTest.php`):** Bevor ein Plattform-Admin bei abgelaufenem Step-Up-Fenster auf `password.confirm` umgeleitet wird, speichert die Middleware jetzt die vorherige same-origin Admin-URL (`Referer` bzw. Session-`previousUrl`) über `redirect()->setIntendedUrl(...)` (externe Domains und `password.confirm` selbst werden als Schutz vor Open-Redirects/Loops ignoriert). Nach der Passwort-Bestätigung landet der Admin wieder direkt auf seiner ursprünglichen Seite statt auf `/home`.

## 18.12.2026 · Automatische mehrsprachige Standard-Ordnerstruktur für Vereine & Trainer im Dateimanager

- **Datenmodell & Mehrsprachigkeit (`folders`, `Folder.php`, `lang/{de,en,fr,ar}/file_manager.php`):** Ordner unterstützen jetzt `system_key`, `is_custom_name` und `audience` (`club_members`, `trainers`, `board`). Standardordner werden dynamisch in der App-Sprache des Nutzers (DE, EN, FR, AR) angezeigt; nach manuellem Umbenennen bleibt der eigene Name fix (`is_custom_name = true`), während `system_key` für Idempotenz erhalten bleibt.
- **Automatische Anlage (`DefaultFolderStructureService`, `ClubService`, `AccountRoleApplicationController`, `UserRoleAssignmentService`):** Bei Vereinsgründung werden 7 Hauptordner + 20 Unterordner mit rollenbasierter Standard-Sichtbarkeit angelegt (Finanzen, Mitglieder & Teilnehmer, Organisation & Vorstand, Verträge & Sponsoren für `board`; Training & Sportbetrieb für `trainers`; Events & Wettkämpfe sowie Medien & Öffentlichkeitsarbeit für `club_members`). Bei Freigabe/Zuweisung der Rolle `coach` (Trainer) werden 6 Hauptordner + 18 Unterordner im persönlichen Dateimanager angelegt.
- **Sichtbarkeit & Nachrüstung (`ClubFileAudience`, `FileController`, `FolderController`, `FolderPolicy`, `airmius:provision-default-folders`):** Serverseitige Durchsetzung der Ordner-Sichtbarkeit (`board`, `trainers`, `club_members`) sowie idempotenter Artisan-Command `php artisan airmius:provision-default-folders` zum optionalen Nachrüsten bestehender Vereine und Trainer.

## 18.12.2026 · Kassenbuch-Belege direkt an der Buchung öffnen & herunterladen (Web)

- **Vereinsbuchhaltung (`ClubMembershipController.php`, `ClubMemberships/Index.vue`, `clubReceiptUpload.json`):** Hochgeladene Belege (`receipt_file`) liefern im Web-Payload jetzt neben `display_name` auch die serverseitig autorisierten Links `preview_url` (`auth.files.preview`) und `download_url` (`auth.files.download`, strikt auf `receiptFile->club_id === $club->id` geprüft). In der Buchungstabelle sowie beim Bearbeiten einer Buchung lässt sich der Beleg direkt anklicken (Vorschau im neuen Tab) und herunterladen (DE/EN/FR/AR).

## 18.12.2026 · Mahnregeln: Versand per In-App + E-Mail & Schutz vor doppelten Mahngebühren (T19-07)

- `ClubDunningService` ermittelt anhand der überfälligen Tage die passende aktive Mahnregel (`club_dunning_rules`), bucht die hinterlegte Mahngebühr maximal einmal pro Mahnstufe auf die Rechnung (Audit-Log `club.invoice.dunning_fee_applied`) und versendet sowohl die In-App-Benachrichtigung als auch die `ClubInvoiceReminder`-E-Mail (inkl. neuer Zahlungsfrist, Mahngebühr, Mahnstufe und individuellem Mahntext – auch für externe Mitglieder per E-Mail).

## 18.12.2026 · ClubMemberships: Mahnregeln (T19-07) & Fälligkeiten-Rechnungsbutton

- **Mahnregeln (`club_dunning_rules`, `ClubDunningRule`, `ClubMembershipController`, `ClubMemberships/Index.vue`):** Im Tab **Rechnungen** auf `/club-memberships` gibt es jetzt den aufklappbaren Bereich **„Mahnregeln (N)“**. Vereinsverwalter mit `FINANCE_EDIT` können dort Mahnregeln mit Name, Mahnstufe (1–3), Frist nach Fälligkeit (Tage), Zahlungsfrist (Tage), optionaler Mahngebühr (€), Aktiv-Status und optionalem Mahntext anlegen, bearbeiten und entfernen.
- **Tab „Fälligkeiten“:** Ein Klick auf **„Rechnung erstellen“** wechselt jetzt automatisch in den Tab *Mitglieder* und öffnet direkt das Rechnungsformular.

## 18.12.2026 · Mitgliedschaftspausen: Kalenderjahres-Limit (01.01.–31.12.), Pausen-Historie & automatischer Rechnungsabzug

- **Pausen-Historie (`club_membership_pauses`, `ClubMembershipPause`, `ClubMembershipPauseService`):** Jede genehmigte oder vom Vereinsverwalter mit Zeitraum (`Pause von` / `Pause bis`) erfasste Pause wird dauerhaft als eigener Zeitraum gespeichert und an der Mitgliedsakte angezeigt.
- **Kalenderjahres-Kontingent (01.01.–31.12.):** `ClubMembershipLifecycleService::requestPause` prüft das Vereinslimit (`member_pause_max_months`) jetzt summiert über alle Pausen im jeweiligen Kalenderjahr (z. B. `4 × 1 Monat` möglich, darüber hinaus blockiert mit Resttage-Hinweis).
- **Automatischer Rechnungsabzug (`ClubContributionInvoiceRunService`, `ClubMemberships/Index.vue`):** Wenn ein Verein Pausen erlaubt (`member_pause_requests_enabled`), werden in den Abrechnungszeitraum fallende Pausentage sowohl bei automatischen Rechnungsläufen als auch bei der manuellen Rechnungserstellung (inkl. Zeitraum-Neuberechnung) standardmäßig anteilig abgezogen und im Rechnungstext ausgewiesen.

## 18.12.2026 · ClubMemberships: Dokumente-Tab aufgeräumt & Beitragsregeln löschbar

- **Dokumente & Bestätigungen (`resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`):** Die eigentliche Dokumentenliste steht jetzt direkt oben im Fokus. Der mehrsprachige Bereich „Dokument-Kategorien verwalten“ ist standardmäßig eingeklappt und wird sauber über den Button *„Kategorien verwalten (N)“* auf- und zugeklappt (zuvor legte der Button fälschlich eine neue Kategorie an). Zusätzlich gibt es einen direkten *„Dokumente speichern“*-Button und einen klaren Leerzustand mit *„Dokument hinzufügen“*.
- **Beitragsregeln entfernen (`routes/auth.php`, `ClubMembershipController.php`, `ClubMemberships/Index.vue`):** Erstellte Beitragsregeln lassen sich jetzt direkt über den neuen **Entfernen**-Button (mit Bestätigungsdialog und serverseitiger `FINANCE_EDIT`- sowie Vereinsprüfung) löschen.

## 18.12.2026 · Externe Mitglieder ohne Verknüpfung im Web: Entfernen & vollständige Bearbeitungsmaske

- **Entfernen im Web:** Im Bereich „Externe Mitglieder ohne Verknüpfung“ auf `/club-memberships` (`resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue`) steht Berechtigten (`can_remove_members`) jetzt der Button **Entfernen** zur Verfügung (Bestätigungs- und Begründungsdialog, `DELETE /api/v1/clubs/{club}/external-members/{externalMember}`).
- **Vollständige Bearbeitungsmaske:** Das Modal „Externe Personenakte bearbeiten“ enthält jetzt zusätzlich Eintritt, Ende der Mitgliedschaft, Mitgliedsnummer, Lizenznummer & Gültigkeit, Familie/Haushalt, Beitragszahler, Beitrag, Intervall, Zahlmethode, nächste automatische Rechnung, SEPA-Mandatsfelder sowie Notiz – passend zum bestehenden Backend-Endpunkt `PUT /api/v1/clubs/{club}/external-members/{externalMember}`.
- **Fallback-Platzhalter:** Der `tx`-Helper in `ClubMemberships/Index.vue` ersetzt `{token}`-Platzhalter nun auch in Fallback-Texten zuverlässig.

## 17.12.2026 · Datenbank-Übungsbibliothek direkt im Plan- & Einheiten-Builder eingebunden

`TrainingController` liefert über `TrainingExerciseController::visibleForBuilder()` jetzt alle für den jeweiligen Nutzer sichtbaren Datenbank-Übungen (`libraryExercises`: globale Standardübungen + eigene, Team- und Vereinsübungen) direkt an `Training/Index.vue`, `Training/PlanCreate.vue` und `Training/PlanItemEdit.vue`. Im `PlannedExerciseBuilder` erscheinen echte Bibliotheksübungen jetzt zuerst vor den statischen Fallback-Vorlagen, lassen sich nach Titel, Sportart, Beschreibung und Equipment durchsuchen und übernehmen beim Klick auch hinterlegte Hinweise (`notes`).

## 17.12.2026 · CI-Fix: ClubFactory-Eindeutigkeit, Sponsor-Sortierung & letztes Vue-Placeholder-Attribut

- `ClubFactory` erzeugt eindeutige Vereinsnamen (`fake()->unique()->numberBetween(...)`), um Zufallskollisionen auf `clubs.normalized_name` in Tests auszuschließen.
- `AdminSponsorNavigationSamples` nummeriert Vereinsnamen dreistellig (`#000`–`#100`) für konsistente alphabetische Paginierung.
- `Teams/Index.vue` bindet `placeholder="https://..."` als `:placeholder="'https://...'"` für 0 offene Vue-i18n-Kandidaten.

## 17.12.2026 · CI-Fix: Vereinsnamen-Eindeutigkeit, Namensanspruch-Berechtigungen, Routeninventar & Vue-i18n

- `AdminClubWorkspaceController` und `Api\V1\ClubMasterDataChangeRequestController` schließen den eigenen Verein bei `ClubProfileRules::update($club)` jetzt korrekt aus.
- `ClubNameClaimController`, `ClubVerificationController` und `ClubNameClaimService::notifyReviewers` prüfen sicher auf `moderation.manage` / `system.manage` ohne `PermissionDoesNotExist`.
- `PlatformModuleRegistry` (`club-name-claims` im Modul `members`), `tests/Fixtures/route_cases.csv` (8 neue `club-name-claims`-Routen), `Teams/Index.vue` (`tAuto(...)` für `aria-label`/`placeholder`) sowie betroffene Unit-/Feature-Tests (`ClubProfileRulesTest`, `ClubNameUniquenessAndClaimTest` und 4 Tests mit eindeutigen Vereinsnamen) korrigiert.

## 17.12.2026 · Vereins-Cockpit: Profil-Tab in der Navigationsleiste & Einrichtungs-Buttons auch bei erledigten Aufgaben (Web & Flutter)

- **Vereins-Cockpit Navigation (`resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`):** Neben `Übersicht`, `To-dos`, `Kalender` und `Einrichtung` gibt es in der oberen Tab-Leiste jetzt den direkten Tab **Profil** (`auth.clubs.show` für den aktuell gewählten Verein, DE/EN/FR/AR). In Flutter (`club_cockpit_screen.dart`) ist der direkte Profil-Einstieg (`clubHub.clubProfile`) bereits vorhanden.
- **Vereins-Cockpit Einrichtung (`resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue`, `mobile/airmius_mobile/lib/screens/club_cockpit_screen.dart`):** Einrichtungsaufgaben unter „Verein startklar machen“ (z. B. *Vereinsprofil vervollständigen*, *Verein verifizieren*, *Vertretung absichern*, *Erstes Team anlegen* usw.) behalten ihren Aktionsbutton bzw. ihre Tipp-Aktion (z. B. `Profil öffnen →`) jetzt auch dann, wenn der Schritt bereits als `Erledigt` markiert ist. Regressionstests in `tests/Frontend/clubWorkspace.test.mjs`, `tests/Frontend/club-cockpit-context.test.cjs` und `mobile/airmius_mobile/test/widget_test.dart` ergänzt.

## 17.12.2026 · Vereins-Übersicht auf `/teams`, eindeutige Vereinsnamen, Namensansprüche & Verein löschen im Club-Cockpit

- **Alle eigenen Vereine auf `/teams` sichtbar (`Teams/Index.vue`):** Neue Leiste „Deine Vereine (N)“ oberhalb der Vereinsliste mit „Alle Vereine“ und allen eigenen Vereinen inkl. Verifizierungsstatus. Nach dem Registrieren eines zweiten Vereins bleibt der neue Verein direkt geöffnet, während alle bestehenden Vereine sichtbar bleiben und mit einem Klick erreichbar sind.
- **Eindeutige Vereinsnamen (`clubs.normalized_name`, `ClubProfileRules`):** Vereinsnamen sind jetzt case-insensitive und leerzeichen-normalisiert eindeutig für aktive und wartende Vereine (`pending_verification` & `verified`). Abgelehnte (`rejected`) oder gelöschte Vereine geben den Namen automatisch wieder frei. Bei Konflikt liefern Web (`errors.club_name_taken`) und API (`422`, `code: club_name_taken`) ein maschinenlesbares Signal ohne Preisgabe privater Daten des bestehenden Vereins.
- **Namensanspruch melden & Admin-/Moderatoren-Prüfung (`club_name_claims`, `ClubNameClaimService`, `ClubNameClaimController`, `ClubVerifications/Index.vue`, `clubs_screen.dart`):** Nutzer können bei belegtem Vereinsnamen direkt aus der Registrierung (Web & Flutter) einen Namensanspruch inkl. Begründung, Register-/Kontaktdaten und optionalem geschütztem Nachweis-Upload (PDF/Bild) einreichen. Admins (`system.manage`) und Moderatoren (`admin.moderation.view`) prüfen und beantworten Ansprüche im neuen Tab „Namensansprüche“ unter `/admin/club-verifications`. Admins mit `system.manage` können den bestehenden Verein direkt umbenennen, um den beanspruchten Namen freizugeben (inkl. Audit-Log und Benachrichtigung erst bei tatsächlicher Maßnahme).
- **Verein löschen & Prüfstatus im Club-Cockpit (`ClubCockpitController.php`, `ClubCockpit/Index.vue`):** Im Tab `Einrichtung` (`panel=setup`) wird Vereins-Ownern (`can_delete === true`) jetzt eine Gefahrenzone-Karte mit direktem Einstieg auf `/clubs/{club}/settings/deletion` angezeigt. Zudem zeigt das Web-Club-Cockpit im Kopfbereich jetzt direkt den Prüfstatus (`Freigegeben` / `Wartet auf Prüfung` / `Abgelehnt`, ggf. `Offizieller Verein`, beantragte Vereinsnummer und Ablehnungshinweis) analog zur Flutter-App.
- **Robuste Registrierungs-Benachrichtigungen (`ClubService.php`):** In-App-Benachrichtigungen für Antragsteller (`club.registration_submitted`) und `system.manage`-Admins (`club.registration_review_requested`) werden jetzt vor und unabhängig vom E-Mail-Versand in getrennten `try/catch`-Blöcken erzeugt, sodass ein SMTP-Fehler den In-App-Eingang nicht mehr blockiert. Außerdem erhalten `system.manage`-Admins jetzt eine Benachrichtigung (`club.verification_number_requested` + E-Mail), wenn ein Verein eine neue oder geänderte Vereinsnummer zur Prüfung einreicht (normale Profil-/Adressänderungen bleiben still).
- **Vereinsprofil UX/UI für Besucher, Mitglieder & Manager (`Clubs/Profile.vue`):** `<ClubWorkspaceNav>` wird auf `/clubs/{club}` nur noch für Mitglieder/Manager dieses Vereins angezeigt (Besucher erhalten stattdessen einen schlichten „← Vereine entdecken“-Link). Der Header zeigt jetzt Sportart, Ort/Land, Offizieller-Verein-Badge, kompakte Kennzahlen, eine klare 1-Primär-CTA-Hierarchie (inkl. `⋯`-Menü für „Blockieren“ und Owner-„Verein löschen“) sowie Owner-Direktlinks zu „Vereins-Cockpit“ und „Bearbeiten“. Leere „Vereinsorganisation“-Boxen bleiben für fremde Besucher ausgeblendet, und die lange Profilseite ist in klare Tabs (**Übersicht**, **Mitgliedschaft**, **Organisation**, **Verwaltung**) gegliedert (inkl. Deep-Link-Erhalt für `#member-card`).
- **Vereinseinladung im Web mit Bestätigungsseite, Ablehnen & ohne 404 (`Clubs/ExternalInvitation.vue`, `ClubMembershipController.php`, `Notifications/Index.vue`):** Klicks auf `club.membership_invitation`-Benachrichtigungen im Web öffnen jetzt die neue Bestätigungsseite `/club-member-invitations/token/{token}` mit Vereinsdetails, Rolle, Gültigkeit sowie expliziten `POST`-Aktionen zum **Annehmen** oder **Ablehnen**. Bereits angenommene, abgelehnte, abgelaufene oder nicht mehr vorhandene Einladungen zeigen klare Statushinweise statt HTTP 404, und erledigte Einladungsbenachrichtigungen deaktivieren ihren veralteten Aktionslink automatisch. Bestehende `GET .../accept`-Kompatibilität für Nicht-Inertia-Aufrufe bleibt erhalten.
- **Club-Memberships URL-Tab-Persistenz, Finanzen-Sidebar-Link & berechtigungsbasierte Tabs (`ClubMemberships/Index.vue`, `ClubMembershipController.php`, `HandleInertiaRequests.php`, `useAirmiusShellNavigation.js`):** Tab-Wechsel auf `/club-memberships` schreiben jetzt `?tab=<key>` in die URL, sodass F5/Reload im aktiven Tab bleibt. In der Sidebar unter „Verein & Team“ gibt es für berechtigte Nutzer (`FINANCE_VIEW`) jetzt den Direktlink **„Finanzen“** (`/club-memberships?tab=payments`). Alle 10 Tabs werden strikt nach Vereinsberechtigung gefiltert (inkl. serverseitiger Datenminimierung für `members`, `external_members`, `pending_requests`, `audit_logs`, Finanzen); Teil-Rollen landen automatisch auf ihrem ersten erlaubten Tab, und der Audit-Tab ist Vereins-Admins/Ownern (`can_manage_access`) vorbehalten.
- **Automatische Beitragsregel-Auswahl & aufgeräumtes Mitglieder-Modal + getrennte Bereiche „Mitglieder“ vs. „Finanzen“ (`ClubMemberships/Index.vue`, `useAirmiusShellNavigation.js`, `navigationMatch.js`):** Auf `/club-memberships` zeigen „Mitglieder“ und „Finanzen“ jetzt jeweils einen eigenen Titel, eine passende Beschreibung und nur ihre jeweiligen Tabs (Mitglieder: *Mitglieder, Interessenten, Anfragen, Beitragsregeln, Umfragen, Audit*; Finanzen: *Übersicht, Kassenbuch, Bankabgleich, Rechnungen, Fälligkeiten, SEPA & DATEV*) inkl. Schnellwechsel-Button und exaktem Sidebar-Highlighting. **Kassenbuch** und **Bankabgleich** sind damit direkt oben als eigene Finanz-Tabs sichtbar statt tief unten versteckt. Im Dialog „Mitglieder per E-Mail hinzufügen“ sind **1. Basisdaten** und **2. Tarif & Beitrag** (mit Beitragsregel-Auswahl, automatischer Betrags-/Intervall-Übernahme und Live-Zusammenfassung) sofort sichtbar, während Adresse/Haushalt sowie Mitgliedsnummer/Lizenz/Laufzeit übersichtlich eingeklappt sind.

## 17.12.2026 · Landingpage modernisiert: Scroll-Animationen, Theme-Konsistenz & Higgsfield-Sportvisuals

- **Scroll-Animationen & Barrierefreiheit (`resources/js/composables/useScrollReveal.js`, `Welcome.vue`):** Neues leichtgewichtiges Scroll-Reveal- und Parallax-System (staggered `IntersectionObserver`-Übergänge, rAF-gedrosselter Parallax-Effekt, oberer Scroll-Fortschrittsbalken, Ken-Burns-Hero-Bewegung) mit strikter `prefers-reduced-motion`-Unterstützung, manuellem Pause-/Play-Toggle im Hero und RTL-Kompatibilität.
- **Higgsfield-KI-Sportvisuals (`public/img/landing/*.webp`):** 6 kohärente 16:9-WebP-Motive (2048×1152, 91–387 KB) über Higgsfield `z_image` generiert (`hero-stadium.webp`, `team-training.webp`, `coach-tactics.webp`, `runner-focus.webp`, `club-community.webp`, `indoor-sports.webp`) und im Hero, als dynamisches Zielgruppen-Banner bei Tab-Wechsel (`Sportler`, `Trainer`, `Vereine`, `Sponsoren`), als Multi-Sport-Galerie in `#sportarten`, als Blog-Cover, im CTA-Banner sowie in `WelcomeShowcase.vue` eingebunden.
- **Einheitliches Theme-System & UX-Bereinigung (`Welcome.vue`, `WelcomeShowcase.vue`):** Hartcodierte helle/dunkle Hero- und Sektionsfarben auf CSS-Theme-Variablen (`--bg`, `--card`, `--primary`, `--secondary`, `--border`, `--accent*`) umgestellt, Hero-Visual jetzt auch auf Mobilgeräten sichtbar, `#app` auf `overflow-x-clip` umgestellt und irreführende Social-Icons unter `#kontakt` durch passende Abschnitts-Sprung-Icons ersetzt. Alle Anchor-IDs, A/B-Hero-Varianten, JSON-LD-SEO-Schemas, ARIA-Tabs und das Kontaktformular bleiben erhalten.

## 17.12.2026 · CI-Fix: Admin-Rolle im Test für globale Übungen anlegen

In `tests/Feature/TrainingExerciseLibraryTest.php` (`test_global_exercises_are_visible_to_everyone_but_only_manageable_by_admins`) wird vor `$admin->assignRole('admin')` jetzt `Role::findOrCreate('admin', 'web')` aufgerufen, damit der `RefreshDatabase`-Test in CI nicht mit `RoleDoesNotExist` abbricht.

## 17.12.2026 · Kurs-Medien & Anhänge: Inline-Bilder, PDF-Karten und frei benennbare Titel (Web & Flutter)

- **Lernraum (Web & Flutter):** Hochgeladene oder verlinkte Bilder in Lektionen werden jetzt direkt **inline** angezeigt (inkl. Klick-zum-Vergrößern / Lightbox im Web und Zoom-Dialog in Flutter), statt als kryptischer UUID-Link. PDFs und Dokumente erscheinen als strukturierte Karten mit Datei-Icon, Typ-Badge (`PDF`, `DOCX`, …) und vergebenem Titel; Audiodateien erhalten im Web direkt einen Audio-Player. In `lesson_detail_screen.dart` (Flutter) werden Lektionsanhänge jetzt ebenfalls gerendert.
- **Kurs-Studio (Web & Flutter) & Backend:** `LearningStudioController` akzeptiert jetzt strukturierte `attachments` (`name`, `url`, `mime_type`) sowie rückwärtskompatibel `attachments_text` (inkl. `Titel | URL`-Format) und filtert unsichere URL-Schemata (`javascript:` usw.). Im Web-Studio ersetzt `LearningLessonAttachmentsEditor.vue` das rohe URL-Textfeld durch Karten mit Vorschau, vorbelegtem Original-Dateinamen (ohne UUID), frei editierbarem Titel und optionalem Formular für externe Links. Generierte UUID-Dateinamen bestehender Uploads werden in der Anzeige automatisch ausgeblendet.

## 17.12.2026 · CI-Fix: Web-Berechtigungs-Assertion beim Löschen einer Übung

In `tests/Feature/TrainingExerciseLibraryTest.php` (`test_web_exercise_library_destroy_removes_own_exercise_and_forbids_outsider`) erwartet der unbefugte Web-`DELETE`-Aufruf jetzt `assertRedirect()->assertSessionHasErrors('authorization')` statt `assertForbidden()`, passend zum globalen Web-Exception-Handler in `bootstrap/app.php` (302-Redirect mit `authorization`-Fehler für Nicht-GET-Web-Requests).

## 17.12.2026 · Globale Standard-Übungsbibliothek (Admin/Moderation) & Start-Übungen mit Bildern

Die Übungsbibliothek unterstützt jetzt globale Standardübungen (`is_global`, `scope = global`):
- **Berechtigungen:** Alle angemeldeten Nutzer sehen globale Übungen lesend in Web und Flutter und können sie in eigene Trainingspläne übernehmen. Nur Plattform-Administratoren (`super_admin`, `admin`, `system_admin`), Redaktion/Moderation (`redaktor`) und Nutzer mit `system.manage` dürfen globale Übungen anlegen, bearbeiten und löschen (`can_create_global`, `can_edit`, `can_delete`).
- **Start-Katalog mit Erklärbildern (`GlobalTrainingExerciseSeeder`):** 6 idempotente, viersprachige (DE/EN/FR/AR) Standardübungen mit generierten Coaching-Erklärbildern unter `public/img/exercises/` für **Gym / Fitnessstudio** (Kniebeuge, Unterarmstütz), **Laufen** (Lauf-ABC Kniehebelauf, Intervalllauf 6 × 400 m) und **Fußball** (Hütchen-Slalom & enges Dribbling, Innenseitenpass & offene Mitnahme). `TrainingExerciseContentService` liefert statische Standard-Übungsbilder direkt aus `public/img/exercises/` aus und schützt sie vor Bereinigung.

## 17.12.2026 · Übung in der Web-Übungsbibliothek löschen

In der Web-Übungsbibliothek (`/training/exercises`) sowie in der Bearbeitungsansicht (`/training/exercises/{id}/edit`) gibt es jetzt bei vorhandener Löschberechtigung (`can_delete`) einen **Löschen**-Button mit Bestätigungsdialog (`ConfirmationModal`, DE/EN/FR/AR). Im Backend wurde die Route `DELETE /training/exercises/{trainingExercise}` (`auth.training.exercises.destroy`) ergänzt, die an `Api\V1\TrainingExerciseController::destroy()` delegiert (`is_active = false`, bestehende Kopien in Trainingsplänen bleiben erhalten) und im Routeninventar unter `T15-08` erfasst ist.

## 17.12.2026 · Trainingsplan anlegen & bearbeiten entschlackt (Web & Flutter)

Die Formulare zum Anlegen und Bearbeiten von Trainingsplänen und -einheiten wurden aus Trainer-, Sportler- und UX/UI-Sicht bereinigt:
- **Entfernte unnötige Felder:** `Rhythmus (cadence)`, `Wochen (weeks)` (wird jetzt automatisch aus `Start` und `Ende` berechnet), `Makrozyklus`, `Mesozyklus`, `Deload-Woche` sowie auf Einheiten-Ebene `Kalorien`, `Abschnitt`, `Trainingsziel` und `Niveau`. `Woche` erscheint auf Einheiten-Ebene nur noch bei terminlosen Vorlagen.
- **Rollen- & Bugfix für Sportler (`personalPlanOnly`):** Im Create-Wizard überspringen Sportler Schritt 2 („Freigabe“) komplett (3-Schritte-Flow). In `TrainingPlanEditForm.vue` wird `personalPlanOnly` jetzt korrekt durchgereicht (blendet Team-/Privat-Freigabe für Sportler aus) und `form.errors` wird sichtbar mit `role="alert"` ausgegeben.
- **Konsistenz & UX:** `TrainingPlanCreateModal.vue` ersetzt das Status-Dropdown durch klare Buttons („Als Entwurf speichern“ / „Speichern & freigeben“) und das Berechtigungs-Dropdown bei geteilten Plänen durch eine kompakte Checkbox („Empfänger dürfen Plan bearbeiten“). `TrainingPlanEditForm.vue` bündelt Trainer-Saisonfelder (`Einheiten pro Woche`, `Wettkampfdatum`, `Phase`, `Niveau`) wie beim Anlegen in einem eingeklappten „Erweiterte Planung“-Bereich. In `PlanItemEdit.vue` sind Sprachauswahl/Übersetzungen sowie `Anleitung`/`Notizen`/`Todo-Liste` eingeklappt. In Flutter (`training_plans_logs_screen.dart`) wurden `Wochen`, `Makrozyklus`, `Mesozyklus` und `Deload-Woche` ebenfalls entfernt und `Berechtigung` bei persönlichen Plänen ausgeblendet.

## 17.12.2026 · Stabilere SSH-Verbindung beim Hostinger-Deployment

Im Workflow `.github/workflows/hostinger-deploy.yml` nutzen `ssh`, `scp` und `rsync` jetzt Keepalive (`ServerAliveInterval=30`, `ServerAliveCountMax=6`), `ConnectTimeout=30`, `ConnectionAttempts=3` sowie automatische Wiederholungen bei transienten Verbindungsabbrüchen (`exit 255`, `scp exit 1`, `rsync exit 12`).

## 17.12.2026 · Einklappbare Übungskarten im Trainingsplan-Builder (Web)

Im `PlannedExerciseBuilder` (sowohl beim Anlegen unter `/training/plans/create` als auch beim Bearbeiten von Einheiten) starten bestehende Übungen jetzt standardmäßig eingeklappt als kompakte Zeile mit Zusammenfassung (Sätze, Zielwerte, Pausenzeit). Neu hinzugefügte oder duplizierte Übungen klappen automatisch einzeln auf; oben steht zusätzlich ein Button **„Alle aufklappen“ / „Alle einklappen“** (DE/EN/FR/AR) bereit.

## 17.12.2026 · Moderne Trainingsplan-Erstellung & Aufgaben-Builder (Web)

Der Wizard unter `/training/plans/create` wurde auf 4 Schritte verdichtet (`Basis & Ziel` → `Freigabe` → `Einheit & Aufgaben` → `Prüfung`). Statt flacher Einheiten-Metriken und Todo-Liste gibt es jetzt für Erstellen und Bearbeiten den gemeinsamen `PlannedExerciseBuilder` mit Sätzen, Messarten (`Wiederholungen`, `Zeit`, `Distanz`, `Runden`), Gewicht (kg), Pausenzeit-Quick-Chips (30s/60s/90s/120s), „Alle wie Satz 1“ und Übungsbibliothek-Suche.

## 17.12.2026 · Klickbare Team-Karten in der Trainer-Cockpit-Übersicht

Im Tab „Übersicht“ auf `/trainer-cockpit` verlinken die Team-Karten (`coachWeekly.team_cards`) jetzt direkt auf die jeweilige Team-Detailseite (`/teams/{id}`).

## 17.12.2026 · Abgelehnte Traineranträge nachträglich freigeben

Plattformadministratoren (`system.manage`) können auf `/admin/trainer-applications` sowie in der Flutter-App unter Admin-Traineranträge auch bereits abgelehnte (`rejected`) Traineranträge nachträglich über **„Nachträglich freigeben“** annehmen. Dabei wird die Rolle `coach` zugewiesen, der Status auf `approved` gesetzt und die antragstellende Person benachrichtigt.

## 17.12.2026 · Trainerrolle über Admin-Traineranträge entziehen

Plattformadministratoren (`system.manage`) können die Trainerrolle (`coach`) bei bereits freigegebenen Traineranträgen jetzt direkt unter `/admin/trainer-applications` sowie in der Flutter-App unter Admin-Traineranträge mit Begründung widerrufen. Der Antrag wechselt auf abgelehnt (`rejected`), `role_activated` wird zurückgesetzt, die Rolle `coach` wird entfernt (sofern kein weiterer freigegebener Trainerantrag besteht) und die betroffene Person erhält eine Benachrichtigung. Die API-Erfolgs- und Konfliktmeldungen sind in DE/EN/FR/AR lokalisiert; beide Widerrufswege sind im Routeninventar unter R30-51 erfasst.

## 17.12.2026 · Teamtermine privat freigeben

Der Familienkalender heißt in Web und App jetzt **Alle Termine verwalten**. Sportler können persönliche Termine standardmäßig privat anlegen und einzelne Termine gezielt für ihr Team freigeben. Berechtigte Trainer und Teamverantwortliche sehen diese Einträge nur lesend; normale Teammitglieder und andere Vereine nicht. Eine bestehende Freigabe lässt sich auch nach Verlust des Teamzugriffs beenden und der Termin wieder privat speichern. Saison- und Wettkampfplanung bleiben für Berechtigte erhalten, sind aber aus dem Sportler-Einstieg ausgeblendet. Die Datenauskunft exportiert eigene bzw. dem Konto zugeordnete Termine; bei Anonymisierung werden diese entfernt.

## 17.12.2026 · Datumsformat im Trainer-Cockpit

Datumswerte im Web- und Flutter-Trainer-Cockpit verwenden jetzt `dd.MM.yyyy`. Zeitstempel zeigen weiterhin zusätzlich die Uhrzeit. Das native Datums-Eingabefeld im Web bleibt browser- und betriebssystemgesteuert.

## 17.12.2026 · Traineranträge in der Web-Sidebar

Plattformadministratoren finden unter „Verwaltung“ jetzt zusätzlich den Eintrag „Traineranträge“. Der Eintrag erscheint nur mit dem Recht `system.manage` und führt zur Prüfwarteschlange.

## 17.12.2026 · Benachrichtigungen bei Recruiting-Statuswechseln

Verknüpfte Bewerberkonten erhalten jetzt bei jedem tatsächlichen Statuswechsel einen lokalisierten Hinweis in Web und App. Statusmeldungen verlinken auf die betreffende öffentliche Stellenanzeige; Angebote und Zusagen behalten ihre bisherigen spezifischen Benachrichtigungen. Interne Notizen werden nicht offengelegt.

## 17.12.2026 · Challenge-Kommentare aus Benachrichtigungen

Challenge-Kommentar-Benachrichtigungen öffnen Web und App jetzt direkt beim referenzierten Kommentar. Auch ältere Kommentare außerhalb der zuletzt geladenen Liste werden für die Detailansicht nachgeladen.

## 16.12.2026 · Event-Datumsformat

Die Event-Detailansicht zeigt Start, Ende und Sportjahr jetzt lokalisiert ohne Wochentags-/Zeitzonen-Suffixe als `TT.MM.JJJJ, HH:MM Uhr` in Deutsch; andere Sprachen verwenden ihr lokales Zahlenformat.

## 16.12.2026 · Sport-Matching-Validierung

Fehlermeldungen der Sportpartner-Suche werden jetzt in der aktiven Sprache ausgegeben. Startzeitpunkte in der Vergangenheit werden serverseitig abgelehnt und das Web-Datumsfeld verhindert diese Auswahl bereits ab heute.

## 16.12.2026 · Landingpage und Zielgruppen

Hero-Bereich für Sportler, Trainer und Vereine geschärft: klare Zielgruppen-Pills, dezentes Sportbild mit lesbarem Overlay und responsive Darstellung ergänzt. Übersetzungen für Deutsch, Englisch, Französisch und Arabisch aktualisiert.

## 15.12.2026 · Runde 49 · Kontozuordnung, Zahlungen und Verwaltung

Kontogrenzen beim Datenexport und beim Löschen präzisiert. Zahlungsbestätigungen mit dem gespeicherten Auftrag abgeglichen. Diagnosemeldungen gekürzt. In Web und App sind Seitenwechsel und Filter bei Abos, Sponsoring und Mailcenter verbessert. [Änderungen und Einführung](qa/runde-49.md).

## 15.12.2026 · Trainerfreigabe und Arbeitsbereichwechsel

T15-01 und T34-05 im gemeinsamen Arbeitsbaum geprüft. Neue Traineranträge bleiben bis zur Freigabe ohne zusätzliche Rolle. Antrag, Status, Prüfnotiz und Benachrichtigungen sind aufeinander abgestimmt. Browser- und API-Tests für den Rollenwechsel sowie ein Test mit 1.001 Teams sind ergänzt. [Einzelnachweise](qa/freigabe-und-wechsel.md).

## 15.12.2026 · Runde 48 · Chat und Verwaltung

[Runde 48](qa/runde-48.md) begrenzt die Profilinformationen im Chat und fasst die Abfrage der Tippanzeige zusammen. Beide Nutzerlisten behalten Filter und Seite. Die vorhandene Schutzregel für höher berechtigte Konten wird bei Bearbeitung und Speicherung angewendet. Rollenwechsel, Sportarten, Abzeichen und Punkteregeln sind in Web und App nachgeprüft.

## 15.12.2026 · Runde 47 · Verwaltungslisten und gemeinsamer Prüflauf

[18 Vergleiche](qa/runde-47.md) mit zusätzlicher Abdeckung in Web und App. Korrigiert wurden weltweit gültige Versandregeln, leere Freigrenzen, die Suche in aufgeklappten Handelslisten, der Rücksprung zur Vereinsliste, die Zuordnung von Verwarnungen und der Umgang mit offline getroffenen Entscheidungen. Kontaktanfragen haben jetzt eine eigene Webansicht mit Schutz vor veraltetem Speichern. Der Befehl `php scripts/qa-local.php` bündelt die lokalen Tests und prüft die vier alternativen Konfigurationsfälle gesondert.

## 15.12.2026 · Runde 46 · Sechs Verwaltungsmöglichkeiten in der App

Berichte und Verwaltung bündelt Lager, Verkäuferstandorte, OSS-Umsätze, Werbestatistik, Kontoprüfungen und Vereinsauszahlungen. Web und App trennen Umsätze nach Steuerland und Währung. Die Kampagnendiagnose berücksichtigt die vergangene Tageszeit. Die Zuordnung persönlicher Anbieterprofile ist auch im öffentlichen Marktplatz und in der mobilen Produktansicht korrigiert. [Prüfstand](qa/runde-46.md).

## 15.12.2026 · Runde 45 · Kontaktsuche, Verwaltungslisten und Kontowechsel

Chatkontakte können in Web und App in 25er-Seiten gesucht werden. Änderungen am Lesestatus auf einer zweiten Sitzung werden beim erneuten Antippen berücksichtigt. Der Kontowechsel schützt alte Ansichten und private App-Bilder. Änderungen der direkten Vereinsrechte lösen einen neuen Sitzungsabgleich aus. Die Verwaltung erreicht ältere Verwarnungen und bearbeitet Blogkategorien mit einheitlichen Grenzen. [Nachweise und Einführung](qa/runde-45.md).

## 15.12.2026 · Runde 44 · Korrekturen nach paralleler Prüfung

[Web und App](qa/runde-44.md) mit geschützter Bestellabgabe, getrennter Downloadbefugnis und Zugriffskontrolle bei Freigabelinks. Eine ausstehende Zahlung setzt die überfällige Rechnung nicht mehr zurück. Eine leere Zahlungsart bleibt beim Vertragswechsel erhalten. Fehler bei der Auswahl von Anhängen und Belegen werden abgefangen.

## 15.12.2026 · Runde 43 · Vereinszugänge und Kontowechsel

- Persönliche Schlüssel für den Mitgliederaustausch in Web und App mit einem Verein, einem Recht, einmaliger Ausgabe und Widerruf. Die erste Vereinsgründung behält wie entschieden die Rolle `club_owner`.
- Die App unterstützt Empfehlungen, Bestätigungen, Freigabe und Ablehnung. Verkäuferberichte und Audit lassen sich getrennt durchsuchen und bis zum letzten Treffer blättern.
- Abgleich bereits angezeigter Meldungen im Android-Systemfach, Schutz vor verspäteten Antworten beim Kontowechsel. Das Mailcenter bestätigt erst eine Annahme durch den Transport. Wiederholungen prüfen Adresse und Zuordnung der Rechnung erneut.
- [Prüfung und Einführung](qa/runde-43.md) mit Einschränkungen für vorhandene Integrationsschlüssel und Hinweisen zur Reihenfolge der Auslieferung.

## 15.12.2026 · Runde 42 · Zuverlässigere Übergänge zwischen Web und App

- Externe Anmeldung mit eindeutiger Kontozuordnung, Abbruchmeldung und Zwei-Faktor-Prüfung. Die neue App tauscht einen kurzlebigen Code mit einem lokalen Nachweis ein.
- Geplante Nachrichten werden vor Veröffentlichung erneut geprüft. Ausgeblendete Fähigkeiten bleiben im eigenen Profil bearbeitbar. Trainerbeziehungen und Sichtbarkeit werden vor neuen Bestätigungen geprüft.
- Importvorlage, Zeilenfehler und Blättern durch alle eigenen Produkte korrigiert. Eine verspätete Benachrichtigung behält die inzwischen gewählte Seite bei.
- Weniger SQL-Abfragen beim Push-Versand. [Nachweise und Grenzen](TEST_RESULTS.md).

## 15.12.2026 · Runde 41 · Gemeinsame Nachprüfung von Web und App

Vereinsfilter über 100 sichtbare Vereine hinaus erweitert, Überlauf und Abbruch der Supportnotiz korrigiert, Rückfragen und Eingabegrenzen im Schutzpostfach angeglichen. Die Gastansicht zeigt freigegebene Textdateien und PDF wieder eingebettet an. Die App berücksichtigt Standortwiderruf und manuelle Ortswahl. Sponsorenrechte folgen dem zugehörigen Konto. Veraltete Entscheidungen überschreiben keine abgeschlossene Übertragung oder Prüfung. [Alle 16 teilbelegten Fälle](qa/parallel-16-r41.md) sind mit ihrem verbleibenden Prüfbedarf dokumentiert.

## 15.12.2026 · Runde 40 · Kontowechsel und Support

* Zustellungen beziehen sich auf die Anmeldung bei der Einreihung. Gerätewechsel, Widerruf und verspätete Meldungen aus Gastzeiten werden getrennt behandelt. Eine kurzlebige Freigabe des Dienstkontos lässt sich innerhalb eines Versandlaufs wiederverwenden. Vor einer Auslieferung [beide Migrationen beachten](PUSH_NOTIFICATIONS_RUNBOOK.md).
* Betreff und Ticketnummer sind im Verwaltungspostfach beider Clients durchsuchbar. Die App kombiniert Filter und korrigiert die letzte Seite nach Statuswechseln.
* Die Webanwendung behandelt blockierten Browserspeicher beim Start, bei der Abmeldung und bei der Wiederherstellung privater Seiten. Eine veraltete Rechnung wird beim Zurückgehen nach einem erkannten Kontowechsel gesperrt.

## 15.12.2026 · Runde 39 · Verwaltung und Sitzungswechsel

* Die Rollenverwaltung liest beide Modellvarianten. Web und Flutter zeigen die zulässigen Aktionen, geschützte Berechtigungen bleiben lesbar. Rollenentwürfe sind beim Umschalten im Web geschützt.
* Trainer- und Sponsoranträge werden nach demselben Status und Suchbegriff gefiltert. Der Sponsorlink führt zum richtigen Antrag. Entscheidungen über eine abweichende Antragsart werden abgewiesen.
* Der Webverlauf berücksichtigt bei privaten Seiten die Sitzung und den Verein. Bankdaten im Auszahlungsindex werden auf erlaubte Prüfungen und passende vorbereitete Positionen begrenzt.
* Flutter bietet nach verweigertem Kamerazugriff einen alternativen Weg an. Fehler bei der Medienwahl können im Formular behoben werden. [Ergebnisse](TEST_RESULTS.md).

## 15.12.2026 · Runde 38 · Suche, Rechnungseingang und Mailcenter

* Websuche und zugehörige Aktionen erkennen ein ersetztes Konto. Die App verwirft veraltete Treffer und Dialoge bei Sitzungswechsel. Eine gespeicherte persönliche Suche bleibt dem eigenen Konto zugeordnet.
* Gemeinsame Seitenauswahl und Summen für vier Rechnungsquellen. Zahlungen für Outfit-Abos auch bei alten fremdsprachigen Nummern nur einmal berücksichtigen. Unterschiedliche Währungen getrennt anzeigen.
* Sieben Zustellstatus in Web und App. Geplante und wartende Einträge gegen versehentliches Erledigen geschützt. Interne Fehlermeldungen aus den geprüften Listen entfernt.
* Getrennte lokale Profile für verbundene Rechnungs- und Mailtests. [Nachweise](TEST_RESULTS.md). Lokaler Stand ohne Auslieferung.

## 15.12.2026 · Runde 37 · Tagebuch und Redaktion

- Web und App schützen Mahlzeiten beim Verlassen und behalten Eingaben bei Speicherfehlern. Datum, Wochensumme und Trinkziel stimmen mit der Tagesübersicht überein. Bereits gespeicherte Nährwerte bleiben bei Änderungen anderer Felder erhalten.
- [Ernährungstagebuch im Export](PRIVACY_RIGHTS_PROCESS.md) einmalig anwählbar. Die Flutter-Vorschau schließt beim Abmelden.
- Die Redaktion findet die Ziffer „0“ und öffnet nach dem Verschieben des letzten Treffers die letzte verfügbare Seite. [Lokale Nachweise](TEST_RESULTS.md).

## 15.12.2026 · Runde 36 · Benachrichtigungen und Aboverwaltung

- [Web](qa/notifications-web-r36.md) und [Flutter](qa/notifications-app-r36.md) gleichen den Lesestatus bei mehreren Sitzungen ab. Im Querformat verdeckt die untere Navigation die letzte Meldung und den Seitenwechsel nicht mehr.
- [Versand](qa/notifications-server-r36.md) bindet neue mobile Registrierungen an die Sitzung und berücksichtigt verspätete Anfragen, Lesestatus und Widerruf. Die additive Migration für die Sitzungskennung muss vor dem Serverwechsel laufen.
- Die [Aboverwaltung](qa/admin-parity-r36.md) unterstützt in beiden Clients die Suche nach Zahlungsreferenz und die Filterung nach Abostatus. Die Listen behalten ihre jeweils eigene Seite.

## 15.12.2026 · Runde 35 · Private Dateien im Websiteprojekt

Vereine können im Web und in Flutter Anhänge vor dem Einreichen speichern und einzeln entfernen. Die Sponsoringübersicht verwendet die aktuelle Projektberechtigung auch für die Anzahl. Der Abgleich nach verlorener Bestätigung und eine Versionsprüfung bei der Freigabe schützen vor versehentlich eingereichten Dateien. [Details und Grenzen](qa/website-draft-access-r35.md).

## 15.12.2026 · Runde 34 · Bestellungen, Rechnungen, Feed und mobile Bedienung

Die Detailansicht einer Sammelbestellung beschränkt personalisierte Positionen auf die berechtigten Personen. Mehrseitige Vereins-, Team- und Produktlisten, Fristen, die Rechnungssuche und Kontowechsel wurden in Web und App geprüft. Lange Namen und der Teamdialog bleiben auch bei schmalen Ansichten bedienbar. Die Ersteinrichtung aktualisiert Android-Berechtigungen beim Zurückkehren. Die Schichtplanung schützt den Vereinswechsel. Die Feed-Reaktion „Hilfreich“ ist durch Rahmen und Doppelhaken erkennbar. Neun Meldegründe sind in vier Sprachen verfügbar. Drei Seeder für Demodaten sind auf lokale Entwicklung und Tests beschränkt. Details im [Abgleich der Arbeitsbäume](qa/worktree-review-r34.md).

## 15.12.2026 · Runde 33 · Teamauswahl und Vereinsverwaltung

- Die App erreicht spätere Teams in Chat, Feed, Übungsbibliothek, Trainingsplanung, Arbeitsbereich und Sammelbestellung. Teamsuche für den Chat und erneutes Laden im Feed sind möglich. Eine verspätete Antwort beim Vereinswechsel bleibt ohne Wirkung.
- Web und App können ältere Sponsoren, Anfragen und Vereine sowie spätere Zahlungsempfänger, Rechnungen und Vertragszuständige auswählen. Der Sponsoreditor öffnet in vier geprüften Sprachen.
- Web und API prüfen die gewählte Rechnung erneut vor einer Zahlung. Der eingetragene Zahler eines Familienbeitrags hat Vorrang.
- Ungespeicherte Eingaben in Challenge, Profil und Training werden in den geprüften Abläufen vor versehentlichem Verlust geschützt.

## 15.12.2026 · Runde 32 · App-Sitzungen, Listen und Fristen

- Beim Öffnen einer Push-Nachricht wird die Zuordnung zum Konto bestätigt. Der Kontowechsel schließt alte Ansichten und verwirft ausstehende Aktionen. Gelesene Meldungen in der Warteschlange bleiben still.
- In der App sind mehr als 50 Teams über Seitenwechsel erreichbar. Mail und Support haben weitere Seiten. Weblisten in Handel, Moderation, Abos und Support wurden erweitert. Der Export übernimmt die Bestellfilter.
- Challenge-Texte, Gym-Eingaben und Namen behandeln die getesteten Unicode-Grenzen konsistent. Die Verkäuferüberschrift und der Leerzustand sind in vier Sprachkatalogen korrigiert.
- Die letzte bezahlte Outfit-Lieferung lässt das festgelegte Vertragsende stehen. Fällige Abo-Kündigungen berücksichtigen die Uhrzeit. Der Bereinigungslauf für Vereinsprotokolle hält das angegebene Limit ein.

## 15.12.2026 · Runde 31 · Chat und vollständige Verwaltungslisten

- Im Android-Chat bleiben Eingabe und Senden bei geöffneter Tastatur auch im Querformat erreichbar. Die Chatliste übernimmt den globalen Nachrichtenzähler aus derselben Antwort. Gesendet, zugestellt und gelesen sind unterscheidbar.
- Die Outfitverwaltung lädt Abos und Lieferungen auf getrennten Seiten. Zähler beziehen alle zur Liste gehörenden Einträge ein.
- Der Hintergrundbefehl erhält den Maildienst im Callback und dokumentiert eine Warnung erst nach erfolgreicher Übergabe. Ablehnungen bleiben erneut versuchbar.
- Neues statisches Inventar der Vue- und Flutter-Oberflächen mit Prüfung auf Abweichungen.

## 15.12.2026 · Runde 30 · Bedienbarkeit über Web und App

- Automatisches Design im Web inklusive Gastseite und API, lesbare ausgewählte Optionen in Flutter.
- Platz für vollständige Vereinsnamen und die Anmeldeoptionen bei großer Schrift. Lokalisierte Rechnungsstatus und verständliche Auswahl im Aufgabenbereich.
- Aus dem öffentlichen Vereinsprofil führt ein berechtigter Einstieg zum bestehenden Profil. Die bisherigen Rollen- und Dateirechte bleiben erhalten.
- Beschriftungen im Auszahlungsbereich, Benachrichtigungen bei Terminlöschung und die Rückmeldung zur Warteliste korrigiert. Prüfaufträge und tatsächliche Testanfragen pro Route separat erfasst.

## 15.12.2026 · Runde 29 · Verbindungen zwischen Web und App

- GPS-Lücken und Pausen trennen die Laufabschnitte bis zum GPX-Export. Die App merkt sich unbestätigte Positionen und sendet sie nach der Rückkehr ins Netz erneut.
- Benachrichtigungen öffnen die betreffende Aufgabe. Teamkalender und Planung behalten das ausgewählte Team. Drei Schalter ohne serverseitige Speicherung im Teamprofil entfernt.
- Kursfreigaben zeigen den Zeitpunkt an. Der Lernraum nennt bei Direktlinks den Kurstitel. Große Schrift hat mehr Platz in Laufansicht und Fußleiste.
- Bei stornierten Bestellungen entfällt eine irreführende offene Lieferung. Tatsächliche Versandinformationen bleiben sichtbar.

## 15.12.2026 · Runde 28

- Die Android-Anmeldung fokussiert die erste fehlerhafte Eingabe und unterstützt den Tastaturwechsel bis zur Anmeldung. Die Teilnahmebestätigung nennt den tatsächlichen Status. Terminangaben sind lokalisiert, große Schrift erhält mehr Platz.
- Nach Entzug der Trainerzuständigkeit bleiben interne Team-Entwürfe verborgen. Die App bestätigt abgelehnte Vorlagen nicht mehr. Die Antragsansicht zeigt die Entscheidung und die Prüfnotiz. Berechtigte Personen können die Vereinsnummer in der App korrigieren und eine erneute Prüfung auslösen.
- Die Sponsorübersicht verwendet die zum Design passenden Bilder. Ältere Partnerschaftsantworten öffnen den zugehörigen Vertrag auch außerhalb der ersten 50 Einträge. Der Zugriff wird beim Abruf erneut geprüft.
- Mehrseitige Käuferbelege enthalten alle Positionen. Die Positionszuordnung für Teilgutschriften und die Lesbarkeit der Summe wurden korrigiert. Flutter lädt Belege über den authentifizierten Endpunkt und prüft das aktive Konto vor dem Speichern.

## 15.12.2026 · Runde 27

- Inventarscanner in Flutter mit Erklärung bei verweigerter Kameranutzung, direktem Weg in die Einstellungen und Wiederanlauf nach erteilter Berechtigung. Ungültige Codes werden bis zur ausdrücklichen Fortsetzung nur einmal geprüft.
- Teamzugriffe auf persönliche Notizen, Gesundheitsdaten und private Trainingsberichte eingeschränkt. Trainerwechsel und frühere Feedbackautoren werden beim Versand berücksichtigt. Rückmeldungen zu Partnerschaften gehen an Inhaber und aktive Mitglieder.
- In der Webverwaltung können Abo-Rechnungen durchsucht, gefiltert und seitenweise aufgerufen werden. Flutter zeigt bei zahlbaren Rechnungen Empfänger und Betrag. Auszahlungen haben eine lesbare Referenz.

## 15.12.2026 · Runde 26 · Chat nach Austritt, Termine und Sportprofile

- Nur aktuelle Chatmitglieder erhalten neue Nachrichten und Interaktionen. Persönliche Kanäle sind an Konto und Gespräch gebunden. Kalenderänderungen lösen ein Neuladen ohne Übertragung von Termindetails aus.
- Der Teamdialog zeigt den konkreten Aufnahmefehler dauerhaft. Eine abgesagte Veranstaltung zeigt den Absagestatus auch in Listen und Kalendern. Flutter fragt bei einer Schnellabsage mit Begründungspflicht nach dem Grund.
- Die Bearbeitung der Sporterfahrung erhält eine zwischenzeitliche Privatstellung. Der Sportkatalog und Leistungsfelder sind in Flutter lokalisiert. Ältere Profilantworten mit ausschließlich einer Überschrift werden berücksichtigt.

## 15.12.2026 · Runde 25 · Web, App und Betrieb

- Das Vereins-API liefert Ein- und Austrittsanträge nur mit dem passenden Recht. Einwilligungsänderung und Widerrufsprotokoll werden gemeinsam gespeichert. Ein Kontowechsel schließt den noch offenen Widerrufsdialog.
- Die Moderation informiert die betroffene Person und berücksichtigt erfolgreiche Einsprüche auf beiden Oberflächen. Profilgrenzen, Fehlermeldungen, Tabletansicht und Darstellung externer Sportdienste wurden angeglichen.
- Sportimporte behalten bei vorübergehenden Störungen den letzten erfolgreichen Zeitpunkt. Dateifreigaben verhindern die Zwischenspeicherung aller drei Abrufwege.
- Die Sicherungsbefehle unterstützen den nativen MariaDB-Treiber und übernehmen bestätigte SQLite-Änderungen aus dem Write-Ahead-Log. Fehlende Speicherbestätigungen führen zu einem Fehler. Die lokale Wiederherstellung und der erste echte Parallelkauf-Test sind im [Prüfprotokoll](TEST_RESULTS.md) dokumentiert.

## 15.12.2026 · Runde 24 · Chat, Training und Vereinsverwaltung

- Flutter warnt das letzte Gruppenmitglied vor der Löschung des gesamten Gruppenverlaufs. Abbruch und Verlassen bei weiteren Mitgliedern wurden getrennt geprüft.
- Eine bestätigte KI-Vorschau lässt sich mit einem zweiten Freigabenachweis nicht erneut als Plan speichern. Die Vorschau behält beim Neuladen ihr Startdatum. Die Webbedienung zeigt den aktiven Schritt und die Sportauswahl auch für Hilfstechnik an.
- Individuelle Trainingspläne berücksichtigen die gewählten Teilnehmer auch bei früheren unpassenden Teamzuweisungen. Der Teilnehmerdialog ist auf dem Tablet vor der Seitenleiste erreichbar.
- Die Teamliste lädt wiederverwendbare Daten pro Antwort gebündelt. Bei Austritten bleibt der persönliche Grund auf berechtigte Vereinsverantwortliche beschränkt.
- Kontolöschung entwertet bestehende Sitzungen, App-Zugänge und Passwortlinks. Die Freigabe für Kinder wird nach Entfernung der Profildaten erneut geprüft.
- Die externe Vereins-API meldet bereits verwendete E-Mail-Adressen auch bei anderer Großschreibung als Eingabefehler. Die Kursprüfung wurde über Web und Flutter nachgetestet.

## 15.12.2026 · Runde 23 · Vereinsabläufe, App-Abgleich und Wiederholungen

- Vereinsmitteilungen erhalten bei verfügbarer KI eine Vorschau mit ausdrücklicher Übernahme. Ein Entwurf kann anschließend bearbeitet und getrennt veröffentlicht werden.
- Ein Widerruf der Elternfreigabe sperrt bestehende Kartencodes und weitere ausstehende Aufnahmen. Flutter berücksichtigt mehrere Rollen und schließt bei aktualisierter Freigabe den geschützten Bereich.
- Gesperrte Vereinslöschungen zeigen keinen irreführenden Termin. Die Auswahl der Vorstandsmitglieder für die Mitteilung berücksichtigt ihre aktuelle Zuständigkeit.
- Die Gastnavigation verbessert den Zugang zu Kontakt und Informationen. Öffentliche Stellen verwenden dieselbe Feldauswahl in Web und API.
- Abgleich von Terminen und Mitgliedschaften, temporäre Ablehnungen, Warteschlangen, Wiederaufnahme unterbrochener Aufträge und abgelaufene Dateilinks korrigiert.

Die Webmatrix enthält 418 bestandene, 52 teilweise belegte, 19 offene Fälle und einen blockierten Fall. Von 38 erneut geprüften Fällen sind jetzt 33 bestanden und fünf teilweise belegt. 18 Fälle sind erstmals vollständig belegt. [Prüfergebnisse](TEST_RESULTS.md).

## 14.12.2026 · Runde 22 · Rechnungen, Vereinswechsel, Eingaben und Redaktion

In den Einstellungen führt eine Rechnungsnachricht direkt zur passenden Zeile, auch wenn bereits 30 neuere Rechnungen vorliegen. Rechnungsart und ID verhindern eine Verwechslung mit einem Abo. Ein älterer Treffer gehört dem angemeldeten Empfänger und ändert die Zusammenfassung der letzten 30 Einträge nicht. In Flutter lassen sich Fälligkeit, Teilzahlung und Restbetrag auf der Detailseite aktualisieren. Beim Zurückkehren wird die Liste erneut geladen.

Der Dateimanager leert beim Wechsel des Vereins die alte Ansicht und verwirft veraltete Antworten. Bei der Verknüpfung eines externen Mitglieds übernehmen Konto und Verein die zur Akte gehörenden Rechnungen und Zahlungen. Ein abweichender Familienzahler bleibt erhalten. Bereits früher verlorene Zuordnungen werden nicht nachträglich geändert.

Der Challenge-Editor erhält den eigenen Text, wenn ein anderer Client zwischenzeitlich gespeichert hat. Nach einer verlorenen Bestätigung ergab die Wiederholung weiterhin genau einen Entwurf. Neue und aktuelle Clients übergeben die Bearbeitungsversion. Alte Clients ohne Version können Änderungen weiterhin überschreiben.

Bei 200 % Schriftgröße ließen sich die Vereinsnamen mit identischem Anfang erst nach Aufheben der einzeiligen Kürzung unterscheiden. Lange Werte in der Vereinsansicht dürfen umbrechen. Im Aufgabenformular waren mehrere Auswahllisten zu breit. Die Rückfrage zum Verwerfen war auf Französisch bei eingeblendeter Tastatur abgeschnitten. Sie kann nun gescrollt werden. Der Flutter-Test bei 390 × 844 prüft die Mitgliedskarte, das Aufgabenformular mit simulierter Tastatur in vier Sprachen und die Erreichbarkeit des Rechnungsdownloads in vier Sprachen.

Beim Anlegen eines Blogbeitrags führte ein leeres Feld für die HTTP-Methode zu 405. Auch der nachfolgende Fehler beim Speichern einer Übersetzung ist behoben. RSS und Sitemap aktualisieren sich nach Rücknahme. Marktplatzbanner und Loginbild bleiben bei erneutem Speichern erhalten.

## 14.12.2026 · Runde 21 · Vereinsfinanzen, Organisation, Abos und Administration

- Fördermittel, Jahresvergleich, Spenden und Vorauszahlungen im Web ergänzt. Getrennte Zahlungssummen in Web und Flutter. Zugriffsprüfung für Finanzdaten in der Mitgliederverwaltung präzisiert.
- Ressourcenkonflikte und Ortszeit korrigiert, Aufgaben mit dem Sportjahr verknüpft und Schichtansicht repariert. Dafür ist eine additive Datenbankmigration enthalten.
- Jahrespreis, Gutscheinreservierung, zahlungsabhängige Verlängerung und Outfitansicht überarbeitet.
- Delegierte Rollenänderungen abgesichert, weitere Anträge erreichbar gemacht und Vertragsdaten für reine Leser reduziert. Tests und Grenzen im [Testprotokoll](TEST_RESULTS.md).

## 14.12.2026 · Runde 20 · Konten, Vereinsverwaltung, Finanzen und Marktplatz

**Konten.** Neue Profilfotos und Miniaturen liegen auf dem privaten Datenträger. Die Route prüft bei jedem Abruf die aktuelle Sichtbarkeit. Flutter trennt Bildabrufe zwischen Sitzungen. E-Mail-Änderungen aus einer Berichtigung erfordern den signierten Bestätigungslink. Bei Minderjährigen wird die aktuelle Elternadresse auch beim Bestätigen verglichen.

**Vereinsverwaltung.** Die gefilterte Vereinsliste ist auch nach Wegfall einzelner Einträge ein Array. Befristete Vertretungen berücksichtigen die Zeitzone. Löschschutz bei belegten Vereinsjahren, Bestätigung innerhalb eines offenen Dialogs und Erhalt der Mitgliedsnummer bei Namensänderung korrigiert.

**Finanzen.** Web und Flutter laden ältere Einzugsrechnungen unabhängig von den neuesten 60 Verwaltungszeilen nach. Das Web lässt einen Beleg prüfen und bestätigen. Das Bearbeiten anderer Buchungsfelder erhält die Zuordnung. Belegbuchungen übernehmen die geprüften Zuordnungen zu Konto und Budget.

**Marktplatz.** Gutschein im Warenkorb, Reservierungen bei direktem Bestand, Rückgaben nach Position und Menge, Summen bei Teilgutschriften und Auszahlungsprofil in Web und App korrigiert. Details und Grenzen in [TEST_RESULTS](TEST_RESULTS.md).

## 14.12.2026 · Runde 19 · Vereinsbeiträge, Sportkarte, Sponsoren und Gastzugang

Vereinssuche und Profile respektieren die Sichtbarkeit von Teams. Nach einem Tarifwechsel bleibt der eigene Tarif erkennbar. Manuelles Ersetzen der Mitgliedskarte sperrt frühere Codes sofort. Die anteilige Beitragsberechnung endet vor dem Entzug der Mitgliedschaft. Web und Flutter können eine bereits eingegangene Zahlung zusammen mit der Rechnung buchen.

Private Orte und Routen bleiben beim Planentwurf geschützt. Die Webaufzeichnung endet bei einem GPS-Fehler am letzten akzeptierten Punkt. Korrigiert wurden außerdem die Speicherung der Sponsorenlogos, die Kampagnenansicht und der Zugriff auf Projektdateien. Der Gastweg für einfache Vereinsanträge und kostenlose öffentliche Kurse bestätigt zuerst die E-Mail-Adresse. Flutter blättert im öffentlichen Blog mit dem gewählten Filter weiter.

## 14.12.2026 · Runde 18 · Vereinsanträge, Teams, Benachrichtigungen und Lernstudio

Die Mitgliederliste behält bei einer Bearbeitung die Filter und die Seite. Beim Vereinswechsel werden offene Eingaben und Auswahlen zurückgesetzt. Die neue Sammelaktion ändert ausschließlich den geprüften Mitgliedsstatus und meldet veraltete Auswahlen einzeln. Im Web und in Flutter kann die Verwaltung Qualifikationen anlegen und verlängern. Die Verwaltung prüft das Ende der Gültigkeit einschließlich des letzten Tages.

Benachrichtigungen beachten beim Versand die aktuelle Gerätezuordnung, widerrufene Einstellungen und die Sonntagsruhe. Die Entscheidung über einen Antrag führt im Web zum Verein. Das Teamprofil gibt weniger Kontodaten aus. Wechsel verlangen passende Rechte am Quellteam. Anwesenheit, Regelbetrag und der Rückweg in Flutter wurden korrigiert.

Im Lernstudio wurden Vorschauen, Quizgrenzen, die Anzeige des Prüfstatus und die Einlösung von Gutscheinen nachgeprüft. Ein Gutschein darf keine unvollständige Bestellung über null Euro erzeugen. [Ergebnisse und Einschränkungen](TEST_RESULTS.md).

## 14.12.2026 · Runde 17 · Community, Trainer, Vereine und Mitglieder

Neue Story-Dateien sind zugriffsgeschützt und verschwinden auch aus der geöffneten Ansicht bei Ablauf. Blockierungen beenden Folgebeziehungen. Trainerrechte werden auch beim Kopieren und Veröffentlichen von Plänen geprüft. Die Vereinsansichten geben weniger interne Daten weiter. Das Cockpit unterstützt fünf persönliche Schnellaktionen je Verein. Mitgliederdaten lassen sich vor dem Import neu zuordnen und kontrollieren. Bei Einladungen und Zusammenführungen bleiben zugehörige Daten erhalten. Interessenten sind über mehrere Seiten bearbeitbar. [Belege und Grenzen](TEST_RESULTS.md).

## 14.12.2026 · Runde 16 · Chat, Training, Vereinskommunikation, Veranstaltungen und Mitfahrten

- Vereinskommunikation im Web ergänzt, einschließlich Teamfreigabe, Rücknahme, Lesebestätigung und Umfragen. Korrigiert wurden die Sichtbarkeitsgrenze von 50 Mitteilungen, der Schutz geplanter Veröffentlichungen und die tatsächliche Empfängerzahl beim Newsletter.
- Im Chat verhindern Wiederholungskennungen doppelte Nachrichten nach verlorener Antwort. Die Gruppe überlebt den Austritt der vorletzten Person. Flutter aktualisiert Blockierungen sofort und lässt die Menüs bei geringer Höhe scrollen.
- Trainingstitel, zeitlich versetzte Verfügbarkeit und Zugriff ehemaliger Trainer korrigiert. Warteliste, Übertragung, letzte Plätze und XP unter überlappenden SQLite-Transaktionen geprüft.
- 28 Webfälle neu belegt. Der Gesamtstand umfasst 168 bestandene, 36 teilweise belegte, 285 offene und einen blockierten Fall. Keine neue Migration in dieser Runde.

## 14.12.2026 · Runde 15 · Dateien, Ernährung, Kurse und Elternfreigaben

Teamdateien lassen sich wieder öffnen. Die Webauswahl „Nur Vorstand“ gelangt zum Server. Öffentliche Links können bei gesperrter Zwischenablage von Hand kopiert werden. Ordner und Dateimenüs bleiben bei kleinen Breiten nutzbar. Änderungen an Portionsgrößen korrigieren die Bilanz und die Kameraablehnung lässt den manuellen Weg offen. Neue Kursvideos werden geschützt bereitgestellt. Aufgabenfristen erscheinen in Web und Flutter. Familienfreigaben prüfen die Kontozuordnung, schließen nach Erfolg und beachten Widerruf und Alterswechsel auch in verbundenen Bereichen. Eine rein lesende Bestandsaufnahme zählt lokale Medienverweise. [Ergebnisse und Grenzen](TEST_RESULTS.md).

## 14.12.2026 · Runde 14 · Feed, Support, Finanzen, Mitfahren und Versand

- Neue geschützte Beitragsmedien und temporäre App-Bilder liegen im privaten Speicher. Bearbeitungen übernehmen den richtigen Leserkreis, ein fehlgeschlagener Bildersatz behält das Original. Beitrag, Profil und Vereinsseite verwenden lokalisierte Zähler.
- Supportanfragen und Antworten lassen sich nach verlorener Bestätigung ohne doppelte Einträge wiederholen. Die Empfänger sehen die Antwort auch beim Wechsel zwischen Web und Flutter. Ältere Tickets bleiben aus Benachrichtigungen erreichbar, wenn der Kontozugriff und der Postfachfilter es erlauben. Die zugehörige Migration ergänzt optionale Kennungen und eindeutige Indizes.
- Web und App zeigen Restbeträge je Rechnung und den Paketstatus je Bestellposition. Der Zahlungsdialog lädt die verfügbaren Konten auch beim direkten Einstieg. Eine Teillieferung erlaubt keine pauschale Stornierung mehr.
- Flutter aktualisiert die Ticketdetails und 35 weitere Ansichten mit synchronen Zustandsänderungen. Die Tests für den Shop haben eine eigene lokale Datenbank und simulierte Zahlungsdaten. [Nachweise](TEST_RESULTS.md)

## 14.12.2026 · Runde 13 · Termine, Wettkampf, Sport-Matching, Mitfahrten und Bewerbungen

Web und App nutzen bei Terminen denselben Ablauf für Zusage, Absagegrund, Platzvergabe und Warteliste. Terminabsagen aktualisieren die Teilnahmeansicht, das Benachrichtigungsziel und die Kalenderdatei. Web bietet Abstimmungen sowie den berechtigten Anwesenheitsverlauf. Wettkampfmeldungen bleiben mit dem richtigen Verein, der Lizenz und der Gebühr verbunden. Sport-Matching berücksichtigt den Zeitraum und offene Chatanfragen. Fahrten behalten die Ortszeit, Bewerbungen und Fahrtdetails beachten den jeweiligen Zugriff. Fälle und Grenzen stehen im [Prüfprotokoll](TEST_RESULTS.md).

## 14.12.2026 · Runde 12 · Vereinskalender, Wettkampf, Recruiting und Mitfahrten

- Im Kalender lassen sich Termine und Fristen öffnen. Die Rückkehr vom Termin behält den gewählten Zeitraum. Auf der Tastatur führt Escape zum Eintrag zurück. Korrigiert wurden auch der Umbruch bei großer Schrift und die Anzeige weiterer Einträge.
- In der Flutter-App bleibt der Titel einer Veranstaltung sichtbar, auch ohne Beschreibung. Kalenderdaten enthalten nur eine Zusammenfassung. Die Detailseite wartet auf die bestätigte Antwort und lässt nach einem Fehler einen erneuten Versuch zu.
- Aufstellungen bleiben ihrem Wettbewerb und Spiel zugeordnet. Reine Leserechte liefern in den beiden Aufstellungslisten keine internen Nutzer-IDs.
- Die Bewerberverwaltung begrenzt Benachrichtigungen und Änderungen auf berechtigte Empfänger. Eine neue Notiz nach Abschluss setzt den bestehenden Fristbeginn nicht zurück. Der Rückzug einer inzwischen abgeschlossenen Bewerbung aktualisiert die gefilterte Webliste.
- Mitfahrten berücksichtigen entzogene Mitgliedschaften und gültige Beziehungen zwischen Sorgeberechtigten und Kindern. Nach einem Rückzug werden vorher sichtbare private Angaben ausgeblendet. Verspätete Zusagen nach Abfahrt werden abgewiesen.

Der Stand ist lokal. [Tests und Grenzen](TEST_RESULTS.md)

## 14.12.2026 · Runde 11 · Fehlende Bestätigungen und Vereinsrechte

- Beim Erstellen einer Challenge oder Vereinsaufgabe sowie beim Kommentieren behalten Web und App die Kennung einer unbestätigten Eingabe. Wiederholen liest den aktuellen Datensatz, prüft die Berechtigung erneut und löst die Aktion nur beim ersten Speichern aus.
- Im mobilen Web bleibt der Hinweis samt Schaltfläche oberhalb der Navigation sichtbar. Die Flutter-Ansicht für Challenges zeigt Entwurf und Veröffentlichung als getrennte Aktionen. Lange Auswahltexte und die Datumseingaben passen auf schmale Anzeigen. Nach einem Check-in ist der Fortschritt sichtbar, bei einem unbestätigten Kommentar bleibt das Eingabefeld erreichbar.
- Bei Vereinsaufgaben prüft der Server die aktuellen Zugriffsrechte vor dem Verknüpfen der Dateien erneut. Verliert ein Mitglied den Zugriff, werden die neu vorbereiteten Dateien bei Ablehnung entfernt. Die Oberflächen verwerfen dann den unzulässigen Inhalt auch bei fehlgeschlagener Aktualisierung.
- [Lokale Nachweise](TEST_RESULTS.md) · Zwei weitere Fälle der Webabnahme.

## 14.12.2026 · Runde 10 · Challenges und Auszeichnungen

- Challenges behalten nach Absage den erreichten Stand. Die Bearbeitung prüft den aktuellen Status. Auch eine erste Teilwoche zählt beim Wechsel zum Montag korrekt.
- Web und Flutter zeigen den Abschluss und ermöglichen eine bestätigte Absage. Leere und unzulässige Datumsangaben werden im Web vor dem Speichern gemeldet. Die Diskussion öffnet bei den neuesten Beiträgen, private Einladungsstände bleiben geschützt.
- Auszeichnungen zeigen den Vergabegrund und den damaligen XP-Stand. Flutter lädt weitere Auszeichnungen nach und behält bei einem Fehler die vorhandene Liste. [Nachweise](TEST_RESULTS.md)

## 14.12.2026 · Runde 9 · Vereinsaufgaben in Web und App

- Die Aufgabenerfassung ist im Web in drei Schritte gegliedert. Pflichtfehler führen zum betreffenden Feld. Checklisten, Priorität und Fälligkeit sind in Liste und Kalender nachvollziehbar.
- Web und Flutter schicken den gelesenen Bearbeitungsstand mit. Eine veraltete Änderung kann einen aktuelleren Stand nicht unbemerkt ersetzen. Für den Fortschritt zählt der eigene zuletzt gelesene Status.
- Rechte und Vereinszugehörigkeit werden beim Ändern erneut geprüft. Bei Entzug schließt der App-Editor. Die Ereignisauswahl berücksichtigt die Sichtbarkeit. Die Cockpit-Verweise auf Anträge, Rechnungen und Mitgliederdaten enthalten den Verein und den passenden Reiter.
- Alle zwölf Aufgabenfälle und der gemeinsame Weg Web → Flutter → Web lokal bestanden. [Testprotokoll](TEST_RESULTS.md).

## 14.12.2026 · Runde 8 · Navigation und Vereinsaufgaben

Die Hauptnavigation markiert das gewählte Ziel. Die Anmeldung lädt keine fremden Module mehr auf Vorrat. Die App kehrt zur gewählten Unteransicht zurück. Zehn zusätzliche Sprachgruppen sind im Web in vier Sprachen verfügbar.

Die App erhält ungespeicherte Eingaben bei einem fehlgeschlagenen Speicherversuch. Sie fragt vor dem Verwerfen nach und unterscheidet eine gespeicherte Aufgabe mit fehlendem Anhang von einem fehlgeschlagenen Speichervorgang. Bei einem Vereinswechsel fragt das Web vor dem Verwerfen nach. Eine Datei lässt sich an derselben Aufgabe erneut hochladen. Erledigte Aufgaben zeigen Kommentare und Anhänge auf Wunsch an. Im Webkalender steht der Status neben dem Datum.

Dateivorschauen richten sich nach Aufgabe und aktiver Mitgliedschaft. Nur der Ersteller darf einen Anhang entfernen. Die neue Migration markiert noch verknüpfte Standardanhänge in der Datenbank als aufgabengebunden. Eine entfernte Verknüpfung gibt die Datei nicht für den allgemeinen Dateibereich frei. Der Speicherinhalt wird beim Abhängen nicht automatisch gelöscht. Bereits früher abgetrennte Dateien ohne eindeutige Zuordnung bleiben zur Prüfung offen.

## 14.12.2026 · Runde 7 · Web und Flutter

Der Vereinswechsel behält die gewählte Ansicht und setzt das Formular zurück. Die Teamliste des gewählten Vereins öffnet sich direkt. Das App-Cockpit lädt auch ohne Zugriff auf Automatisierungen. Gespeicherte Filter lassen sich umbenennen. Die Suche öffnet Rechnungen und Dateivorschauen direkt. [Tests und Grenzen](TEST_RESULTS.md).

## 14.12.2026 · Kontoeinstellungen und Modulwechsel, Runde 6

- Gemeinsam genutzte Teilaktualisierung in Web und API. Ein Designwechsel respektiert einen inzwischen erklärten Widerruf.
- Adressfelder mit zugeordneten Beschriftungen und Menüzielen je nach Rolle im Web. Das Fußmenü in der App lässt sich nach einer Fehlermeldung erneut speichern.
- Bestätigte Meldungsoptionen getrennt pro Konto. App-Navigation nach Kontoaktualisierung neu laden. Geschlossene mobile Seitenleiste aus der Tab-Reihenfolge entfernt.
- Acht Belege aktualisiert. Die Webmatrix enthält jetzt 19 bestandene, 67 teilbelegte, 403 offene und einen blockierten Fall. Die 490 ursprünglichen PDF-Referenzwerte blieben erhalten. [Lokale Testläufe](TEST_RESULTS.md).

## 14.12.2026 – Lernraum, Bewertung und Kurskäufe

- Private Notizen in Web und App nur bei gültigem Zugriff zum eigenen Konto laden. Antworten der Kursleitung in Flutter anzeigen und Eingaben bei einem fehlgeschlagenen Speicherversuch erhalten.
- Bewertung mit null Punkten und Link zum Anhang im Web lesbar machen. Beim Überarbeiten in Flutter bestehende Eingaben verwenden. Die zulässigen Punkte anhand des Abgabestands prüfen.
- Beim Stornieren oder Erstatten von Kursbestellungen einen verbleibenden gültigen Kauf berücksichtigen. Neue gemeinsame Browser- und Flutter-Prüfungen mit synthetischen Konten ergänzen die Webabnahme.

## 14.12.2026 – Vierte gemeinsame Modulprüfung, lokal

- Zeitzonen beim Speichern von Trainingsprotokollen und Entwürfen in Web und App berücksichtigt. Im Web zeigt der Austrittsdialog die Ursache einer Sperre direkt an.

- Chatlisten, Filter und Lesestatus in Web und Flutter abgeglichen. Challenges werden je Bereich vor der Paginierung gefiltert. Schutz vor verspäteten Antworten, wiederholten Kommentaren und verlorenen Einladungen ergänzt.
- Web-Sportprofil mit beschrifteter Auswahl, vier Sprachen und Bearbeitungsfunktion ergänzt. Privatsphäre beim Ändern der Erfahrung sowie bei Skills und Suche korrigiert.
- Gemeinsame Prüfung bei Teamaufnahme ergänzt, Vereinsrollen und Eintrittsdatum erhalten. Rechnungszuordnung beim Austritt und Fehlervertrag bei doppelter Zahlungsbuchung korrigiert.
- CSV-Escape-Zeichen für Mitglieder-, Produkt- und SEPA-Rückmeldungsimporte explizit angegeben. Eingebettete Trennzeichen und mehrzeilige Felder geprüft.
- Sechs fehlende Testsammlungen aus einem älteren Arbeitsbaum übernommen und erweitert. SMTP-Testempfänger und Testkontingent isoliert. Drei weitere verbundene Nutzerwege stehen in `tests/Browser/community-bridge.spec.mjs`. [Prüfprotokoll](TEST_RESULTS.md).

## 14.12.2026 – Dritte gemeinsame Prüfung

- Das Web und Flutter schicken bei Wiederholung einer unbestätigten Getränkebuchung dieselbe Kennung. Ein neues Glas nach der Bestätigung zählt erneut. Die App hält Tagesstand, Verlauf und Getränkeliste zusammen und schließt die Rücknahme beim Tageswechsel.
- Eine erneut gesendete, bereits bestätigte Zahlung kann denselben Beleg zurückgeben, auch wenn die Rechnung inzwischen vollständig bezahlt wurde. Geänderte Beträge, Referenzen, Zahlungsarten und unpassende Belege werden abgewiesen. Für diesen Konflikt gibt es Erklärungen auf Deutsch, Englisch, Französisch und Arabisch.
- Die Terminliste im Web, die API und Flutter berücksichtigen mehrtägige Termine bis zu ihrem Ende. Das Kalenderraster und der Tageszähler verwenden lokale Tagesgrenzen. Die zweite Webimplementierung nutzt dieselbe Überlappungsprüfung.
- Das Android-Integrationsszenario kann Anmeldung, Navigation, Trinken, Rücknahme und erneutes Laden mit isolierten Daten prüfen. Details in [Testergebnisse](TEST_RESULTS.md).

## 14.12.2026 – Zweiter Durchlauf über die 19 Modulbereiche

Die 19 Hauptstände und die ausgewählten Ergänzungen aus zehn Gegenprüfungen sind lokal zusammengeführt. Änderungen betreffen unter anderem die Kommentaransicht, die Anmeldung mit Sicherheitscode, die Preisbestätigung im Warenkorb, Mahlzeiten nach einem erneuten Sendeversuch, Helferschichten im Familienkalender, den Vereinswechsel, die Mitgliedskarte, die Jobbörse und die Abo-Verwaltung. Die neue Ernährungs-Migration wurde auf isolierten SQLite-Instanzen getestet. Testumfang und ausstehende Geräteprüfungen sind in [TEST_RESULTS.md](TEST_RESULTS.md) erfasst.

## 14.12.2026 – Gemeinsamer Test der 19 Modulstände

Lokales Änderungspaket auf Basis von `c7b9165e1` zusammengestellt. Unter anderem wurden das Verhalten bei Vereinswechseln, der Zugriff auf Veranstaltungs-Chats und Mitgliedskarten, die Gültigkeit von Kurszugängen, die Bestandsprüfung im Warenkorb sowie der Schutz vor doppelten Teilzahlungen gemeinsam geprüft. Die [Modulübersicht](qa/AIRMIUS_MODULVERBUND.md) und die [Testergebnisse](TEST_RESULTS.md) trennen die lokale Prüfung von der ausstehenden Freigabe.

## 14.12.2026 – Module über die Suche verbinden

Sechs zusätzliche direkte Suchziele für Web und Flutter in Deutsch, Englisch, Französisch und Arabisch. Suchbegriffe wie „Gym Mode“ und „Marktplatz“ führen zu den passenden Bereichen. Zugriffsprüfung für Mitfahrten vereinheitlicht und bisherige mobile Suchziele beibehalten. Gemeinsame [Prüfübersicht](qa/AIRMIUS_MODULVERBUND.md) mit 19 Bereichen ergänzt.

## 13.12.2026 – Airmius Gym Mode

Gym Mode in der Web-Trainingsübersicht und in Flutter ergänzt. Freies Training, letzte eigene Kraftsätze, Übungswechsel, Zusatzsätze, Satzpausen und Abschluss mit lokalem Entwurf und wiederholbarer Übertragung. Beim Übungstausch bleiben bereits dokumentierte Sätze erhalten.

## 13.12.2026 – Trainer-Cockpit T15-02

Trainer-Cockpit in der Sportnavigation, direktes Webfeedback, Filter und Wochenverlauf in Web und App sowie Schnellzugriff zur Planerstellung.

## 13.12.2026 – Kurserstellung

Eigene Seite für neue Kurse, vier Schritte für Entwürfe, Vorschau, lokale Zwischenspeicherung der ersten Eingaben, Drag-and-drop für Lektionen und private Kurskopien mit neu zugeordneten Aufgaben und Quizfragen.

### 13.12.2026 – Web-Lernraum

Nach der Einschreibung stehen Lektion, Medien und Aufgaben im Hauptbereich. Der Kursplan ist einklappbar und auf schmalen Bildschirmen zunächst geschlossen. Vor- und Zurücknavigation überspringt gesperrte Lektionen. Antworten bleiben während eines Lektionswechsels im Arbeitsspeicher. Notizen, Fragen und Bewertungen lassen sich getrennt öffnen.

### 13.12.2026 – Tutor-Studio in der Verwaltung

Plattformrollen mit Verwaltungszugriff erreichen das Tutor-Studio direkt unter „Inhalte“ im Verwaltungsmenü. Die Kursrechte bleiben unverändert.

## 13. Dezember 2026 – Airmius-Befunde an die Entwicklung

- AI Office weist bestätigte Prüfbefunde und gemeldete fehlende Funktionen der passenden Entwicklungsrolle zu. Ein passender freigegebener Dateistand erlaubt automatische Vorschläge. Der Diff wird nach Freigabe lokal übernommen und über das hinterlegte Profil geprüft. [Bedienung](../ai-office/README.md#team-und-freie-aufträge)

## 13. Dezember 2026 – Parallele Aufträge im AI Office

- Unabhängige Aufträge laufen gemeinsam. Für kollidierende lokale Prüfungen zeigt der Verlauf den Wartegrund und startet sie automatisch, sobald ihre Arbeitsmittel frei sind. Die Dauerprüfung reserviert ihre Testressourcen je Phase. [Bedienung](../ai-office/README.md#mehrere-aufträge-gleichzeitig)

## 13. Dezember 2026 – Gemeinsame Live-Ansicht im Prüfbüro

- Die Dauerprüfung zeigt die Browserbilder aller gestarteten Arbeitsplätze in einer gemeinsamen Ansicht. Jede Sitzung kann einzeln geöffnet werden. [Bedienung](../ai-office/README.md#automatische-dauerprüfung)

## 13. Dezember 2026 – Team-Browser in der Airmius-Dauerprüfung

- Nach dem lokalen Web-Build startet die Dauerprüfung bis zu zwölf interaktive Browserprüfungen parallel. Jeder Arbeitsplatz hat eine eigene Live-Ansicht und einen Nachweis im gemeinsamen Prüfauftrag. [Testplan](TEST_PLAN.md#laufende-prüfung-im-ai-office)

## 13. Dezember 2026 – Parallele Webprüfungen im AI Office

- Ein Teamlauf startet bis zu zwölf getrennte Chromium-Sitzungen. Das Büro zeigt pro Arbeitsplatz laufende Schritte, Browserbilder und den letzten Prüfnachweis. [Testplan](TEST_PLAN.md#paralleler-browserlauf-im-ai-office)

## 13. Dezember 2026 – Sichtbare Airmius-Prüfungen im AI Office

- Der Prüfkatalog zeigt alle 490 Fälle der Webabnahme. Sieben Fälle sind mit startbaren Profilen verknüpft.
- Laufende Browserprüfungen zeigen Schritte und Aufnahmen pro Mitarbeiter. Ein sichtbares lokales Chromium-Fenster kann für Einzelprüfungen aktiviert werden.
- Ein gemeinsamer API-Prüflauf deckt 300 Sportler in fünf Vereinen, fünf Trainer und drei getrennte Sponsororganisationen ab. [Testplan](TEST_PLAN.md#rollenübergreifende-qa-wellen)

## 13. Dezember 2026 – Airmius-Dauerprüfung im AI Office

- Das Büro startet wiederkehrende Sportler-, Vereins- und Sponsorprüfungen und legt Folgeaufträge für offene Ergebnisse an.
- Die gemeinsame Funktionsprüfung nutzt den Sportartenkatalog und prüft je Eintrag Vereinsaufnahme, Team, Training und Sponsoring mit getrennten Testkonten. [Testplan](TEST_PLAN.md#laufende-prüfung-im-ai-office)

## 13. Dezember 2026 – Flutter-Analyse

- Unbenutzten Material-Import aus dem lokalen Onboarding-Test entfernt. [Testergebnisse](TEST_RESULTS.md#13-dezember-2026--flutter-analyse-nach-dem-main-push)

## 12. Dezember 2026 – Dashboard und Prüfstand auf main

- Das Dashboard zeigt anstehende Ereignisse in ihrer gespeicherten Zeitzone. Das Vereins-Cockpit bietet den Aufgabenbereich auch in weiteren internen Ansichten an.
- Die Datenschutzeinstellungen laden ihre Übersetzungen beim Öffnen der Seite. Das arabische Startpaket bleibt unter dem Größenlimit.
- Der Navigationstest prüft das Vereinsverzeichnis unter „Entdecken“ und die Zugriffsgrenze für die Teamverwaltung. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--integration-auf-main)

## 12. Dezember 2026 – Flutter-Regressionen repariert

- Die Push-Registrierung behandelt Fehler bei der Anmeldung wieder im vorgesehenen Hintergrundablauf und prüft bei jedem Wiederholungsversuch die gespeicherte Zustimmung.
- Sitzungsformulare, Mitgliederverwaltung, Website-Anfrage und Profilaktionen passen sich an schmale Fenster und große Schrift an. Der Mitgliedseditor gibt seine Controller nach der Schließanimation frei.
- Der Sponsor-Arbeitsbereich zeigt den Prüfstatus und hinterlegte Korrekturhinweise wieder an. Die Vereinsnavigation bietet wieder den Einstieg in das persönliche Sport-Matching.
- Die Widget-Tests öffnen aktuelle Dialoge, Seiten und Auswahlfelder. Die API-Fakes bilden unter anderem Rechnungsaktualisierung, Club-Berechtigungen, Benachrichtigungen und den Upload ins ausgewählte Team ab. [Testergebnisse](TEST_RESULTS.md).

## 12. Dezember 2026 – Webabnahme mit den vorrangigen PDF-Fällen

- Die globale Websuche behandelt Prozentzeichen und Unterstriche als eingegebene Zeichen. Die Rückgabe unpassender Treffer durch ungewollte Platzhaltersuche ist korrigiert.
- Das Webformular für die Vereinsaufnahme kann die allgemeine Anfrage auch bei einem Verein ohne veröffentlichte Mitgliedschaftstypen absenden.
- Das Trainer-Cockpit berücksichtigt den Feedbackverlauf bei offenen Rückmeldungen und in der Wochenübersicht.
- Bei der Beitragsmoderation kann der betroffene Autor von der Entscheidung zum Einspruch wechseln. Die Moderation kann den Einspruch mit Begründung entscheiden. Berechtigte Vereinsverantwortliche können in der Mitgliederverwaltung den Familienzugriff für das betroffene Kind widerrufen.
- Der Überweisungsdialog für Vereinsrechnungen zeigt bei einer bereits verbuchten Teilzahlung den offenen Restbetrag.
- AI Office bietet sechs PDF-bezogene Prüfprofile mit eigenem Prüfumfang an. Die [Webprüfmatrix](qa/airmius-web-pruefmatrix.csv) führt alle Fälle mit Verantwortlichen und aktuellem Nachweis.

## 12. Dezember 2026 – Ehrenamtsauftrag in AI Office und Zugriff fremder Vereine

- Die Live-Planung verarbeitet längere beschreibende Antworten. Offene Projektaufträge können mit aktualisierten Profilen erneut geplant werden. Das Mitgliederprofil prüft Sichtbarkeit und die Ablehnung von Bewerbungen durch Gäste und Mitglieder eines anderen Vereins auf drei Webansichtsgrößen.

## 12. Dezember 2026 – Codex-Verbindung beim Start eines Projektauftrags

- AI Office findet die CLI der installierten Codex-Desktop-App unter Windows. Im Projektauftrag lässt sich die Anmeldung prüfen, während der Entwurf geöffnet bleibt. [Fehlerbehebung](../ai-office/TROUBLESHOOTING.md)

## 12. Dezember 2026 – Freier Auftragstext als Standard in AI Office

- **Neuer Auftrag** öffnet direkt die Projektleitung. Die manuelle Profilwahl steht unter **Einzelprüfung**. Die Projektleitung berücksichtigt namentliche Zuweisungen passend zur Rolle. [Anleitung](../ai-office/README.md#ein-ziel-an-die-projektleitung-geben)

## 12. Dezember 2026 – AI-Office-Projektleitung und Ehrenamt für Mitglieder

- Projektziele an die Projektleitung übergeben. AI Office plant, weist Prüf- und Entwicklungsaufgaben zu und startet die Nachprüfung nach freigegebenen Änderungen. [Anleitung](../ai-office/README.md#ein-ziel-an-die-projektleitung-geben)
- Vereine können bei Jobs und Ehrenamt öffentlich oder nur für aktive Vereinsmitglieder veröffentlichen. Die Zielgruppe gilt für Sichtbarkeit und Interessenbekundung auf Web und API. Die App-Verwaltung kann die Einstellung bearbeiten.

## 12. Dezember 2026 – Ehrenamtsangebot in AI Office prüfen

- Browserprofil für Vereinsveröffentlichung, Sportler- und Gastbewerbung sowie den Eingang im Vereinscockpit ergänzt. AI Office weist das tatsächliche Profil im Auftragsdetail und im Bericht aus. [AI-Office-Anleitung](../ai-office/README.md#mit-airmius-arbeiten)

## 12. Dezember 2026 – AI-Office-Auftragsstart und Canva-Zuständigkeit

- Automatische Zuweisung in AI Office unter Node 24 korrigiert. Beim Canva-Handbuch verantwortet die gewählte Dokumentationskraft den Auftrag. Die Sponsor- und Vereinsprüfung wird im Dialog separat ausgewiesen. [AI-Office-Anleitung](../ai-office/README.md#mit-airmius-arbeiten)

## 12. Dezember 2026 – AI-Office-Team und Entwicklungsfreigaben

- Mitarbeiterverwaltung, dateibezogene Airmius-Entwicklungsaufträge mit Codex und lokaler Diff-Freigabe sowie Canva-Handbuchanbindung ergänzt. Die Canva-Verbindung benötigt eine registrierte App. [AI-Office-Anleitung](../ai-office/README.md#team-und-freie-aufträge), [Prüfprotokoll](../ai-office/TESTING.md#teamverwaltung-entwicklungsauftrag-und-canva--12-dezember-2026)

## 12. Dezember 2026 – Airmius-Rollenaufträge und Canva-Handbuch

- Das lokale Airmius-Repository mit rollenbasierten Prüfprofilen in AI Office verknüpft. Lumen Notes archiviert und den ersten Auftrag für das bestehende Canva-Handbuch eingerichtet. [AI-Office-Anleitung](../ai-office/README.md#mit-airmius-arbeiten)
- In der Liste offener Vereinspartnerschaften erhält jeder Prüflink den Sponsornamen im zugänglichen Linktext. Den Klickweg auf Desktop, Tablet und Smartphone geprüft und auf Seite 47 der Canva-Bedienungsanleitung dokumentiert. [Testnachweis](TEST_RESULTS.md#12-dezember-2026--offene-sponsor-anfragen-und-canva-handbuch), [Canva-Bedienungsanleitung](https://www.canva.com/d/MYZl65sxSvshdTc)

## 12. Dezember 2026 – Eigenständiger Arbeitsbereich für AI Office

- Unter `ai-office/` ein lokales Pixel-Art-Büro mit echten Codex-Ausführungen, einem synthetischen Testprojekt und einem freigabegesteuerten Playwright-Fehlerbehebungsablauf ergänzt. [AI-Office-Changelog](../ai-office/CHANGELOG.md), [Testnachweise](../ai-office/TESTING.md)

## 12. Dezember 2026 – Android-Aufnahmeversuch

- Android-Aufnahme für die Anmeldeseite versucht; Testplugin nicht registriert beziehungsweise Emulator später offline. Keine Aufnahme übernommen. Diagnose und Korrektur der verwendeten lokalen Flutter-Version sind in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--android-bildschirmaufnahme-noch-offen) dokumentiert.

## 12. Dezember 2026 – Android-Anmeldung im Handbuch

- Android-Anmeldung eines synthetischen Sportlerkontos gegen den isolierten Testserver erfolgreich auf dem Emulator geprüft. Canva-Handbuch Seite 44 und Wegweiser ergänzt; Testumfang und offene Punkte in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--android-anmeldung-mit-synthetischem-sportlerkonto).

## 12. Dezember 2026 – Android-Integrationstest für den Start

- Flutter-SDK-Integrationstest für isolierten lokalen Server, optionalen Berechtigungsdialog und Anmeldemaske ergänzt und erfolgreich auf Android-Emulator ausgeführt. Entwicklungsabhängigkeit und Windows-Symlink-Einschränkung sind in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--android-start-und-anmeldemaske) dokumentiert.

## 12. Dezember 2026 – Netzwerkgrenze des Testemulators

- WLAN und mobile Daten des Testemulators für die vorbereitete Android-QA vorübergehend deaktiviert; fehlendes Standardnetz und lokale TCP-Portweiterleitung überprüft. Die HTTP-Verbindung der App und der vollständige Ablauf bleiben offen. [Nachweis](TEST_RESULTS.md#12-dezember-2026--netzwerkgrenze-des-android-testemulators).

## 12. Dezember 2026 – Android-Testumgebung vorbereitet

- Android-Emulator und lokalen isolierten Testserver vorbereitet; separate Debug-App mit lokaler API-Adresse gebaut und installiert. Weitere Netzwerkdienste und vollständige App-Abläufe bleiben vor der Nutzung zu prüfen. [Nachweis](TEST_RESULTS.md#12-dezember-2026--android-testumgebung-vorbereitet).

## 12. Dezember 2026 – Flutter-Rollenangebote mehrsprachig geprüft

- Widget-Test für Annahme und Ablehnung eines Teamrollenangebots auf schmaler Oberfläche in DE, EN, FR und AR mit RTL ergänzt und ausgeführt; Umfang und Grenzen in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--flutter-rollenangebote-in-vier-sprachen).

## 12. Dezember 2026 – Sprachregeln im redaktionellen Leitfaden

- Den [Canva-Leitfaden](https://www.canva.com/d/Yj2YYJFpdWgS3bd) auf Seite 12 um konkrete Prüfpunkte für verständliche Formulierungen, einheitliche Begriffe, DE/EN/FR/AR und RTL ergänzt. Auf Seite 5 den Hinweis präzisiert, dass Einwilligung gegebenenfalls zu prüfen ist. Die Inhalte bleiben ein Entwurf zur Abstimmung.

## 12. Dezember 2026 – Teamrollenangebote überprüft

- Ablehnung eines Teamrollenangebots auf Desktop, Tablet und Smartphone im lokalen Browser getestet und Canva-Seite 42 entsprechend ergänzt. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--teamrollenangebot-im-web-ablehnen).
- Browserprüfung für Angebot und Annahme einer Teamrolle auf Desktop, Tablet und Smartphone mit getrennten synthetischen Konten ergänzt; Details und Grenzen in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--teamrollenangebot-im-web-annehmen).
- Canva-Handbuch auf Seite 42 um eine Smartphoneaufnahme und die geprüfte Klickfolge zum Rollenangebot ergänzt; Wegweiser aktualisiert.
- Bestehende serverseitige Tests für Annahme, Ablehnung, Zugriffsgrenzen und Widerruf von Teamrollenangeboten ausgeführt; Ergebnis und Testgrenzen sind in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--teamrollenangebote-und-berechtigungen) dokumentiert.

## 12. Dezember 2026 – Ablehnung von Nachrichtenanfragen

- Browserprüfung für das Ablehnen einer Nachrichtenanfrage auf Desktop, Tablet und Smartphone ergänzt; Anfrageliste nach Ablehnung und erneutem Laden geprüft. Details und Grenzen stehen in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfrage-im-browser-ablehnen).
- Canva-Handbuch um die Klickfolge zum Ablehnen auf Seite 40 und den entsprechenden Verweis im Wegweiser ergänzt.
- Wegweiser um Teams und Rollen auf Seite 39 ergänzt; auf Seite 37 den inzwischen auch im Web geprüften Ablehnungsablauf mit Verweis auf Seite 40 aktualisiert.

## 12. Dezember 2026 – Nachrichtenanfragen im Handbuch

- Den Webchat-Filter für geöffnete Nachrichtenanfragen und angenommene Chats lokal korrigiert und den ausgewählten Filter zugänglich markiert. Eine bebilderte Anleitung unterscheidet lokal getestete Annahme von serverseitig geprüfter Ablehnung. Benannte Mailtransporte der isolierten Browser-Fixture werden zusätzlich gefälscht. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfragen-und-jugendschutz).
- Die Annahme und Rückkehr zur Chatliste auf Tablet und Smartphone geprüft und eine mobile Testaufnahme im Handbuch ergänzt. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfrage-auf-tablet-und-smartphone).

## 12. Dezember 2026 – Chat-Bildausfall und Anleitung

- Das Webchat zeigt bei fehlgeschlagenen Avatar-Bildquellen Initialen. Eine getestete, bebilderte Direktchat-Anleitung wurde in Canva ergänzt; die Abbildung kennzeichnet den lokalen Fallback. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--avatar-fallback-und-chat-handbuch).
- Den Austausch und Avatar-Fallback auf Tablet und Smartphone nachgeprüft und eine gesonderte Smartphone-Seite mit synthetischer Testaufnahme ergänzt. [Testumfang](TEST_RESULTS.md#12-dezember-2026--direktchat-auf-tablet-und-smartphone).

## 12. Dezember 2026 – Chat-Kontaktauswahl

- E-Mail-Adressen aus der Web-Teilnehmerauswahl entfernt und die Serverantwort auf ID und Namen begrenzt. Ein isolierter Regressionstest prüft die Datenminimierung; ein Browserlauf prüfte den Nachrichtenaustausch zwischen synthetischen Kontakten. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--direktchat-und-kontakt-datenminimierung).

## 12. Dezember 2026 – Lernkurs-Anleitung

- Die Canva-Bedienungsanleitung um eine bebilderte Klickfolge für einen kostenlos belegbaren Kurs ergänzt. Kurs und Lektion wurden über eine ausdrücklich isolierte Browser-QA-Fixture angelegt und im Desktop-Web getestet. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--kostenlosen-lernkurs-im-web-nutzen).
- Den Test wiederholbar gemacht und auf Tablet und Smartphone erweitert; den geprüften Umfang und den Seitenverweis in Canva ergänzt. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--lernkurs-auf-drei-bildschirmgrößen).

## 12. Dezember 2026 – Rückmeldung zu Privatsphäre-Einstellungen

- Das Webformular zeigt nach dem Speichern der Privatsphäre-Einstellungen eine eigene Erfolgs- oder Fehlermeldung statt der im Privatsphäre-Reiter unsichtbaren Adressmeldung. Texte für DE, EN, FR und AR ergänzt. Die Canva-Anleitung enthält eine neue Testaufnahme. [Testumfang und offene Prüfungen](TEST_RESULTS.md#12-dezember-2026--privatsphäre-einstellungen-im-web).
- Erfolgs- und Validierungsfehlerfall im Desktop-Web in vier Sprachen geprüft und den lokalen Stand auf der Testaufnahme gekennzeichnet. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--sprach--und-fehlerprüfung-der-privatsphäre-rückmeldung).

## 12. Dezember 2026 – Privatsphäre-Hinweis in der Bedienungsanleitung

- Den Hinweis zu privaten Profilen in der Canva-Anleitung präzisiert und die Webantwort für Profilinhaber und fremde Personen mit einem Regressionstest geprüft. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--privates-webprofil-und-handbuchhinweis).
- Auf Seite 30 die schmale Schrift durch Inter ersetzt und die beiden Überschriften hervorgehoben; die Darstellung anschließend im Canva-Editor kontrolliert.

## 12. Dezember 2026 – Vereinsfreigabe für Sponsoring

- Neue Benachrichtigungen zu Sponsorenpartnerschaften verweisen lokal auf eine vereinsbezogene Ansicht mit Annahme oder Ablehnung; alte Links führen zur Übersicht offener Anfragen. Ein Link in der Vereinsübersicht erschließt dieselbe Liste für berechtigte Personen. Liste, Ansicht und Entscheidung prüfen das Sponsoren-Bearbeitungsrecht und den Vereinskontext serverseitig. [Testumfang und offene Punkte](TEST_RESULTS.md#12-dezember-2026--alte-sponsoring-links-und-vereinsübersicht).

## 12. Dezember 2026 – Canva-Anleitung und Markenleitfäden

- Das [Corporate Design Manual](https://canva.link/t3a03cy9d3ryzjm) unterscheidet den grün-marinefarbenen Gestaltungsvorschlag von den bestehenden Web- und App-Themes. Original-Logos, ausgewählte Kontrastwerte und offene Validierungen sind dokumentiert.
- Den [redaktionellen Leitfaden mit Moodboard](https://www.canva.com/d/9fWfKYcLJwTpjuH) um Hinweise zu Zielgruppen, Jugendschutz und den Sprachen DE, EN, FR und AR ergänzt. Alternative Farben und Schriften sind gekennzeichnet; das Bild-Moodboard weist auf die Prüfung von Bildrechten und Freigaben hin. Ausgewählte Seiten wurden gestalterisch an das vorgeschlagene Airmius-Grün angepasst und in Canva visuell kontrolliert.
- In der neuen [Bedienungsanleitung](https://www.canva.com/d/4lbgKfltiUA5HBg) Original-Wortmarken ergänzt und schematische Darstellungen gekennzeichnet. Die öffentliche Sponsorensuche wurde lokal geprüft; ergänzende echte Testaufnahmen zeigen die Suche, die Anmeldung und die Vereinsverwaltung. Der Umfang der [Sponsorensuche-Prüfung](TEST_RESULTS.md#12-dezember-2026--öffentliche-sponsorensuche-für-die-bedienungsanleitung) ist begrenzt; eine vollständige Rollen- und Funktionsanleitung steht noch aus.
- Die Bedienungsanleitung um eine als Server-Test gekennzeichnete Seite zu Sponsoring-Rechten und offenen Anfragen ergänzt. Grundlage sind [isolierte Feature-Tests](TEST_RESULTS.md#12-dezember-2026--sponsoring-anfragen-und-organisationskontexte), keine vollständige Prüfung der Benutzeroberfläche.
- Die lokal getesteten Schritte zur Vereinsentscheidung und eine beschriftete Testaufnahme mit synthetischen Daten in der Bedienungsanleitung ergänzt. Die neue Freigabeansicht ist im lokalen Arbeitsstand; weitere Gerätegrößen und Flutter sind noch offen. [Testnachweis](TEST_RESULTS.md#12-dezember-2026--neue-sponsoring-benachrichtigung-und-ablehnung).

## 12. Dezember 2026 – Corporate Design Manual

- Das neue [Canva-Manual](https://canva.link/t3a03cy9d3ryzjm) um Original-Logos, Gestaltungsrichtlinien, eine echte Android-App-Aufnahme und einen begrenzten Logo-Sichtprüfungsbefund ergänzt. Offene Prüfungen sind als solche gekennzeichnet. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--logo-sichtprüfung-für-das-design-manual).

## 12. Dezember 2026 – Playwright-Checkout repariert

- Der Playwright-Job verwendet den Standard-Checkout und entfernt den GitHub-HTTP-Header direkt danach. Dadurch bleibt die Runner-Anmeldung auf den Checkout beschränkt und die frühe Submodule-Bereinigung blockiert den Job nicht. [CI-Workflow](../.github/workflows/airmius-mvp-ci.yml).

## 12. Dezember 2026 – UI/UX-Audit und Browserprüfungen in CI

- Die Cookie-Schaltfläche auf Authentifizierungsseiten oben platziert. Passwort-Link und Cookie-Einstellungen bleiben erreichbar. Die Zurück-Schaltflächen haben übersetzte Beschriftungen für Assistenztechnik und folgen der Leserichtung.
- Beim Sprachwechsel einen vorhandenen `locale`-Parameter auf die neue Auswahl gesetzt. Weitere URL-Parameter bleiben erhalten. [Audit und Testergebnisse](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).
- Den [MVP-Workflow](../.github/workflows/airmius-mvp-ci.yml) um den Chromium-Job mit eigener SQLite-Instanz, isoliertem Web-Build und Playwright-Bericht ergänzt.

## 12. Dezember 2026 – Wiederholbare Browsersteuerung

- `npm run test:browser` für Playwright-Smokes gegen die isolierte Airmius-Instanz eingerichtet. Der Lauf prüft Gastumleitung, Anmeldung und Mitgliederverwaltung in Chromium und erzeugt einen lokalen HTML-Bericht mit Screenshots. [Testplan](TEST_PLAN.md#playwright-browserlauf).

## 12. Dezember 2026 – Isolierte Airmius-Browser-Testumgebung

- Eine lokale Laravel-Instanz mit eigener SQLite-Datenbank, eigenem Speicher und synthetischen Konten für Sportler, Trainer, Vereine, Sponsoren und eine Testfamilie eingerichtet. [Testplan](TEST_PLAN.md#lokale-airmius-instanz-für-browsertests), [Testkonten](TEST_ACCOUNTS.md#lokale-browser-qa-konten).

## 12. Dezember 2026 – Lokales Playwright-Setup

- Playwright als npm-Entwicklungsabhängigkeit aufgenommen. Die Windows-Einrichtung mit projektlokalem Chromium und den Ablauf für spätere isolierte Airmius-Browsertests im [Testplan](TEST_PLAN.md#playwright-unter-windows) dokumentiert.

## 12. Dezember 2026 – Projektgedächtnis

- Arbeitsregeln in [AGENTS.md](../AGENTS.md) verankert. Einstieg, Architektur, Datenmodell, Rollen, Funktions- und UI-Pfade in [Projektübersicht](PROJECT_OVERVIEW.md), [Architektur](ARCHITECTURE.md), [Funktionen](FEATURES.md) und [UI/UX](UI_UX_GUIDELINES.md) dokumentiert.
- Die Free-/Premium-Prüfreihenfolge in den zentralen [Testplan](TEST_PLAN.md) übernommen. Den [früheren Einzelplan](Airmius_Testplan_Free_Premium.md) als historische Quelle mit einem Hinweis auf die aktuellen Matrixquellen wiederhergestellt.
- Die Rollenmatrix- und Event-Vertragsabweichungen in [bekannten Fehlern](KNOWN_BUGS.md) erfasst. Offene Abnahmen und nächste Prüfungen sind im [Backlog](BACKLOG.md) nachvollziehbar.
- Die aktuellen 198 Frontend- und 15 gezielt ausgewählten PHP-Tests sowie die Prüfgrenzen in [TEST_RESULTS.md](TEST_RESULTS.md) erfasst.
- Die automatische Übernahme der Airmius-Arbeitsregeln in einem neuen lokalen Codex-Chat geprüft. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--projektgedächtnis-im-neuen-codex-chat).
- Dauerhafte Arbeitsregeln zu DSGVO, Kinder- und Jugendschutz, Rollenperspektiven und Sportarten ergänzt. Die dazugehörigen Prüffälle stehen im [Testplan](TEST_PLAN.md#regression-rund-um-die-änderung). [Arbeitsanweisungen](../AGENTS.md#datenschutz-jugendschutz-und-sportpraxis).

## 6.–12. Dezember 2026 – Git-Verlauf als Ausgangspunkt

Diese Auswahl beschreibt Repository-Änderungen. Sie enthält keine Angaben über veröffentlichte Releases.

| Datum | Referenz | Änderung |
| --- | --- | --- |
| 12.12.2026 | `fd3aa1548` | Web-Build-Artefakte, bereits vorgefundene Dashboard- und PHPUnit-Änderungen sowie Web-QA-Bericht eingecheckt. |
| 07.12.2026 | `c177627f1` | Eigentümer können eigene SportMatching-Angebote im Web bearbeiten und löschen. |
| 07.12.2026 | `9582db0fa` | Web-Teilnahmeansichten für E-Learning mit Änderungen an Kursübersicht, Kursdetail und Aufgabenabgabe. |
| 07.12.2026 | `0149e7b69`, `2b24334af` | Web-Angleichung in SportMatching und Challenges sowie in der Angebotserstellung. |
| 07.12.2026 | `76f523b12`, `67f43dc72`, `2459a6598` | Web-Sportkarte mit aktualisierter Routengeometrie und Streckenberechnung beim Verschieben von Punkten sowie korrigierten Aktionsübersetzungen. |
| 06.12.2026 | `8a183cb7f`, `bef011953` | Lokale Zusammenstellung aerober Laufpläne und Verarbeitung wartender KI-Trainingspläne mit persistierenden Workern. |

Bei wesentlichen Folgeänderungen unter dem jeweiligen Datum die konkrete Auswirkung, den Beleg und gegebenenfalls die zugehörigen Fach- oder Testdokumente ergänzen.

## 12. Dezember 2026 – Ergänzung zur lokalen Vereinsprüfung

Die lokale Detailansicht für Sponsoring-Anfragen zeigt zusätzlich Verlängerungsfrist, Kündigungsfrist und Vertragsversion. Die Datumsreihenfolge bleibt auch in der arabischen RTL-Ansicht korrekt; Prüfumfang und offene Punkte stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Interaktionsprinzipien im Design Manual

Das neue Canva-Corporate-Design-Manual wurde auf 27 Seiten erweitert: Seite 27 beschreibt Orientierung, Rückmeldungen, Bedienbarkeit und Vertrauen für Web und App als Gestaltungsvorschlag. Die Agenda verweist auf die zusätzliche Seite. Seite und Agenda wurden in Canva visuell angesehen; die gespeicherten Texte und die Seitenzahl wurden anschließend über Canva erneut gelesen. Dies ist keine Prüfung der tatsächlichen Umsetzung oder Barrierefreiheit der Anwendung.

## 12. Dezember 2026 – Oberflächenzustände im Design Manual

Seite 28 ergänzt Gestaltungsvorschläge für Laden, leere Ansichten, Fehler und Erfolg; die Agenda wurde angepasst. Die Seite wurde in Canva visuell kontrolliert und anschließend samt Text und Seite 28 über die Canva-Abfrage wiedergefunden. Die Canva-Metadaten zeigten unmittelbar danach noch 27 Seiten, obwohl die Seitenabfrage und der Editor Seite 28 bestätigten. Eine Prüfung der Anwendung selbst ist daraus nicht abzuleiten.

## 12. Dezember 2026 – Formularbeispiel im Design Manual

Auf Seite 19 des Canva-Corporate-Design-Manuals wurde die allgemeine Beispielmeldung durch einen konkreten Hinweis zum Passwortfeld ersetzt und größer dargestellt. Für die Textfarbe #A12F2F auf Weiß ergibt die Kontrastberechnung 7,09:1. Die Folie wurde visuell kontrolliert und der gespeicherte Text erneut über Canva gelesen. Die Prüfung betrifft nur dieses Beispiel, keine produktive Formularimplementierung.

## 12. Dezember 2026 – Moodboard und Tonalität

Im Canva-Leitfaden wurde die Bildseite neutral als „Sportliche Bildsprache“ bezeichnet; Herkunft und Authentizität der Beispielbilder werden damit nicht behauptet. Die Hinweise auf Entwurfsstatus und Rechteprüfung bleiben bestehen. Die Tonalitätsseite enthält ein konkretes Beispiel für eine verständliche Handlungsaufforderung. Beide Seiten wurden visuell geprüft und die gespeicherten Texte erneut aus Canva gelesen.

## 12. Dezember 2026 – Eventfilter in der Bedienungsanleitung

Die Canva-Bedienungsanleitung um eine bebilderte Seite zum Wechsel zwischen Kalender und Liste sowie zum Anwenden und Zurücksetzen des Eventtyps ergänzt. Der lokale Test und seine Grenzen stehen in TEST_RESULTS.md; die Eventerstellung ist nicht als geprüft dargestellt.

## 12. Dezember 2026 – Eventerstellung und Teilnahme

Die Canva-Bedienungsanleitung enthält auf Seite 19 den lokal getesteten Ablauf zur Erstellung eines teaminternen Events und zur Zusage. Die Eventdetailseite zeigt die fünf Teilnahmezustände und den Teilnehmerstatus nun in DE, EN, FR und AR statt teilweise roher oder fester deutscher Werte. Die noch vorhandenen fremdsprachigen Lücken und der begrenzte Prüfumfang stehen in KNOWN_BUGS.md und TEST_RESULTS.md.

## 12. Dezember 2026 – Eventdetails: Sprachkorrektur

Zeitraum-Verbindung, Eventstatus, Sichtbarkeit, Teilnahmeüberschriften und einzelne Teilnehmerstatistiken in der Webdetailansicht für DE, EN, FR und AR ergänzt. Der verbleibende Übersetzungsbefund UI-05 bleibt offen; Umfang und Grenzen des Nachtests stehen in TEST_RESULTS.md. Keine Veröffentlichung.

## 12. Dezember 2026 – Regressionstest für Eventsprachen

Ein Playwright-Test prüft die fünf Teilnahmezustände und den Hinweis zur unbegrenzten Teilnehmerzahl in DE, EN, FR und AR auf drei Bildschirmgrößen. Ergebnis und Grenzen stehen in TEST_RESULTS.md; die bekannten übrigen Übersetzungslücken bleiben offen.

## 12. Dezember 2026 – Trainer-Cockpit in der Bedienungsanleitung

Die Canva-Bedienungsanleitung enthält eine neue Seite mit synthetischer Testaufnahme und geprüfter Navigation zu Teams, Planung und Feedback. Die Prüfung umfasst die sichtbaren Übersichten und Leerzustände; weitere Traineraktionen bleiben offen. Nachweis in TEST_RESULTS.md.

## 12. Dezember 2026 – Anwesenheit in der Bedienungsanleitung

Die Canva-Bedienungsanleitung zeigt den lokal mit synthetischen Konten geprüften Ablauf zum Speichern der Trainingsanwesenheit. Die Prüfung einschließlich Neuladen und Grenzen ist in TEST_RESULTS.md dokumentiert.

## 12. Dezember 2026 – Trainingsabschluss in der Bedienungsanleitung

Die Canva-Bedienungsanleitung wurde um den lokal geprüften Ablauf zum Trainingsabschluss mit synthetischer Testaufnahme ergänzt. Zeit- und Anwesenheitsvoraussetzungen wurden beobachtet; ein möglicher Widerspruch des Kopfstatus ist als UI-06 dokumentiert.

## 12. Dezember 2026 – Abschlussstatus der Eventdetailseite

Die Webdetailansicht kennzeichnet lokal abgeschlossene Trainings auch im Kopf. Bestehende Event- und Abschlussdaten bleiben unverändert. Browser- und Backendtests sowie offene Prüfungen sind in TEST_RESULTS.md dokumentiert.

## 12. Dezember 2026 – Rollenwegweiser in der Bedienungsanleitung

Die Canva-Bedienungsanleitung enthält auf Seite 24 einen Rollenwegweiser; das Titelblatt verweist darauf. Die angegebenen Seiten wurden einzeln mit dem zum Änderungszeitpunkt gespeicherten Canva-Inhalt abgeglichen. Der Wegweiser ist bei späteren Einfügungen oder Umstellungen auf aktuelle Seitenzahlen zu überprüfen. Er ist keine Aussage, dass alle Funktionen und Rollen vollständig dokumentiert oder geprüft sind.

## 12. Dezember 2026 – Trainingsplan in der Bedienungsanleitung

Die Canva-Bedienungsanleitung zeigt auf Seite 25 einen lokal getesteten Weg zum Anlegen eines Trainingsplanentwurfs mit Testteam und erster Einheit. Der Rollenwegweiser verweist darauf. Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Trainingsplanfreigabe im Handbuch

Die Canva-Bedienungsanleitung erläutert auf Seite 26 die lokal geprüfte Freigabe eines Trainingsplans und seine Anzeige im zugeordneten Sportlerkonto. Der Rollenwegweiser verweist auf die Seiten 25–26. Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Logo-Regeln im Corporate Design Manual präzisiert

Auf Seite 5 des neuen Canva-Corporate-Design-Manuals verweist die Regel zu Schutzraum und Mindestgröße auf den Vorschlag auf Seite 7 und kennzeichnet endgültige Werte als offen. Die gespeicherten Texte beider Seiten und das Layout auf Seite 5 wurden geprüft. Die ursprünglichen Canva-Unterlagen und Original-Logodateien bleiben erhalten.

## 12. Dezember 2026 – Redaktionelle Beispiele für Rollen und Meldungen

Der neue Canva-Leitfaden enthält auf Seite 10 beispielhafte Formulierungen für Sportler, Trainer, Vereine, Sponsoren und Tester und auf Seite 11 Beispiele für Erfolg, Fehler, Leerzustand und Feldhinweis. Beide Seiten wurden visuell im Editor sowie anhand des gespeicherten Canva-Inhalts geprüft. Die Formulierungen sind Vorschläge; Anwendung und Übersetzungen wurden dadurch nicht geändert oder getestet.

## 12. Dezember 2026 – Trainingsdokumentation in der Anleitung

Die Canva-Bedienungsanleitung zeigt auf Seite 27 einen lokal geprüften Sportlerablauf zur Dokumentation einer freigegebenen Planeinheit. Der Rollenwegweiser verweist darauf. Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Datenschutztests für Trainingslogs

Bestehende API- und Webtests für synthetische private Trainingslogs wurden gezielt ausgeführt. Ergebnisse und Grenzen stehen in TEST_RESULTS.md; es wurden keine Anwendungscodeänderungen vorgenommen.

## 12. Dezember 2026 – Trainerbenachrichtigung in der Anleitung

Seite 27 der Canva-Bedienungsanleitung weist bei der Trainingsdokumentation zusätzlich darauf hin, die Trainerbenachrichtigung zu prüfen. Das Formular hatte diesen Schalter im vorangegangenen lokalen Sportlertest standardmäßig aktiviert; dort wurde er für den synthetischen Test deaktiviert. Die aktualisierte Seite wurde visuell geprüft. Ein zusätzlicher Browserzugriff des Trainerkontos auf genau diesen Testeintrag wurde in diesem Durchlauf nicht abgeschlossen; die automatisierten Datenschutztest-Ergebnisse bleiben davon unberührt.

## 12. Dezember 2026 – Lesbarkeit des Rollenwegweisers

Seite 24 der Canva-Bedienungsanleitung erhielt für beide Spalten die im Dokument bereits vorhandene Schrift Open Sauce; Rollen und Überschriften wurden fett hervorgehoben. Die Anordnung und die vorhandenen Seitenverweise wurden im Editor visuell geprüft. Canva zeigte während der Bearbeitung vorübergehend eine zusätzliche Seitenminiatur, während die gespeicherte Designabfrage weiterhin 27 Seiten meldete; Seitenbestand vor weiteren Änderungen erneut prüfen.

## 12. Dezember 2026 – Seitenbestand und Trainingswegweiser

Die Canva-Bedienungsanleitung enthielt bei erneuter Abfrage 29 Seiten. Neben Seite 27 behandeln die zwischenzeitlich vorhandenen Seiten 28 und 29 Sichtbarkeit und Feedback zu Trainingsberichten. Der Rollenwegweiser auf Seite 24 verweist nun auf Seiten 27–29; Darstellung und Seiteninhalt wurden abgeglichen. Die weitergehenden Prüfnachweise der zwischenzeitlich ergänzten Seiten wurden in diesem Durchlauf nicht selbst ausgeführt.

## 12. Dezember 2026 – Integrationstest für Trainingsfeedback

Zwei bestehende Integrationstests für Trainingsberichte, Sichtbarkeit und Feedback liefen erfolgreich in isolierter SQLite-Speicherumgebung. Die konkreten Prüfungen und nicht abgedeckte Oberflächen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Browserprüfung Trainingsfeedback

Ein neuer gezielter Playwright-Test prüft lokal das Speichern eines für Trainer sichtbaren Trainingsberichts und den anschließenden Feedbackaustausch zwischen getrennten synthetischen Sitzungen. Desktop-Ergebnis, Voraussetzungen und Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Feedback-Browsertest unabhängig vom Handbuchplan

Der gezielte Playwright-Test legt seinen synthetischen Teamplan selbst an und wurde erneut erfolgreich auf Desktop ausgeführt. Voraussetzungen und Grenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Sichtbarkeit für mobile Trainingsberichte

Im responsiven Webformular sind Sichtbarkeit und Trainerbenachrichtigung jetzt auch auf schmalen Bildschirmen erreichbar. Die bisherigen Voreinstellungen bleiben unverändert. Isolierter Build und Browser-Nachtests für Smartphone, Tablet und Desktop stehen in TEST_RESULTS.md; UI-07 dokumentiert den Befund und die offenen Prüfungen. Kein Deployment.

## 12. Dezember 2026 – Live-Status auf der Sichtbarkeitsseite

Seite 28 der Canva-Bedienungsanleitung kennzeichnet die Smartphone-Korrektur von UI-07 als lokal und noch nicht live. Die Seite wurde im Editor visuell kontrolliert. Der Hinweis muss nach einem später ausdrücklich genehmigten Deployment und dessen Prüfung anhand des tatsächlichen Live-Standes aktualisiert werden.

## 12. Dezember 2026 – Navigationsweg zum Trainingsfeedback

Seite 29 der Canva-Bedienungsanleitung nennt für Trainer den Weg Training → Logs → Details. Der ergänzte Desktop-Browsertest und seine Grenzen stehen in TEST_RESULTS.md; das Canva-Layout wurde visuell geprüft.

## 12. Dezember 2026 – Feedbackweg für Smartphone und Tablet geprüft

Der bestehende Feedback-Browsertest prüft nun den in der Anleitung genannten „Details“-Link ausdrücklich und bestand auf Smartphone- und Tabletgröße. Einzelheiten und Grenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Feedbackaufnahme im Handbuch

Seite 29 der Canva-Bedienungsanleitung zeigt jetzt den Feedbackbereich eines synthetischen Trainerkontos statt einer allgemeinen Berichtansicht. Die Aufnahme wurde in der isolierten Browser-QA-Instanz erstellt und im Canva-Layout visuell kontrolliert. Der zugehörige Desktop-Testlauf ist in TEST_RESULTS.md dokumentiert.

## 12. Dezember 2026 – Profilseite im Rollenwegweiser

Die inzwischen vorhandene Seite 30 der Canva-Bedienungsanleitung behandelt Profilbearbeitung und Profilsichtbarkeit. Seite 24 verweist unter „Für alle“ nun darauf. Der gespeicherte Text beider Seiten und das Layout des Wegweisers wurden abgeglichen. Die weitergehenden Profil- und Privatsphärefunktionen wurden in diesem Durchlauf nicht erneut getestet.


## 13. Dezember 2026 – KI-Team im Projektauftrag

Unter **Neuer Auftrag → Ganzes KI-Team einsetzen** plant jede aktive Fachkraft mit eigenen Anweisungen und bis zu acht dauerhaft gespeicherten Merksätzen. Die Projektleitung erhält Vorschläge und Prüfstatus. Für Entwicklung gelten weiterhin Quellfreigabe, Diff-Prüfung und lokale Übernahme.


## 13. Dezember 2026 – Autonome Auswertung und Prüferfahrung

Unter **Aufträge & Tests → Automatische Dauerprüfung → Autonomes KI-Team einschalten** beginnt die tägliche Prüfung bei bisher ausgeschalteter Automatik sofort, sonst zum nächsten Termin. AI Office muss laufen. Das Team wiederholt offene Zusatzprofile, wertet Prüfstatus aus und wählt weitere lokale Tests. Die Projektleitung priorisiert die Vorschläge. **KI-Team pausieren** stoppt weitere KI-Aufrufe der Dauerprüfung. Lokale Prüfungen laufen weiter.


## 13. Dezember 2026 – Automatische Reparatur mit Nachprüfung

Unter **Aufträge & Tests → Automatische Dauerprüfung → Automatische Fehlerbehebung** zeigt das Büro die erlaubten Dateien je Profil. **Quellübermittlung und lokale Reparaturen erlauben** aktiviert die Bearbeitung bestehender und neuer bestätigter Fehler mit offener Dateiauswahl. Die Testrolle wiederholt das Profil vor der Korrektur. Bei Erfolg endet der Auftrag ohne Änderung. Bei erneut bestätigtem Fehler erstellt die Entwicklung einen lokalen Patch. Nach der Übernahme prüft die Testrolle erneut. Bei Fehlschlag nimmt das Büro den Patch zurück, sofern der Arbeitsstand noch übereinstimmt.


## 13. Dezember 2026 – Fortlaufende Praxisrunden

Unter **Aufträge & Tests → Automatische Dauerprüfung → Fortlaufende Praxisrunden starten** wechseln sieben Runden zwischen Vereinsbeitritt, Training, Sponsoring, Ehrenamt, Beiträgen, Familie und Bedienung. Nach Build und Team-Browsern kommen offene Fachprüfungen zuerst. Die tägliche Gesamtprüfung behält ihren Termin. **Weitere Praxisrunden pausieren** lässt den aktiven Lauf enden. Bei laufendem Büro startet die nächste Runde nach etwa einer Minute, nach Blockierung oder Abbruch nach fünf Minuten. Not-Aus pausiert den Betrieb.


## 13. Dezember 2026 – Eigene Testfälle und zusätzliche Praxisteams

Die Projektleitung stellt für Praxisrunden zwei bis fünf zusätzliche Paare aus Sportlern und Vereinsleitungen zusammen. Die Personen behalten ihre Anweisungen und ihr Gedächtnis. In jedem Lauf arbeiten sie mit neuen synthetischen Konten, getrennten Sitzungen, Vereinen und Teams. Bis zu 22 Arbeitsplätze laufen parallel. Die KI wertet bis zu drei Fachbeiträge gleichzeitig aus. Danach erhält die Projektleitung die Ergebnisse. Unter **Aufträge & Tests → Automatische Dauerprüfung → Erkundung** stehen die entdeckten Kombinationen aus Rolle, Seite und Bildschirmbreite. **Eigene Testfälle** im Auftrag zeigt die konkreten Nachweise. Die Erkundung folgt sichtbaren internen Links und prüft Darstellung, zugängliche Namen und Reiter. Die KI kann für eine spätere Runde eine Prüfung der Hauptüberschrift, Linknamen oder Bildalternativen einplanen. Die Zähler beziehen sich nur auf erkundete Ziele. Die 490 fachlichen Katalogfälle behalten ihre eigenen Nachweise.


## 13.12.2026 · Training und AI Office

Trainingsentwürfe und gespeicherte Einheiten übertragen die Ortszeit als UTC. Zukünftige oder gleichzeitige Einträge verdrängen neue aktuelle Einheiten im Trainer-Cockpit nicht mehr. Nach einem Serverneustart nimmt das Office unterbrochene Aufträge mit derselben ID wieder auf. Ein laufender Einzeltest beginnt erneut. Team und Projektleitung behalten abgeschlossene Prüfungen. Die automatische Reparatur wiederholt vor einem neuen Entwurf die Ausgangsprüfung. Liegt bereits ein Patch vor, prüft das Office den Dateistand und setzt die Nachprüfung ohne erneuten Codex-Aufruf fort. Not-Aus, archivierte Projekte und widerrufene Reparaturfreigaben bleiben gesperrt. Abgebrochene Aufträge starten nicht erneut. Einmalige Quellfreigaben müssen vor einem erneuten Versand bestätigt werden.


## 13.12.2026 · Laufende Aufgabenverteilung

Unter **Aufträge & Tests → Automatische Dauerprüfung** aktiviert „Fortlaufende Praxisrunden starten“ die Aufgabenverteilung. Die aktive Projektleitung prüft alle zwei Sekunden, wer passende lokale Testprofile übernehmen kann. Bis zu zwei Zusatzaufträge laufen neben der Runde. Die Vergabe berücksichtigt Rollen, frühere Befunde, reservierte Personen, laufende Prüfungen und gemeinsame Arbeitsmittel. Sichtbar sind die Projektleitung, der zuletzt abgerufene Prüfzeitpunkt und laufende Zusatzaufträge. Die Pause unterbindet neue Zusatzaufträge und lässt begonnene Arbeit auslaufen.


## 13.12.2026 · Entwicklung, Nachtest und Aufgabenverteilung

Die Projektleitung reserviert den Checkout nur während der tatsächlichen Prüfphasen. Eine wartende automatische Reparatur erhält zwischen diesen Phasen exklusiven Zugriff. Salvatore verteilt nach erfolgreicher Teamrunde weitere Seiten an freie Browserrollen, einschließlich zusätzlicher Sportler und Vereine, in Gruppen bis zwölf Personen mit getrennten Konten. Pro Person und Runde gibt es höchstens einen solchen Zusatzauftrag. Laufende Prüfungen, belegte Ressourcen, Not-Aus und Pausen haben Vorrang. Offene Entwicklungsaufträge werden nach Rolle und Auslastung verteilt.

Luna kann bestätigte namenlose Schaltflächen in der Bildnavigation von /login lokal korrigieren. Die Regel für AuthVisualSlider.vue sendet keine Quellen. Frühere wegen ungültigem Vorschlag blockierte Fälle dieses Typs werden erneut geprüft. Bei ungültigem Antwortformat anderer automatischer Reparaturen ist nach erneuter Freigabeprüfung ein zweiter Modellaufruf möglich. Bei leerem Entwurf bleibt die Begründung sichtbar. Für Flutter-Teamrollen übernimmt die Sportler-QA den Nachtest. Im Auftragsdetail stehen Übernahme, Rücknahme oder Abschluss ohne Änderung getrennt vom Tokenverbrauch.


## 13.12.2026 · Zusatzaufträge während der Entwicklung

Bei laufenden Praxisrunden vergibt die Projektleitung auch während eines automatischen Codex-Entwurfs lokale Prüfaufträge. Ist der Web-Build des Browserprofils erfolgreich, können freie Rollen parallel weitere Seiten erkunden. Die zugewiesene Entwicklung und der zuständige Tester bleiben reserviert. Die Übernahme wartet auf laufende Lesezugriffe. Der Nachtest prüft den neuen Stand, bevor weitere Änderungen zugelassen werden.


## 13.12.2026 · Verbesserungen nach bestandenen Tests

Unter **Aufträge & Tests → Automatische Dauerprüfung → Verbesserungen nach bestandenen Prüfungen** ist eine separate Freigabe verfügbar. Bei laufenden Praxisrunden und aktiver Fehlerbehebung vergibt die Projektleitung auch nach bestandenen Fachprüfungen einen Verbesserungsauftrag. Web, App und Backend wechseln sich ab. Ein Teamvorschlag kann die Prüfung ergänzen. Die bisherige Fehlerbehebung behält Vorrang. Eine andere Rolle prüft denselben Ablauf vor und nach der Änderung. Das Ergebnis, der Diff und eine mögliche Rücknahme stehen im Auftrag. Ohne klaren Nutzen bleibt der Code unverändert. Die Arbeit läuft weiter, solange der Server läuft und der Betrieb freigegeben ist.


## 13.12.2026 · Anmeldung, Teamrollen und Sponsoring

Die Anmeldung verknüpft Hinweise zu E-Mail und Passwort mit den Formularfeldern für Screenreader. Die Flutter-Ansicht liest das Ablaufdatum eines Rollenangebots einmal ein und kann nicht lesbare Werte unverändert anzeigen. Die Liste offener Sponsoring-Anfragen lädt nur die für Liste und Sponsorzuordnung benötigten Felder. Die Detailansicht und Zugriffsprüfungen bleiben erhalten.

## 13.12.2026 · Entwicklungsfortschritt im AI Office

Neue Registerkarte mit Tages-, Sieben- und Dreißigtagebilanz, Gesamtverlauf, Teamstatus, Rücknahmen, Bildvergleich, Diff und Testbericht. Die Projektleitung erkennt laufende Tests ohne lokale Übernahme nach zwei Stunden und vergibt unter den bestehenden Freigaben begrenzte Zusatzaufträge. Die Serveränderung erfordert einen Neustart.

### 13.12.2026 – Öffentliche Testdaten

ClubsTeamsUsersSeeder, FeedChatSeeder und MarketplaceDemoSeeder laufen nur in local und testing. Bestehende Einträge bleiben zunächst unverändert. Nach freigegebenem Deployment zeigt php artisan airmius:hide-public-test-data Kandidaten an. Vor der Anwendung Ziel, Eigentümer, Buchungen, Teilnehmer und ursprüngliche Werte prüfen und sichern. Nur ausdrücklich freigegebene Schlüssel einzeln mit --apply=Tabelle/ID angeben. Bei abweichenden Treffern wird die gesamte Auswahl abgelehnt. Vereine werden ausgelistet, Artikel und Produkte auf Entwurf gesetzt, Termine privat geschaltet. Die direkte Änderung versendet keine Nachrichten. Bei Terminen ohne Team vorab die Bearbeitbarkeit klären, da der EventController für private Termine ein Team verlangt. Anschließend Listen, Suche, Detailseiten und Sitemap nach Cacheablauf anonym nachprüfen. Rücknahme anhand der gesicherten Einzelwerte.
### 13.12.2026 – Eingeloggte Suche und sichtbare Bedienelemente

Die globale Suche berücksichtigt jetzt Sportarten in Vereins- und Teamdatensätzen und löst die Synonyme Fußball, Fussball und Soccer auf. Der Marketplace-Button „Entdecken“ erhält auf mobilen Promo-Karten einen kontrastreichen grünen Hintergrund. Die Cookie-Einstellungs-Schaltfläche sitzt auf kleinen Bildschirmen mit größerem Abstand über der unteren Navigation.
### 13.12.2026 – Freigegebene Profildaten bei Jobbewerbungen

Die Recruiting-Pipeline zeigt bei einer Bewerbung jetzt die vom Bewerber ausdrücklich freigegebenen Sportarten und Erfahrungsstufen an. Ohne gesetzte Profilfreigabe bleibt die Anzeige verborgen. Die bestehende serverseitige Prüfung und Einwilligung bleiben maßgeblich.
### 13.12.2026 – Benachrichtigung bei neuer Jobbewerbung

Bei einer neuen Bewerbung erhalten der Vereinsinhaber und die Vereinsadministratoren jetzt eine ungelesene Airmius-Benachrichtigung mit direktem Link zur Recruiting-Pipeline. Der Bewerbungsvorgang versendet dafür keine E-Mail. Die Empfänger bleiben auf den betroffenen Verein begrenzt.
### 13.12.2026 – Challenge-Kommentarzähler

Nach dem erfolgreichen Absenden eines Challenge-Kommentars wird der sichtbare Kommentarzähler sofort im lokalen Challenge-Zustand erhöht. Eine Seitenaktualisierung ist dafür nicht mehr erforderlich.
### 16.12.2026 – Jobs und Ehrenamt im Bereich „Entdecken"

Die authentifizierte Sidebar öffnet Jobs und Ehrenamtsangebote jetzt über die geschützte Route `/auth/jobs` mit ihrem jeweiligen Filter. Dadurch landen angemeldete Nutzer nicht mehr zunächst auf der Gast-Route.

Angemeldete Nutzer sehen in der Sidebar unter „Entdecken“ jetzt getrennte Links für professionelle Jobs und Ehrenamtsangebote. Beide Links öffnen das bestehende Verzeichnis bereits mit dem passenden Filter; die Navigation bleibt bei direkter URL-Nutzung korrekt markiert. Übersetzungen für Deutsch, Englisch, Französisch und Arabisch wurden ergänzt.

## 17.12.2026
- Öffentliche Challenges: Ersteller können ihre Challenge weiterhin bearbeiten und eine abgebrochene Challenge löschen; geschlossene Challenges bleiben nicht bearbeitbar.

## 2026-12-18 – Bankabgleich 2.0 (Web & Mobile)
- **Bank-Parser ([BankCsvMapper.php](app/Services/BankCsvMapper.php)):** Unterstützung für **CAMT.053 (XML)** und **MT940 (STA)** zusätzlich zu CSV; Windows-1252/ISO-8859-1 → UTF-8-Konvertierung, robuste Trennzeichen-Erkennung bei Bank-Metadaten-Kopfzeilen sowie gespeicherte CSV-Spaltenprofile pro Vereinskonto (`club_money_accounts.csv_mapping`).
- **Abgleich-Service & APIs ([ClubMembershipBankReconciliationService.php](app/Services/ClubMembershipBankReconciliationService.php), [ClubMembershipController.php](app/Http/Controllers/ClubMembershipController.php), [Api/V1/ClubController.php](app/Http/Controllers/Api/V1/ClubController.php)):**
  - Negative Umsätze (Ausgaben & SEPA-Rücklastschriften) werden importiert statt übersprungen.
  - Neue Endpunkte (Web & Mobile API v1): Massen-Bestätigung (`bulk-confirm`), manuelle 1:1 & 1:n Sammel-/Teil-/Überzahlungs-Zuordnung (`allocate`, inkl. Restbetrag als Spende/Einnahme), direkte Finanzbuchung (`finance-entry`), SEPA-Rücklastschrift (`chargeback`), Ignorieren (`ignore`) und revisionssicheres Storno/Entkoppeln mit Pflichtgrund & Geschäftsjahr-Sperre (`reverse`).
  - Optionale Direktverbuchung eindeutiger 100%-Treffer beim Import (`auto_book_exact`).
- **Web-UI ([ClubMembershipPaymentsPanel.vue](resources/js/Components/ClubMemberships/ClubMembershipPaymentsPanel.vue), [Index.vue](resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue)):** KPI-Leiste, Suche, Verwendungszweck immer sichtbar, DSGVO-IBAN-Maskierung mit Admin-Toggle, Massen-Bestätigung sowie Modals für Sammel-Zuordnung, Finanzbuchung, Rücklastschrift und Storno.
- **Flutter Mobile ([club_membership_management_screen.dart](mobile/airmius_mobile/lib/screens/club_membership_management_screen.dart)):** Dateiauswahl um `.xml/.sta/.mt940` erweitert und API-Aktionen für Bulk-Confirm, Allocate, Finance-Entry, Chargeback, Ignore und Reverse ergänzt.

## 2026-12-18 – Bankabgleich 2.1 (Profi-Ausbau ohne Open Banking)
- **Matching-Intelligenz ([ClubMembershipBankReconciliationService.php](app/Services/ClubMembershipBankReconciliationService.php)):** Fehlertolerantes Rechnungsnummer-Matching (ignoriert Leerzeichen/Bindestriche), Mitgliedsnummer-Matching (`club_user.member_number`), Familien-/Erziehungsberechtigten-Matching (`guardian_child_relationships`), automatische Spenden-Erkennung (`Spende`/`Donation`/`Schenkung`), lernende Zuordnungsregeln (`club_bank_reconciliation_rules`) sowie SEPA-Sammler-Auflösung (`sepa_batches`).
- **Buchhaltung & Belege:** Steuersphäre (`ideell`, `zweckbetrieb`, `wirtschaftlich`, `vermoegensverwaltung`) + Regel-Speicherung bei Finanzbuchungen, Kontoauszugs-Endsaldo (`statement_balance`) aus CAMT.053 & MT940 in der Import-Vorschau sowie druckfertige Zuwendungsbestätigung/Spendenquittung (`donation-receipt`).
- **Web & Mobile:** 1-Klick „Als Spende buchen“, Spendenquittung-Link, Steuersphäre & „Regel merken“ in [ClubMembershipPaymentsPanel.vue](resources/js/Components/ClubMemberships/ClubMembershipPaymentsPanel.vue); Salden-Anzeige in [Index.vue](resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue); Mobile-Action-Sheet & Massen-Bestätigung in [club_membership_management_screen.dart](mobile/airmius_mobile/lib/screens/club_membership_management_screen.dart).

- 2026-12-18: Budgets: Ausgabenplanung der Unterbudgets (Summe inkl. Geschwister) darf das übergeordnete Budget nicht überschreiten. Das übergeordnete Budget darf nicht unter die Summe seiner Unterbudgets sinken (ClubBudgetController, Regressionstest in ClubBudgetHierarchyTest). Tests nicht ausgeführt: PHP-mbstring fehlt lokal.

- 2026-12-18: Budgets: Löschen-Endpunkt (DELETE /api/v1/clubs/{club}/budgets/{budget}) mit Berechtigungs-, Unterbudget- und Referenzprüfung ergänzt; UI auf /club-memberships?tab=budgets um Löschen-Button, Anzeige des übergeordneten Budgets, verbleibendes verteilbares Restbudget im Modal und Notizen-Feld erweitert.

## 19.12.2026 · Kalender, Events und Anwesenheit (Verein, Trainer, Sportler)

- **Vereinskalender-Zeitfenster (`ClubTaskController::metaPayload`):** Optionale Abfrageparameter `calendar_from` und `calendar_to` ergänzt, Limit bei explizitem Zeitfenster auf 2000 angehoben und `meta.calendar_window` (`from`, `to`, `has_more`) ergänzt.
- **Check-in-Nebenläufigkeit (`Api\V1\EventController::checkIn`):** `Event`-Datensatz wird innerhalb der Transaktion vor dem Token per `lockForUpdate()` gesperrt und `status !== 'cancelled'` sowie `qr_check_in_enabled` erneut geprüft.
- **Team-Planungsnavigation (`TeamController::show`):** Lesende Trainer/Verantwortliche mit `TRAINER_COCKPIT_VIEW` oder `EVENTS_MANAGE` erhalten bei internem Teamzugriff ebenfalls den Planungszugang (`$canViewPlanning`).
- **Serien- und Kalender-Feed-Export (`EventCompetitivenessController`, `routes/api.php`):** Einzeltermin-Export um `?scope=series` (gesamte sichtbare Terminserie in einer `.ics`-Datei) sowie neuen Endpunkt `GET /api/v1/events/calendar.ics` für sichtbare Kalenderfeeds erweitert; Regressionstest in `EventCalendarExportTest` ergänzt.
