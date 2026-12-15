# Modul 14 – Veranstaltungen und Kalender

## 15.12.2026 · Runde 34 · Kalendertage

Die [Kalendertests](worktree-review-r34.md) gleichen die 42 sichtbaren Tage im März und Oktober rund um die Zeitumstellung ab.

## 15.12.2026 · Runde 28 · Eventantworten und große Schrift

Der [Android-Nachweis](device-android-handoff.md) beschreibt Anmeldung, Teilnahme und das erneute Öffnen des Termins. Der Auswahlstatus ist für TalkBack verfügbar. Die Bestätigung verwendet die tatsächliche Serverantwort. Bei 160 Prozent Systemschrift erscheinen Startzeit, Zusagen und Vielleicht-Antworten untereinander. Die Beschriftungen der Schaltflächen bleiben vollständig lesbar.

Der Hinweis zur alten Absagebegründung aus dem Arbeitsbaum `f7e3` ist geprüft. Der Browsertest `event-response-live.spec.mjs` kontrolliert das leere Feld nach Rückzug. `EventParticipationLifecycleTest` führt zusätzlich eine im Web begründete Absage über die App-API zurück. Der Veranstalter erhält eine Rückzugsmeldung ohne Grund. Nach erneuter Zusage enthält der aktuelle Termin keinen früheren Grund.

## 14.12.2026 · Runde 13 · Termine, Wettkampf, Sport-Matching, Mitfahrten und Bewerbungen

T25-06 bis T25-12 und T25-15 wurden in drei Browserbreiten geprüft. Die Wahl der Route steht im Editor. Das Mitglied sieht am Termin nur die zugehörige Referenz. Aktive Vereinsmitgliedschaft und berechtigte Teilnehmerkreise begrenzen auch Benachrichtigungen, Anwesenheitsdaten und den Kalenderexport. Eine frühere Rückmeldung allein öffnet einen Vereinstermin nach einem Austritt nicht wieder.

Die Antwort erfolgt im gemeinsamen EventResponseService. Der Termin wird vor der Platzprüfung gesperrt. Rückzug einer ungeschützten Zusage lässt die nächste Person nachrücken. Erfasste Anwesenheiten und Zahlungen lassen sich über den einfachen Rückzug nicht löschen. Bei Absagegrundpflicht validiert der Server die Begründung aus beiden Clients. Eine Terminabsage beendet auch das Abstimmen. Die Detailseite lädt Stimmen beim Öffnen, zeigt nur die eigene Auswahl und die Summen und berücksichtigt eine Schließung in einer zweiten Sitzung. Die App erhielt im verbundenen Test den neuen Ort und die Diskussion und nach Absage den Grund ohne aktive Zusage. Eine Änderung am 5. Januar 2037 ließ den 12. Januar und die Serie unverändert.

T25-08 bleibt für Ersatz im Browser offen. T25-09 belegt zwei Browserkonten ohne kontrollierte Parallelität der Datenbankschreibvorgänge. Bei T25-10 wurde ein echter Testcode eingegeben. Der Kamerazugriff auf Geräten war ausgenommen. Details im [Prüfprotokoll](../TEST_RESULTS.md).

## 14.12.2026 · Runde 12 · Vereinskalender, Wettkampf, Recruiting und Mitfahrten

Im Vereinscockpit gab es einen weiteren Kalender neben den bereits geprüften Veranstaltungslisten. Dort waren die Zeilen im Browser statisch. In Flutter hatten nur Aufgaben eine Aktion. Web und App öffnen jetzt Termine und Aufgaben getrennt. Der Webkalender merkt sich innerhalb des Browserverlaufs Datum und Ansicht. „Alle meine Vereine“ gehört zur Aufgabenliste. Die Termine und Fristen im Kalender beziehen sich auf den gewählten Verein.

T25-01 bis T25-05, T25-13, T25-14, T37-06, T44-04 und T44-05 wurden im Browser und mit ergänzenden App-Prüfungen bearbeitet. Der Test zu T25-05 verwendet zwei synthetische Konten am selben isolierten Server. Eine Frist wird von heute auf morgen verschoben und erledigt. Das Mitglied öffnet den Termin, kehrt zurück, prüft die erledigte Aufgabe und kontrolliert nach ihrer Löschung die aktualisierte Ansicht. Das Kalender-Widget prüft den verweigerten Detailabruf gesondert. Bei 403 bleibt der alte Termin ausgeblendet, die erneute Anfrage nach Freigabe zeigt die aktuellen Angaben.

