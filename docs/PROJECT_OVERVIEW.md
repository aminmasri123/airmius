# Airmius – Projektübersicht

Stand der Bestandsaufnahme: 12. Dezember 2026. Grundlage ist der lokale Quellstand `fd3aa1548`. Die Aufnahme begann auf `c177627f1` mit bereits vorhandenen lokalen Änderungen, die währenddessen in `fd3aa1548` aufgenommen wurden. Den Prüfstand der Anwendung und die Grenzen der Bestandsaufnahme dokumentieren die [Testergebnisse](TEST_RESULTS.md).

## Produkt und Zielgruppen

Airmius verbindet Sportlerprofile, Community und Sportorganisation. Nutzer organisieren Training, Teams, Termine und Mitfahrten. Vereine verwalten Mitglieder, Aufgaben, Finanzen und Dokumente. E-Learning, Marktplatz, Sponsoring und Recruiting ergänzen die Sport- und Vereinsabläufe. Das Repository enthält eine Inertia-Webanwendung und eine Flutter-App für Android und iOS. Beide greifen auf dasselbe Laravel-Backend zu. Flutter nutzt vor allem die versionierte JSON-API. Die [Funktionsübersicht](FEATURES.md) führt zu den jeweiligen Einstiegspunkten.

## Technischer Bestand

| Teil | Techniken aus den Manifesten | Orientierung |
| --- | --- | --- |
| Backend | PHP `^8.2`, Laravel 12, Fortify/Jetstream, Sanctum, Spatie Permission, Socialite, Eloquent | [composer.json](../composer.json), [Routing und Middleware](../bootstrap/app.php) |
| Web | Vue 3, Inertia 2, Vite 7, Tailwind CSS 3, Ziggy, Vue I18n, Leaflet. Playwright steht lokal als Entwicklungswerkzeug für Browsertests bereit. | [package.json](../package.json), [Web-Einstieg](../resources/js/app.js), [Vite](../vite.config.js), [Browser-Setup](TEST_PLAN.md#playwright-unter-windows) |
| Flutter | Dart `^3.12.1`, Flutter, Firebase Messaging, Secure Storage und Flutter Map. Die CI gibt Flutter 3.44.5 vor. | [pubspec.yaml](../mobile/airmius_mobile/pubspec.yaml), [CI](../.github/workflows/airmius-mvp-ci.yml) |
| Daten und Hintergrundarbeit | Relationale Datenbank mit Eloquent-Migrationen, SQLite als Repository-Standard, MySQL/MariaDB als konfigurierbare Ziele, Laravel-Queues und Scheduler | [Datenbankkonfiguration](../config/database.php), [Migrationen](../database/migrations), [Scheduler](../routes/console.php) |
| Zustellung und Dienste | Laravel Reverb/Echo, Mail und Mobile Push, S3-kompatible Upload-Anbindung, Zahlungs- und Kartenanbieter | [Betriebshandbuch](AIRMIUS_PLATFORM_DELIVERY_RUNBOOK.md), [Push](PUSH_NOTIFICATIONS_RUNBOOK.md), [Anbieterverzeichnis](DATA_PROCESSING_PROVIDERS.md) |

## Orientierung im Repository

| Pfad | Inhalt |
| --- | --- |
| [`app/Http`](../app/Http), [`routes`](../routes) | HTTP-Einstiege, Middleware, Eingabeprüfung und Ausgabe von Inertia-Seiten oder API-Ressourcen |
| [`app/Models`](../app/Models), [`app/Services`](../app/Services), [`app/Support`](../app/Support), [`app/Policies`](../app/Policies) | Datenbeziehungen, Fachprozesse, Rollen und Regeln für den Objektzugriff |
| [`resources/js/Pages`](../resources/js/Pages), [`resources/js/Components`](../resources/js/Components), [`resources/css`](../resources/css) | Web-Seiten, wiederverwendbare Vue-Komponenten, Themes und Formularfeedback |
| [`mobile/airmius_mobile/lib`](../mobile/airmius_mobile/lib) | App-Einstieg, API-Client und Repositories, Screens, Widgets, Navigation und Deep Links |
| [`database`](../database), [`lang`](../lang) | Migrationen, Factories, Seeder und serverseitige Sprachkataloge |
| [`tests`](../tests), [`mobile/airmius_mobile/test`](../mobile/airmius_mobile/test), [`.github/workflows`](../.github/workflows) | PHP-, Node-, Flutter- und Deployment-Vertragstests, CI und Release-Workflows |
| [`scripts`](../scripts), [`deploy`](../deploy), [`resources/release`](../resources/release) | Hilfsprogramme, Auslieferungsskripte und Anforderungen an Release-Nachweise |

`public/build` enthält im Repository geführte generierte Web-Artefakte. Temporäre Arbeitskopien, lokale Datenbanken, Abhängigkeiten, Backups und Release-Artefakte dienen als Arbeits- oder Betriebsdaten. Für die Funktions- und Schemaübersicht sind Einstiegspunkte, Quellcode, Migrationen und fachliche Verträge maßgeblich.

Unter [`ai-office/`](../ai-office/README.md) liegt eine eigenständige lokale Anwendung für Codex-Orchestrierung und Chromium-Tests mit eigener SQLite-Datenbank und einem synthetischen Testprojekt. Sie gehört nicht zur Laravel- oder Flutter-Laufzeit von Airmius.

## Lesepfade für die Zusammenarbeit

- Einstieg und Arbeitsregeln über [AGENTS.md](../AGENTS.md) und die vorhandene [README](../README.md).
- Fachliche Navigation über [FEATURES.md](FEATURES.md), den detaillierten [Funktionsindex](FUNCTIONS_INDEX.md), das [Bedienhandbuch](Airmius_Bedienhandbuch.md) und die [rollenbezogene Klickanleitung](Airmius_Klickanleitung_Web_App_Rollen.md).
- Architektur, Datenmodell und Berechtigungen über [ARCHITECTURE.md](ARCHITECTURE.md). Oberflächenarbeit über [UI_UX_GUIDELINES.md](UI_UX_GUIDELINES.md).
- Fortschritt über die bestehende [MVP-Mikrocheckliste](AIRMIUS_MIKRO_CHECKLISTE_MVP.md), den [Backlog](BACKLOG.md), die [bekannten Fehler](KNOWN_BUGS.md) und den [Changelog](CHANGELOG.md).
- Verifikation über [Testplan](TEST_PLAN.md), [Testergebnisse](TEST_RESULTS.md) und die bestehenden [Smoke-Checks](MVP_SMOKE_TEST_CHECKLIST.md). Die [Release-Gates](../resources/release/platform_release_gates.json) enthalten Zuständigkeiten und versionsgebundene Nachweisanforderungen.
