# T33-21 · Abo-Verwaltung im Web und in Flutter · R49

Stand 15.12.2026 im lokalen Arbeitsbaum `chat-upload-hotfix`. Ergänzung zu den fünf Zeilen der [Listenübersicht](admin-lists-r45.md). Ausschließlich synthetische Konten und Buchungen, kein externer Dienst, Mail-Fake, keine echte Zahlung.

## Änderungen und Ergebnisse je Liste

| Liste | Nachweis und Grenze |
| --- | --- |
| Aborechnungen | In Edge Suche nach Nummernserie und Status offen, 51 Treffer. Zweite Seite, PDF des ältesten Treffers mit Dateiname und PDF-Signatur, Bestätigung mit Nummer, Empfänger und Betrag. Danach wieder 50 Treffer auf der letzten gültigen Seite. Die zuvor leere Folgeseite wurde in Web und API korrigiert. PHP prüft im selben Fall den Entzug des Verwaltungsrechts für beide Belegwege, erneutes Bezahlen wird verweigert. Flutter prüft den Zahlungsdialog im Widget. Über den echten Flutter-Client wurden zusätzlich Seite 2, PDF-Antwort mit Dateiname, Zahlung und erneuter Abruf von Seite 1 geprüft. Kein nativer Dateidialog. |
| Personen und Nutzerabos | Edge filtert 51 Nutzerabos und behält Seite 2 bei, während eine Überweisung die letzte Seite verlässt. Die personengebundene Auswahl in Flutter verwendet die bestehende Suche in Schritten zu 25. Die API liefert den Vertragskontext ausschließlich in den Abo-Auswahllisten. PHP prüft Übereinstimmung der 26. Person und zwei bestehende Verträge. Beim Ändern des älteren Vertrags kam bisher der jüngste zurück. Es wird jetzt die angeforderte ID zurückgegeben. Eine doppelte Zuordnung derselben Kombination von Person und Plan führt zu einer Feldmeldung. Im Widget wird der konkrete Vertrag einschließlich ID, Anbieter, Probe- und Enddatum wiederverwendet. |
| Pläne | Katalog ohne Seitenteilung. Flutter bietet einen Zielgruppenfilter und die Zielgruppenauswahl beim Bearbeiten. Ein ungültiger Betrag konnte vorher als Null weitergegeben werden. Das Widget prüft den abgelehnten Text, die gültige Kommazahl und eine geänderte Zielgruppe. Web- und API-Tests decken das Speichern von Plänen ab. Preisstaffeln pro Land und weitere Tarifdetails werden beim mobilen Speichern übernommen, eine vollständige native Bearbeitung sämtlicher Webfelder ist weiterhin offen. |
| Vereine und Vereinsabos | Web und mobile Suche finden den 26. Verein ohne laufenden Vertrag auf Seite 2. Die Auswahl im Web enthält nur Vereinspläne. Flutter setzt bei einem Wechsel der Empfängerart die Auswahl zurück und filtert die zulässigen Planarten entsprechend. Der verbundene App-Lauf weist den Vereinsplan zu, sucht den Verein erneut und vergleicht Vereins- und Plan-ID über die API. PHP prüft zusätzlich 25 bestehende Verträge per Planname und verweigert die neuen Auswahldaten bei ausschließlicher Abrechnungsberechtigung. |
| Überweisungen | Je 51 offene Überweisungen. Edge prüft Abbruch und Bestätigung auf Seite 3, Flutter die Bestätigung einschließlich Referenz im Dialog. Danach zeigt die Liste Seite 2 von 2. Im PHP-Test laden zwei Berechtigte den letzten Eintrag. Der erste bestätigt im Web, der zweite bekommt beim erneuten Versuch über die API HTTP 422. Erneutes Laden liefert 50 Treffer und genau eine Aktivierung. Die Anfragen erfolgten nacheinander mit überholtem Stand. Gleichzeitige Datenbanktransaktionen wurden nicht simuliert. |

