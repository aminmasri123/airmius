# T33-21 · Werbestatistik in Web und App

15.12.2026 · Runde 46 · Ergänzung zur [Bestandsaufnahme der Verwaltungslisten](admin-lists-r45.md). Die Lücke der mobilen Werbestatistik ist lokal mit Laravel, Vue und Flutter belegt. Der Nachweis betrifft diesen Teil von T33-21.

## Befunde und Änderungen

- Das Web lud bis zu 30 tägliche Statistikzeilen je Kampagne. Sichtbar im Anzeigenpanel waren Gesamtwerte, Platzierungen, Diagnose und die Kampagnentabelle mit Varianten. Die Tageszeilen wurden dort nicht einzeln gerendert. Der bisherige mobile Kampagnenkatalog hatte keine entsprechende Berichtsansicht.
- Die Webdiagnose fragte die letzten 80 Kampagnen unabhängig von der aktuellen Kampagnenseite ab. Sie führte eine zusätzliche Ereignisabfrage pro Eintrag aus und zeigte nur acht Diagnosen. Jetzt folgen die Diagnosen der Reihenfolge, Seite, Titel- und Namenssuche sowie dem Status der Kampagnenliste. Die Filter stehen vor den Diagnosen. Die Platzierungszahlen und die Gesamtwerte bleiben unabhängig von der Auswahl.
- In `AdminCommerceController::adDiagnostics` lieferte `now()->diffInMinutes(today())` mit Carbon 3.13.1 mittags −720 Minuten. Die Untergrenze von einer Minute ergab bei 100 Euro Tagesbudget einen Richtwert von 12,07 Euro. Die tatsächliche Ausspielung in `CommerceCheckoutController::campaignPassesBudgetPacing` ergibt bei 720 verstrichenen Minuten 62,00 Euro. Der gemeinsame Bericht berücksichtigt nun die richtige Richtung, den bestehenden Puffer und die Ausnahme für interne Kampagnen. Bei 50 Euro Tagesverbrauch meldet er mittags keine Drosselung, bei 80 Euro greift der Hinweis. Der Ausspielungsalgorithmus bleibt unverändert.
- Flutter bietet eine Übersicht über alle Kampagnen mit aktiver Anzahl, Impressionen, Klicks, Klickrate, Kosten und Budget. Die Platzierungen enthalten zusätzlich Anfragen und Verkäufe der vergangenen 30 Tage. Der zweite Bereich enthält je Kampagne Diagnosen, Tagesbudget, heutigen Verbrauch, gegebenenfalls den Richtwert sowie aufklappbare Tagesstatistiken für bis zu 30 vorhandene Einträge. Die Diagnose ist eine Auswertung von Kampagnendaten. Sie kann eine individuelle Ausspielung mit Frequenzbegrenzung und Zielgruppe nicht vorhersagen.

## Schnittstelle und Schutz

`GET /api/v1/admin/commerce/ad-report` verwendet die bestehende Berechtigung `subscriptions.manage` und die zentrale Commerce-Prüfung. Getestet wurden 401 ohne Sitzung, 403 ohne Berechtigung sowie mit alleiniger `marketplace.manage`-Berechtigung und der erfolgreiche Zugang mit `subscriptions.manage`. Die Antwort ist privat und trägt `no-store`. Die Einbindung der Route, des API-Controllers, des Clients und des Einstiegs in Commerce erfolgte zentral.

