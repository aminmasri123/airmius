# Airmius – Backlog

## 13.12.2026 – Airmius Gym Mode

Auf echten Geräten bei gesperrtem Display, App-Neustart, längerer Netzunterbrechung und eingeschaltetem Energiesparmodus prüfen. Ein dauerhaft laufender Hintergrunddienst und der Wechsel eines laufenden Entwurfs zwischen Geräten sind nicht Teil der lokalen Wiederaufnahme.

## 13.12.2026 – Trainer-Cockpit T15-02

T15-02 mit zwei betreuten Teams und getrenntem Trainerkonto auf Desktop, Tablet, Android und iOS prüfen. Auch RTL, Planwechsel und Feedbackversand abnehmen. Individuell fehlende Protokolle für Teilgruppen gesondert prüfen.

## 13.12.2026 – Web-Lernraum (Layout umgesetzt, Abnahme offen)

Die schmale Seitenleiste für Aufgaben und der irreführende Auswahlhinweis sind entfernt. Den erweiterten Browserfall „Kostenlosen Kurs finden“ mit echtem QA-Server nachholen. Lange Aufgaben, Abgabe, Quiz, Feedback und Zertifikate im vollständigen Seitenrahmen mit Tastatur, Zoom und RTL abnehmen.

## PDF-Webabnahme

Die [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) führt 490 Fall-IDs mit Zuständigkeiten und einzelnem Status. T02-06 benötigt für den Kanalwechsel einen App-Nachweis. Anbieterabhängige Fälle werden mit passenden Testkonten und Testanbietern geprüft. [Ablauf und erste Welle](qa/AIRMIUS_WEB_ABNAHME.md)

## Chat-Auswahl: Unterscheidung und weitere Prüfungen

