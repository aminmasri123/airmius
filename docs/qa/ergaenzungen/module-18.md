# Modul 18/19 – ergänzende Integrationsprüfung

14.12.2026 · Windows · c7b9165e1 · c286 · Auftrag auf Tarifwechsel und Menü eingegrenzt. Nur Dokumentation.

## Statische Prüfung T03-04/09, T31, T35-03/05

- app/Http/Middleware/HandleInertiaRequests.php (activeSubscriptionsFor) und app/Services/PlanFeatureService.php verwenden grantingAccess und wählen je target_actor die höchste berechtigte Abo-ID. app/Models/Concerns/HasSubscriptionEntitlements.php schließt gesperrte Zugänge aus. Bei mehreren Zielgruppen unterscheiden sich die Auswahlkriterien für das angezeigte aktuelle Abo (Periodenende) und den Speicherplan (Speichergröße). Kein bestätigter Fehler.
- resources/js/composables/useAirmiusShellNavigation.js liest navigation_modules.enabled und berücksichtigt subscriptions.view für den Betriebsbereich. mobile/airmius_mobile/lib/screens/shell_screen.dart prüft beim Öffnen von Admin unter anderem subscriptions.manage und separat outfit-subscriptions.manage. Unterschiedliche Entscheidungspunkte. Offen bleibt, ob reine Leserechte auf beiden Clients zum richtigen Ziel führen.
- Integration nachholen mit zwei synthetischen Konten, jeweils mit und ohne Verwaltungsrecht. Bei offenem Menü Tarif wechseln, Zugriff sperren oder Periode ablaufen lassen und nach Aktualisierung sowie Kontowechsel Dashboard, Menüziel und direkten API-Zugriff vergleichen. Kaufabbruch darf keine neuen Rechte geben.

## Nebenbefund T03-10

AppMobileSearchOverlay.vue, useSavedViews.js und global_search_screen.dart ersetzen beim Laden die ganze Liste. Ein währenddessen erfolgreich gespeicherter Eintrag kann durch eine ältere Antwort aus der Anzeige verschwinden. Verdacht aus Codeprüfung, mit verzögerter GET-Antwort nach erfolgreichem POST reproduzieren. Kein Datenverlust nachgewiesen.

## Testnachweis

Unter mobile/airmius_mobile mit lokalem SDK und Offline-Cache lief flutter --no-version-check test --no-pub --concurrency=1 test/saved_views_api_test.dart --reporter expanded erfolgreich (1 Test, persönlicher API-Vertrag). Offline-Auflösung wich bei zwei Paketen vom Lockfile ab und meldete fehlende Windows-Symlink-Unterstützung. Lockfile unverändert. Kein Widget- oder Tarifnachweis.

Keine Laravel- oder Browserläufe (vendor und node_modules fehlen), keine Geräte-, Layout- oder Anbieterprüfungen im verkürzten Auftrag. Keine Matrixfreigabe.
