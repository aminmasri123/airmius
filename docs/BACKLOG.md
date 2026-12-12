# Airmius – Backlog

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

## Dokumentations- und Wartungsvorschläge

| ID | Priorität | Aufgabe | Abschlussnachweis |
| --- | --- | --- | --- |
| DOC-01 | Mittel | Event-Sichtbarkeitsvertrag anhand aktueller Serien- und QR-Check-in-Pfade aktualisieren. | Alte Lückenbeschreibung abgeglichen, aktuelle Berechtigungsgrenzen und Laufzeitnachweise verlinkt. [D-02](KNOWN_BUGS.md#d-02--event-vertrag-führt-implementierte-pfade-als-lücken). |
| DOC-02 | Mittel | MVP-Rollenmatrix mit der technischen Rollenmatrix abgleichen. | Sponsor-Persona, Rollenabgrenzung und Scope-Quelle ausdrücklich dokumentiert. [D-01](KNOWN_BUGS.md#d-01--mvp-rollenmatrix-ohne-sponsor-persona). |
| TECH-01 | Niedrig | Browserslist-Daten und den im Web-QA-Bericht genannten Build-Hinweis in einem freigegebenen Wartungsaufgabenumfang überprüfen. | Build- und Frontend-Ergebnis am gewählten Stand protokolliert. |

Bei Folgearbeiten Status, Verantwortliche und Nachweis ergänzen. Für funktionsübergreifende Transparenz die referenzierten Fach- und Release-Dokumente mitpflegen.
