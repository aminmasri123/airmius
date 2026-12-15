# Modul 12 – Teams und Trainer

## 15.12.2026 · Runde 39 · Zusätzliche Prüfungen

Die Trainerentscheidung im Web wurde bei einer Person mit gleichzeitigem Sponsorantrag getrennt geprüft. Die allgemeine Aktivierung vor Genehmigung bleibt eine offene Produktentscheidung. [Nachweis](admin-lists-r39.md).

## 15.12.2026 · Runde 34 · Teamdialog und Vereinsablauf

[Dialog und Kader](responsive-clubs-r34.md) sind mit großer Schrift geprüft. [Vereins- und Sportartenabläufe](worktree-review-r34.md) ergänzen den Test mit Sponsoring.

## 15.12.2026 · Runde 33 · Nachprüfung

Die [Teamauswahl](team-choices-followup.md) lädt kompakte Seiten. Für 50 Namen wurden lokal sechs SQL-Abfragen gemessen. Die Hauptliste behält alle berechtigten Kaderdetails.

## 15.12.2026 · Runde 32 · Team 51

Die [neue Messung](session-and-team-followup.md) deckt zwei Seiten mit identischen Teamnamen und 300 Spielern ab. Seitennavigation und Zurückweg wurden im Flutter-Test bei 320 Pixeln geprüft. Die Teamübersicht enthält keine feste Anzeigegrenze von 50 Teams mehr.

## 15.12.2026 · Runde 28 · Trainerantrag und Rollenentzug

Der [Test mit zwei Teams](trainer-authorization-followup.md) prüft Konto, Verein und Teamzuständigkeit getrennt. Nach einem Entzug bleibt ein früherer Autor von internen Entwürfen ausgeschlossen. Bei einer abgewiesenen Vorlage meldet die App keinen Speichererfolg. Das Leserecht eines Spielers an freigegebenen Plänen bleibt bestehen. Für die allgemeine Trainerrolle gilt weiter die vorläufige Aktivierung während der Antragsprüfung. Die Abnahmeregel für T15-01 weicht davon ab.

## 15.12.2026 · Runde 27 · Trainerwechsel

Nach Entzug der Zuständigkeit bekommt ein früherer Feedbackautor keine neuen Antworten mehr. Ein Teamzugriff allein erlaubt weder vertrauliche Gesundheitsdaten noch Trainerfeedback. [Prüfung der Trainingsberichte](training-privacy-handoff.md) mit zwei Vereinen und gleichnamigen Mannschaften. Der getrennte Exportversuch und die Frage der vorläufigen Trainerrolle sind weiterhin offen.

## 15.12.2026 · Runde 24 · T36-11 · Teamliste und Suche

**Teilbeleg.** Lokaler Arbeitsbaum unter Windows, PHP 8.4.27, PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer und ausschließlich synthetische Daten. Die App ruft `GET /api/v1/teams` standardmäßig mit `per_page=50` auf. Die operative Warnschwelle in `config/airmius_monitoring.php` liegt bei mehr als 100 SQL-Abfragen pro Request.

**Messung vor und nach der Korrektur.** Eine lokale Zusatzmessung erfasste mit dem Laravel-Abfrageprotokoll ausschließlich die jeweilige HTTP-Anfrage. Ein Verein, 15 Teams mit je 20 Sportlern, der Besitzer zusätzlich im ersten Team und 220 vereinsfremde Konten. Der Besitzer erhielt bei Seitengröße 10 in fünf Durchgängen immer zehn und fünf unterschiedliche Teams ohne Lücke. Die SQL-Zahlen beim Mitglied beziehen sich auf das letzte Teammitglied der Liste als Betrachter.

| Aufruf | SQL vorher | SQL nachher |
| --- | ---: | ---: |
| Besitzer, 15 Teams in einer Antwort | 279 | 29 |
| Mitglied, 15 Teams in einer Antwort | 4.975 | 48 |
| Besitzer, Seiten 1 und 2 mit je höchstens 10 Teams | 189 und 101 | 29 und 29 |

