# R42 – Produktimport und eigene Angebote

Stand 15.12.2026. Abgleich zu [R30-09](route-coverage-followup.md) sowie den Teilprüfungen T35-01, T35-02, T35-04, T35-12, T33-21 und T36-11. Ausschließlich synthetische Konten und Artikel in isolierten lokalen SQLite-Datenbanken. Keine Zahlungen, echten E-Mails, Fremdseiten oder Produktivdaten.

## Befunde und Änderungen

- In `routes/auth.php` fingen die dynamischen GET- und POST-Wege `/commerce/products/{product}` die beiden später registrierten festen Importwege ab. Im Ausgangslauf erhielt selbst der freigegebene Anbieter beim Download HTTP 404. Beim POST kam kein Importfehler aus der erwarteten Methode zurück. Die zwei festen Wege stehen jetzt im selben geschützten Routenblock vor den dynamischen. Einzelkauf, Middleware und Anbieterfreigabe bleiben unverändert.
- Die eigene Excel-Vorlage schrieb `Produkttyp`, der Import las nur `produkt_typ` oder `product_type`. Jetzt kommt ein digitales Produkt ohne Lager- oder Versandpflicht an. Die Zeilennummer berücksichtigt die vier Kopfzeilen der Vorlage, leere CSV-Datensätze und die tatsächlichen Excel-Zeilennummern. Leere Excel-Zeilen mit zwischengespeicherter Provisionsformel zählen nicht als Produkt. CSV zählt Datensätze, mehrzeilige Anführungsfelder bilden einen Datensatz.
- Die zuvor still abgeschnittene 101. Produktzeile führt zur Ablehnung der gesamten Datei mit dem Hinweis auf 100 Produkte. Die Prüfung aller Zeilen erfolgt vor Anlage und Moderation. Fehler der Vereinsberechtigung erscheinen am Uploadfeld mit Zeile. Negative, beschädigte und übergenaue Preise sowie angebrochene oder mit Text vermischte Lagerbestände werden zurückgewiesen. Die Centumrechnung erfolgt ohne Gleitkommarundung.
- Beim Wechsel von „Verkaufen“ zu „Anbieterprofil“ und zurück war das Dateifeld sichtbar leer, der Importknopf aber noch aktiv. Der Test auf 320 px bestätigte den Fehler. Abbruch, Verlassen des Formulars und erfolgreicher Upload leeren nun auch die vorgemerkte Datei. Die erneute Auswahl entfernt veraltete Fehler.
- Die Webliste zeigte bis zu 20, die Verkäufer-API bis zu 100 eigene Artikel ohne Folgeseite. Beide verwenden nun dieselbe Eigentümerabfrage und zählen vor dem Seitenabruf. Die flachen Arrays `myProducts` bzw. `data.products` bleiben erhalten. Die ergänzten Felder `myProductsMeta` und `data.products_meta` enthalten Seite, letzte Seite, Seitengröße und Gesamtzahl. Beide Clients zeigen 20 je Seite. Ein API-Aufruf ohne Seitenparameter liefert wie zuvor die neuesten bis zu 100. Übergroße Seitenzahlen führen zur letzten belegten Seite. Ein erfolgreicher Import führt zur ersten Seite mit den neuen Artikeln. Die separate Vereinsshop-API bleibt unverändert.

## Durchgeführte Prüfungen

