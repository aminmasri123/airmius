# Airmius – Changelog

## 12. Dezember 2026 – Flutter-Regressionen repariert

- Die Push-Registrierung behandelt Fehler bei der Anmeldung wieder im vorgesehenen Hintergrundablauf und prüft bei jedem Wiederholungsversuch die gespeicherte Zustimmung.
- Sitzungsformulare, Mitgliederverwaltung, Website-Anfrage und Profilaktionen passen sich an schmale Fenster und große Schrift an. Der Mitgliedseditor gibt seine Controller nach der Schließanimation frei.
- Der Sponsor-Arbeitsbereich zeigt den Prüfstatus und hinterlegte Korrekturhinweise wieder an. Die Vereinsnavigation bietet wieder den Einstieg in das persönliche Sport-Matching.
- Die Widget-Tests öffnen aktuelle Dialoge, Seiten und Auswahlfelder. Die API-Fakes bilden unter anderem Rechnungsaktualisierung, Club-Berechtigungen, Benachrichtigungen und den Upload ins ausgewählte Team ab. [Testergebnisse](TEST_RESULTS.md).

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