Die API berechnete denselben Verein samt Mitgliedsrechten und Tarifgrenzen für jedes Team neu. Jetzt gilt die Wiederverwendung nur während der Serialisierung der Antwort. Mitgliedschaft, Rollen und aktive Delegationen bleiben nach Konto und Verein getrennt. Für jede Berechtigung gilt weiterhin der konkrete Vereins-, Abteilungs- oder Teamschlüssel. Die Rollenangebote werden für die aktuelle Seite gesammelt. Wer Rollen nicht verwalten darf, erhält nur die eigenen Angebote.

**Regression.** `tests/Feature/TeamListPerformanceTest.php` prüft 300 Sportler in 15 Kadern, hier ohne zusätzlichen Besitzer im Kader und ohne fremde Konten. Bei Seitengröße 50 ergaben sich 29 Abfragen beim Besitzer und 47 beim Mitglied. Nach 35 zusätzlichen leeren Teams blieben es 47. Die Tests vergleichen alle Kader-IDs, die vollständigen Inhalte beider Teilseiten und die Gesamtantwort. Im selben PHP-Prozess wechselten die Konten. Die Nachprüfung mit zwei Vereinen umfasste eigene und fremde Rollenangebote, Entzug einer Teamrolle, Wechsel vom Trainer zum Spieler und Ablauf einer Abteilungsdelegation. Die neu geladenen Rechte entsprachen jeweils dem aktuellen Stand. Ein doppeltes Anlegen des bereits automatisch zugeordneten Besitzers im ersten Testentwurf wurde entfernt.

**Weitere Messungen.** In fünf lokalen Nachläufen mit 300 Sportlern und den zusätzlichen Konten lieferte die Websuche den letzten Sportler bei jeweils 13 Abfragen in 44–90 ms. Die Web-Teamliste enthielt 301 Vereinsmitglieder und 15 vollständige Teams bei 94 Abfragen, rund 211.000 Byte serialisierten Inertia-Props und 417–525 ms. Die separate Budgetprüfung in `InertiaPayloadBudgetTest` gilt für einen Teilnehmer mit 220 Außenstehenden. Hier blieben die Props mit rund 9.900 Byte unter 35.000 Byte. Dieses Budget ist kein festgelegter Grenzwert für den vollständigen 301-Personen-Kader.

**Nachläufe.** `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result --no-coverage` mit folgenden Testklassen. Beide Läufe meldeten nur die schon bekannten PHP-Startwarnungen zu zwei veralteten Session-INI-Optionen.

- 69 Tests und 1.243 Assertions bestanden mit `TeamListPerformanceTest`, `MobileReadPerformanceTest`, `ClubProfileSplitPermissionsTest`, `TeamWorkspaceBoundaryTest`, `TeamIndexApiTest`, `TeamRoleOfferTest`, `ClubPermissionsTest`, `ClubPermissionDelegationTest` und `ClubRoleDefinitionTest`. Die Chatliste benötigte bei einer und acht Unterhaltungen 18 bzw. 17 Abfragen. Das persönliche Profil mit einem Verein sank von 70 auf 46 Abfragen.
- 30 Tests und 467 Assertions bestanden mit `InertiaPayloadBudgetTest`, `RequestPerformanceTelemetryTest`, `GlobalSearchTest`, `ApiPaginationContractTest`, `CommunityCommentPaginationTest` und drei gezielten Einzeltests. `MobileBackofficeParityTest::test_assignment_lookup_searches_all_users_clubs_and_plans_and_is_paginated` fand das gesuchte Konto hinter 251 weiteren Konten. `ClubMembershipImportFlowTest::test_import_rejects_all_invalid_rows_and_reports_beyond_the_old_hundred_row_cutoff` meldete alle 105 gültigen und 105 fehlerhaften Zeilen. `DatabaseQueryPlanAuditTest::test_repository_contract_compiles_every_bounded_query_without_exposing_database_material` prüfte 25 Abfrageverträge im Repository-Modus.

