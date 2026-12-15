# Modul 13 – Saison und Wettkampf

## 15.12.2026 · Runde 28 · Planungswege

In [T27-14](catalog-navigation-followup.md) öffnet die Vereinsleitung den gespeicherten Wettkampf aus der Hauptnavigation, wechselt zur Saisonplanung und prüft Ziel und Phase beim passenden Team. Nach dem Neuladen werden die gespeicherten Angaben mit erneuter Auswahl kontrolliert. Der Test belegt den Zugriff auf die Daten. Eine dauerhafte Speicherung der letzten Registerwahl wird damit nicht zugesichert.

14.12.2026 · Windows · c7b9165e1 mit lokalen Änderungen in ea78 · ausschließlich synthetische Daten

## Prüfablauf und Ergebnisse

- Laravel, PHP 8.4.27, PHPUnit 11.5.56, APP_ENV=testing, SQLite im Speicher, Array-Mailer und lokaler Benachrichtigungsspeicher. Abhängigkeiten aus lokalem vendor bei identischer composer.lock mit neu erzeugtem Autoloader. 25 Tests mit 242 Assertions bestanden. PHP meldete zwei veraltete session.sid-Einstellungen.
- Aus dem Projektverzeichnis mit diesen Testeinstellungen ausgeführt

```sh
php vendor/bin/phpunit tests/Feature/CompetitionCoreModelTest.php tests/Feature/CompetitionGameLineupTest.php tests/Feature/CompetitionRegistrationWorkflowTest.php tests/Feature/CompetitionSportPlanningTest.php tests/Feature/PlanningWorkflowsTest.php tests/Feature/TeamSportYearPlanningTest.php --filter 'Competition|season|sport_year|finance_permissions|cross_selector'
```

- Vue mit lokal aufgelösten Vue-Paketen über temporären Import-Hook. `node --import ./tmp/vue.mjs --test tests/Frontend/planningWorkflows.test.mjs` bestand mit 13 Tests. Bei installierten Abhängigkeiten entfällt der Import-Hook. Geprüft wurden unter anderem Rechte, Teamvorbelegung nach Detailwechsel und Neuladen, Gebührenstatus, Saisonkonflikt und verspätete Vereinsantwort.
- Chromium mit Playwright, kompilierte GameLineupBoard.vue und simuliertes Axios PUT ohne Seitenrahmen oder Tailwind. Bei 360 px RTL und 1280 px LTR zwei Personen gewählt, 09 und 9 abgewiesen, auf 0 korrigiert, Position Tor eingegeben, Platzierung mit Enter und Pfeil rechts auf x=52 geprüft. Beide Durchläufe bestanden. Kein visueller Nachweis der vollständigen Seite.
- Flutter 3.47.8 unter mobile/airmius_mobile mit lokalem Paketgraph bei identischer pubspec.lock. `flutter test --no-pub --concurrency=1 test/competition_game_board_test.dart test/planning_mobile_test.dart` über den Flutter-Tools-Snapshot bestand mit 12 Tests. Simulierte API, 390×844 für Planung, 768×1600 für Gebührenvergleich und 360×1280 bei RTL und 150 % Schrift für Spielwechsel, unzulässige Nummer, Nummer 0 und Positionsübermittlung. Frühere Testversionen scheiterten an nicht sichtbaren Listenelementen. Die finalen Tests zeigen die verglichenen Zeilen gleichzeitig.

## Fallabdeckung

