# T33-21 · Seitenwechsel in der Outfitverwaltung

15.12.2026 · Runde 31 · Lokaler Arbeitsstand, Windows, ausschließlich synthetische Daten.

## Bestätigter Befund

Der Teilnachweis in `docs/qa/module-19.md` umfasste die Outfitverwaltung bisher nicht. Die Webverwaltung und die mobile API brachen die Liste der Abos nach 100 Zeilen ab, die der Lieferungen nach 150. Die mobile Übersicht berechnete sogar die Summen nur aus diesem Ausschnitt. Ältere Zahlungen und offene Lieferprobleme konnten dadurch bei der Bearbeitung fehlen. Die Datensätze waren in der Datenbank vorhanden.

Mit 101 Abos und 151 Lieferungen lag das einzige aktive Abo mit ausstehender Zahlung ebenso wie die einzige offene Reklamation außerhalb des sichtbaren Ausschnitts. Der erste Laravel-Test erhielt auf der angeforderten fünften Aboseite weiter 100 Zeilen statt der letzten einzelnen Zeile.

## Änderung und Abgleich

Web und Flutter verwenden je 25 Einträge pro Seite. Die Abos und Lieferungen haben getrennte Seitenzahlen, absteigend nach ID. Die gemeinsame Abfrage liefert Seitenzahl, letzte Seite, Seitengröße und Gesamtzahl für beide Listen. Überhöhte Seitennummern führen zur letzten vorhandenen Seite. Die Verwaltung prüft weiter das bestehende Recht `outfit-subscriptions.manage`.

| Prüfpunkt | Ergebnis |
| --- | --- |
| Abos | Web und mobile API liefern auf Seite 5 dieselbe älteste ID. Die Summen enthalten 101 Abos, ein aktives Abo und eine offene Zahlung. |
| Lieferungen | Web und mobile API liefern auf Seite 7 dieselbe älteste ID. Die API zählt 151 Lieferungen und eine offene Reklamation. |
| Navigation | Tabwechsel, vor und zurück, erhalten die jeweils andere Seite. Die Web-Panels kennzeichnen den Gesamtbestand. Die vorhandenen Labels sind in DE, EN, FR und AR verfügbar. Flutter verwendet die lokalisierten Material-Schaltflächen für den Seitenwechsel. |
| Bisherige App-Versionen | Der API-Aufruf ohne Seitenparameter behält den bisherigen ersten Block von 100 Abos und 150 Lieferungen. Bestehende Listenfelder bleiben Arrays. Die Summen berücksichtigen auch für diese Clients den gesamten Bestand. Die Navigation zu älteren Einträgen erfordert die aktualisierte Oberfläche. |

## Ausgeführte Prüfungen

- PHP 8.4.27 mit eigenem Testschlüssel, `APP_ENV=testing`, SQLite `:memory:`, leerer DB-URL, Mail und Cache im Speicher. `php vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/AdminOutfitPaginationTest.php tests/Feature/MobileAdminOutfitApiTest.php tests/Feature/OutfitSubscriptionModuleTest.php tests/Feature/OutfitSubscriptionLocalizationContractTest.php` ergab **26/26 Tests mit 335 Assertions**. Enthalten sind Web-Inertia und API, die letzte Seite, Rückfall von Seite 99 auf 5, unbeeinflusste erste Lieferseite und die verweigerte API-Anfrage eines gewöhnlichen Kontos. PHP meldete zwei veraltete session.sid-Einstellungen beim Start.
- Edge über `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/playwright.config.cjs admin-outfit-pagination.spec.cjs` bestand **3/3** bei 1440 × 900, 768 × 1024 und 390 × 844. Die Spec lädt die echten Vue-Komponenten für Seite, Tabs, Zahlungen und Lieferungen mit lokal simulierten Inertia-Antworten. Sie prüft Abo 4 → 5, Lieferung 6 → 7, die Gesamtzahlen, deaktiviertes Weiterblättern und den Rückweg zu Abo 4 mit erhaltener Lieferseite 7. Die Konfiguration liegt im isolierten Prüfverzeichnis.
- Im Ordner `mobile/airmius_mobile` bestand `flutter test --no-pub --concurrency=1 test/admin_outfit_pagination_test.dart` mit **1/1** einschließlich getrennter Seiten, Rückweg und altem parameterlosen Aufruf. `flutter test --no-pub --concurrency=1 test/widget_test.dart --plain-name "admin outfit"` bestand **3/3**, einschließlich Zahlungsbestätigung mit simuliertem Transport, großer Schrift und arabischer RTL-Ansicht. `flutter analyze --no-pub lib/screens/outfit_operations_screen.dart lib/core/airmius_api_client.dart test/admin_outfit_pagination_test.dart` blieb ohne Befund.