**Offen.** Kein Timeout im lokalen Lauf. Die Stichproben messen den Laravel-Testprozess mit Abfrageprotokoll. Kein Nachweis für physisches Scrollen, Geräte- und Netzlatenz, gleichzeitige Last, produktionsgleiche Ausführungspläne oder alle Kernaktionen. Die p95-Ziele von 1.000 ms für den Server und 500 ms für die Datenbank aus `docs/OPERATIONS_MONITORING_RUNBOOK.md` erfordern eigene Beobachtungen. Die Werte hängen auch von der Zahl verschiedener Vereine auf einer Seite ab. Keine produktiven Daten, externen Dienste oder Änderungen am Datenbankschema.

## 14.12.2026 · Runde 18 · Teams und Gruppen

**Prüfstand.** Lokaler Arbeitsbaum, isolierte SQLite unter `tmp/qa15-nutrition`, Laravel auf `127.0.0.1:44913` und separater Vite-Build. Je Ablauf neue synthetische Vereine A und B mit Starter sowie C mit Free, getrennte Sitzungen für Leitung und Mitglied. Edge auf Deutsch bei 1440 × 900, 768 × 1024 und 390 × 844. Externe Browseranfragen und WebSockets gesperrt. Kein realer Versand, keine externen Zahlungen. Die unten stehenden Ergebnisse ergänzen den älteren Abschnitt „Abdeckung der Prüfmatrix“.

