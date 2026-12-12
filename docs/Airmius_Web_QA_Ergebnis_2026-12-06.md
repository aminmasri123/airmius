# Airmius Web-QA-Ergebnis — 2026-12-06

## Ergebnis

Der bestehende Web-Stand wurde auf Architektur, zentrale Nutzerflüsse, Frontend-Verträge, PHP-Featurebereiche, Browserzustände und responsive Darstellung geprüft. Die lokale Web-Qualität ist belastbar; eine vollständige Release-Freigabe ist wegen ausdrücklich externer Abnahmen noch nicht möglich.

## 1. Bestand und Umfang

- Laravel 12, Inertia/Vue 3, Vite/Tailwind.
- Webumfang: öffentliche Landingpage, Auth-Dashboard, Events, Training, Planung, Ernährung, Sportkarte, Dateien, Benachrichtigungen und Vereins-Cockpit.
- Die QA-PDF nennt 490 manuelle Prüffälle, 791 bestandene Einzeltests und 83 Browser-Prüfpunkte.
- Die PDF weist für den Web-Browser die Breiten 360, 390 und 1280 Pixel aus.

## 2. Umgesetzte lokale Verbesserungen

1. Dashboard-Events liefern die Event-Zeitzone an das Frontend und formatieren Datum/Uhrzeit in dieser Zone.
2. Das Club-Cockpit zeigt den gemeinsamen Aufgaben-/Kalenderbereich für alle fachlichen Ansichten außer Übersicht und Setup konsistent.
3. Die PHPUnit-Testumgebung setzt `UPLOAD_URL` deterministisch auf den lokalen Storage-Endpunkt.
4. PHPUnit erzwingt die isolierten Testwerte für Datenbank, Cache, Session, Mail, Queue und Laufzeitflags gegenüber den Produktionswerten aus `.env`.

Bei der Integration auf `main` am 12. Dezember 2026 blieb SQLite im Speicher die Standarddatenbank für PHPUnit. Die Datenbankwerte können für die dedizierte MariaDB-Prüfung im [Hostinger-Workflow](../.github/workflows/hostinger-deploy.yml) über die Prozessumgebung gesetzt werden.

## 3. Verifizierte lokale Evidenz

- Frontend-Suite: 198 Tests bestanden.
- PHPUnit Unit-Suite: 141 Tests, 2025 Assertions, bestanden.
- PHPUnit Feature-Suite über den normalen Konfigurationspfad: 3629 Tests, 89281 Assertions, bestanden; 7 bewusst übersprungen.
- Feature-Bereiche wurden in alphabetischen Gruppen vollständig über die 429 Feature-Dateien geprüft; die zuletzt ausgeführten Gruppen deckten Team/Trainer, Training, 2FA, Upload, Datenschutz, WCAG, Websites und Work-Management ab.
- `npm run build`: erfolgreich.
- `git diff --check`: erfolgreich.
- Release-Preflight: lokale Repository-Gates für PHP, Lokalisierung, Assets, Delivery/Performance/CI, Security-Privacy und Rollout-Verträge bestanden; externe Gates bleiben offen.
- Live-Browser: Landingpage, Dashboard, Events, Benachrichtigungen, Training, Planung, Ernährung, Sportkarte und Dateien ohne sichtbare Browserfehler geprüft.
- Live responsive: 360×800 und 390×844 ohne horizontalen Overflow; mobile Navigation und leerer Dateien-Zustand vorhanden; Upload-Dialog benannt, ohne Datei korrekt deaktiviert und schließbar.

## 4. Offene Befunde und Freigabegates

- Vollständiger SMTP-Block: Der lokale SMTP-Versand funktioniert außerhalb der Sandbox im ersten Testfall; weitere Fälle sind durch SQLite-Testisolierung und Loopback-/Sandbox-Bedingungen nicht vollständig reproduzierbar.
- Staging-HTTP/Cache/Proxy, Provider-Smokes für SMTP/Firebase/Stripe/PayPal und produktionsnahe MySQL-/Performancebeobachtung fehlen.
- Echte Android-/iOS-Geräte, native Assistive-Technologien, vollständige RTL-/Native-Language-Abnahme und manuelle WCAG-2.2-AA-Abnahme fehlen.
- Legal-/DPIA-Freigabe, unabhängiger Penetrationstest, 3–5-Vereine-Pilot und gestufte 5/25/100-%-Beobachtung fehlen.

## 5. Freigabeentscheidung

`NO_GO` für eine externe Produktionsfreigabe. Der lokale Web-Code ist weitergabefähig für die nächsten Staging- und Abnahmephasen; die offenen Punkte sind überwiegend externe Nachweise und nicht durch weitere lokale UI-Tests ersetzbar.

## 6. Priorisierte Restliste

- **Kritisch, lokal:** keine reproduzierten Datenverlust-, Fremddaten- oder Authentifizierungsfehler.
- **Hoch:** SMTP-Integration als vollständiger Drei-Fall-Lauf, reale Provider-Smokes, Staging-HTTP und produktionsnahe Datenbank-/Performancebeobachtung.
- **Hoch:** echte Android-/iOS-Abnahme, manuelle WCAG- und Assistive-Technology-Prüfung sowie Legal-/DPIA-/Penetrationstest-Freigaben.
- **Mittel:** 3–5-Vereine-Pilot und 5/25/100-%-Rolloutbeobachtung.
- **Niedrig:** Browserslist-Daten aktualisieren; die Build-Warnung beeinträchtigt den aktuellen Build nicht.

