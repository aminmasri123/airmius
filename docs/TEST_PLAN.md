# Airmius – Testplan

Für den bereitgestellten PDF-Prüfkatalog führt die [Webprüfmatrix](qa/airmius-web-pruefmatrix.csv) Fall-ID, Schritte, Erwartung, verantwortliche Rolle und aktuellen Nachweis. Die [Webabnahme](qa/AIRMIUS_WEB_ABNAHME.md) verbindet die priorisierten Fälle mit den Live-Berichten des AI Office.

## Testumgebung

Verwende getrennte, freigegebene Testkonten und synthetische Daten. Richte zwei unabhängige Vereine, getrennte Teams und je nach Vorhaben Sponsor- und Familienkontexte ein. Die vorhandenen Rollen und die sichere Anlage beschreibt [TEST_ACCOUNTS.md](TEST_ACCOUNTS.md). Bevor ein Test Anwendung oder Provider startet, wirksames Umgebungsprofil, Datenbankverbindung, Konfigurationscache, Speicher, Mail, Queue und Providerziele kontrollieren. Die Arbeitsregeln und Zustimmungspflichten stehen in [AGENTS.md](../AGENTS.md).

Für Laravel SQLite im Speicher oder eine dedizierte, freigegebene Testdatenbank verwenden. Der lokale [PHPUnit-Stand](../phpunit.xml) ist bei der Bestandsaufnahme auf SQLite `:memory:` mit Array-Treibern für Cache, Sitzung und Mail sowie synchroner Queue eingestellt. Der lokale Stand enthält dabei vorbestehende Änderungen. Externe Dienste simulieren oder ausdrücklich freigegebene Staging-/Sandbox-Ziele einsetzen. Für MariaDB/MySQL-spezifische Effekte, Abfragepläne und Sperrverhalten zusätzlich auf dem vorgesehenen Datenbanktyp prüfen.

### Lokale Airmius-Instanz für Browsertests

Im Laravel-Hauptverzeichnis mit installierten Composer-Abhängigkeiten und gebauten Web-Assets starten. Der erste Start legt unter `tmp/browser-qa` eine eigene SQLite-Datei und synthetische Konten an. Weitere Starts verwenden denselben Stand. `setup` führt bei Bedarf nur die Einrichtung aus. `serve` startet die lokale Instanz auf `http://127.0.0.1:43211`. Der laufende Server lässt sich mit Strg+C beenden.

```powershell
node scripts/browser-qa.mjs setup
node scripts/browser-qa.mjs serve
```