| Fall | Ablauf und Ergebnis |
| --- | --- |
| T23-01 | Leitung öffnete B, erstellte im Dialog ein Tennisteam und prüfte Verein, Name und Sport über die API. Einfaches Mitglied hatte keine Erstellen-Schaltfläche. |
| T23-02 | Name im Web geändert, Logo und Titelbild als synthetische PNGs über beide Dateiauswahlen gespeichert und im zweiten Konto angezeigt. Das Mitglied sieht keine Uploadaktionen. Fremdes Team A liefert 404. Im Kader liefert die API nur ID, Name, Teamrolle und Profilbild. Das Webprofil enthält keine Mitglieds-E-Mail. Es gibt keine öffentlich freigegebene Teamprofilroute, daher Prüfung mit Vereinsmitglied und vereinsfremdem Konto. |
| T23-03 | In B nur verfügbare Personen auswählbar, das Mitglied aus A fehlte. Spieler zugeordnet, danach aus der Auswahlliste entfernt und einmal im Kader. |
| T23-04 | Beitritt als Vereinsmitglied im Teamprofil beantragt, Antrag im zweiten Konto abgelehnt, im ersten erneut beantragt und durch die Leitung angenommen. Genau eine Spielerzuordnung, keine erneute Anfrage im offenen oder aufgenommenen Zustand. |
| T23-05 | Wechsel Spieler zu Trainer blieb bis zur Annahme ein Angebot. Im zweiten Konto angenommen, nach Neuladen Trainer im Zielteam. Mitgliederverwaltung dort erlaubt, in anderem Team desselben Vereins gesperrt, fremder Verein 404. Formulare folgen jetzt der Mitgliederberechtigung. |
| T23-06 | Neues Zielteam im Web. Über die lokal angemeldeten Browserkonten API-Antrag, Ablehnung, zweiter Antrag, Freigabe und Kaderabgleich im Web. Fremde Quelle und Wiederholung 422, Selbstentscheidung des Spielers 403. PHP prüfte Verlauf und Benachrichtigung, veraltete Quelle, verfrühte Freigabe und den wirksamen Tag. Ein Zieltrainer ohne Entfernungsrecht im Quellteam konnte zuvor selbst administrativ umbuchen (201), nun 403. Vor dem Stichtag bleibt der Antrag offen und muss am oder nach diesem Tag genehmigt werden. Keine automatische Terminierung. |
| T23-07 | Teammitglied im Web mit Bestätigungswort entfernt. Im Mitgliedskonto vorher Zugriff auf Teamchat, Dateiliste samt Datei-ID und privates Teamtraining, danach jeweils 404. Verein mit Teamlink blieb erreichbar. Getestet wurden Dateimetadaten und ein Training ohne separate Einladung. Ein individueller Teilnehmerzugriff auf frühere Termine ist ein eigener Zugriffsgrund. |
| T23-08 | Leitungsprofil mit vier Einzelterminen über die Anwesenheits-API abgeglichen. Anwesend, abwesend, verspätet und eine nicht abgeschlossene Einheit. Gesamt und 90 Tage 2/3 (66,7 %), 30 Tage 1/2 (50 %), sieben Tage 1/1 (100 %). Der neue Zeitraumfilter wirkt auf die gemeinsamen Web-/API-Berechnungen. Einfache Mitgliedschaft genügte früher für alle Einzelwerte anderer Teams. Jetzt 403 ohne weitergehende Berechtigung. PHP prüft eigene Trainerrolle, fremdes Team, erteilte Leserechte und ausdrückliches Verbot. |
| T23-09 | Festregel über 3,50 Euro angelegt und zweimal einzeln über das Formular gebucht. Eine Forderung als bar bezahlt markiert, die zweite storniert. Mitglied sah die eigenen Zustände, beide Statusänderungen lieferten dort 403. Leerer manueller Betrag wurde zuvor als Null interpretiert und mit 422 abgewiesen. Jetzt gilt der Regelbetrag. PHP prüft echte Null, wiederholte Zahlbestätigung mit genau einem Kassenposten und gesperrtes direktes Storno nach Zahlung. |
| T23-10 | Löschdialog an Team B zunächst abgebrochen, kein DELETE. Bestätigungswort eingegeben und bestätigt, Löschung wegen Abhängigkeiten abgewiesen. Beide Teams mit Kader, je fünf Terminen und Dateieintrag unverändert. Neue gemeinsame Sperre für Termine, Wettbewerbe, Trainingspläne, Dateien, Ordner, Inventar, Gebühren und offene Transfers. PHP belegt eine einzelne Datei und separat Trainings als Sperrgründe. Kein erfolgreiches physisches Löschen durchgeführt. |
| T23-11 | Im Flutter-Widgettest bei 390 × 1800 aus der vereinsgebundenen Liste den Kader geöffnet, Profil gewählt, Kader erneut geöffnet und mit einem Zurück in derselben Liste gelandet. Zwei Umwege über Verwaltung und Einstellungen aus den Details in eine neue globale Liste entfernt. Kein Gerätetest sämtlicher Zielseiten. |

**Nachweise und Grenzen.** `tests/Browser/team-workspace-live.spec.mjs`, Playwright mit `-c tmp/qa15-nutrition/team.config.cjs` und Fixture `seed-teams` in Teilläufen. Sieben Szenarien in je drei Breiten bestanden. Den letzten Umbau der Beschriftungen und die Sperre gegen mehrfaches Absenden einer laufenden Buchung nochmals am Desktop geprüft. Die Tests erwarteten zunächst für Chat und Dateien 403. Das System meldete für beide nach zuvor erfolgreichem Zugriff 404. Die Tests prüfen jetzt ausdrücklich diese Antwort. Der Löschdialog zeigte zunächst einen Rohschlüssel. Die Sprachdateien sind jetzt über `resources/lang` für de, en, fr und ar eingebunden. Der isolierte Schlussbuild ließ die sachfremde Mitgliederseite nach einem zwischenzeitlichen Vue-Fehler dort aus.

PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer und `--do-not-cache-result --no-coverage`. Alle 17 Dateien `tests/Feature/*Team*Test.php` und `tests/Feature/EventAttendanceFinalizationTest.php` zusammen 103 Tests und 1.262 Assertions bestanden, darunter neun neue Tests in `TeamWorkspaceBoundaryTest.php`. Zwei veraltete PHP-Session-INI-Optionen meldeten Startwarnungen. Flutter zentral ausgeführt, `team_workspace_scope_test.dart` und `team_role_offers_test.dart` als Teil des bestandenen Sammellaufs, zusätzlich `widget_test.dart --plain-name "team detail"` 5/5. Keine physische App-Sitzung, keine konkurrierende Datenbanklast und keine vollständige Browserprüfung in weiteren Sprachen. Keine produktiven Daten, kein Deployment und kein Push.

## 14.12.2026 · Runde 17 · Trainer-Cockpit, Planung und Betreuung

**Prüfstand.** Lokaler Arbeitsbaum, isoliertes Laravel mit SQLite unter `127.0.0.1:44916`. Pro Ablauf fünf neue synthetische Konten in zwei Vereinen und drei Teams für Fußball und Laufen. Zwei bis vier getrennte Anmeldungen je Test. Nur lokale Anfragen, kein Versand. Edge mit deutscher Oberfläche und UTC bei 1440 × 900, 768 × 1024 und 390 × 844 Pixeln. Vier verbundene Abläufe in getrennten Läufen über `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/training.config.cjs tests/Browser/trainer-cockpit-live.spec.mjs`, jeweils mit `--grep` für T15-02, T15-03, T15-07 oder T15-08. Alle zwölf Kombinationen bestanden einschließlich Prüfung auf Seitenüberbreite an den dokumentierten Ansichten. Die Spezifikation verwendet `seed-trainer-cockpit`. Die lokale Konfiguration liegt außerhalb des auszuliefernden Codes.