- T44-01. API-Nominierung und erneutes Öffnen mit derselben ID, doppelte Eingabe 422, Rollen für Prüfung, Zahlung und Freigabe, lokale Benachrichtigungen. Nur positive offene Gebühren bei pending_confirmation sind buchbar. Zweiter Aufruf nach zwei Minuten behält den Zeitstempel. Offene Gebühr verhindert Bestätigung. Kostenlose Meldungen brauchen keine Buchung.
- T44-02. Nach Verschiebung vom 10.10.2026 auf den 01.01.2027 lehnt die Bestätigung eine bis 31.12.2026 gültige Lizenz ab. Gültigkeit einschließlich 01.01.2027 genügt. Nach Fristablauf scheitern erneute Prüfung und Bestätigung in beiden Fällen an der Frist. Die vier Kombinationen wurden im Dienst getestet.
- T44-03. API mit zwei Spielern, Position, Nummern, Feldkoordinaten, Gegnerkorrektur, zweitem Spiel und leerem Spiel eines zweiten Teams. Fremde Einträge, doppelte Nummern, fehlende Rechte sowie abgelehnte und zurückgezogene Meldungen werden beim Speichern abgewiesen. Bestehende Aufstellungen werden bei Statusänderung nicht automatisch gelöscht. Die direkte Teammitgliedschaft ohne Meldung bleibt wie bisher möglich.
- T34, T35, T46 teilweise. Vereins- und Teamgrenzen, Finanzfelder, schreibgeschützte Ansicht, Validierung, Entwurf bei Fehler, erneutes Laden, Konflikte, Tastatur und Geräteformate. Saisonprüfung umfasst falsches Sportjahr, Historie, Phasen, Terminbezug und Revision. Laravel prüft Kalenderabgleich, Einzelstarts, Staffeln, Spielzeiten, Wechsel, Turniergruppen, K.-o.-Plätze, korrigierte Ergebnisse und neu berechnete Tabellen. Flutter prüft Ergebnis und Wiederladen.

## Offene Integration

Die Prüfmatrix nennt bei T44-01 eine Sportlerreaktion. CompetitionPlanningController::registrationAction bietet am 14.12.2026 nur eligibility, paid und confirm. CompetitionRegistrationWorkflowTest belegt keine separate Zusage. Eine verbindliche Zuordnung zur Kalenderantwort ist offen. Keine automatische Gleichsetzung beider Vorgänge.

Keine durchgängige Sitzung mit Laravel, angemeldetem Web und physischer App. Die Clients liefen mit simulierten Antworten. Noch offen sind die vollständige Viererkombination in beiden Oberflächen, gleichzeitige Teamsitzungen, sichtbarer Wiederanlauf nach Netzabbruch, Gerätetastatur und Screenreader, leere Spielansicht nach Neuanlage sowie durchgängige Bedienung von Staffel, Startliste, Spielzeit und Tabelle. Keine echte Zahlung, Nachricht oder Veröffentlichung.

## Zweite Runde am 14.12.2026 – Meldestatus und Lizenzen

Stand c7b9165e1 mit den bisherigen lokalen Änderungen in ea78. T44-01, T44-02 sowie Anzeige und Bedienbarkeit aus T35 und T46. Windows, synthetische Antworten, keine Provideraufrufe.

**Befund und Änderung.** Die Meldungszeilen in Planning/Index.vue und competition_planning_screen.dart zeigten technische Werte. Fehlende Lizenzdaten erzeugten in Flutter einen leeren Untertitel oder einen abschließenden Trenner. Die sechs Meldestatus aus CompetitionRegistrationWorkflowService und die Lizenzwerte valid, invalid und unchecked (Migration 2026_09_26_000053) haben jetzt deutsche, englische, französische und arabische Texte. Unbekannte Werte erhalten einen neutralen Hinweis. Ein fehlendes Lizenzfeld bleibt ausgeblendet. In der offenen Bestätigungsphase erklärt ein Hinweis für Bestätigungsberechtigte die ausstehende Zahlung. Im Web verweist die gesperrte Schaltfläche über aria-describedby darauf. Bestehende Rechte, Gebühren- und Statusregeln sind unverändert.

- Web mit lokalem Vue-Import-Hook. `node --import ./tmp/vue.mjs --test --test-concurrency=1 tests/Frontend/competitionLabels.test.mjs tests/Frontend/planningWorkflows.test.mjs` bestand mit 22/22. Bei regulär installierten Projektabhängigkeiten den temporären Import-Hook weglassen. Geprüft wurden unter anderem die gerenderte Vue-Meldungszeile in vier Sprachen, unbekannte Werte, fehlende Finanzfelder und die Zuordnung des Gebührenhinweises.
- Flutter 3.47.8 im mobilen Projekt über den lokalen Flutter-Tools-Snapshot. `flutter test --no-pub --concurrency=1 test/competition_registration_labels_test.dart test/planning_mobile_test.dart` bestand mit 19/19. Widgetprüfung in vier Sprachen bei 320×800 und 160 % Schrift mit RTL für Arabisch. Zusätzlich Gebührenvergleich im Planungsdetail mit offenen, kostenlosen, abgelehnten und bezahlten Meldungen.
- Grenzen. Vue-Rendering und Flutter-Widgets prüfen die Anzeige. Eine visuelle Prüfung der vollständigen Seite im Browser, physische Geräte, Screenreader und sprachliche Abnahme durch Muttersprachler stehen für diese Runde aus. Keine erneute Laravel-Prüfung in Runde zwei, da ausschließlich die Clients geändert wurden.