Die Instanz bindet an Loopback und nutzt eigene Sitzungen, Testdateien und Laravel-Caches. E-Mails bleiben im Array-Treiber, die Queue läuft synchron und der Laravel-HTTP-Client blockiert nicht ausdrücklich simulierte Anfragen. Browser-Szenarien ebenfalls auf die lokale Origin beschränken, falls Seiten externe Inhalte oder Integrationen anbieten. Im frischen Browserkontext vor dem ersten Login im Cookie-Dialog „Nur notwendige“ wählen. [Startskript](../scripts/browser-qa.mjs), [Testkonten](TEST_ACCOUNTS.md#lokale-browser-qa-konten).

## Automatisierte Prüfebenen

| Ebene | Einstieg | Umfang |
| --- | --- | --- |
| PHP Unit | `php artisan test --testsuite=Unit` oder gezielt `php artisan test --filter Klassenname` | Unterstützende Funktionen und Quellverträge, z. B. Rollenmatrix, SEPA, Upload- und Modulverträge. Reine PHPUnit-Tests können direkt ohne Laravel-Bootstrap laufen. [Unit](../tests/Unit) |
| PHP Feature | `php artisan test --testsuite=Feature`, für einen gesamten Lauf `php artisan test` | HTTP/API, Policies, fachliche Übergänge und Nebenwirkungen. Einzelne Verträge benötigen gebaute Web-Assets. [Feature](../tests/Feature), [CI](../.github/workflows/airmius-mvp-ci.yml) |
| Web-Frontend | `node --test "tests/Frontend/*.test.mjs"` und `npm run build` | Node-/Vue-Verträge, Renderzustände und Web-Build. Build in dafür vorgesehener Arbeitskopie oder isoliertem Ausgabeordner ausführen. [Frontend](../tests/Frontend) |
| Flutter | Unter `mobile/airmius_mobile` `flutter analyze --no-fatal-infos` und `flutter test` | Widget-, Lokalisierungs-, Workflow-, Modell- und API-Vertragstests. [Mobile-Tests](../mobile/airmius_mobile/test) |
| Deployment-Verträge | `node --test tests/Deployment/buildManifest.test.mjs` und `bash tests/Deployment/hostingerRelease.test.sh` | Manifest und Auslieferungsskript mit Testfixtures. Für echte Deployments gilt die Zustimmungspflicht. [Deployment-Tests](../tests/Deployment), [CI](../.github/workflows/hostinger-deploy.yml) |
| Browser und Geräte | [Lokales Playwright-Setup](#playwright-unter-windows), [Browser-Skripte](../tests/Frontend), [mobile Testanleitung](MOBILE_TESTHANDBUCH_T29_T40_EINZELTESTER_2026-10-15.md), [Realgeräte-Runbook](../mobile/airmius_mobile/store_listing/release/real_device_smoke_test_runbook.md) | Bedienung, Navigation, Konsole, responsive Zustände und reale Plattformintegration. |

Der Codebestand zum Stichtag enthält 45 PHP-Dateien in `tests/Unit`, 429 in `tests/Feature`, 50 Node-Testdateien `*.test.mjs` und 131 Flutter-Dateien `*_test.dart`. Die Zahlen zählen Dateien. Exakte Tests, Assertions und Status kommen aus dem ausgeführten Werkzeug. Die Release-Baseline und ihre Blocker-Regeln stehen in [README.md](../README.md) und der [MVP-Smoke-Checkliste](MVP_SMOKE_TEST_CHECKLIST.md).

### Playwright unter Windows

Nach der Installation der npm-Abhängigkeiten im Laravel-Hauptverzeichnis Chromium lokal herunterladen. In jeder PowerShell-Sitzung, die diesen Browser installiert oder verwendet, `PLAYWRIGHT_BROWSERS_PATH` auf `0` setzen. Playwright speichert den Browser dann unter `node_modules/playwright-core/.local-browsers`. Nach einem Neuaufbau von `node_modules` den Download erneut ausführen. [Playwright-Dokumentation](https://playwright.dev/docs/browsers#hermetic-install).

```powershell
$env:PLAYWRIGHT_BROWSERS_PATH = '0'
npm.cmd exec -- playwright install chromium
npm.cmd exec -- playwright --version
```

Für den Installationscheck genügt ein synthetisches HTML-Formular ohne externen Zugriff. Das vorhandene [T27-Browser-Skript](../tests/Frontend/workAutomation.browser.mjs) benötigt eine separat vorbereitete, isolierte Airmius-Instanz mit synthetischen Testdaten und den passenden Fixtures. Dafür gelten die Anforderungen an die [Testumgebung](#testumgebung).

### Playwright-Browserlauf

`npm.cmd run test:browser` führt den [Airmius-Smoke-Test](../tests/Browser/airmius.spec.mjs) aus. Playwright verwendet die isolierte Instanz auf `127.0.0.1:43211` oder startet sie bei Bedarf. Vor der Anmeldung prüfen die Tests die Umgebungskennung unter `/up` und beschränken den Browserverkehr auf diese Origin. Die drei Chromium-Profile verwenden 1440×900, 768×1024 und 390×844 Pixel. Tablet und Smartphone emulieren Touch. Die Smoke-Tests laufen auf Deutsch. [Konfiguration](../playwright.config.mjs), [Playwright-Webserver](https://playwright.dev/docs/test-webserver).

```powershell
npm.cmd run build:browser-qa
npm.cmd run test:browser
npm.cmd run test:browser -- --project=smartphone --headed
npm.cmd exec -- playwright show-report tmp/browser-qa/playwright-report
```

Der Browser-Build legt neue Assets unter `public/browser-qa-build` ab und lädt seine Umgebungsdateien unter `tmp/browser-qa`. Die lokale Testinstanz bevorzugt dieses Manifest. Der Browserlauf prüft Gastumleitung, Anmeldung, Passwort-Link, Cookie-Dialog, Sprachwechsel mit RTL, den verweigerten Zugriff eines Sportlers auf die Mitgliederverwaltung sowie den eigenen Vereinskontext des Vereinsverantwortlichen. Screenshots der Anmeldung und Mitgliederverwaltung liegen im lokalen HTML-Bericht unter `tmp/browser-qa`. Der [MVP-Workflow](../.github/workflows/airmius-mvp-ci.yml) baut diese Assets und führt die Suite im eigenen Chromium-Job aus.

## Rollenbasierter Durchlauf von Free zu Premium

| Phase und Konto | Prüffälle und erwarteter Nachweis |
| --- | --- |
| 1. Gast und Registrierung | Öffentliche Start-, Preis-, Vereins-, Blog-, Job- und Marketplace-Seiten, Sprachwechsel, Anmeldung und Abmeldung, E-Mail-Registrierung, Passwortreset und freigegebenes OAuth überprüfen. Navigation und Weiterleitungen folgen dem vorgesehenen Ablauf. |
| 2. Free-Nutzer | Profil und Bild, Adresse, Sprache, Sicherheit, Suche, Feed inklusive Reaktionen und Kommentare, Freunde/Folgen, Chat und Benachrichtigungen testen. Free-Aktionen bleiben nutzbar. Premium-Grenzen werden verständlich vermittelt und serverseitig durchgesetzt. |
| 3. Free-Vereinsadmin | Verein und Team anlegen oder öffnen, erlaubte Einladungen und Termine ausführen und Planlimits bewusst erreichen. Die Zielaktion wird fachlich korrekt begrenzt und erhält nachvollziehbares Feedback. |
| 4. Premium-Nutzer | Freischaltung, Zahlung und Rechnung sowie Kündigung oder Ablauf prüfen, soweit vorgesehen. Anschließend die Free-Basisfunktionen erneut prüfen. |
| 5. Premium-Vereinsadmin | Mitgliederverwaltung, Beitragsläufe, Rechnungen, SEPA, DATEV, gültige und ungültige Importe/Exporte, Bankabgleich und offene Zahlungen prüfen. Fachwerte, Rechte und verständliche Fehlertexte dokumentieren. |
| 6. Plattform-Admin und System | Administration, Moderation, Sperren, Meldungen, Abo-Pläne, Rechnungen, Mailvorlagen, Cron und Webhooks mit Testdaten prüfen. Den Gegenversuch mit unberechtigter Rolle und den Auditnachweis einschließen. |

Bei tabellarischer Durchführung nach Testphase sortieren und pro Fall Voraussetzung, Testdaten, Schritte, Status und Fehlernotiz erfassen. Bei Fehlern Route, Testrolle, Eingabe und gegebenenfalls einen bereinigten Screenshot-Verweis angeben. Die vorhandene [rollenbezogene Checkliste](Airmius_Testcheckliste_Web_App_2026-09-29.md) enthält detaillierte Szenarien. Der [Matrixgenerator](../scripts/create_use_case_test_matrix.php) ist bei Bedarf die Quelle für CSV- und XLSX-Ausgaben. Das [technische Testinventar](Airmius_Testinventar_2026-09-29.md) und sein [JSON-Snapshot](Airmius_Testinventar_2026-09-29.json) beschreiben den Stand vom 29. September 2026.

Die frühere Beschreibung der Prüfreihenfolge ist als historische Quelle verfügbar. [Ursprünglicher Free-/Premium-Testplan](Airmius_Testplan_Free_Premium.md).

## Regression rund um die Änderung

| Prüfdimension | Abdeckung |
| --- | --- |
| Funktion und Daten | Erfolgs-, Fehler- und Leerzustand, bestehende Daten, validierte Eingabe, Rückkehr zur Seite und verknüpfte Folgen prüfen. Bei Geld, Jobs und Webhooks Wiederholung, parallele Verarbeitung und erlaubte Statuswechsel berücksichtigen. |
| Rollen und Mandanten | Eigentümer, erlaubte Rolle, Rolle mit zu wenig Rechten, fremder Verein/Team und Gast prüfen, soweit relevant. Direkten Zugriff und benachbarte Objekte, Listen und Exporte, Sichtbarkeit/Download sowie Rechteentzug einbeziehen. |
| Datenschutz | Bei betroffenen Abläufen die Sichtbarkeit in Oberfläche und API, den Datenumfang in Exporten und Protokollen sowie Löschung oder Aufbewahrung anhand der dokumentierten Vorgaben prüfen. [Datenschutzrechte](PRIVACY_RIGHTS_PROCESS.md). |
| Kinder- und Jugendschutz | Betroffene Sichtbarkeits-, Kontakt- und Meldewege mit synthetischen Konten für Minderjährige, zugeordnete Erziehungsberechtigte und erwachsene Konten ohne Zuordnung prüfen. Einwilligung, Verweigerung und Widerruf abdecken, soweit der Ablauf sie verwendet. [Legal Review Pack](LEGAL_REVIEW_PACK.md). |
| Sportarten | Bei sportartübergreifenden Änderungen repräsentative Fälle aus Einzel- und Teamsport ausführen, sofern beide betroffen sind. Bei sportartspezifischem Verhalten die betroffenen Disziplinen und die jeweils geltenden Fachregeln prüfen. [Sportartenkatalog im Repository](../database/seeders/SportsSeeder.php). |
| Web und Flutter | Geänderte Web-Routen, API-Vertrag und App-Einstiege nachvollziehen. Desktop, Tablet, Smartphone, relevante Flutter-Ziele und Deep Links abdecken. [UI/UX-Prüfmatrix](UI_UX_GUIDELINES.md#abnahme-auf-web-und-app) |
| Barrierefreiheit und Sprache | Tastatur, Fokus, Beschriftungen, Statusmeldungen, Kontrast, Zoom/Reflow, DE/EN/FR/AR und RTL passend zum Umfang prüfen. Menschliche und reale Geräteabnahmen gemäß Release-Gate führen. |
| Hintergrund und Zustellung | Queue, Benachrichtigung, Push, Mail oder Audit im Test nachvollziehen, wo eine Änderung sie auslöst. Für echte Integrationsnachweise den freigegebenen Staging-/Sandbox-Plan verwenden. [Betriebshandbuch](AIRMIUS_PLATFORM_DELIVERY_RUNBOOK.md) |

Ergebnisse pro Lauf in [TEST_RESULTS.md](TEST_RESULTS.md) erfassen. Verwende die Status `bestanden`, `fehlgeschlagen`, `übersprungen`, `blockiert`, `nicht ausgeführt` oder `nicht anwendbar` mit Begründung.