| Fall | Beleg und Grenzen |
| --- | --- |
| T15-01 | **Fachlich offen.** Anders als in der Prüfmatrix gewährt `RoleApplicationTest::test_athlete_gets_immediate_trainer_access_while_application_is_pending` ausdrücklich die Trainerrolle während des offenen Antrags. Ablehnung entzieht nur die durch den Antrag aktivierte Rolle. Web- und API-Vertrag in PHP geprüft, unverändert gelassen. Keine neue Anmeldung nach Freigabe im Browser. |
| T15-02 | Im Cockpit 95 Minuten gesamt, 37 im ersten Team, 58 im zweiten. Personenfilter wechselt beim Teamwechsel korrekt zurück. Im ersten Team 58 Minuten über 30 Tage und 21 in der früheren Kalenderwoche. Fremdes Team und unpassende Person per API jeweils 403. Die 30-Tage-Ansicht bezeichnet die Einheiten nicht mehr als „diese Woche“. |
| T15-03 | Wochenplan mit Team, Vorgabe „Ballkontrolle + Sprints“, Standardzeitraum und Zielvorgaben im Webassistenten angelegt. Entwurf für den Sportler unsichtbar und per API 404. Kein eigenes Freitextziel eingegeben. |
| T15-04 | Einheit im Web kopiert, ungesetzten Termin der Kopie geprüft, im Editor Dauer auf 31 Minuten geändert. Nach Neuladen blieben Original und Kopie mit 60 und 31 Minuten erhalten. Keine Umordnung per Drag-and-drop geprüft. |
| T15-05 | Freigabe im Web. Sportler sieht nach Neuladen beide Einheiten schreibgeschützt mit denselben IDs und Werten. Fremder Trainer erhält 404. |
| T15-06 | Einheit im Web kopiert. Über die API Vorlage und neuen privaten Entwurf mit Folgedaten erstellt, beide Dauern erhalten, keine Termine, Mannschaft oder Zuweisungen übernommen. Original bleibt veröffentlicht. Zusätzlicher PHP-Test sperrt die Webkopie einer Teamvorlage für fremde Trainer und Spieler mit Trainerrechten in einem anderen Team. |
| T15-07 | Übergabe per API an fremden Trainer und Spieler jeweils 422. Zweiter Trainer desselben Teams erhält Schreibzugriff und die interne Notiz, das ursprüngliche Erstellerkonto bleibt erhalten. Kopieraktion im Web sichtbar. Sportler sieht weder Schreibrecht noch Notiz. Die Übergabedaten begrenzen das Schreibrecht im geprüften Code nicht automatisch. Eine zeitliche Befristung bleibt fachlich zu klären. |
| T15-08 | Eigene Übung per API angelegt und umbenannt, im Web erfolglos und erfolgreich gesucht, per Formular dem Plan zugeordnet. Nach API-Löschung fehlt sie in der Bibliothek, Name und Quellreferenz der übernommenen Einheit bleiben im freigegebenen Plan erhalten. |
| T15-09 | Teamsitzung per API von 24 auf 32 Minuten und Revision 2 geändert, einzelne Person im Team zugewiesen, Termin von 9 auf 10 Uhr verschoben. Protokoll referenziert Plan und Einheit. Im Web stehen 32 Minuten Soll und 29 Minuten Ist. Kein nachträglicher Teilnehmerwechsel. Fremde Sitzungen sind per PHP weder neu verknüpfbar noch über vorhandene Planreferenzen lesbar. |
| T15-10 | Sportler markiert Kopie per API als verpasst. Cockpit zählt null Minuten und null Einheiten. Separates absolviertes Protokoll aus der offenen Liste im Web geöffnet und beantwortet. Sportler sieht die Antwort, der Eintrag verschwindet aus der offenen Liste. |
| T15-11 | Privates 101-Minuten-Protokoll fehlt in Summen und Detailansicht, direkter API-Aufruf liefert 404. Freigegebener Status „Eingeschränkt“ sichtbar, private Notiz fehlt im Web und ist in der API null. Zeitfenster und Belastung zusätzlich im `MobileTrainerCockpitApiTest` geprüft. |
| T15-12 | Rücktritt eines Trainers nur im ersten Team im Web bestätigt. Offener Editor speichert 44 statt 25 Minuten nicht, nach 303 folgt 403. Verbleibende Spielerrolle darf den veröffentlichten Plan lesen, aber keine internen Notizen sehen. Kopie, Vorlage, Veröffentlichung und Teamcockpit per API 403. Zweites Team und Vertretung behalten Schreibrecht. Kein separater Planexport in den geprüften Routen gefunden. Kein Entzug durch einen Administrator im Browser. |

**Regressionen.** Vor der Korrektur gelang die fremde Übergabe mit 201, ein ehemaliger Trainer konnte weiter schreiben und die Plan-API lieferte eine unzulässige Sitzungsreferenz. Die Webkopie einer fremden Vorlage lieferte 302. Die Teamzuständigkeit gilt jetzt auch bei bestehenden Schreibzuweisungen und der Vorlagenkopie. Direkter Sitzungsabruf und Anzeige im Plan verwenden dieselbe Sichtbarkeitsprüfung. Der zusätzliche Webvorlagentest wurde nach den Browserläufen als PHP-Featuretest ausgeführt.

**Automatisierung.** PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer und `--do-not-cache-result`. Alle 102 Tests mit 1.224 Assertions bestanden. Die Auswahl unter `tests/Feature` umfasste `MobileTrainerCockpitApiTest`, `TrainerCockpitWeeklyControlTest`, `TrainerResignationTest`, `RoleApplicationTest`, `TrainerReviewDeliveryTest`, `TrainerSubmissionDeliveryTest`, `TrainingPlanApiCrudTest`, `TrainingWorkflowIntegrationTest`, `TrainingPlanPublicationVisibilityTest`, `TrainingPlanEvaluationTest`, `TrainingAvailabilityApiTest`, `TrainingAnalyticsApiTest`, `TrainingPrivacyBoundaryRegressionTest`, `TrainingExerciseLibraryTest`, `TrainingSessionApiTest`, `TrainingWorkspaceIndexTest`, `TrainingSystemTest`, `TrainingLogApiCrudTest`, `TrainingRouteWorkflowTest`. Zwei PHP-Startwarnungen zu veralteten Session-INI-Optionen.