Für T25-13 wurden eine Frist ohne Uhrzeit sowie ein mehrtägiger Termin über die Zeitumstellung in Berlin und New York verglichen. Im Browser wird die Zeitzone des Geräts verwendet. Der Test umfasst keine Serienänderung und keinen externen Kalenderdienst. Die Obergrenze von 500 geladenen Terminen und das Zeitfenster der bestehenden Abfrage wurden nicht verändert.

## Gemeinsamer Nachtest am 14.12.2026

Der Abgleich mit 5ff6 zeigte eine abweichende zweite Webimplementierung. Beide Kalender verwenden nun die bestehende Funktion `eventsOnDay`. Das Web und die App-API teilen die Datenbankbedingung für die Listen. Die Flutter-Ansicht beachtet beim Filtern auch das Ende. Der letzte Tag eines Termins ist enthalten, sofern der Termin nach 00 Uhr endet.

Für Berlin wurden der Wechsel auf Sommerzeit und der Wechsel von März auf April geprüft, einschließlich des gemeldeten Geräteversatzes. Tests prüfen das Ende um Mitternacht, fehlende Endzeiten und den Wechsel vom 31. Januar zum 1. Februar. In sechs Browserfällen liefen die direkte Modulsuche und die Event-Teilnahmezustände bei drei Breiten durch. Die Teilnahme wurde in vier Sprachen geprüft. Bei Reisen ohne passende benannte Zeitzone bleibt die Grenze des festen Geräteversatzes bestehen.

## Vorheriger Einzelstand

14.12.2026 · Windows · isolierter Checkout 5ebf · c7b9165e1 mit lokalem Diff. Keine Freigabe der vollständigen Nutzerreise. Die Notiz aus 5ff6 diente nur zum Vergleich.

## Prüffälle und Nachweisgrad

| Matrix | Tatsächlich geprüft | Grenzen |
| --- | --- | --- |
| T25-01 bis 05, T37-06 | Vereinskalender in ClubTasks und Web, Auswahl Tag/Woche/Monat/Jahr, Verlauf, Fristen und Termine in der Tagesgruppe. Flutter prüft die Kalenderansichten in mehreren Sprachen. | Seitenleiste, Schnellaktion, Änderung einer Frist und Rückkehr über Modulgrenzen nicht durchgehend gespielt. |
| T25-06 bis 09 | Eventanlage, API-Limits, Ändern, Absagen, Elternantwort, Kapazität, Warteliste, Einwilligung und Frist. Web über auth.events.index und auth.events.show, Flutter über TrainingCenterScreen und Eventdetail. | Kein gleichzeitiger Zugriff zweier realer Geräte auf den letzten Platz. |
| T25-10/11 | Manager stellt Token aus, Mitglied checkt einmal ein. Fremdverein, falsches Gerät, Zeitfenster und Ablauf abgelehnt. Korrekturhistorie und Abschluss mit tatsächlicher Anwesenheit geprüft. | Kein Kamerascan am Gerät. |
| T25-12 | MobileEventApiTest prüft Kommentare, Benachrichtigung, Abstimmen, Schließen und verweigerte Stimmen. EventParticipationWebFlowTest prüft Teamchat und verknüpften Chat vor und nach Mitgliedschaftsentzug sowie mobile Chat-ID. | Kein Nachrichtenversand. Kein Nachweis für sämtliche Broadcast-Kanäle. |
| T25-13/14, T34 | Januar/Februar, Rasterbeginn am 23.02., Berliner Monatsgrenze und Zeitumstellung Oktober/November. API zeigt trotz gespeicherter Kinderzusage den Status cancelled und verweigert Antwort. Vue und Flutter blenden die Aktion selbst bei widersprüchlichem can_respond aus. Elternrechte, Widerruf, fremder Verein und private Termine über PlanningWorkflowsTest. | Familienmonat nach Kontozeit, Rastergrenzen nach Serverzeit und Anzeige nach Gerätezeit. Abweichende Zonen am Rand offen. Dienstgrenze geändert, eigener Diensttest nicht gelaufen. |
| T25-15 | EventServiceTest prüft Serien, Monatsende, Ausnahmen und zukünftige Änderungen. EventCalendarExportTest prüft Export. | Kein externer Kalenderanbieter oder Live-Abgleich. |
| T44-04/05, T35/46 | Zehn laufende Termine, volle Tage, Monatsende, Schaltjahr, große Schrift, RTL, Formularvalidierung, Ladefehler, leere Liste, erneutes Laden und Benachrichtigungsziel. | Letzter Eintrag bei großer Schrift nicht auf echtem Gerät angetippt. Keine vollständige Offline- und Wiederanlaufprüfung. |

