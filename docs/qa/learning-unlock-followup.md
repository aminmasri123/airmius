# Runde 29 · Lernfreigabe und Zahlungsabbruch

Stand 15.12.2026 im lokalen Arbeitsbaum unter Windows. Ausschließlich synthetische Konten und Datensätze, isolierte SQLite unter `tmp/qa15-learning` auf `127.0.0.1:44916`. Edge in Deutsch bei 1440 × 900, 768 × 1024 und 390 × 844. Laravel-Funktionstests separat in SQLite `:memory:` mit `APP_ENV=testing`, leerer `DB_URL`, deaktiviertem externem Versand und ohne Konfigurationscache. Keine Produktivzugriffe.

## T14-04 · Freigabe beim Lernen

Die offene zeitversetzte Freigabe aus [Runde 24](module-06.md) folgt der jeweiligen Einschreibung. [LearningProgressService](../../app/Services/Learning/LearningProgressService.php) addiert `unlock_after_days` zum `started_at` der Teilnahme. Der Abschluss der ersten Lektion ändert diesen Zeitpunkt nicht. Die nächste Lektion ist ab dem exakten Termin verfügbar.

- Der Browserlauf startet mit zwei angemeldeten Teilnehmern in eigenen Kontexten und demselben Kurs. Nur für die Testvorbereitung wurde der Beginn der ersten Einschreibung so gewählt, dass nach 75 Sekunden der erste Tag endet. Die zweite beginnt zum Teststart. Beide schließen die erste Lektion im Web ab, laden neu und sehen 50 %. Die zweite Lektion bleibt deaktiviert. Ihr Inhalt fehlt in der API, direkte Abschlussversuche über Web und API liefern jeweils 403.
- Flutter meldet sich separat an und lässt die Kursansicht während des tatsächlichen Termins offen. Nach dem Neuladen ist die Lektion für das erste Konto wählbar. Im Web erscheint sie nach dem Neuladen mit Inhalt. Ein neuer Flutter-Testprozess öffnet sie nach erneuter Anmeldung und schließt sie ab. Nach Rückkehr und Web-Neuladen zeigen beide Clients 100 %. Das zweite Konto sieht weiterhin 50 %, eine gesperrte Lektion und keinen Inhalt. Direkter Abschluss bleibt verboten. Während dieser Wartezeit wurden weder Daten noch Serverzeit umgestellt.
- Im Web war nur das Datum sichtbar. Flutter zeigte die Sperre ohne Termin und bot im geöffneten Kurs keine direkte Aktualisierung. Kursplan und Lernbereich zeigen jetzt Datum und Uhrzeit der Freigabe in der lokalen Zeitzone, in Flutter auch mit Aktualisierung im Kurs. Ohne gültigen Termin bleibt die Sperrmeldung sichtbar. Für den Zugriff gilt weiterhin die Serverantwort. Die Anzeige nennt Stunde und Minute.
- Der Laravel-Test vergleicht eine Sekunde vor dem Termin mit dem exakten Termin per Testuhr. Er prüft zusätzlich Fortschrittsversuche über Web und API, die nächste Lektion, bei zweimaligem lokalem Aufruf von `airmius:send-learning-drip-notifications` eine einzige interne Freigabemeldung und bei wiederholtem Abschluss genau ein Zertifikat für das berechtigte Konto.
- Grenzen der Prüfung sind die synthetisch vorgezogene Einschreibung, ein Flutter-Widget-Test mit echter lokaler API bei 390 × 844 und der manuell gestartete Benachrichtigungsbefehl. Kein physisches Zweitgerät, keine installierte Mobil-App und kein geplanter Produktionslauf. Die vier Sprachen DE, EN, FR und AR wurden für die Flutter-Zeitanzeige mit gültigen, fehlenden und ungültigen Werten geprüft. Der verbundene Ablauf lief auf Deutsch.

## T30-06 · Abbruch und erneuter Kauf

