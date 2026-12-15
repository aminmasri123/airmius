# Modul 15 – Ergänzende Integrationsprüfung

14.12.2026 · Windows · d806 auf c7b9165e1 · Auftrag nachträglich auf Partnerschaft und Sichtbarkeit begrenzt. Kein Gesamtabschluss der Matrix.

## Befunde

- T29-04/05, T47-01. Codeprüfung in SponsorInquiryService und SponsorInquiryFlowTest. Eingehende Anfragen werden auf den gewählten Sponsor und das Leserecht begrenzt. Antworten erfordern das Partnerschaftsrecht und den Zustand pending. Die vorhandenen Fälle zu Sponsor B, Fremdverein, Antwort und Wiederholung wurden nicht ausgeführt.
- T29-06, T47-02. SponsorWorkspaceService liefert evidence_images, das Web zeigte sie bisher nicht und verlangte Text trotz Bild. Liste und Editor zeigen jetzt JPEG-Belege der gewählten Leistung. Das Audit zählt Bildbelege ohne die Bilder zu kopieren. Flutter ergänzt Bildbeschreibung, Fehleranzeige beim Bildladen und Löschhinweis. Eine Erfüllung belegt keine separate Sponsorfreigabe. Korrektur, Bestätigung und Web-Bildupload bleiben offen.
- T29-08/09, T47-03. Das Cockpit zählte auch künftige und abgelaufene aktive Kampagnen. Zusammenfassung und Deal-Zähler beachten jetzt Beginn inklusive und Ende exklusiv wie CommerceCheckoutController. Web und Flutter verwenden display_status mit Rückfall auf status. Keine Änderung der Freigabe oder Auslieferung. Deal-Zähler beruhen weiterhin auf der Auswahl der letzten zwölf Kampagnen.
- Quellenabweichung am 14.12.2026. Die historische SPONSOR_MODULE_GAP_MATRIX.md vom 26.09. beschreibt fehlende Gesprächsobjekte. SponsorInquiryService unterstützt inzwischen Anfragen mit Antwort, eine vollständige CRM-Timeline ist damit nicht belegt.

## Prüfnachweis

- Node 26, Vue 3.5.32, lokal nachinstallierte Testpakete. node --test --test-concurrency=1 tests/Frontend/sponsorEvidence.test.mjs tests/Frontend/adDelivery.test.mjs bestand 5/5. Vue-Kompilierung, Wechsel zwischen Bildbeleg, Fremd-URL und neuer Leistung, Sichtbarkeit, Ablauf, Pause, Fehler und Timer. Kein echter Browser.
- In mobile/airmius_mobile bestand flutter --no-version-check test --no-pub --concurrency=1 test/sponsor_profile_test.dart test/sponsor_profile_review_navigation_test.dart test/sponsor_contract_client_test.dart 30/30. Profil, schmale Displays, Tastatureinblendung, Prüfnavigation, Vertragsupload und Wiederholung. Offline mit process 5.0.5 und webdriver 3.1.0, Lockdatei wiederhergestellt. Kein direkter Widget-Test der neuen Cockpitanzeige.
- PHP 8.4 -l für die vier geänderten PHP-Dateien und git diff --check ohne Fehler. PHP meldete veraltete session.sid-Einstellungen. Neue Laravel-Regressionen in SponsorDeliverableManagementTest und SponsorOrganizationWorkspaceTest nicht ausgeführt. Composer wurde während der Dokumentation fertig. Nach der Auftragseingrenzung wurde kein weiterer Testlauf gestartet. Kein Datenbank- oder Providerlauf.

## Übergabe

Vor Integration mit dem Hauptchat die Änderungen an Cockpit, Workspace und Nachweisen abgleichen. Getrennte Konten für Verein, Sponsor A und Sponsor B bis zur Bestätigung prüfen. T29-01–12, T37-11, T45-06, T47-01–04 und T34/35/46 bleiben ohne vollständige Abnahme. Insbesondere Minderjährige, Messwiderruf, Budget, Projektdateien zwischen Organisationen, CRM, Agentur, echte Browser und Geräte einschließlich Tablet, RTL, großer Schrift, Tastatur und Modulwechsel sind nach der Eingrenzung offen.
