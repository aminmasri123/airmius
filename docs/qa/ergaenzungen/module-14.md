# Modul 14 – Ergänzende Integrationsprüfung am 14.12.2026

Basis c7b9165e1, isolierter Worktree 5ff6, Windows. Auftrag abschließend auf Absage und Familienkalender eingegrenzt. Vorherige Kalenderänderungen bleiben zur Abstimmung mit dem Hauptmodul erhalten.

## Absage und Familienzugriff

Codeprüfung T25-07/08/09/14 und T34. FamilyCalendarController::respond prüft bei fremder Person die aktive Elternzuordnung im aufgelösten Verein, prüft die Event-Sichtbarkeit und delegiert an respondFor. Die eigene Antwort „no“ und die Veranstaltungsabsage „cancelled“ sind getrennte Zustände. PlanningWorkflowsTest::test_family_capacity_waitlist_and_cancelled_event_are_not_bypassed erwartet Warteliste und nach Veranstaltungsabsage HTTP 403. Dieser Test wurde hier nicht ausgeführt.

Offener Darstellungsfehler im Code von Planning/FamilyCalendar.vue und family_calendar_screen.dart. Bei bestehender Zusage zeigt die Statuszeile weiterhin die Antwort an, selbst wenn die API cancelled liefert. Web verwendet die Antwort oder unanswered, Flutter die Antwort vor dem Veranstaltungsstatus. Im Hauptmodul mit abgesagtem Event und bestehender Kinderzusage nach Neuladen prüfen, einschließlich ausgeblendeter Antwortaktion, Benachrichtigung und entzogenem Elternrecht. Keine Laufzeitbestätigung dieser Kombination.

## Bereits bearbeitete Kalenderlogik

T25-13. Event::scopeOverlappingCalendar berücksichtigt laufende Termine in Web-, API- und Familienabfragen. Ein Ende am Beginn des Zeitfensters ist exklusiv, auch für Dienste und private Termine. Web und Flutter ordnen mehrtägige Termine den betroffenen lokalen Tagen zu. Flutter bildet 42 Kalendertage ohne feste 24-Stunden-Schritte und zeigt im Familienkalender das Ende an. Die äußeren Grenzen des Eventrasters folgen weiterhin der Serverzeit, im Familienkalender der Kontozeitzone. Abweichende Gerätezeitzonen am Rasterrand bleiben zu prüfen.

## Ausgeführte Prüfungen

- Node 26.13.1, node --test tests/Frontend/eventCalendarDays.test.mjs mit TZ Europe/Paris, America/New_York und Asia/Tokyo. Je 2 bestanden, Monatswechsel, Mitternacht, fehlendes Ende, zehn Termine und Zeitumstellung.
- Vue 3.5.32 offline in tmp/module14-vue, Node registerHooks für die Paketauflösung. tests/Frontend/clubCalendar.test.mjs und planningWorkflows.test.mjs importiert, 20 bestanden. Events/Index.vue per compiler-sfc kompiliert. Teilnachweise T25-01 bis 04, T37-06, T44-04/05, T34/35/46.
- In mobile/airmius_mobile flutter --no-version-check test --no-pub --concurrency=1 --reporter expanded test/event_calendar_days_test.dart test/club_calendar_test.dart test/planning_mobile_test.dart. 21 bestanden, darunter schmale Ansicht, große Schrift, Sprachen, Kinderantwort und Fehlerzustände. Offline process 5.0.5 und webdriver 3.1.0, Lockdatei wiederhergestellt. Plugin-Symlinks unter Windows eingeschränkt.
- PHP 8.4 -l für die fünf geänderten PHP-Dateien. Syntax korrekt, veraltete session.ini-Einstellungen gemeldet. Neuer Laravel-Test test_family_month_includes_overnight_event_but_excludes_midnight_end noch unbestätigt. Beim Startversuch fehlte der Composer-Autoloader. Nach Eingrenzung keine weitere Testsuite gestartet.

Keine vollständige Matrixfreigabe. T25-05/06/10/11/12/15, QR, Anwesenheitskorrektur, Chat, Kommentare, Abstimmungen, Serienänderung, Export und Benachrichtigungen ohne Laufzeitprüfung. Kein vollständiger Browser-, Tastatur-, Tablet-, Geräte- oder Providerlauf. Keine produktiven Daten.
