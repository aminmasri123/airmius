# Tests und Abnahme

## PDF-Webprüfwelle · 12. Dezember 2026

Im laufenden Airmius-Auftrag `f85fa705-5c26-452c-a2b4-7f61703eee21` hat Salvatore vier lokale Profile an Benjamin, Ethan, Charlotte und Amelia verteilt. **21 von 21** Browserprüfungen in Chromium auf Desktop, Tablet und Smartphone bestanden. Der Auftrag weist offene PDF-Abnahmepunkte aus. [Auftragsbericht](http://localhost:43031/api/runs/f85fa705-5c26-452c-a2b4-7f61703eee21/report)

`npm.cmd test` im aktualisierten lokalen AI Office ergab **15 von 15** bestandene Tests. Der Katalogtest prüfte die sechs neuen Profile und ihre Rollen. Playwright bestätigte zusätzlich, dass die fünf Browserprofile tatsächlich ausführbare Tests auswählen. Das Finanzprofil lief mit dem echten lokalen Runner und bestand **1 Test mit 60 Assertions** auf SQLite im Speicher. Der separate Airmius-Browserlauf prüfte den Gerätewechsel. [Airmius-Prüfprotokoll](../docs/qa/AIRMIUS_WEB_ABNAHME.md)

Der Neustart am vorhandenen lokalen Port zeigte alle sechs zusätzlichen Profile im Dialog **Einzelprüfung**. Die neu gestartete Server-Nachprüfung T48-01 wurde im bestehenden Büro Amelia zugewiesen und bestand. [Live-Nachprüfung](http://localhost:43031/api/runs/31ef612a-4670-456c-8df8-02bc8063d315/report)

Beim ersten Start von T37-10 war der Profilfilter zu eng und Playwright fand keinen Test. Der Lauf blieb blockiert. Die korrigierten Filter wählen die PDF-Fallkennungen innerhalb des vollständigen Playwright-Titels aus. Der Katalogtest überprüft diese Auswahl mit der Playwright-CLI.

Die Wiederholung im bestehenden Büro wurde Charlotte zugewiesen. Sie bestand **3 von 3** Browserprüfungen für den Trainingsablauf. [Charlottes Nachprüfung](http://localhost:43031/api/runs/41ef4b60-9fc2-4720-a3b1-34c6f4e9aba6/report)

## Umgebung

Alle lokalen Prüfungen am 12. Dezember 2026 auf Windows 11 x64, Node 26.13.1, npm 11.20.0, Playwright 1.66.0 mit lokal installiertem Chromium. Stand AI Office 0.1.0 im Arbeitsbaum auf Basis `fd3aa1548`. Je Prüflauf eigene Loopback-Ports, eigene SQLite-Datei und synthetische Eingaben. Die Windows-Tool-Sandbox benötigte eine Laufzeitfreigabe für lokale TCP-Verbindungen und echte CLI-Aufrufe.

## Befehle und Ergebnisse

| Prüfung | Ergebnis | Umfang |
| --- | --- | --- |
| `npm.cmd test` | Bestanden · 6 Prüffälle | Vue-Build, lokale Anmeldung, Ursprungsprüfung, freigegebene Projektadresse, Not-Aus, reale Chromium-Fehlerreproduktion, Diff-Freigabe, Änderung, unabhängiger Wiederholungstest, Nachweise, Persistenz, Ticket-Deduplizierung, gesperrte Weiterleitung und UI-Bedienung. Desktop 1440 × 900, Tablet 768 × 1024, Smartphone 390 × 844. |
| `npm.cmd run test:codex` | Bestanden · 1 Prüffall | Zwei echte Codex-Aufrufe über vorhandene ChatGPT-Anmeldung. Orion plant, Leo schlägt vor, gespeicherte Freigaben steuern den Ablauf. Chromium-Ergebnisse fehlgeschlagen, fehlgeschlagen, bestanden. Der Vorschlag verwendete die ausdrücklich freigegebenen synthetischen Quellausschnitte. Lauf `9fb2a6b2-c184-4904-ab98-8fbda330347d`, Ticket `BUG-0DBC4F`, abgeschlossen gegen 19:22 Uhr MEZ. |
| `npm.cmd ci --dry-run --ignore-scripts --offline --no-audit --no-fund` | Bestanden · Auflösungsprüfung | Eigenständige Sperrdatei konnte mit npm aufgelöst werden. Ein vollständiger separater Installationslauf mit neu heruntergeladenem Browser wurde nicht ausgeführt. |

Die Testdateien liegen unter [test](test/). Der reguläre Testlauf benutzt für die isolierte Prüfung der Abbruchlogik einen Testadapter. Der separate Codex-Lauf nutzt den echten Provider und prüft tatsächliche Sitzungsereignisse und Tokenmeldungen.

Ein anfänglicher lokaler Lauf meldete `EACCES` auf Loopback. Nach Freigabe wurde ein zweiter Fehler sichtbar: Playwright las seine lokale Browserkonfiguration zu früh. Der Start lädt Playwright jetzt erst nach Einrichtung des Browserpfads. Die nachfolgenden Prüfungen sind oben dokumentiert. Die automatische Freigabeprüfung hielt den ersten Live-Abnahmeversuch wegen der vorgesehenen Codeübermittlung zurück. Nach ausdrücklicher Zustimmung zur Übermittlung der Lumen-Ausschnitte wurde der reguläre Live-Abnahmelauf ausgeführt und bestanden.

## Nicht ausgeführte Prüfungen

- System-Chrome, Edge, Firefox und WebKit wurden nicht abgenommen. Die Browsernachweise stammen aus Playwright-Chromium.
- Native Android- und iOS-Tests sowie physische Endgeräte wurden nicht verwendet. Die drei Bildschirmgrößen sind Chromium-Viewports.
- Airmius-Anwendungsfälle, Rollen- und Mandantentests, Flutter, Produktionsdaten und -dienste wurden in diesem eigenständigen Auftrag nicht als Ziel verwendet.
- Mehrbenutzerbetrieb, Cloud- oder GitHub-Integration, Lasttests und Produktionsfreigabe sind außerhalb des Umfangs dieser Abnahme.

## Einsteigeranleitung · 12. Dezember 2026

**Bestanden:** PowerShell-Abgleich von 22 Beschriftungen zwischen [Anleitung](TUTORIAL.md) und Vue-Oberfläche, Prüfung der drei lokalen Links in der Anleitung, des Windows-Startpfads und des README-Einstiegs. Stand AI Office 0.1.0, Windows 11. Die Änderung betrifft die Dokumentation. Die oben dokumentierten Funktionsläufe wurden dafür nicht erneut ausgeführt.

## Airmius-Projekt und Canva-Handbuch · 12. Dezember 2026

Arbeitsbaum auf Basis `fd3aa1548`, Windows 11, Node 26.13.1, Chromium aus Playwright 1.66.0 und isolierte Airmius-Testinstanz. Die Befehle wurden von den im Büro ausgewiesenen Rollen gestartet und ihre Ergebnisse im Büro gespeichert.

| Auftrag | Ergebnis | Ausführung |
| --- | --- | --- |
| Canva-Handbuch | **Bestanden · 3/3** | `tests/Browser/sponsor-handbook.spec.mjs`, Desktop, Tablet, Smartphone. Testkonten für Sponsor und Verein. Vereinsliste, zugänglicher Name des Prüflinks, Entscheidung und Rückkehr in die Liste. |
| Sportler und Teammitglied | **Bestanden · 6/6** | `tests/Browser/team-role-handbook.spec.mjs`, je Annahme und Ablehnung in drei Browsergrößen. |
| Training, Feedback und UI | **Bestanden · je 3/3** | `tests/Browser/training-feedback-handbook.spec.mjs` für Sportler und Trainer, zusätzlich über das UI-Profil in drei Browsergrößen wiederholt. |
| Sponsorenrollen | **Bestanden · 8 Tests, 28 Assertions** | PHPUnit `tests/Feature/SponsorOrganizationWorkspaceTest.php`, SQLite im Speicher. |
| PHP- und Web-Entwicklung | **Bestanden** | PHP-Syntaxprüfung des Vereins-Controllers und Vite-Build im isolierten `browser-qa`-Modus. |
| App-Entwicklung | **Bestanden · 5 Widgettests** | Vorhandenes lokales Flutter-SDK, `flutter test --no-pub test/team_role_offers_test.dart`. |
| UX-Einstieg | **Bestanden · 6/6** | `tests/Browser/airmius.spec.mjs`, Gastweiterleitung und Sprachwechsel in drei Browsergrößen. |
| Web-Grundfunktionen | **Bestanden · 9/9** | `tests/Browser/airmius.spec.mjs`, Gastweiterleitung, Sportleranmeldung und Vereinsansicht in drei Browsergrößen. |
| Büro-Regression | **Bestanden · 7/7** | `node --test --test-concurrency=1 test/office.test.mjs` nach Vue-Build. Projektarchiv, Rollenwahl, erste Aufgabe, Browserbilder und bisheriger Lernablauf. |
| Canva-Speicherung | **Verifiziert** | Nach Zustimmung gespeichert und Seite 47 sowie Wegweiser auf Seite 24 über den Canva-Connector erneut gelesen. Der erste Auftrag ist in der lokalen Office-Datenbank abgeschlossen. |

Der erste eigenständige Sponsor-Browsertest meldete drei Fehler, weil im synthetischen Test-POST die erforderliche Sponsor-ID fehlte. Nach der Korrektur des Testaufbaus bestanden alle drei Größen. Der erste Lauf aus dem Büro kollidierte mit der bereits laufenden Testinstanz. Der Runner prüft jetzt bei einer vorhandenen Instanz den Isolationsheader. Im ersten Flutter-Aufruf fehlte die von Flutter benötigte Windows-Variable `ProgramFiles(x86)` in der weitergereichten Basisumgebung. Nach gezielter Weitergabe bestanden alle fünf Widgettests.

Native Geräte, Assistenztechnik, mobile Sponsor-App-Abläufe und produktive Daten wurden bei diesem Auftrag nicht verwendet. Die UI- und UX-Aufträge belegen die genannten Browserabläufe.

## Teamverwaltung, Entwicklungsauftrag und Canva · 12. Dezember 2026

Arbeitsbaum auf Basis `fd3aa1548`, Windows 11, Node 26.13.1, Git 2.56 und lokales Chromium. `npm.cmd test` im Ordner `ai-office` baute die Oberfläche und bestand **10 von 10 Prüfungen**.

| Bereich | Ergebnis |
| --- | --- |
| Mitarbeiter | In Chromium bei 390 × 844 Pixeln angelegt, umbenannt, einem Rollenauftrag zugewiesen, aus dem aktiven Team entfernt und wiederhergestellt. Zusätzlich Namenskonflikt, Rollenwechsel, gespeicherte Mitarbeiter-ID und abgelehnte Zuweisung eines entfernten Mitarbeiters geprüft. |
| Entwicklungsauftrag | Mit getrenntem synthetischem Git-Checkout und Testadapter geprüft: erlaubte Dateisuche, verweigerte Pfade, beide Freigaben, echte Syntaxprüfung, Diff, Schutz gegen einen abweichenden lokalen Quellstand sowie Übernahme einer geänderten und einer neuen Datei. |
| Codex | Separater echter CLI-Aufruf mit erfundenem JSON-Schema-Beispiel und abgeschalteten Werkzeugen erfolgreich. Für den Test wurden keine Airmius-Quelldateien an Codex übermittelt. |
| Canva | Lokaler Test mit synthetischer Testgegenstelle für OAuth mit PKCE, abgelehnten falschen Zustand, Bearbeitungsvorschau, Streamable-HTTP-Antwort, Speichersperre bei Not-Aus und bestätigte Speicherung. Eine Live-Verbindung wurde mangels registrierter Canva-App-Zugangsdaten nicht geprüft. |

Erste Entwicklungsprüfungen deckten auf, dass Git in einem Unterordner eines fremden Checkouts einen Diff überspringen konnte und Windows die Zeilenenden bei der Übernahme normalisierte. Der Runner prüft jetzt die tatsächliche Git-Wurzel und verifiziert den resultierenden Dateiinhalt. Der Nachtest im synthetischen Checkout bestand.

Im bestehenden Airmius-Büro wurden Mitarbeiterdialog, echte lokale Dateisuche und der Canva-Einrichtungsstatus zusätzlich in Chromium bei 1440 × 900 Pixeln geöffnet. Die Prüfung übermittelte keine Projektquellen, veränderte keine Mitarbeiter und änderte keine Canva-Inhalte.

## Automatische Zuweisung und Canva-Redaktion · 12. Dezember 2026

Windows 11, lokaler Arbeitsstand auf Basis `fd3aa1548`, temporäres Office mit SQLite und Playwright-Chromium. Unter Node 24.22.3 war der Start von `web-qa` ohne explizite Mitarbeiter-ID im Workflow reproduzierbar. SQLite brach die Abfrage der leeren ID mit `ERR_INVALID_ARG_TYPE` ab. Neue Aufträge lassen die Abfrage nun aus, solange keine ID vorliegt.

- `npm.cmd test` mit Node 26.13.1. **10 von 10 Prüfungen bestanden**, einschließlich Vue-Build.
- `node --test --test-name-pattern 'Airmius archive, automatic assignment' test/office.test.mjs` mit Node 24.22.3. **1 von 1 Prüfungen bestanden**. Der Start über das Büro weist einen Web-Grundtest automatisch Benjamin zu. Der vorbereitete Canva-Auftrag wird automatisch der Dokumentation zugewiesen. In einem neuen Auftrag lässt sich eine zweite Dokumentationskraft auswählen. Die Oberfläche zeigt Amelia als Vorprüfung und die gewählte Redaktion als Verantwortliche. Der Test prüft außerdem die Übergabe nach bestandenem Test, die abgelehnte Zuweisung an Amelia und die erforderliche Bestätigung der Geschäftsführung.

Für den Zuweisungstest wurden Desktop und Smartphone verwendet. Die Airmius-Profilrunner wurden dabei durch einen lokalen Testadapter ersetzt. Canva wurde für diesen Auftrag weder geöffnet noch bearbeitet.

## Prüfprofil und Ehrenamtsangebote · 12. Dezember 2026

Lokaler Arbeitsstand auf Basis `fd3aa1548`, Windows 11, Node 26.13.1 und Chromium. `npm.cmd run build` und `node --test --test-concurrency=1 test/office.test.mjs`: **10 von 10 Prüfungen bestanden**. Der UI-Test verwendet einen Testadapter und prüft, dass ein Auftragstext zum Ehrenamt beim Profil „Web-Grundfunktionen“ im Verlauf steht und die UI daneben das tatsächliche Profil und dessen Prüfumfang zeigt. Der Bericht weist das gewählte Profil ebenfalls aus. Die Auswahl des neuen Profils und dessen Hinweis zum offenen Mitgliedermodus wurden im Smartphone-Dialog geprüft.

Der anschließende Lauf über `POST /api/runs` mit `projectId: "airmius"` und `job: "volunteer-offer"` nutzte den echten Airmius-Runner. **3 von 3 Browserprüfungen bestanden**, jeweils für Veröffentlichung durch den Verein, Bewerbungen durch einen Sportler und Gast sowie Eingang im Recruiting-Bereich. Die drei PNG-Nachweise ließen sich über den authentifizierten Endpunkt des temporären Testbüros abrufen. [Fachlicher Prüfnachweis](../docs/TEST_RESULTS.md#12-dezember-2026--ehrenamtsangebot-und-bewerbungen-im-browser)

## Projektauftrag und Vereinsmitglieder · 12. Dezember 2026

Lokaler Arbeitsstand auf Basis `fd3aa1548`, Windows 11, Node 26.13.1 und Chromium. `npm.cmd test` baute die Office-Oberfläche und bestand **12 von 12 Prüfungen**. Der gezielte Lauf `node --test --test-name-pattern 'project lead' test/office.test.mjs` bestand unter Node 24.22.3 **2 von 2 Prüfungen**.

- Der Office-Browsertest nutzte ein synthetisches Git-Repository und einen lokalen Planungs- und Änderungsadapter. Salvatore stellte eine Rückfrage, startete Prüfungen als Benjamin und Ethan und bereitete nacheinander Teilaufträge für Leo und Luna vor. Ungültige Freigaben scheiterten. Erst die jeweilige gültige Diff-Freigabe änderte die Dateien. Nach beiden Übernahmen starteten Build und Nachprüfung automatisch. Ein zusätzlicher Test bestätigte, dass eine fehlende Datei lokal korrigiert werden kann und dabei keine weiteren Inhalte gesendet werden.
- Ein separater echter Codex-CLI-Aufruf nahm das neue Antwortschema an und lieferte eine strukturierte Rückfrage zum ausdrücklich freigegebenen erfundenen Beispiel. Er enthielt weder Airmius-Quellen noch eine Dateiliste. Ein echter Codex-Änderungsauftrag mit Airmius-Quelldateien war für diese Abnahme außerhalb der Freigabe.
- Über den normalen Projektauftrag startete ein lokaler Planungsadapter beide echten Airmius-Browserprofile. Benjamin und Ethan prüften zusammen **6 von 6 Szenarien** im isolierten Chromium. Die sechs Screenshots waren über die Auftrags-API abrufbar. Die erste Instanzprüfung lief in ein Zeitlimit. Nach Prüfung des Isolationsheaders und erhöhtem Zeitlimit bestand der Lauf. [Airmius-Testergebnisse](../docs/TEST_RESULTS.md#12-dezember-2026--projektleitung-und-ehrenamt-für-mitglieder)

## Standardauftrag und namentliche Zuweisung · 12. Dezember 2026

Lokaler Arbeitsstand auf Basis `fd3aa1548`, Windows 11, Node 26.13.1 und Chromium. `npm.cmd test` baute die Office-Oberfläche und bestand **12 von 12 Prüfungen**. Unter Node 24.22.3 bestand `node --test --test-name-pattern 'project lead' test/office.test.mjs` **2 von 2 Prüfungen**. Der Test für **Neuer Auftrag** verifizierte die Vorauswahl von Salvatore und die direkte Eingabe ohne Profilfeld. Der Wechsel von **Einzelprüfung** zum Projektauftrag behielt Text und Fokus bei 1440 × 900, 768 × 1024 und 390 × 844 Pixeln. Der lokale Testadapter prüfte die Zuweisung an Ilias und Tessa. Eine gewünschte Person mit unpassender Rolle löste eine Rückfrage aus. Für diese Änderung wurde kein externer Dienst aufgerufen.

## Codex-Anmeldung im Projektauftrag · 12. Dezember 2026

Windows 11 und Node 26.13.1, lokaler Arbeitsstand auf Basis `fd3aa1548`. Mit dem unveränderten Benutzer- und System-PATH meldete der vorherige Provider fehlende Verfügbarkeit, obwohl `codex login status` in der Codex-Umgebung eine aktive ChatGPT-Anmeldung bestätigte. Der geänderte Provider fand die ausführbare Datei im installierten Windows-Paket der Codex-App. Der Status war mit normalem Windows-PATH sowohl direkt als auch beim Start und bei der Statusabfrage eines separaten lokalen AI-Office-Servers verfügbar. Ein ausdrücklich gesetzter fehlender CLI-Pfad blieb als Konfigurationsfehler sichtbar.

`npm.cmd test` im Ordner `ai-office` bestand **13 von 13 Prüfungen**. Der Chromium-Fall prüfte die erneute Anmeldeprüfung im offenen Dialog, den erhaltenen Auftragstext und die weiterhin erforderliche Bestätigung vor dem Start. Der laufende Nutzerauftrag wurde bei der Prüfung nicht an Codex gesendet.

## Live-Ehrenamtsauftrag im virtuellen Büro · 12. Dezember 2026

Arbeitsstand auf Basis `fd3aa1548`, Windows 11, Node 26.13.1 und Chromium. Der Auftrag wurde im angemeldeten lokalen Büro gestartet und mit der echten lokalen Codex-Anbindung geplant. Der erste Plan wurde wegen eines ungültigen Textfelds abgewiesen. Die korrigierte Verarbeitung benennt Pflichtfelder, begrenzt lange beschreibende Texte und akzeptiert leere optionale Angaben.

Die erneute Planung mit der älteren Bürositzung bestand alle sechs Browserfälle, wies aber wegen zu enger Profilbeschreibungen offene Punkte aus. Das Profil beschreibt nun die überprüfte Rollenabdeckung und alle drei Bildschirmgrößen. Eine nur nach einer Korrektur gewünschte Nachprüfung wird als bedingter Folgepunkt geführt.

Ein Durchlauf hatte beim Anlegen des Angebots Browser-Zeitlimits und einen zu kurzen Wartepunkt für die Bestätigung. Er bereitete einen Entwurf zur Quellfreigabe vor. Diese wurde bei der Diagnose nicht erteilt. Der Browserfall wartet jetzt auf die Antwort zum Speichern. Zeitlimits und übersprungene Browserprüfungen zählen als nicht eindeutig und lösen allein keinen Fehlerkorrekturauftrag aus. Beim erneuten Planen bleiben alte Prüfergebnisse erhalten. `npm.cmd test` bestand **14 von 14 Prüfungen**.

Der letzte Live-Lauf im selben Auftrag `984e080f-2365-4e7c-8423-354b0f519acf` endete mit **Projektprüfungen bestanden**, **6 von 6 bestandenen Prüfungen** und leeren offenen Abnahmepunkten. Benjamin prüfte die öffentliche Variante, Ethan das Mitgliederangebot. Die bedingten Entwicklungsaufträge entfielen. Der frühere Durchlauf bleibt dokumentiert. Es wurden für diese Abnahme keine Airmius-Quelldateien an Codex übermittelt.