## Lokale Läufe

- PHP 8.4.27, PHPUnit 11.5.56, APP_ENV=testing, SQLite :memory:, Mail array, Queue sync, synthetische Nutzer. Nach Abbruch mit 128 MB und Korrektur einer Testfixture ohne Verein abschließend 67 Tests, 744 Assertions bestanden. Befehl aus dem Projektstamm mit lokalem PHP und Testschlüssel
  `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/PlanningWorkflowsTest.php tests/Feature/EventControlledCheckInTest.php tests/Feature/EventAttendanceFinalizationTest.php tests/Feature/EventParticipationLifecycleTest.php tests/Feature/MobileEventApiTest.php tests/Feature/EventCalendarExportTest.php tests/Feature/EventReminderCommandTest.php tests/Feature/EventVisibilityContractTest.php tests/Feature/EventParticipationWebFlowTest.php tests/Feature/EventServiceTest.php tests/Feature/EventIndexTest.php tests/Feature/EventCreationPermissionTest.php`
- `node --test tests/Frontend/eventCalendarWindow.test.mjs tests/Frontend/clubCalendar.test.mjs tests/Frontend/planningWorkflows.test.mjs` mit TZ Europe/Berlin, 22 bestanden. Die zwei Tagesfenstertests zusätzlich mit America/New_York und Asia/Tokyo bestanden. Vier geänderte Vue-Komponenten mit compiler-sfc kompiliert.
- Chromium über Playwright mit lokal kompilierter FamilyCalendar.vue und Tailwind, simuliertes Axios, Layout und Inertia ersetzt. Zusage für Kind laden, Status auf cancelled ändern, Reload per Enter, Absagetext und fehlende Antwortaktion prüfen. 1366 px Deutsch, 768 px Französisch und 360 px Arabisch RTL mit 22 px Grundschrift ohne horizontalen Überlauf. Kein Browserlauf gegen einen angemeldeten Laravel-Server.
- Flutter unter mobile/airmius_mobile mit `flutter test --no-pub --concurrency=1 --reporter=expanded test/planning_mobile_test.dart test/club_calendar_test.dart` 20 bestanden. Ein Zwischenstand mit expliziter intl-Sprache löste beim Laden einen Fehler aus, der API-Monat nutzt nun ISO. Der Test lädt die echte FamilyCalendarScreen mit synthetischem Transport nach einer Absage neu.
- `flutter test --no-pub --concurrency=1 --reporter=expanded test/event_calendar_window_test.dart test/widget_test.dart --name 'calendar covers|overnight events|event creation shows recurring|simple event reaches|training workspace scrolls|empty event list|event detail shows|event detail renders|authenticated event deep links|UC28 event notification'` 10 bestanden.
- Flutter-Offlinecache enthielt process 5.0.5 und webdriver 3.1.0 statt 5.0.6 und 3.2.0. Lockdatei unverändert. Windows meldete fehlende Plugin-Symlinks. Widgettests liefen, native Builds und physische Geräte blieben ungeprüft.

## Integration

Die Kette Serie → Teilnehmerlimit → QR → Korrektur/Absage → Familienkalender ist in Teiltests belegt. Eine durchgängige Reise mit demselben Termin und Zustellung der Absage an die Eltern bleibt offen. Kein Push, Deployment, produktiver Zugriff oder echter Versand. Keine vollständige Matrix- oder MVP-Freigabe.

## Nachprüfung am 14.12.2026

Ohne `public/build/manifest.json` bestand `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/EventIndexTest.php` unter PHP 8.4.27 mit SQLite im Speicher (4 Tests, 62 Assertions). Der String-Cast der Asset-Version verhindert HTTP 409 bei der partiellen Inertia-Anfrage. Das lokale Manifest wurde anschließend mit identischem Hash wiederhergestellt.

## Runde 16 · Teilnahme und Kapazität · 14.12.2026