| Fall | Konkreter Nachweis |
| --- | --- |
| R30-09 | Freigegebener Anbieter lädt die tatsächliche XLSX-Datei unter `GET /commerce/products/import-template`. PHPUnit bearbeitet das heruntergeladene Blatt und lädt es über `POST /commerce/products/import` zurück. Fehler „Zeile 5“ bei ungültigem Preis, anschließend genau ein digitales Produkt mit 2.999 Cent. Ohne Freigabe 403 beim Download und Feldfehler beim Upload. Zwei Anbieter importieren dieselbe Artikelnummer zum unterschiedlichen Preis. Beide Datensätze bleiben dem richtigen Anbieter zugeordnet. Ein fremder Verein verhindert die gesamte Anlage, der eigene Verein funktioniert. |
| T35-01/02 | Pflichtfeld nur aus Unicode-Leerzeichen, 255 beziehungsweise 256 Zeichen, UTF-8-BOM, Umlaute, Emoji, Chinesisch, eingebettetes Semikolon und Zeilenumbruch, Artikelnummer „0“, Preis „1.234,56 €“, fehlerhafter Preis und Bestand. Datenbankprüfung auf exakte Speicherung. 100 Produkte erfolgreich, bei 101 keine Speicherung. |
| T35-04/12 | Edge mit 320×640, 640×320, 768×1024 und 1440×900. Download mit Dateiname und ZIP-Signatur, Abbruch und Tabwechsel ohne POST, Zeilenfehler ohne Teilanlage, Korrektur mit gleichem Dateinamen, Formulardaten zurückgesetzt, Neuladen und zweiter Import mit 100 Artikeln. Kein seitlicher Seitenüberlauf am Ende. Folgeseiten, Neuladen, vorherige Seite und Browser-Zurück. Flutter bei 320×640 mit Bedienung der Pfeile. |
| T33-21 | Zusätzlicher Paritätsbeleg für die Anbieteransicht. Je 107 eigene Angebote einschließlich 102 Web-Importen, jeweils 6 Seiten. Edge und die angemeldete Flutter-Ansicht erreichen die beiden korrigierten Produkte und den ältesten Vorbestand. Separat prüft PHPUnit 101 eigene und ein fremdes Angebot auf Web- und API-Seiten sowie den Wechsel zum zweiten Anbieter. Der Fall betrifft keine weiteren Administrationslisten. |

### T36-11 im lokalen Testaufbau

Der Edge-Test erfasst je Bildschirmformat sechs GET-Antworten der partiellen Inertia-Aktualisierung. Er prüft Seitennummer, Eigentümer jeder Zeile und die erwartete Zeilenzahl. Die Messung reicht vom Klickauftrag einschließlich Playwright-Aktionsprüfung bis zur erkannten Seitennummer und Browseradresse. Diese Zeit enthält Wartezyklen des Testwerkzeugs.

Im abschließenden Lauf mit `product-import-live.spec.mjs` bestanden **4/4** Durchläufe und alle 24 geprüften Seitenwechsel. Die Antworten hatten 8.477 bis 23.108 Byte. Gemessene Dauer in Millisekunden je Zielseite für 107 eigene Angebote

| Breite | 2 | 3 | 4 | 5 | 6 | zurück zu 5 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 320 px | 350 | 408 | 378 | 354 | 376 | 950 |
| 640 px | 402 | 406 | 368 | 374 | 375 | 935 |
| 768 px | 374 | 415 | 385 | 366 | 372 | 938 |
| 1440 px | 349 | 437 | 375 | 387 | 382 | 900 |

Flutter lief auf demselben Konto wie der Desktoplauf. Die Folge 2, 3, 4, 5, 6, 5 von `GET /api/v1/commerce/seller` benötigte vom Antippen bis zum beruhigten Widget 511, 416, 407, 378, 293 und 366 ms. Die unkomprimierten JSON-Antworten umfassten 15.289 bis 29.894 Byte. Gemessen wurde das Widget mit echter Anmeldung und HTTP-Transport gegen Laravel, ohne Emulator. Kein Belastungstest, keine Produktions-SLA und keine Messung einzelner SQL-Abfragen.

## Wiederholung

