# T33-21 · Offene Überweisungen und Nutzerabos

**15.12.2026 · Runde 36 · Beide Listen sind für die geprüften Such- und Filterwege lokal belegt.** Der Gesamtfall bleibt teilbelegt. Die Zeile „Nutzerabos und Überweisungen“ aus der [Bestandsaufnahme](admin-list-parity.md) ist für Referenzsuche und Abostatus überholt. Die [Befunde zur Rechnungsverwaltung](admin-parity-r34.md) gelten weiterhin.

## Befund und Korrektur

Im Web konnte die Verwaltung eine offene Überweisung anhand ihrer Referenz finden und die Nutzerabos nach Status eingrenzen. Die App bot diese beiden Filter nicht an. Die API ignorierte entsprechende Anfragen. Mit einer eindeutigen Referenz und vorheriger Seite 3 blieb der neue Test vor der Korrektur auf Seite 3 statt auf der einzigen Trefferseite 1.

Web und API verwenden jetzt dieselben Abfragen für die beiden Listen in `AdminSubscriptionLists`. Für die API heißen die Filter `pending_transfers_q`, `user_subscriptions_q` und `user_subscriptions_status`. Beide Suchen akzeptieren bis zu 200 Zeichen. Vor- und Nachname bleiben bei der Abosuche berücksichtigt. Die Webauswahl eines einzelnen Kontos schränkt weiterhin nur die dafür vorgesehenen Nutzerlisten ein. Die Liste offener Überweisungen bleibt eigenständig. Das Verwaltungsrecht `subscriptions.manage` bleibt erforderlich.

Flutter übernimmt die verfügbaren Status aus der Antwort. Suche und Zurücksetzen ändern jeweils die Seite der betroffenen Liste. Eine leere Trefferliste meldet in beiden Clients fehlende Treffer. Zuvor konnte die Webansicht trotz vorhandener Daten melden, es gebe keine offenen Überweisungen oder Nutzerabos. Der Webfilter übernimmt außerdem die Übersetzung der Abo-Seite für Status wie `past_due`. Andere Listen behalten ihre bisherigen Beschriftungen.

## Verbundener Ablauf

Ein frischer lokaler Laravel-Spiegel mit eigener SQLite, zufälligen Konten, abgefangener Mail und gesperrten externen HTTP-Aufrufen enthielt 51 offene Überweisungen und 51 zugehörige Nutzerabos. Das älteste Abo hatte den Status `past_due`, die übrigen 50 waren aktiv. Die Konten und Zahlungsdaten waren synthetisch. Edge und Flutter nutzten denselben Bestand mit separaten Anmeldungen desselben Verwaltungsaccounts und jeweils einem eigenen Wiederherstellungscode. Die Tests prüften vor Anmeldung den Loopback-Ursprung und den Antwortheader `X-Airmius-Browser-QA: isolated-sqlite`.

| Oberfläche | Ausgeführte Schritte und Ergebnis |
| --- | --- |
| Edge, 1440 × 900, 768 × 1024 und 390 × 844 | **3/3** im letzten Lauf. Überweisungen auf Seite 3, Nutzerabos auf Seite 2. Die exakte Bankreferenz lieferte einen Treffer und ließ die Aboseite unverändert. „Zahlung offen“ und die zugehörige E-Mail-Adresse ergaben genau das gesuchte Nutzerabo. Beide Treffer blieben nach Neuladen erhalten. Eine unbekannte Referenz und der unpassende Status „Aktiv“ ergaben zwei unabhängige Leermeldungen. „Alle“ stellte zunächst 51 Überweisungen und danach 51 Abos wieder her. Kein horizontaler Überlauf der Gesamtseite. Breite Tabellen bleiben intern scrollbar. |
| Flutter, 390 × 844, deutsche Oberfläche | **1/1** mit gerendertem `AdminBackofficeScreen` und echten HTTP-Anfragen an denselben Spiegel. Überweisungen auf Seite 3, Abos auf Seite 2, Referenz mit Randabständen suchen, „Zahlung überfällig“ auswählen und Konto suchen. Beide Karten zeigten die richtige Person. Seitenparameter, Status, leere Treffer und getrenntes Zurücksetzen wurden während der Bedienung überprüft. Danach Abmeldung. |
| Laravel, SQLite im Arbeitsspeicher | **14/14, 495 Assertions** über drei Dateien. Der neue Test prüft auch überhöhte Seiten, Suche nach Verein und Vorname, leere Schnittmenge, unveränderte Gesamtzahlen, ungültige Filter mit HTTP 422 und fehlende Abo-Listen samt Metadaten bei reinem Rechnungsrecht. |
| Flutter, simulierte Transporte | **19/19** in vier Testdateien, zusätzlich **3/3** über `admin backoffice`, darunter arabische Schreibrichtung und vergrößerte Schrift. Der neue reguläre Test prüft die Filter auf Englisch mit einer Umlautreferenz, Seitenwechsel und sichtbarem Zurücksetzen. Analyse der vier geänderten Dart-Dateien ohne Befund. |