## Runde 12 am 14.12.2026 · T44-03 Aufstellungen zweier Mannschaften

Lokaler Arbeitsstand im Worktree `chat-upload-hotfix/airmius` unter Windows. Ausschließlich synthetische Daten. Beide Mannschaften desselben Vereins spielen gegen City. Team A setzt Alex mit der Nummer 09 ins Tor und Sam mit der Nummer 0 in die Abwehr. Team B nutzt die Nummer 9 für Mika im Sturm. Nach dem Wiederöffnen bleibt die zu 9 normalisierte Nummer in jedem Spiel der richtigen Person zugeordnet.

### Reproduzierte Befunde

- **Web** · Nach dem Speichern überschrieb ein verspäteter Detailabruf für A das inzwischen geöffnete Team B. Der Edge-Test verlor vor der Korrektur die Überschrift von B. `Planning/Index.vue` und `GameLineupBoard.vue` verwenden jetzt die gespeicherten Einträge der PUT-Antwort und prüfen Wettkampf und Spiel. Bei einem Fehler bleiben Nummern und Positionen erhalten. Die Oberfläche bestätigt das Speichern. Veröffentlichte Aufstellungen sind wie im Laravel-Dienst schreibgeschützt.
- **Flutter** · Beim Wechsel der Wettkampf-ID am selben Widget blieb die letzte Abfrage auf Team A. Beide neuen Größenprüfungen zeigten vor der Korrektur ID 1 statt 2. `competition_game_board.dart` bindet den Zustand an Client und Wettkampf. Ein später Abruf von A verändert B nicht. Der Bildschirm zeigt doppelte Nummern direkt am Speicherbereich an und entfernt die Aufstellung nach verweigertem Zugriff. Ein veröffentlichtes Teamblatt bleibt schreibgeschützt.
- **API** · Der neue Leserechtetest scheiterte zunächst an `games.*.lineup.entries.*.user_id`. `CompetitionPlanningController::show` gab unter den Spielen und unter `lineups` die vollständigen Einträge aus, obwohl `roster_entries` die Nutzer-ID bei Leserechten ausblendete. Beide Aufstellungslisten liefern für Lesende nur die zur Darstellung und Zuordnung vorgesehenen Felder. Für Bearbeitende bleibt die Ausgabe unverändert. Kein Eingriff in Speicherung, Löschfristen oder Rollen.

### Ausgeführte Prüfungen