Zentraler Windows-Arbeitsbaum, PHP 8.4.27, eigener Vite-Teilbuild, Laravel und Edge auf `127.0.0.1:44913` mit eigener SQLite-Datei unter `tmp/qa15-nutrition`. Sportler, Trainer und Veranstalter des synthetischen Testvereins verwendeten getrennte Browsersitzungen. Die Termine mit einem Platz wurden über die lokale API angelegt. Alle Rückmeldungen, Rückzüge und Ersatzwahlen erfolgten über die Weboberfläche.

| Prüffall | Ausführung und Ergebnis |
| --- | --- |
| T25-08 | Der Sportler sagte zu, sagte ab, nahm die Absage zurück und sagte erneut zu. Nach jeder Aktion stimmten Veranstalterliste und API überein. Der Trainer ließ sich auf die Warteliste setzen. Nach seiner Rücknahme wies der Server die veraltete Ersatzauswahl mit HTTP 422 ab und beließ dem Sportler den Platz. Nach erneutem Eintrag auf der Warteliste gelang die Übertragung. Die Veranstalterliste und beide persönlichen Ansichten zeigten den Wechsel zu einer Zusage für den Trainer, einer Absage für den Sportler und keinem Wartenden. Das erste Konto konnte den Platz nicht erneut übertragen. Die PHP-Prüfung mit synthetischer Zahlung kontrolliert die eindeutige Zuordnung und Wiederholung desselben Auftrags. |
| T25-09 | Beide Konten sahen einen freien Platz und klickten auf Zusage. Zwei unterschiedliche PHP-Prozesse hatten dieselbe Veranstaltungszeile innerhalb ihrer Transaktionen gelesen, bevor die Schreibvorgänge weiterliefen. Die ursprüngliche Fassung lieferte einmal HTTP 500 wegen SQLite-Fehler 5. Nach der Korrektur entstand genau eine Zusage und ein Wartelistenplatz. Beim ersten Rückzug rückte die wartende Person nach. Beim zweiten Rückzug war der Platz wieder frei. Die ursprüngliche Person konnte erneut buchen. Veranstalter-API und persönliche Statusanzeigen wurden verglichen. |

### Befunde und Korrekturen

- Die Ersatz-API hatte selbst für eine wartende Person ohne gebuchten Platz HTTP 200 geliefert. Auch die Auswahl eines vereinsfremden Kontos für ein vereinsinternes Event gelang. Jetzt ist eine offene, bestätigte Teilnahme erforderlich. Die Ersatzperson muss den Termin sehen und die Anmeldebedingungen erfüllen. Nach Check-in, abgelaufener Frist oder bei erforderlicher eigener Einwilligung wird die Übertragung abgewiesen. Die Webansicht bietet Personen der aktuellen Warteliste zur Auswahl an. Der Server prüft diese Auswahl beim Schreiben erneut. Das API-Feld `from_waitlist` ist für diesen Weg optional hinzugekommen. Der bisherige Zahlungstest verwendet jetzt eine aktiv zugehörige Ersatzperson und prüft getrennt unzulässige Konten.
- Bei einer ausdrücklichen Anmeldung zur Warteliste wurden die Einwilligung und Teilnahmebedingungen umgangen. Web und API prüfen sie jetzt auch vor der Wartelistenaufnahme. Im PHP-Test wurde die direkte Aufnahme trotz gemeldeter Trainingsabwesenheit vor der Korrektur mit HTTP 200 angenommen. Die Kapazitätsregel lehnt sie jetzt wie eine Zusage mit HTTP 422 ab. Die Stornierung eines bezahlten Platzes konnte trotz wartender Person das Ereignis wegen Unterschreitung der Mindestzahl absagen. Jetzt rückt die nächste Person vor der Mindestprüfung nach. Ihre Anmeldung übernimmt dabei keine fremde Zahlung.
- `EventResponseService` wiederholt die Transaktion bei erkannten Datenbankkonflikten mit höchstens fünf Versuchen. Flutter zeigt bei bereits voller Veranstaltung die Warteliste. Die API kennzeichnet eine übertragene Teilnahme als geschlossen. Der neue Widgettest prüft den Wartelisteneintrag und die Rücknahme.
- In einer weiteren Smartphone-Prüfung wurde nach erfolgreicher Teilnahme der XP-Eintrag aufgrund einer SQLite-Sperre mit HTTP 500 abgebrochen. Die separate Transaktion in `GamificationService::grant` darf deshalb ebenfalls bis zu fünf Versuche ausführen. XP-Ereignisse, Tagesaktivität, Vertrauenswert und Abzeichen werden dort nur in der Datenbank geschrieben. Sie werden bei einem Konflikt gemeinsam zurückgerollt. Die Transaktion versendet keine Nachrichten. Die zusätzlichen PHP-Suiten prüfen unter anderem doppelte Quellen und Tagesgrenzen.
- Die vier Sprachdateien `lang/{de,en,fr,ar}/server.php` ergänzen fehlende Meldungen für geschlossene Teilnahmen, Ersatzpersonen, Mitgliedschaft, Anforderungen und Einwilligung. Den Flutter-Status `events.status.waitlist` ergänzte die zentrale Bearbeitung.