- **Verbesserungsvorschlag:** Nach der lokalen Entfernung von E-Mail-Adressen prüfen, wie gleichnamige Kontakte datensparsam und insbesondere für Minderjährige eindeutig unterschieden werden können. Nutzerfreundliche Anzeige und zulässige Daten mit Produkt- und Datenschutzverantwortlichen klären.
- **Offene Prüfungen:** Chat mit Minderjährigen, Nachrichtenanfragen, Blockierungen, Realtime, weiteren Geräten, Sprachen und Flutter sowie visuelle Prüfung der Avatare ohne die Netzwerksperren der isolierten Testumgebung. [Bisheriger Test](TEST_RESULTS.md#12-dezember-2026--direktchat-und-kontakt-datenminimierung).

Stand: 12. Dezember 2026. Die Prioritäten sind Vorschläge für die nächste Planung. Die bestehende [MVP-Mikrocheckliste](AIRMIUS_MIKRO_CHECKLISTE_MVP.md) führt ihre Aufgaben und Status fort. Für Fehler und Verdachtsfälle gilt [KNOWN_BUGS.md](KNOWN_BUGS.md).

## Prüf- und Freigabeaufgaben

Die aktuelle [Release-Gate-Datei](../resources/release/platform_release_gates.json) führt zwölf Einträge mit `pending`. Zuständigkeiten und genaue Evidenzanforderungen stehen dort. Der [Web-QA-Bericht vom 6. Dezember](Airmius_Web_QA_Ergebnis_2026-12-06.md) enthält außerdem verbleibende Punkte aus seinem damaligen Prüfumfang.

| ID | Priorität | Aufgabe | Abschlussnachweis |
| --- | --- | --- | --- |
| QA-01 | Hoch | Vollständigen und reproduzierbaren Laravel-Lauf auf einer isolierten Datenbank für den Zielstand herstellen. Die in der älteren Web-QA unvollständigen SMTP-Fälle gesondert nachvollziehen. | Stand, Umgebung, Suite-Ergebnis und übersprungene oder fehlgeschlagene Fälle in [TEST_RESULTS.md](TEST_RESULTS.md). |
| QA-02 | Hoch | Staging-HTTP/Proxy/Cache, MySQL-/MariaDB-Abfragepläne, Provider-Smokes und SLO-Beobachtung für den exakten Release-Stand prüfen. | Reviewte Evidenz für `staging_http_delivery`, `mysql_query_plans`, `provider_smoke_tests` und `external_observability`. |
| QA-03 | Hoch | Reale Android- und iOS-Geräte, sprachliche Qualität in DE/EN/FR/AR, RTL und menschliche WCAG-2.2-AA-Abnahme mit Assistenztechnik prüfen. Web-Matrix um Tablet, Hoch- und Querformat erweitern. | Geräte- und Sprachmatrix mit prüfbaren Ergebnissen. Release-Evidenz für `mobile_real_devices` und die beiden Sprach-/Accessibility-Gates. |
| QA-04 | Hoch | Versionsgebundene Legal-/Datenschutzfreigabe, DPIA und unabhängige Sicherheitsprüfung nach dem bestehenden Governance-Verfahren abschließen. | Freigabereferenzen und Abschlussnachweise in der [Release-Gate-Datei](../resources/release/platform_release_gates.json). |
| QA-05 | Mittel | Pilot in drei bis fünf Vereinen und gestufte Beobachtung mit 5/25/100 Prozent durchführen, sobald die zuständigen Personen freigeben. | Reviewte Pilot- und Rollout-Evidenz nach [Runbook](STAGED_ROLLOUT_RUNBOOK.md). |
| QA-06 | Mittel | Letzte Web-Änderungen in SportMatching, Sportkarte und E-Learning gezielt auf unterschiedlichen Bildschirmgrößen sowie mit unterschiedlichen Rollen regressionsprüfen. | Je Bereich positiver Ablauf und Negativfall, etwa fremdes Angebot, private Route oder entzogener Kurszugriff. |
| QA-07 | Mittel | Erledigt am 12. Dezember 2026. Überdeckung des Passwort-Links durch die Cookie-Schaltfläche auf der mobilen Anmeldung behoben. | Passwort-Link und Cookie-Einstellungen bei 390×844 sowie in den Tablet- und Desktop-Profilen geprüft. [UI-01](KNOWN_BUGS.md#ui-01--cookie-schaltfläche-überdeckt-teil-des-passwort-links). |
| QA-08 | Lokal erledigt | Vereine können öffentlich oder nur für aktive Vereinsmitglieder veröffentlichen. Die öffentliche Variante und der Mitgliedermodus wurden im Web und an der API mit synthetischen Rollen geprüft. | [Browser-, API- und Flutter-Nachweis](TEST_RESULTS.md#12-dezember-2026--projektleitung-und-ehrenamt-für-mitglieder). |

## Dokumentations- und Wartungsvorschläge

| ID | Priorität | Aufgabe | Abschlussnachweis |
| --- | --- | --- | --- |
| DOC-03 | Hoch | Die Canva-Bedienungsanleitung für Sportler, Trainer, Vereine, Sponsoren und Tester anhand tatsächlicher Web- und App-Abläufe vervollständigen. Authentifizierte Abläufe, Berechtigungsgrenzen, Übersetzungen und Zustände in isolierten Umgebungen prüfen; echte Aufnahmen mit synthetischen Daten verwenden. | Rollen- und Funktionsmatrix mit datierten Prüfnachweisen, reproduzierbaren Schritten, gekennzeichneten Lücken und Links zu den fertigen Canva-Seiten. |
| DESIGN-01 | Mittel | Vorgeschlagene Farbpalette, Logo-Mindestgröße und Schutzraum mit den bestehenden Web- und App-Themes abgleichen und auf realen Geräten sowie in relevanten Zuständen validieren. | Dokumentierte Designentscheidung und geräte- bzw. zustandsbezogene Testergebnisse; die aktuellen Werte bleiben bis dahin Vorschläge. |
| DOC-01 | Mittel | Event-Sichtbarkeitsvertrag anhand aktueller Serien- und QR-Check-in-Pfade aktualisieren. | Alte Lückenbeschreibung abgeglichen, aktuelle Berechtigungsgrenzen und Laufzeitnachweise verlinkt. [D-02](KNOWN_BUGS.md#d-02--event-vertrag-führt-implementierte-pfade-als-lücken). |
| DOC-02 | Mittel | MVP-Rollenmatrix mit der technischen Rollenmatrix abgleichen. | Sponsor-Persona, Rollenabgrenzung und Scope-Quelle ausdrücklich dokumentiert. [D-01](KNOWN_BUGS.md#d-01--mvp-rollenmatrix-ohne-sponsor-persona). |
| TECH-01 | Niedrig | Browserslist-Daten und den im Web-QA-Bericht genannten Build-Hinweis in einem freigegebenen Wartungsaufgabenumfang überprüfen. | Build- und Frontend-Ergebnis am gewählten Stand protokolliert. |

Bei Folgearbeiten Status, Verantwortliche und Nachweis ergänzen. Für funktionsübergreifende Transparenz die referenzierten Fach- und Release-Dokumente mitpflegen.