- PHP 8.4.27, PHPUnit 11.5.56, `APP_ENV=testing`, temporärer Schlüssel, SQLite `:memory:`, Array-Cache, Array-Mailer und synchrone Queue. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/CompetitionGameLineupTest.php tests/Feature/PlanningWorkflowsTest.php tests/Feature/CompetitionSportPlanningTest.php tests/Feature/CompetitionRegistrationWorkflowTest.php` bestand mit **32 Tests und 364 Assertions**. Zusätzlich geprüft wurden die erneut geöffneten Teams, ein Spiel unter dem falschen Wettkampf, ein fremder Vereinsinhaber und ein lesendes Mitglied. PHP meldete zwei veraltete session.sid-Einstellungen.
- Node 26.13.1. `node --test --test-concurrency=1 tests/Frontend/competitionLabels.test.mjs tests/Frontend/planningWorkflows.test.mjs` bestand mit **22/22**.
- Edge 158.0.4370.61 mit Playwright. `node node_modules/@playwright/test/cli.js test -c tmp/qa12-lineup/playwright.config.cjs tests/Browser/competition-game-lineup.spec.cjs` bestand mit **3/3**. Temporäre lokale Konfiguration mit Kanal msedge, einem Worker und ohne Webserver. Desktop 1440 × 900, Tablet 768 × 1024 und Smartphone 390 × 844 mit RTL und 150 % Grundschrift. Die montierten Vue-Komponenten verwenden lokale Tailwind-Regeln und simulierte Axios-Antworten. Geprüft wurden unter anderem 09 gegen 9, Fehler und Wiederholung, Platzieren per Eingabetaste, Verschieben per Pfeiltaste, bestätigte Daten, erneutes Öffnen und Lesemodus.
- Flutter 3.47.8 mit Dart 3.13.7 unter `mobile/airmius_mobile`. `flutter test --no-pub --concurrency=1 --reporter=expanded test/competition_game_board_test.dart test/planning_mobile_test.dart test/competition_registration_labels_test.dart` bestand mit **23/23**. **Keine Befunde** bei `flutter analyze --no-pub lib/screens/competition_game_board.dart test/competition_game_board_test.dart`. Simulierte Antworten bei 390 × 844 mit RTL und 150 % Schrift, 768 × 1024 sowie 360 × 1280 mit RTL und 150 % Schrift. Zusätzlich geprüft wurden Antwort nach Teamwechsel und Entzug des Leserechts mit HTTP 403.

Beim ersten Durchlauf liefen die drei Schichten getrennt. Die Komponententests verwenden deutsche Texte mit erzwungener RTL-Richtung für das kleine Format. Keine sprachliche Abnahme der gesamten Aufstellung in allen vier Sprachen. Kein produktiver Zugriff oder Versand.

### Ergänzung zu Runde 12 · Angemeldete Websitzungen am 14.12.2026

**T44-03 im verbundenen Web bestanden, 3/3.** Edge 158.0.4370.61, Deutsch, mit vollständigem Seitenrahmen. Desktop 1440 × 900 in 21,5 s, Tablet 768 × 1024 in 19,4 s und Smartphone 390 × 844 in 18,8 s. Unter Windows mit Node 26.13.1 und PHP 8.4.27 in zwei Läufen ausgeführt.

```powershell
node node_modules/@playwright/test/cli.js test -c tmp/qa12-lineup/live.config.cjs tests/Browser/competition-game-lineup-live.spec.mjs --project=desktop
node node_modules/@playwright/test/cli.js test -c tmp/qa12-lineup/live.config.cjs tests/Browser/competition-game-lineup-live.spec.mjs --project=tablet --project=smartphone
```

Zur Wiederholung mit der regulären isolierten Browserumgebung und aktuellem Browser-Build genügt `node node_modules/@playwright/test/cli.js test tests/Browser/competition-game-lineup-live.spec.mjs`. Der Test verwendet standardmäßig die synthetischen Konten aus `browser-qa`. Hier war die Testoption `lineupFixture` auf `qa12-lineup` gesetzt.

Der eigenständige Test `tests/Browser/competition-game-lineup-live.spec.mjs` meldet die beiden synthetischen Vereinsinhaber in getrennten Browserkontexten an. Er prüft vorab die lokale Adresse und die Kennzeichnung `X-Airmius-Browser-QA: isolated-sqlite` und blockiert Browseranfragen an andere Hosts. Beide Sitzungen verwenden dieselbe lokale Laravel-Instanz mit eigener SQLite-Datei, lokalem Sitzungsspeicher, simuliertem Mailversand und blockierten externen HTTP-Aufrufen.

Wettkämpfe, Nominierungen, Kader und Spiele werden über die angemeldete API vorbereitet. Im Webformular speichert der erste Verein im Fußball zwei Personen mit Nummern und Positionen. Beim Wiederöffnen stimmen beide Einträge und die über die Tastatur geänderte Feldkoordinate. Beim zweiten Verein im Basketball steht für denselben Gegner zunächst nur die eigene Person zur Wahl. Nach deren Speicherung bleiben beide Aufstellungen beim Wiederöffnen getrennt. Die beiden vereinsfremden Leseversuche und ein vereinsfremder Schreibversuch ergeben HTTP 403. Eine fremde Kader-ID im eigenen Spiel ergibt HTTP 422. Die abgewiesenen Versuche ändern die bestehenden Nummern und Positionen nicht.

Für diesen Lauf wurden die routenspezifischen Vite-Assets für Anmeldung, Dashboard und Planung sowie lokale Kopien der Testumgebung unter `tmp/qa12-lineup` erzeugt. Eigener Port 44873. Der erste Anmeldeversuch führte zur im Teilbuild fehlenden Startseite der Vereinsrolle. Das reguläre Weiterleitungsziel `/login?redirect=%2Fplanning` öffnete die Planung nach dem Login direkt. Es gab keine Änderung an der gemeinsamen Browserkonfiguration oder den gemeinsamen Testdaten. Die Flutter-Prüfung verwendete weiterhin simulierte Antworten. Physische Geräte und Screenreader bleiben offen.

## Runde 13 am 14.12.2026 · Nominierung, Lizenz und Meldefrist

Lokaler Arbeitsstand im Worktree `chat-upload-hotfix/airmius` unter Windows. Eigenständige Testinstanz auf 127.0.0.1, Port 44873, mit eigener SQLite-Datei in `tmp/qa13-lineup`. Alle Konten, Mitgliedschaften, Lizenzen und Geldbeträge sind synthetisch. Anmeldung, Dashboard und Planung wurden mit dem lokalen Vite-Build bereitgestellt. Kein externer Dienst, Mailversand oder Zahlungsvorgang. Playwright prüft die Kennzeichnung der isolierten Testinstanz vor jeder Vorbereitung. Ein frischer Verein mit eigenen Konten wird pro Fall erstellt. Bestehende Konten behalten ihre Rechte.

### Fachliche Änderungen

- Die frühere Lücke zwischen T44-01 und `CompetitionPlanningController::registrationAction` ist für die persönliche Zusage geschlossen. Der neue Aufruf `POST /api/v1/competitions/{competition}/registrations/{registration}/accept` ist nur für das selbst nominierte, aktive Vereinsmitglied bei offener Frist und Status `nominated` oder `pending_confirmation` verfügbar. Für Kinder unterhalb der im Projekt vorgesehenen Einwilligungsgrenze greift `MinorSafety::hasResolvedGuardianConsent`. Ein fremdes Konto kann auch mit einer übermittelten Nutzer-ID keine Zusage stellvertretend abgeben.
- Die Rückmeldung ist freiwillig. Sie ändert weder Meldestatus noch Zahlungsstand und erzeugt keine Kalenderantwort. Die Web- und Flutter-Ansichten zeigen die persönliche Zusage, die Wettkampfverwaltung sieht die Anzahl der zugesagten Personen. Eine Absage oder ein Wechsel der Kalenderteilnahme sind damit nicht eingeführt.
- Die eigene Zusage wird als einzelner Wahrheitswert im vorhandenen Metadatenfeld des zugehörigen Kadereintrags gespeichert. Andere Metadaten bleiben erhalten. Es gibt keine zusätzliche Kopie der Nutzer-ID oder der Lizenz, keine neue Tabelle und keine eigene Aufbewahrungsfrist. Die Löschung folgt dem Kadereintrag. Die Rechtsgrundlage und Löschfrist dieser Rückmeldung sind vor Produktivfreigabe im bestehenden Datenschutzverfahren fachlich zu bestätigen.
- Bei abgelaufener Frist zeigen Web und Flutter den Grund für die fehlenden Aktionen an. Ein während der Eingabe geänderter Termin wird zusätzlich vom Server geprüft. Der bisherige Verweis aus `CompetitionRegistrationWorkflowService::notifyManagers` auf `/competitions/{id}` hatte am 14.12.2026 in `routes/auth.php` keine Webroute. Neue Benachrichtigungen verwenden die vorhandene Planungsroute mit Vereins- und Wettkampf-ID. `Planning/Index.vue` öffnet nur einen Wettkampf, den die geladene Vereinsliste enthält.

### T44-01 · Verbundener Webtest bestanden

Edge 158.0.4370.61, Desktop 1440 × 900, Tablet 768 × 1024 und Smartphone 390 × 844. **3/3** mit drei getrennten Sitzungen pro Format. Das Trainerkonto nominierte Alex mit 1.500 Cent. Alex sagte persönlich zu und sah weder Gebühr noch Prüfrechte. Das Trainerkonto sah eine Zusage, prüfte die Lizenz und konnte keine Zahlung buchen. Das Finanzkonto konnte weder stellvertretend zusagen noch vor der Zahlung bestätigen. Nach der lokalen Zahlungsmarkierung bestätigte es dieselbe Meldung. Die erneut geöffneten Detailseiten zeigten dieselbe Person und Meldungs-ID. Eine zweite Nominierung derselben Kader-ID scheiterte mit HTTP 422. Die Liste enthielt weiterhin genau eine bestätigte Meldung mit Zahlungszeitpunkt.

Die drei vorhandenen In-App-Benachrichtigungen für das Trainerkonto zu Nominierung, gültiger Lizenz und Bestätigung wurden über die angemeldete API geprüft. Alle drei enthielten dieselbe Wettkampf- und Meldungs-ID. Das Öffnen des Webziels aus den Benachrichtigungsdaten zeigte die zugehörige bestätigte Meldung. Die Benachrichtigungsübersicht selbst, mobile Deep Links und externe Zustellung waren nicht Teil des Tests.

```powershell
node node_modules/@playwright/test/cli.js test -c tmp/qa13-lineup/live.config.cjs tests/Browser/competition-registration-live.spec.mjs --grep T44-01
```

### T44-02 · Verbundener Webtest bestanden

Edge 158.0.4370.61, Desktop 1440 × 900, Tablet 768 × 1024 und Smartphone 390 × 844. **3/3** mit echten Formularen und Laravel-Antworten. Die bis einschließlich zum ersten Wettkampftag gültige Lizenz führte vor Meldeschluss zu „Bestätigung ausstehend“ und „Lizenz gültig“. Die abgelaufene Lizenz führte zu „Abgelehnt“ und „Lizenz ungültig oder fehlend“. Ein zweiter Wettkampf blieb im Browser geöffnet, während der Meldeschluss über die angemeldete API in die Vergangenheit verschoben wurde. Beide Nominierungsversuche erhielten HTTP 422 mit „Die Meldefrist ist abgelaufen.“. Beim erneuten Öffnen fehlte die Nominierungsschaltfläche. Die Liste enthielt keine neue Meldung.

```powershell
node node_modules/@playwright/test/cli.js test -c tmp/qa13-lineup/live.config.cjs tests/Browser/competition-registration-live.spec.mjs --grep T44-02
```

### Weitere gezielte Prüfungen

- PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, temporärem Schlüssel, Array-Mailer, synchroner Queue und SQLite `:memory:`. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/CompetitionGameLineupTest.php tests/Feature/PlanningWorkflowsTest.php tests/Feature/CompetitionSportPlanningTest.php tests/Feature/CompetitionRegistrationWorkflowTest.php` bestand mit **33 Tests und 391 Assertions**. Geprüft wurden auch zwei nominierte Personen in derselben Meldung, fremde Konten, eine manipulierte Nutzer-ID, Wiederholung, Einwilligung und Widerruf, Fristablauf sowie bestätigte, zurückgezogene und abgelehnte Meldungen. PHP meldete zwei veraltete session.sid-Einstellungen.
- Node 26.13.1. `node --test --test-concurrency=1 tests/Frontend/competitionLabels.test.mjs tests/Frontend/planningWorkflows.test.mjs` bestand mit **22/22**.
- Zentraler Flutter-Lauf unter `mobile/airmius_mobile` mit **20/20** für `flutter test --no-pub --concurrency=1 test/competition_registration_labels_test.dart test/planning_mobile_test.dart`. Die Widgetprüfung betätigt die Schaltfläche für die eigene Zusage, prüft die Anzeige danach und das Ausblenden der Schaltfläche für andere Konten und bestätigte Meldungen in DE, EN, FR und AR bei 320 × 800 und 160 % Schrift. `flutter analyze --no-pub lib/screens/competition_planning_screen.dart lib/screens/competition_registration_tile.dart test/competition_registration_labels_test.dart` ergab keine Befunde. Die Flutter-Tests liefen mit simulierten Antworten. Ein physisches Gerät und ein verbundener App-Durchlauf bleiben offen.
- Beim ersten Browserlauf fehlten den eigens angelegten Testkonten Pflichtfelder für das Profil. Die Konten im Test werden nun vollständig angelegt. Beim ersten Fristvergleich erfasste der Prüfer zusätzlich zum fachlichen Hinweis das allgemeine Formularfeedback. Er prüft jetzt gezielt den angezeigten Fristgrund. Die wiederholten Läufe verwenden weder gemeinsame Testdaten noch den gemeinsamen QA-Server.