**Flutter.** Zentral bestätigter Lauf mit 32 bestandenen Tests unter `mobile/airmius_mobile/test` in `trainer_module_access_test.dart`, `trainer_cockpit_recovery_test.dart`, `trainer_notification_routing_test.dart`, `training_plan_list_toolbar_test.dart`, `training_plan_evaluation_test.dart`, `training_plan_completed_logs_test.dart`, `exercise_content_test.dart` und `exercise_suitability_test.dart`. Kein verbundenes Mobilgerät, kein externer Push und keine produktiven Daten.

## 14.12.2026 · Runde 7 · Web und Flutter

Der im Arbeitsbereich ausgewählte Verein zeigt seine Teams direkt an. Der neue Schalter für die Teamliste funktioniert per Tastatur und zeigt den aufgeklappten Zustand an. [Prüfprotokoll und Grenzen](../TEST_RESULTS.md).

**Ergänzung zu T20-14, 14.12.2026.** Bei einer offenen Rechnung des verknüpften Mitgliedskontos bleibt der Grund für den gesperrten Austritt im Dialog sichtbar. Nach dem erneuten Öffnen ist der alte Fehler entfernt. Im Browser bei 1.440, 768 und 390 Pixeln geprüft.

**Gemeinsame Nachprüfung am 14.12.2026, Runde 4.** T23-04, T23-05 sowie T08-11. Einladung, Link und Beitrittsantrag erhalten die Vereinsrolle Trainer und das ursprüngliche Eintrittsdatum. Die Web- und API-Tests prüfen die Aufnahme bei laufender Entfernung und Widerspruch, die Verknüpfung mit dem Teamchat, Rechnungszuordnung und Einwilligungen. Die Testdatenbank ist SQLite. Ein durchgehender Teamwechsel auf einem physischen Gerät ist offen. [Testergebnisse](../TEST_RESULTS.md).

14.12.2026 · c7b9165e1 mit lokalen Moduländerungen · Windows · synthetische Daten

## Befunde und Änderungen

- In resources/js/Pages/Auth/Dashboard/TrainerCockpit/Index.vue begrenzte slice(0, 8) die Anzeige trotz vollständiger gefilterter Liste aus TrainerCockpitController::teamSummary. Die Karte zeigt alle gelieferten Namen und verlinkt über den Teamnamen auf auth.teams.show. TeamController::show prüft view. Kennzahlen stehen auf schmalen Displays untereinander. Der isolierte Chromium-Test zeigte zunächst 327 px Dokumentbreite bei 320 px Bildschirmbreite. Nach Umbruchkorrektur stimmen beide überein.
- In trainer_cockpit_screen.dart wiederholte die Fehleransicht eine nach Rechteverlust ungültige Auswahl. Ein direkter 403 aus dem Testtransport löste zudem vor Bindung des FutureBuilder eine unbehandelte Ausnahme aus. Der Builder startet jetzt die zwischengespeicherte Anfrage. Bei gesetzten Filtern kann man die Auswahl löschen und die aktuelle Woche neu laden. Der Fehlerbereich scrollt. Die Kadergröße steht unter dem Teamnamen.
- Keine Berechtigungsänderung. Der Server verwirft ungültige Team-/Sportlerkombinationen weiter mit 403. Die neue Anfrage enthält nach dem Zurücksetzen nur period=week.

## Reproduzierbare lokale Prüfungen

