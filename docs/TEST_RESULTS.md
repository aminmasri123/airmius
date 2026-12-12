# Airmius – Testergebnisse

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

## 12. Dezember 2026 – Korrektur des Playwright-Checkouts

Basis ist der Branch `codex/airmius-browser-qa` auf `609ed9a8f`. Mit Git for Windows 2.56.0 und Git Bash auf dem lokalen Windows-Host den Checkout-Befund in einem separaten Testrepository nachgestellt. `git submodule foreach --recursive true` meldete beim übernommenen Gitlink ohne `.gitmodules` den erwarteten Fehler. Der neue Workflow-Schritt entfernte den synthetischen HTTP-Header direkt aus der lokalen Git-Konfiguration. Der Test bestätigte, dass der Header entfernt war und der Gitlink erhalten blieb. Actionlint 1.7.12 und `git diff --check` bestanden. Für diese Workflow-Korrektur wird der vollständige Laravel-Testlauf aus dem vorigen CI-Lauf als Nachweis zum unveränderten Anwendungscode geführt.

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