## 7. Phasenprotokoll nach Zielvorgabe

### Phase 1 — Bestandsaufnahme

1. **Untersucht:** Laravel-/Inertia-/Vue-Architektur, Routen, Controller, Modelle, Services, Tests und Weboberflächen.
2. **Gefunden:** großer Webumfang mit getrenntem Mobile-Projekt; lokale Test- und Release-Verträge sind umfangreich.
3. **Priorisiert:** Testumgebungsdeterminismus und zentrale Dashboard-/Cockpit-Verträge zuerst.
4. **Geändert:** zunächst keine breite Umschreibung; Befunde wurden eingegrenzt.
5. **Dateien:** Bericht und nachfolgend die gezielten Dashboard-/Testdateien.
6. **Tests:** vorhandene Feature-, Unit- und Frontend-Suiten inventarisiert.
7. **Offen:** externe Staging-, Geräte- und Governance-Evidenz.
8. **Nächster Schritt:** vollständige Web- und Workflow-Prüfung.

### Phase 2 — Vollständiger Test

1. **Untersucht:** öffentliche und authentifizierte Kernseiten, Zustände, Rollen, Fehlerpfade, Browserkonsole und responsive Layouts.
2. **Gefunden:** Dashboard-Zeitzone und Club-Cockpit-Ansichtsvertrag waren konkrete Verbesserungsstellen; PHPUnit-Umgebung war von `.env` abhängig.
3. **Priorisiert:** funktionale/vertragliche Fehler vor visuellen Kleinigkeiten.
4. **Geändert:** drei lokale Web-/Testkonfigurationsprobleme behoben.
5. **Dateien:** `DashboardController.php`, zwei Dashboard-Vues, `DashboardDailyFlowTest.php`, `phpunit.xml`.
6. **Tests:** 198 Frontend-, 141 Unit- und 3629 Feature-Tests sowie Live-Browser-Flows.
7. **Offen:** aktivierte SMTP-Smokes und externe Abnahmen.
8. **Nächster Schritt:** Änderungen regressionsprüfen und Ergebnis dokumentieren.

### Phase 3 — Priorisierung

1. **Untersucht:** Fehlerwirkung auf Sicherheit, Daten, Kernabläufe, UX und Releasefähigkeit.
2. **Gefunden:** keine reproduzierten kritischen lokalen Sicherheits- oder Datenverlustfehler.
3. **Priorisiert:** externe Hochrisiko-Gates vor mittleren UX-/Tooling-Themen.
4. **Geändert:** keine Scheinfreigabe und keine unnötige Produktionslogikänderung.
5. **Dateien:** Priorisierung ist in diesem Bericht festgehalten.
6. **Tests:** Release-Preflight und Security-/Privacy-Audit ausgeführt.
7. **Offen:** Pilot, Provider, Geräte, Legal/DPIA, Pentest und Rolloutbeobachtung.
8. **Nächster Schritt:** Staging- und Governance-Evidenz durch zuständige Rollen.

### Phase 4 — Umsetzung

1. **Untersucht:** konkrete Ursachen und betroffene Verträge vor jeder Änderung.
2. **Gefunden:** Event-Zeitzone fehlte im Dashboard-Payload; Cockpit-Bedingung war unnötig eng; PHPUnit-Werte konnten Produktionswerte erben.
3. **Priorisiert:** kleine, reversible Änderungen mit vorhandenen Tests.
4. **Geändert:** Payload-/Zeitzonenformatierung, Cockpit-Bedingung und erzwungene PHPUnit-Umgebung.
5. **Dateien:** fünf Code-/Testdateien plus `phpunit.xml`.
6. **Tests:** gezielter Dashboard-Test und vollständige Suiten erneut ausgeführt.
7. **Offen:** keine neuen lokalen Regressionen.
8. **Nächster Schritt:** finale Qualitäts- und Arbeitsbaumprüfung.

### Phase 5 — Qualitätssicherung

1. **Untersucht:** Testresultate, Build, Browserzustände, responsive Breiten und Diff-Sauberkeit.
2. **Gefunden:** lokale Web-Gates grün; externe Abnahmen bleiben sachlich offen.
3. **Priorisiert:** Releaseentscheidung bleibt `NO_GO`, bis externe Nachweise vorliegen.
4. **Geändert:** QA-Bericht als reproduzierbare Übergabe erstellt.
5. **Dateien:** [dieser QA-Bericht](Airmius_Web_QA_Ergebnis_2026-12-06.md).
6. **Tests:** 198 Frontend, 141 Unit, 3629 Feature, Build, Browser 360/390 Pixel, `git diff --check`.
7. **Offen:** SMTP-Dreifachlauf, Staging, Provider, Geräte, WCAG, Legal/DPIA, Pentest, Pilot und Rollout.
8. **Nächster Schritt:** versiongebundene externe Abnahmen durchführen und Evidenzdateien ausfüllen.
