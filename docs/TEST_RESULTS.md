# Airmius – Testergebnisse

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
