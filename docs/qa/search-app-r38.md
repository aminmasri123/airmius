# T34-05 · Globale Suche in Flutter

**15.12.2026 · Runde 38 · Lokaler Stand in chat-upload-hotfix**

## Geltungsbereich

Die globale Suche und die Vereins- und Teamsuche verwenden `GlobalSearchScreen`. Die Vereinsansicht beschränkt die angezeigten Treffertypen. Die globale Suche hat keine Auswahl eines einzelnen Vereins. Gemäß `app/Services/GlobalSearchService.php` können gleichzeitig Treffer mehrerer berechtigter Vereine erscheinen. Rechnungen setzen die Verknüpfung zum Verein und die Berechtigung `FINANCE_VIEW` voraus. Die App verwendet weiterhin die vorgegebene Vereins- und Rechnungsnummer des Treffers. Die Prüfung hat diese Sichtbarkeit unverändert gelassen.

Der Suchtext steht im Controller der aktuellen Ansicht. Im untersuchten Flutter-Code gibt es keinen automatisch gespeicherten Verlauf der letzten Eingaben. Persönliche Suchen werden nach ausdrücklichem Speichern über `/api/v1/saved-views` mit `workspace=global_search` geladen. Eine erneute Anmeldung darf die eigenen gespeicherten Ansichten laden. Ein früherer Suchbegriff wird erst nach Auswahl der Ansicht eingesetzt.

## Bestätigte Befunde und Korrekturen

Der reguläre App-Einstieg in `lib/airmius_app.dart` ersetzt beim Wechsel der Nutzerkennung oder des Tokens bereits den Navigator. Die Gegenproben mit fest eingebundener Suchansicht prüfen zusätzlich, was bei einer Aktualisierung der Rechte mit gleichem Token, einer verspäteten Antwort und direktem Wechsel der Suchansicht passiert. Sie belegen keine allgemeine Umgehung des Anmeldebildschirms.

- Im ersten Widget-Lauf waren alle fünf Gegenproben rot. Ein alter privater Treffer erschien nach dem Wechsel der Sitzung. Nach Rückkehr aus einer Dateivorschau blieb ein zuvor berechtigter Treffer trotz entzogener Berechtigung stehen. Der Wechsel zwischen globaler Suche und Vereinssuche behielt die Eingabe. Ein Dialog blieb nach Sitzungsende geöffnet. Die Offline-Warteschlange übernahm eine neue private Suchansicht.
- Die Suchansicht bindet Text, Filter, verzögerte Suchanfragen, gespeicherte Ansichten und Treffer an die Sitzung und den Suchmodus. Bei Sitzungswechsel schließen sich die zugehörigen Dialoge und direkt geöffneten Zielseiten. Ein verzögerter Suchauftrag startet nicht mit den Anmeldedaten des nächsten Kontos. Nach Rückkehr von einem Treffer ruft die App die Suche erneut ab. Bis zur neuen Antwort und bei Fehlern erscheinen keine früheren Treffer.
- Im verbundenen Lauf meldete die sofortige Rückkehr ohne Netz zunächst einen unbehandelten Fehler 503. Die Suche verarbeitet nun auch einen Fehler, der bereits vor dem nächsten Bildschirmaufbau eintrifft. Die erneute Suche nach einer simulierten `SocketException` war erfolgreich.
- Die erste Fassung des Schutzes schloss bei einer Sitzungsaktualisierung die Mitgliederverwaltung, ließ aber deren nachgelagerte Rechnungsdetailseite sichtbar. Die aus der Suche geöffnete Rechnung ist nun ebenfalls an die Sitzung gebunden. Andere Einstiege in die Rechnungsdetails behalten ihr Navigationsverhalten.
- Im explizit aktivierten Offline-Modus hatte die Warteschlange einen neuen Suchbegriff und im separaten Versuch einen privaten Umbenennungswunsch gespeichert. Die neue Suchansicht wird dort nun mit einem Verbindungshinweis abgewiesen. Die globale Suche verhindert außerdem offline das Umbenennen und Löschen. Die Gegenprobe behielt einen bereits vorgemerkten Auftrag aus der Dateiverwaltung. Die Änderung bereinigt keine Altbestände und ändert die Wiederherstellung vorhandener Aufträge nicht.