- Das Webformular für das letzte verfügbare Stück wurde mit Versandadresse, Zahlungsart, Mengen- und Preisprüfung sowie Zustimmung abgeschickt. Nur im isolierten Spiegel ersetzte ein Laravel-HTTP-Fake die Erstellung einer Checkout-Sitzung. Eine lokale Testseite erhielt den tatsächlich von Laravel signierten Abbruchlink. Fremdkonto 403, Käufer zurück zur Bestellübersicht. Die erste Bestellung ist storniert und hat weder aktiven Bezahlweg noch Rechnung.
- Der erneute Kauf über die Produktseite erhält eine neue Bestellnummer und bleibt unbezahlt. Auch der alte Abbruchlink ändert daran nichts. Der Laravel-Test prüft zusätzlich die Freigabe und erneute Reservierung des letzten Stücks, den alten Erfolgslink, zwei Bestellungen ohne Abschlusszeitpunkt und genau zwei simulierte Anfragen.
- Die stornierte Bestellung meldete im Web gleichzeitig offenen Versand in Bestellübersicht und Artikelzeilen. Die Anzeige unterdrückt jetzt ausschließlich den offenen Standardstatus bei Storno. Artikeltitel, dokumentierte Versandzustände, Sendungsnummern und Trackinglinks bleiben erhalten. Zwei Vue-Tests prüfen die Historie, gemischte Versandzustände und den weiterhin offenen Versand des neuen Kaufs.
- Die simulierte Web-Variante der Matrix ist geprüft. Kein Kontakt zu einem Zahlungsanbieter, keine echte Zahlung, kein Anbieter-Webhook und keine Rückkehr in eine installierte App. Der Webtest nutzt lokale Hilfsdateien im Spiegel. Der dauerhafte Laravel-Test benötigt keine Zahlungskonfiguration.

## Ausführungen

T14-04 bestand in der Endfassung in allen drei Edge-Projekten mit insgesamt sechs verbundenen Flutter-Widget-Läufen in 5,2 Minuten. Der Browser prüfte den sichtbaren deutschen Zeitpunkt im Kursplan und das maschinenlesbare Datum gegen die API. Aufnahmen vor und nach Freigabe und für beide Fortschrittsstände liegen lokal unter `tmp/qa15-learning/unlockC1`. Für die Matrix bleibt der physische Gerätewechsel offen.

T30-06 bestand nach der Anzeigekorrektur in allen drei Edge-Projekten in 1,6 Minuten, dazu beide Vue-Tests. Der Nachlauf prüfte in beiden Tabellen das Ausbleiben des offenen Versandstatus nach Storno und in der Folgebestellung dessen Anzeige. Aufnahmen von Storno und neuem Kauf liegen lokal unter `tmp/qa15-learning/pay29C`. Die lokale Zahlungssimulation ist auf den separaten Testserver mit der zugehörigen Testkennung und einem eigenen Testheader beschränkt. Keine Änderung der Zahlungs- oder Lagerregeln.

PHP 8.4.27 mit PHPUnit 11.5.56. Die zwei Aufrufe liefen getrennt mit eigenen Testkennungen. Lernbereich 20 Tests mit 367 Assertions, Marketplace 17 Tests mit 207 Assertions, alle bestanden.

```powershell
php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/LearningUnlockBoundaryTest.php tests/Feature/LearningDiscoveryTest.php tests/Feature/LearningParticipationTest.php tests/Feature/LearningLessonUploadTest.php
php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/MarketplacePaymentReturnTest.php tests/Feature/MobileCommerceBuyerApiTest.php tests/Feature/PaymentCancellationSecurityTest.php
node --test tests/Frontend/orderShipmentsRender.test.mjs
```

Dart-Analyse der vier Lern-Dateien ohne Befund. Alle 42 Flutter-Tests bestanden. Äquivalente SDK-Aufrufe unter `mobile/airmius_mobile` mit dem lokalen Flutter-Cache und deaktiviertem Paketabruf.

```powershell
dart analyze lib/screens/learning_course_detail_screen.dart lib/screens/lesson_detail_screen.dart test_qa/learning_unlock_bridge_test.dart test/learning_unlock_test.dart
flutter test --no-pub --concurrency=1 --reporter expanded test/learning_unlock_test.dart test/learning_assessment_test.dart test/learning_discovery_test.dart test/learning_lesson_upload_test.dart test/learning_quality_review_test.dart
```

Lokale Aufrufe im eingerichteten Spiegel. Die Playwright-Spec für T14-04 startet mit aktiviertem Schalter je Breite zwei zusätzliche Flutter-Läufe von `test_qa/learning_unlock_bridge_test.dart`. Ohne den Schalter führt der Browser auch den letzten Abschluss aus. Die Zahlungsvariante verwendet nur im Spiegel den zusätzlichen lokalen HTTP-Fake und blockiert externe Anfragen.

```powershell
$env:TEST_TOKEN='recruiting-r29'
node tmp/qa15-learning/studio-build.mjs
$env:AIRMIUS_QA_FLUTTER_BRIDGE='1'
node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/live.config.cjs tests/Browser/learning-unlock-live.spec.mjs --max-failures=1 --output tmp/qa15-learning/unlockC1
$env:TEST_TOKEN='recruiting-r29-market'
node tmp/qa15-learning/market-build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/payment.config.cjs tmp/qa15-learning/payment.spec.mjs --max-failures=1 --output tmp/qa15-learning/pay29C
```