## Nachlauf mit verbundenem Browser und Laravel

**Edge 3/3 bestanden** bei 1440 × 900, 768 × 1024 und 390 × 844 mit jeweils eigener Administratorsitzung. Der gemeinsame Endlauf dauerte 47,1 Sekunden. Der vorausgegangene erfolgreiche Einzeltest auf dem Desktop ist darin nicht zusätzlich gezählt.

Am 15.12.2026 folgte eine lokale Prüfung mit echter Anmeldung, zweitem Faktor per Fortify-Wiederherstellungscode und Kennwortbestätigung. Vor der Anlage enthielten die Outfit-Tabellen der separaten SQLite-Testkopie jeweils null Zeilen. Die lokale Fixture erzeugte 101 Abos und 151 Lieferungen einmalig und prüfte bei Wiederholung Zahl und Kennzeichnung aller Testzeilen. Mail war simuliert, ausgehende HTTP- und WebSocket-Verbindungen waren gesperrt. Es wurde ausschließlich gelesen und geblättert, ohne Zahlungs- oder Versandaktion.

1. Über `/admin/outfit-subscriptions` die Aboseiten 1 bis 5 öffnen. „Gesamt · 101“, die deaktivierten Randaktionen und die Referenzen `R31-SUB-100` am Anfang und `R31-SUB-0` am Ende kontrollieren.
2. Zu den Lieferungen wechseln, „Gesamt · 151“ sowie die Seiten 1 bis 7 kontrollieren. Die erste Trackingnummer lautet `R31-BOX-150`, die einzige Nummer der letzten Seite `R31-BOX-0`.
3. Die Seite neu laden. Die Lieferseite 7 ist wieder aktiv. Zu den Abos auf Seite 5 wechseln und auf Seite 4 zurückblättern. Beim erneuten Wechsel ist die Lieferseite 7 erhalten.
4. Beide Seitenparameter mit 99 aufrufen. Das Web zeigt die vorhandenen letzten Seiten 5 und 7 mit den beiden ältesten Einträgen. Der API-Aufruf aus derselben Sitzung an `/api/v1/admin/outfits?subscriptions_page=99&deliveries_page=99&per_page=25` liefert HTTP 200, die Gesamtwerte 101 und 151, genau eine offene Reklamation, die korrigierten Seitennummern sowie dieselbe Referenz und Trackingnummer.

Der erste Versuch mit dem verkleinerten lokalen Build erreichte nach dem zweiten Faktor das vorgesehene Weiterleitungsziel nicht. Der Nachlauf verwendete den Einstieg über `/teams`, die reguläre Kennwortbestätigung und den vollständigen lokalen Seitenumfang für diesen Weg. Der Produktionscode blieb unverändert. Temporäre Hilfen im eigenen Spiegel auf `127.0.0.1:44913` waren `node tmp/qa15-nutrition/live31feed.mjs` und `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/live31.config.cjs outfit31-live.spec.mjs`. Der Modultest mit Vue-Doppel und der Laravel-Featuretest bleiben im Projekt dauerhaft verfügbar.

## Grenzen

**T33-21 bleibt teilbelegt.** Die beiden Outfitlisten bieten keine eigene serverseitige Suche, Filterung oder Exportaktion. Diese Funktionen wurden nicht ergänzt. Flutter lief im Widgettest mit simuliertem Transport. Es gab keine native Geräteprüfung und keinen externen Zahlungsvorgang. Ein Vergleich aller übrigen Verwaltungslisten und ihrer Detail- und Exportaktionen steht weiterhin aus.