## Verbundener Ablauf

1. Die synthetische Leitung zweier Vereine suchte einen gemeinsamen Begriff und speicherte die Ansicht. Flutter öffnete pro Verein die passende Rechnung. Der Test prüfte sowohl den sichtbaren Beleg als auch `/api/v1/clubs/{clubId}/billing/invoices/{invoiceId}`.
2. Beim zweiten Verein wurde vor der Rückkehr der Offline-Modus des Transports aktiviert. Beide alten Rechnungstreffer verschwanden, der Verbindungshinweis erschien.
3. Nach der Abmeldung meldete sich ein fremdes Sportlerkonto an. Suchfeld und persönliche Ansicht der Leitung waren verschwunden. Dieselbe Suchanfrage lieferte keine der beiden Rechnungen.
4. Bei einer erneuten Anmeldung der Leitung mit einer zweiten Sitzung erschien die gespeicherte Ansicht bei leerem Suchfeld. Erst nach ihrem Antippen kamen beide Rechnungstreffer zurück. Eine Hintergrundaktualisierung der Sitzung bei offener Rechnung entfernte auch die Detailseite.

## Wiederholung

Windows, Flutter 3.47.8, Dart 3.13.7 und PHP 8.4.27. Der verbundene Widgetlauf verwendete 1440 × 900 logische Pixel, die weiteren Widgetfälle 390 × 900 und 768 × 900. Der lokale Laravel-Spiegel aus Runde 37 nutzte ausschließlich `127.0.0.1:44936`, die eigene SQLite-Datei unter `tmp/qa35website-app`, `TEST_TOKEN=qa38search`, Mail im Speicher und synthetische Konten. Der private, nicht versionierte `seed-plans` enthielt für den zweiten Verein eine zusätzliche offene Rechnung. Als `QA_SEARCH_R38` wurden dem Testprozess die lokalen Fixture-Daten `suffix`, `manager`, `viewOne`, `viewTwo`, `otherToken`, `club`, `second`, `fee` und `feeB` übergeben. Die letzten vier Objekte enthalten jeweils die Kennungen und die beiden Rechnungen zusätzlich ihre Nummer. Die Tokens sind kurzlebig. Ohne diese Variable wird der verbundene Fall nicht registriert.

Unter `mobile/airmius_mobile` liefen folgende Prüfungen. Für den Filter mit senkrechten Strichen wurde das Flutter-Tools-Snapshot direkt über Dart aufgerufen.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/search_session_scope_test.dart test/saved_views_api_test.dart test/offline_queue_recovery_test.dart
flutter test --no-pub --concurrency=1 --reporter=expanded test/widget_test.dart --name '^(global search|global product search|extended search|offline queue|restored offline queue|api client queues offline|search invoice)'
flutter analyze --no-pub lib/core/airmius_service_container.dart lib/screens/club_membership_management_screen.dart test/search_session_scope_test.dart lib/screens/global_search_screen.dart lib/widgets/saved_view_chip.dart lib/widgets/search_session_route.dart
```

**16/16 gezielte Tests und 12/12 bestehende Widget- und Clienttests bestanden.** Die sechs Dart-Dateien waren in der Analyse ohne Befund.

## Grenzen

T34-05 bleibt über alle Arbeitsbereiche hinweg teilbelegt. Die verbundenen Konto- und Vereinswechsel liefen mit dem echten Laravel und dem Flutter-Client. Der Rollenentzug einer geöffneten Datei, eine verspätete Antwort und der Verbindungsabbruch wurden in kontrollierten Widgetfällen simuliert. Der explizite Offline-Schalter ist eine Testeinstellung des Transports. Eine tatsächliche Unterbrechung des Mobilfunknetzes, Geräte- und Betriebssystemverläufe, alle verschachtelten Ziele außerhalb der geprüften Rechnungsdetails und die vollständige App-Sitzungsnavigation auf einem physischen Gerät waren nicht Bestandteil des Laufs.