### Ausführung

- [Verbundene Browserprüfung](../../tests/Browser/event-ride-capacity-live.spec.mjs) und [lokale Synchronisation](../../tests/Fixtures/browser_qa_capacity.php) auf 1440 × 900, 768 × 1024 Touch und 390 × 844 Touch. T25-08 und T25-09 jeweils **3/3 bestanden**. Die Spec prüft vor dem Schreiben die unterschiedlichen Prozesskennungen über die Antwort-Header beider Anfragen. Die Testhilfe verzögert ausschließlich markierte Buchungen. Der separate Server nutzt für Begleitanfragen einen weiteren Prozess.
- Nach der Korrektur der Punktevergabe bestanden T25-09 und T38-04 erneut gemeinsam mit **6/6**. Die schreibgeschützte Abschlusskontrolle über alle Läufe in der Testdatenbank fand bei 18 Veranstaltungen mit einem Platz keine Überbuchung. Unter 17 XP-Einträgen für `training_accepted` gab es pro Konto und Quelle keine Duplikate.
- PHP mit `APP_ENV=testing`, neuer SQLite `:memory:` und PHPUnit 11.5.56, **66 Tests mit 761 Assertions bestanden**. PHP meldete veraltete session.sid-Einstellungen.
- Zentraler Flutter-Lauf mit lokalem Transport, `test/event_last_place_test.dart` und `test/ride_pricing_test.dart`, **9/9 bestanden**. Der Event-Test nutzt 390 × 844. Die Übertragung wurde im Web geprüft. Eine eigene Flutter-Ersatzauswahl gehörte nicht zum getesteten Ablauf.

~~~powershell
node tmp/qa15-nutrition/build16.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/capacity.config.cjs tests/Browser/event-ride-capacity-live.spec.mjs --grep T25
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/EventParticipationLifecycleTest.php tests/Feature/EventParticipationWebFlowTest.php tests/Feature/MobileEventApiTest.php tests/Feature/EventVisibilityContractTest.php tests/Feature/CapacityBookingRuleServiceTest.php tests/Feature/EventIndexTest.php tests/Feature/EventControlledCheckInTest.php tests/Feature/EventAttendanceFinalizationTest.php tests/Feature/EventCreationPermissionTest.php tests/Feature/GamificationServiceTest.php tests/Feature/TrainingGamificationIntegrationTest.php tests/Feature/MobileBadgeApiTest.php
~~~

In `tmp/qa15-nutrition/capacity.config.cjs` gibt `capacityFixture` den isolierten Ordner an. `workers.mjs` leitet die markierten POST-Anfragen über die Schleifenadresse an zwei PHP-Server mit derselben SQLite-Datei weiter. `router16.php` bindet die Testhilfe nur für diese Anfragen ein. Für MariaDB mit InnoDB-Zeilensperren fehlt weiterhin ein eigener Nachweis. Es stand kein lokaler MariaDB-Server zur Verfügung. Keine reale Zahlung oder Erstattung, kein externer Versand, keine physischen Geräte.

**Wiederholung im Standardaufbau.** Die gleiche Spec unterstützt den zentralen Browser-QA-Aufbau mit vorbereitetem Build und ausschließlich synthetischer SQLite unter `tmp/browser-qa`. In PowerShell aktiviert `$env:AIRMIUS_BROWSER_QA_CAPACITY = '1'` vor `node node_modules/@playwright/test/cli.js test tests/Browser/event-ride-capacity-live.spec.mjs --grep T25` die beiden PHP-Prozesse auf der gemeinsamen Schleifenadresse `127.0.0.1:43211`. Die Spec prüft den isolierten Server und die erwartete Adresse. Die PHP-Hilfe prüft den expliziten Modus sowie die realen Pfade von QA-Verzeichnis und Datenbank. Die lokalen Ergebnisse dieses Abschnitts stammen vom getrennten Lauf auf 44913.