- PHP 8.4.27, PHPUnit 11.5.56, APP_ENV=testing, SQLite :memory:, Mail und Cache array. Lokale vendor-Kopie mit neu erzeugtem Autoloader. Erster Lauf bei 128 MB abgebrochen. Mit 512 MB bestanden 57 Tests mit 793 Assertions. Befehl im Projektstamm
  `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/MobileTrainerCockpitApiTest.php tests/Feature/TrainerCockpitWeeklyControlTest.php tests/Feature/TrainerResignationTest.php tests/Feature/MobileTeamInvitationApiTest.php tests/Feature/TeamMemberManagementTest.php tests/Feature/TeamTransferRequestTest.php tests/Feature/MobileTeamPenaltyApiTest.php tests/Feature/TeamRoleOfferTest.php tests/Feature/TeamDailyLifeApiTest.php tests/Feature/TrainingPlanApiCrudTest.php`
- `node --test tests/Browser/trainer-roster.node.mjs` bestanden. NODE_PATH zeigt auf lokal vorhandene node_modules, PLAYWRIGHT_BROWSERS_PATH=0. Chromium mit echtem Vue-Teamausschnitt und Tailwind, simulierten Props, Übersetzungen und Linkziel. 12 lange Namen, 24 px Grundschrift, 320 px RTL sowie 768 und 1280 px LTR, Tab und Enter. Keine eingeloggte Inertia-Sitzung.
- In mobile/airmius_mobile bestanden mit Flutter 3.47.8 alle vier Tests über `flutter --no-version-check test --no-pub --concurrency=1 test/trainer_module_access_test.dart test/trainer_cockpit_recovery_test.dart`. Rollenprüfung und echter Cockpit-Widgetbaum mit Testtransport, Teamwahl, 403, Reset und leerer Liste. Fehlerzustand in RTL mit 320 × 420 und Textfaktor 1,6. Offline-Auflösung nutzte process 5.0.5 und webdriver 3.1.0, Lockdatei wiederhergestellt. Plugin-Symlinks unter Windows blockiert. Kein Gerätebuild.

## Abdeckung der Prüfmatrix

| Fälle | Nachweis und Grenze |
| --- | --- |
| T09-07, T15-02/10/11, T37-10 | API für sichtbare und private Protokolle, Feedback, verpasste Einheit, Zeitraum, Belastung und Planveröffentlichung. Web-Wochenwerte und beide UI-Teiltests. Verfügbarkeit und durchgehende Reise mit Rollenwechsel offen. |
| T15-01/07/12 | Navigation für aktive und gesperrte Trainer, Planübergabe und Historie, Rücktritt im Web und per API, Rechteentzug und ungültige Auswahl. Statusantrag und Export aus offenem Plan nach Entzug offen. |
| T23-01/03/04/05/06/07/08/09 | Web- und API-Featuretests für Erstellen, Einladen, Zuordnen, Genehmigen, Angebot, Widerruf, Transfer mit Vieraugenprinzip, Entfernen, Anwesenheit, Familienkontakte und Gebührenrechte. Chatentzug und Entwicklungsansicht offen. |
| T23-02/10/11 | Teamprofiländerung, Löschung mit Abhängigkeiten und vollständige App-Navigation nicht ausgeführt. Nur der Web-Einstieg zur Teamseite wurde isoliert geprüft. |
| T37-04, T34, T35, T46 | Fremde Teams, explizite Verbote, ungültige Woche und fehlende Rechte teilweise abgedeckt. Kein vollständiger Mandanten-, Formulargrenzen- oder Netzabbruchlauf. |

Für die Integration fehlen eine verbundene lokale Web-/Gerätesitzung mit mehreren Rollen und ein durchgehender Abgleich von Einladung bis Feedback. Die gezielten Prüfungen ersetzen keine Abnahme aller Matrixfälle. Keine produktiven Daten, kein Deployment und kein Push.

## 15.12.2026 · Runde 49

Die allgemeine Trainerrolle wird beim Antrag erst nach Genehmigung vergeben. Unabhängige Teamrechte bleiben erhalten. Siehe [Freigabe und Wechsel](freigabe-und-wechsel.md). [Gemeinsamer Testbericht](runde-49.md).