## Testaufbau und Befehle

Der eigene, temporäre Spiegel lag in `tmp/qa36admin` auf `127.0.0.1:44916`. Runner und Router waren lokale Kopien mit eigenen Pfaden für SQLite, öffentliche Assets, Storage und Bootstrap-Cache. Nur in dieser Kopie lud `seed-plans` die Datei `tests/Fixtures/browser_qa_admin_subscription_lists.php` statt der regulären Plan-Fixture. Die zentrale Registrierung bleibt unverändert. Beim Nachstellen einen frischen isolierten Spiegel verwenden und die Fixture genau einmal laden. Sie schreibt die temporären Zugangsdaten in den privaten QA-Ordner. Den regulären Plan-Seed nicht zusätzlich laden.

Der lokale Vite-Teilbuild enthielt Anmeldung, Zwei-Faktor-Prüfung, Passwortbestätigung, Marktplatz und die Abo-Verwaltung. Die lokale Playwright-Konfiguration verwendete Edge, einen Worker, die drei Projekte `desktop`, `tablet`, `smartphone` und den genannten Ursprung. Für den ersten Lauf waren die Codeindizes 0 bis 2 für Edge und 3 für Flutter reserviert. Der Webnachlauf mit übersetzter Statusbeschriftung nutzte die nächsten drei Codes über `QA_LISTS_WEB_CODE_OFFSET=4`.

```powershell
node tmp/qa36admin/isolated.mjs setup
node tmp/qa36admin/isolated.mjs seed-plans
node tmp/qa36admin/plans-build.mjs
node tmp/qa36admin/isolated.mjs serve

# Zweite Konsole im Projektverzeichnis
$env:AIRMIUS_QA_ADMIN_LISTS='1'
node node_modules/@playwright/test/cli.js test -c tmp/qa36admin/playwright.config.cjs tests/Browser/admin-subscription-lists-live.spec.mjs --max-failures=1

# PHP 8.4 mit APP_ENV=testing, eigenem TEST_TOKEN und APP_KEY, SQLite :memory:, Mail und Cache in Arrays
php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/MobileBackofficeParityTest.php tests/Feature/AdminListParityTest.php tests/Feature/AdminSubscriptionInvoiceSearchTest.php

Set-Location mobile/airmius_mobile
flutter test --no-pub --concurrency=1 test/admin_assignment_lookup_test.dart test/admin_subscription_invoice_payment_test.dart test/native_admin_parity_test.dart test/admin_reload_test.dart
flutter test --no-pub --concurrency=1 test/widget_test.dart --plain-name 'admin backoffice'
dart analyze lib/screens/admin_backoffice_screen.dart lib/core/airmius_api_client.dart test_qa/admin_subscription_lists_bridge_test.dart test/admin_assignment_lookup_test.dart

# Separate lokale Testkonsole im Flutter-Projekt
$env:QA_BRIDGE_URL='http://127.0.0.1:44916'
$env:QA_BRIDGE_DIR=(Resolve-Path ../../tmp/qa36admin).Path
$env:APPDATA=$env:QA_BRIDGE_DIR
flutter test --no-pub --concurrency=1 test_qa/admin_subscription_lists_bridge_test.dart
```

## Grenzen

Die verbundenen Läufe waren reine Listenprüfungen. Kein Zahlungseingang wurde bestätigt, kein Abo verändert, kein Beleg erstellt und keine echte Nachricht ausgelöst. Es gab keinen Gerätelauf, keinen Neustart der installierten App, keinen Lasttest und keine vollständige Prüfung aller Adminlisten, Exporte und Detailaktionen. Die eingeschränkte Rechnungsrolle wurde serverseitig geprüft. Die Sprach- und Schriftgrößentests für das Backoffice ersetzen keine vollständige Sprachprüfung der neuen Filter. Für diese beiden Listen ist kein eigener Listenexport vorgesehen.
