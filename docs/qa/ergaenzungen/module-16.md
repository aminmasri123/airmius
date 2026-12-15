# Modul 16 – Ergänzende Integrationsprüfung

14.12.2026 · Windows · c7b9165e1 · b1be/airmius · lokaler Entwurf, keine Freigabe

T12-06/07, T34/35/46. Der bisherige OrganizationJobInterestService::submit legt je Aufruf einen neuen Datensatz an. Ein API-Schlüssel zur Wiederholung schützt nicht vor einer zweiten Web-Einreichung. Im geprüften Stellenverzeichnis fehlten eigener Status und Rückzug. Die beiden Clients nutzen dieselbe Laravel-Datenbank.

Der Entwurf sperrt beim Bewerben die Stelle und prüft auf bestehende Bewerbungen desselben Kontos. Gäste werden nicht über eine unbestätigte E-Mail zusammengeführt. Web und API liefern nur eigene Bewerbungs-ID und Status an der sichtbaren Stelle. DELETE prüft Besitz und löscht die konkrete Bewerbung, außer bei hired/rejected. Erneute Bewerbung ist nach Rückzug möglich. Vor Integration Löschung gegenüber Statuswechsel, bestehende Chats, Audit, Benachrichtigungen und Aufbewahrung fachlich abstimmen.

## Prüfungen

- PHP 8.4.27, PHPUnit 11.5.56, testing, SQLite :memory:, Mail array, synthetische Daten. vendor/bin/phpunit tests/Feature/OrganizationJobAudienceTest.php --filter test_only_active --stop-on-failure. Bestanden, 1 Test mit 60 Assertions. Öffentliche und interne Sichtbarkeit, API-Bewerbung, doppelte Web-Bewerbung, eigener Status, fremder und eigener Rückzug, erneute Bewerbung und veraltete ID.
- Node 26, @vue/compiler-sfc 3.5.32 offline, parse und compileScript mit inlineTemplate für Guest/Jobs.vue sowie JSON-Schlüssel withdraw in de/en/fr/ar bestanden. git diff --check ohne Befund vor Doku.
- flutter test --no-pub --concurrency=1 test/club_job_audience_test.dart bestanden (1 Widgettest, Zielgruppenauswahl, 390 × 844). Offline nur process 5.0.5 und webdriver 3.1.0 verfügbar, Lockdatei wiederhergestellt. Windows meldete fehlende Symlink-Unterstützung bei pub get.

## Übergabe

Auf Wunsch auf kurze Ergänzung begrenzt. Keine vollständige Laufzeitprüfung der neuen Flutter-Karte oder Browserprüfung. Offen bleiben Club-Zweiteinstieg clubs_screen.dart, Gäste, Altduplikate, nicht mehr sichtbare Stellen, Fehler nach Statuswechsel, Pipeline/Chat und Kandidatensuche sowie Desktop, Tablet, Tastatur, große Schrift, RTL und Netzunterbrechung. Änderungen mit parallelem Modulstand abgleichen, keine MVP-Abnahme.