Der vorhandene Backoffice-Endpunkt kennt zusätzlich `lookup=subscription_users` und `lookup=subscription_clubs` mit `subscriptions.manage`. Die normale Personen- und Vereinsauswahl für Abrechnung und Finanzen erhält keine Vertragsdetails. Die Flutter-App benötigt für den erweiterten Auswahlweg die neue Serverfassung. Die bestehende Schnittstelle für das direkte Zuweisen ist breiter als die Planfilter der Oberflächen. Der vorhandene API-Vertrag in `MobileAdminBackofficeApiTest` verwendet denselben Plan für Person und Verein und wurde beibehalten. Es wurden keine Rechte oder Routen hinzugefügt. Die betroffenen Schreibvorgänge kommen nicht in die Offline-Warteschlange und werden nach Transportfehlern nicht automatisch wiederholt. Beim Portalfehler protokolliert der Server nur die Vertrags-ID und die Fehlerklasse.

## Lokale Läufe

**PHP 8.4.27, 25/25 Tests mit 734 Assertions.** Getrennter Prüfstand `r41-geraete`, `TEST_TOKEN=qa49subs`, `APP_ENV=testing`, SQLite im Speicher, Cache und Mail im Speicher. Beim PHP-Start erschienen die bekannten Hinweise auf veraltete Session-INI-Optionen.

```text
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage tests/Feature/AdminSubscriptionsParityR49Test.php tests/Feature/AdminSubscriptionManagementTest.php tests/Feature/AdminSubscriptionInvoiceSearchTest.php tests/Feature/MobileBackofficeParityTest.php tests/Feature/MobileAdminBackofficeApiTest.php tests/Feature/AdminListParityTest.php
```

**Edge 3/3** auf 1440 × 900, 768 × 1024 und 390 × 844 mit isoliertem Laravel, eigenem Vite-Build, eigener SQLite und blockierten Fremdzielen. Pro Breite eine neue Testgruppe. Lokale temporäre Skripte unter `tmp/qa49subs` mit `node tmp/qa49subs/isolated.mjs setup`, `node tmp/qa49subs/build.mjs`, `node tmp/qa49subs/isolated.mjs serve` und `node node_modules/@playwright/test/cli.js test -c tmp/qa49subs/config.cjs`. Der Prüfserver lief auf `127.0.0.1:45219` und wurde nach der verbundenen App-Prüfung beendet.

**Flutter 16/16 bestehende und 4/4 neue Tests**, dazu **1/1 mit lokaler Laravel-Anmeldung** bei 390 × 844. Die statische Prüfung war ohne Befund. Der verbundene Test nutzte die temporäre Datei `test_qa/admin_subs_r49_test.dart` in der Prüfkopie und den Header `x-airmius-browser-qa` mit `isolated-sqlite`.

```text
flutter test --no-pub --reporter=expanded --concurrency=1 test/admin_assignment_lookup_test.dart test/admin_subscription_invoice_payment_test.dart test/native_admin_parity_test.dart
flutter test --no-pub --reporter=expanded --concurrency=1 test/admin_subscriptions_r49_test.dart
dart analyze lib/screens/admin_backoffice_screen.dart lib/core/airmius_service_container.dart test/admin_subscriptions_r49_test.dart
```

Die verbundenen Hilfsskripte gehören nicht zum gemeinsamen Runner. Kein physisches Gerät, kein vollständiger PDF-Inhaltsvergleich und keine manuelle Prüfung jeder Tarifvariante. Verlängern und Kündigen sind durch bestehende PHP-Fälle abgedeckt. Die mobilen Dialoge für diese beiden Aktionen wurden hier nicht erneut Ende zu Ende bedient. Für die übrigen vier Listen gibt es keinen Listenexport. Die native Auswahl bleibt ein Dialog, während das Web die vollständigen Personen- und Vereinslisten im Seiteninhalt zeigt.
