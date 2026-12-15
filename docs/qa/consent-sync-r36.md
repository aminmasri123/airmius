# T02-06 · Einwilligungen zwischen Web und Flutter

**15.12.2026 · Runde 36.** Ergänzung zu [Runde 25](consent-handoff.md). Im damaligen Protokoll waren Server, Edge und Flutter getrennt geprüft. Dieser Nachlauf verbindet die Webansicht und den Flutter-Datenschutzbereich mit derselben lokalen Laravel-Instanz.

## Testablauf

Das synthetische, erwachsene Sportlerkonto war gleichzeitig über die Edge-Sitzung und einen unabhängig angemeldeten Flutter-Client aktiv. Der Browser öffnete die Registerkarte Datenschutz unter den Einstellungen. Flutter zeigte `PrivacyConsentCenterScreen` und verwendete die normale Anmeldung und den echten HTTP-Transport. Beide Ansichten bezogen ihre Werte ausschließlich vom lokalen Server. Leere Dateien im jeweiligen Testordner signalisierten nur die Nummer des fertig geprüften Schritts. Die Gegenseite las weder Schalterwerte noch Sitzungsschlüssel aus diesen Dateien.

Die Ziffern stehen der Reihe nach für personalisierte Anzeigen, Werbemessung und Produktanalyse. 1 bedeutet aktiv, 0 bedeutet inaktiv. Ein Einzelschritt änderte genau einen Schalter. Für den Gesamtwiderruf wurden alle drei zuvor gemeinsam aktiviert.

| Bedienung | Im jeweils anderen Client nach Neuladen geprüft |
| --- | --- |
| Ausgangszustand | `000` |
| Edge erteilt, entzieht und erteilt erneut | `100 → 110 → 111 → 011 → 001 → 000 → 111` in Flutter |
| Flutter bestätigt „Alle widerrufen“ | `000` in Edge |
| Flutter erteilt, entzieht und erteilt erneut | `001 → 101 → 111 → 110 → 010 → 000 → 111` in Edge |
| Edge bestätigt „Alle Einwilligungen widerrufen“ | `000` in Flutter |

Nach jeder Speicherung wurden beide Oberflächen neu geladen. Edge prüfte die drei Kontrollkästchen, Flutter die drei Schalter und den Zähler. Die Tests verglichen die übertragenen Änderungen mit den erwarteten Feldern in `PUT /settings` und `PATCH /api/v1/settings`. Für den Gesamtwiderruf wurde jeweils `consents: ['all']` in `POST /settings/privacy/withdraw-consents` beziehungsweise `POST /api/v1/privacy/withdraw-consents` geprüft.

## Ausführung

Der eigene temporäre Spiegel `tmp/qa36admin` verwendete SQLite, synthetische Testkonten, abgefangene E-Mails und blockierte externe Aufrufe. Die Prüfung nutzt das reguläre Konto `sportler@airmius.test` aus dem Browser-QA-Setup. Der gesonderte Seed für Abolisten ist nicht erforderlich. Beide Anwendungen prüfen vor Anmeldung die Adresse `http://127.0.0.1:44916` und den Antwortheader `X-Airmius-Browser-QA: isolated-sqlite`.

Für die Wiederholung im separaten Spiegel liegen `credentials.json`, SQLite und die Playwright-Konfiguration unter `tmp/qa36admin`. Der Runner entspricht dem Browser-QA-Setup auf dem genannten eigenen Port. Die Playwright-Konfiguration startet `node isolated.mjs serve`, nutzt einen Worker und die drei regulären Projektgrößen mit Kanal `msedge`. Der lokale Vite-Build enthält Anmeldung und Einstellungen. Das installierte Flutter-SDK und der bereits vorhandene Paketcache sind über `FLUTTER_ROOT` und `PUB_CACHE` verfügbar.

```powershell
$env:AIRMIUS_QA_CONSENT_SYNC='1'
$env:TEST_TOKEN='recruiting-r36consent'
$env:FLUTTER_SUPPRESS_ANALYTICS='true'
node node_modules/@playwright/test/cli.js test -c tmp/qa36admin/plans.config.cjs tests/Browser/consent-sync-live.spec.mjs --max-failures=1
dart analyze mobile/airmius_mobile/test_qa/consent_sync_bridge_test.dart
```

Der Browserfall startet pro Breite automatisch `flutter test --no-pub --concurrency=1 --reporter=expanded test_qa/consent_sync_bridge_test.dart`. Der Flutter-Test braucht die laufende Websitzung für seine Prüfschritte.

## Ergebnis und Grenzen

**3/3 verbundene Läufe bestanden** in insgesamt 2,8 Minuten. Edge mit 1440 × 900 (54,0 s), 768 × 1024 (55,3 s) und 390 × 844 (56,6 s) lief jeweils mit dem Flutter-Widget bei 390 × 844. Alle 17 Prüfpunkte pro Lauf stimmten auf beiden Seiten überein. Das Konto endete jeweils mit drei deaktivierten Schaltern. Der fehlende Nachweis der kanalübergreifenden Persistenz für T02-06 ist damit lokal erbracht.

Der erste Desktoplauf erreichte den Gesamtwiderruf im Web. Die Seite bestätigte ihn, der Test wartete auf einen falschen URL-Pfad. Nach Abgleich mit `routes/auth.php` wurde ausschließlich die Testbeobachtung korrigiert. Die Dart-Analyse und `node --check tests/Browser/consent-sync-live.spec.mjs` liefen ohne Befund.

Das sind Sitzungen mit erneuter Serverabfrage. Automatische Aktualisierungen ohne Neuladen, zeitgleiche konkurrierende Schreibvorgänge, installierte Android- oder iOS-Apps, Prozessneustarts, Offlinebetrieb und konkrete Werbeauslieferung wurden nicht geprüft. Die Wirkungen auf Recruiting-Freigaben und die Protokollierung wurden bereits in Runde 25 separat untersucht. Hier gab es keine Produktänderungen.