1. PHP 8.4.27 mit ZIP, SimpleXML und SQLite. Für PHPUnit Testmodus, eigener `TEST_TOKEN`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, leere DB-URL, isolierter Konfigurationscache und zufälliger APP_KEY. `php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/MarketplaceProductImportTest.php tests/Feature/CsvImportBoundaryTest.php` ergab **9 Tests und 154 Assertions**. Die beiden Deprecation-Hinweise der lokalen PHP-Sessionkonfiguration traten vor dem Teststart auf.
2. Im ersten Nachlauf diente ein R41-Web-Spiegel als Testumgebung. Die wiederholbare getrennte Konfiguration verwendet jetzt `tmp/browser-qa-market`, Port 45194 und eine eigene Datenbank. Die Befehle unten bauen den Webclient und führen die Prüfung in Edge aus. Ohne Flutter-Option laufen vier Webformate.
3. Flutter 3.47.8 in separater lokaler Kopie mit vorhandenen Abhängigkeiten. `flutter test --no-pub --concurrency=1 test/commerce_product_pagination_test.dart test/commerce_campaign_metrics_test.dart test/commerce_product_draft_test.dart` ergab **13/13**, einschließlich kleinem Display mit Textfaktor 1,3, Antwort ohne Seitenmetadaten und Aufruf ohne Parameter. Dart-Analyse für die geänderten Produkt- und Testdateien ohne Befund.
4. Der zusätzliche Lauf startet die Flutter-Prüfung mit demselben lokalen Server. Das SDK muss über `FLUTTER_ROOT` verfügbar sein. Die geschützte Testablage enthält eine Übergabedatei mit synthetischem Verkäuferkürzel und Artikeln. Die App prüft die Testkennung des Servers und meldet das Testkonto abschließend ab.

```powershell
node scripts/browser-qa.mjs --market setup
node node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-market/public/browser-qa-build
node node_modules/@playwright/test/cli.js test -c tests/Fixtures/product-import.config.cjs
$env:AIRMIUS_QA_PRODUCT_HANDOFF='flutter'
node node_modules/@playwright/test/cli.js test -c tests/Fixtures/product-import.config.cjs --project=desktop
```

## Verspätete Benachrichtigungen beim Blättern

In zwei Vorläufen wich die Browseradresse von der sichtbaren Liste ab. Bei 320 Pixeln öffnete Neuladen die fünfte Seite, obwohl zuvor die sechste sichtbar war. Bei 1.440 Pixeln zeigte die URL fünf Sekunden lang Seite 5.

Der [erweiterte Browsertest](../../tests/Browser/product-import-live.spec.mjs) löst beim Wechsel von Seite 5 auf 6 eine echte Aktualisierung der Benachrichtigungen aus. Er hält die Antwort bis zum abgeschlossenen Seitenwechsel zurück. Die Protokollierung zeigte zuerst die erfolgreiche Navigation zu Seite 6 und direkt danach die Rückkehr der Adresse zu Seite 5 durch die Meldungsantwort. Der Test scheiterte vor der Änderung an der Adresse.

[Die Aktualisierung der Kopfzeile](../../resources/js/services/partialReload.js) übernimmt nun bei zwischenzeitlichem Seitenwechsel innerhalb derselben Ansicht und desselben Pfads die aktuelle Adresse. Weiterleitungen zu anderen Pfaden und Komponenten bleiben möglich. In Edge bestanden 320, 640, 768 und 1.440 Pixel einschließlich verzögerter Antwort, Neuladen, vorheriger Listenseite und Browser-Zurück. Die 24 Wechsel im Nachlauf lagen zwischen 328 und 870 ms einschließlich künstlicher Verzögerung und automatischer Prüfungen. Die Werte der Tabelle oben wurden vor der erzwungenen Verzögerung gemessen.

## Grenzen

Flutter besitzt keinen eigenen Dateiimport und keinen Vorlagendownload. Geprüft wurde der tatsächlich vorhandene Leseweg der importierten Angebote. Kein realer Excel- oder LibreOffice-Client, keine fremdsprachige Tabellenvariante, keine physische Tastatur auf Mobilhardware, keine parallelen Änderungen während eines Seitenwechsels und keine Gesamtfreigabe aller Eingabe- oder Administrationsflächen. Die Liste bietet Blättern, keine neue Suche oder Sortierung. Die Web- und API-Prüfungen betreffen die eigenen Verwaltungsdaten. Öffentlich sichtbare Marketplace-Einträge im allgemeinen Katalog sind davon zu unterscheiden.