Die Felder `data.report`, `data.placements`, `data.diagnostics` und `data.pagination` verwenden dieselbe Logik wie der Webbericht. 20 Kampagnen je Seite, neueste ID zuerst. `campaigns_page`, `campaigns_search` und `campaigns_status` werden vor der Seiteneinteilung ausgewertet. Für die Kombination aus einer früheren Seite und einer engeren Auswahl liefert der Server die letzte vorhandene Seite. Das Größenlimit der Suche ist 200 Unicode-Codepunkte. Der Bericht gibt Kategorien der Zielgruppenfilter aus. Er übermittelt keine konkreten Orte, Altersgrenzen, Konten, Nutzerereignisse, Hashes, Zieladressen oder Prüfnotizen. Für die 20 Diagnosen einer vollen Seite wurden zwei Abfragen auf `ad_events` beobachtet, eine je 30-Tage-Platzierungsübersicht und 14-Tage-Zusammenfassung. Die fünf Gesamtwerte verwenden eine einzige Summenabfrage.

## Lokale Nachweise

Isolierte Prüfkopie `r41-konten` mit den aktuellen betroffenen Dateien und Routen. Neue synthetische Konten und Kampagnen, PHP 8.4.27, SQLite `:memory:`, Testkonfiguration, Array-Mailer, keine externen Dienste.

| Befehl | Ergebnis |
| --- | --- |
| `php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/AdminCommerceAdReportTest.php` | 4 Tests, 61 Assertions. Reale HTTP-Wege Web und API. Leerer Bericht, ungültige Filter, 101 Kampagnen, Seite 6, 20 Diagnosen in der Reihenfolge der Kampagnen, Suche nach der Überschrift, Status, leere Kombination, Korrektur auf Seite 1, neueste 30 von 31 Tageswerten, Platzierungen und Zeitfenster, Budget, Datensparsamkeit und Rechte. |
| `php vendor/phpunit/phpunit/phpunit --do-not-cache-result --filter 'AdminCommerceAdReportTest\|test_commerce_reaches_items_beyond_the_old_limits' tests/Feature/AdminCommerceAdReportTest.php tests/Feature/AdminListParityTest.php` | 5 Tests, 108 Assertions einschließlich bestehender Commerce-Listen- und Exportprüfung. Die vier Berichtstests sind darin enthalten. |
| `node --test tests/Frontend/adminAdReport.test.mjs` | 4/4. Die Vue-Komponente kompiliert. Der gerenderte Berichtsabschnitt zeigt die 20. Diagnose, übersetzte Gründe, Platzierungen, 14-Tage-Ergebnisse und Budgetrichtwert in Deutsch, Englisch, Französisch und Arabisch. |
| `flutter test --no-pub --concurrency=1 --reporter=expanded test/admin_ad_report_test.dart` | 4/4 bei 320 × 640. Klickrate einschließlich Nullwert, Seite 6, aufklappbarer 30. Tageswert und zurück, Suche, 201 Emoji, Status und Zurücksetzen, Entzug mit HTTP 403, Wiederholen, vier Sprachen und RTL. |
| `dart analyze lib/screens/admin_ad_report_screen.dart test/admin_ad_report_test.dart` | Keine Beanstandung. |

Beim ersten Aufbau der Testkopie fehlten der gemeinsame Commerce-Helfer und die lokale PDFium-Bibliothek. Beide wurden aus dem vorhandenen Arbeitsstand übernommen. Der Downloadversuch der Build-Routine war am lokalen Sperrproxy abgewiesen worden. Ein sofortiger 403 beim Aktualisieren deckte eine unbehandelte Ausnahme vor dem nächsten Flutter-Frame auf. Die Abfrage bindet sich jetzt beim Aufbau direkt an den `FutureBuilder`. Nach dem Fehler sind die alten Daten ausgeblendet und die Wiederholung lädt erfolgreich.

Die Vue-Prüfung verwendete serverseitiges Rendern mit ersetzten allgemeinen Listensteuerelementen. Die Widgets nutzten einen synthetischen Testtransport. Kein gemeinsamer Browser-App-Durchlauf, kein physisches Gerät und keine reale Anzeigenzustellung. Im Bericht gibt es weiterhin keinen eigenen Export. Kampagnenbearbeitung, Variantenpflege und Freigabe bleiben in der vorhandenen Verwaltung.
