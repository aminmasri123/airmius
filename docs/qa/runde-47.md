# Web und App · 15.12.2026 · Runde 47

**475 von 490 Fachfällen bestanden.** 14 Fälle sind teilweise belegt. Bei T01-14 fehlt eine echte Anmeldung beim externen Dienst. Diese Runde aktualisiert 17 Nachweise in der [Prüfmatrix](airmius-web-pruefmatrix.csv). Alle 61 Arbeitsbäume waren verfügbar. Der Abgleich fand 86 Modulberichte und keinen fehlenden Bericht in den 19 zentralen Modulakten.

## Was Benutzer jetzt prüfen können

| Bereich | Ergebnis |
| --- | --- |
| [Vereinsverwaltung](admin-clubs-r47.md) | Nach Registernummer suchen. Den letzten offenen Antrag auf der zweiten Seite ablehnen. Die Liste springt auf eine verfügbare Seite zurück. Bei Wechsel zwischen Mitgliedern, Teams und Rechnungen bleiben die jeweils gewählten Seiten erhalten. Bei Entzug des Abrechnungsrechts sperrt der Server das PDF. Entfallen auch die Verwaltungsrechte, verschwindet die Vereinsakte beim nächsten Serverkontakt. |
| [Moderation](moderation-r47.md) | Nach Kategorie, Schwere und Einspruch filtern. Markierung und Verwarnung sind über die Fallnummer zuzuordnen. Begründungen werden offline weder gespeichert noch automatisch erneut gesendet. Die Berechtigungen bleiben unterschiedlich. Web verlangt `moderation.manage`. Die Plattform-API akzeptiert auch `system.manage`. |
| [Outfitabos](admin-outfits-r47.md) | Die Bearbeitung erhält die Seite. Bei 101 Abos und 151 Lieferungen blieb der richtige Datensatz ausgewählt. Die vierte Zahlungserinnerung ist gesperrt. Antworten, die Kunden lesen können, sind als solche beschriftet. Mit 102 Plänen und je 501 Sponsoren und Sportarten waren die letzten Treffer auswählbar. |
| Handelsverwaltung | In den Einstellungen Steuer- und Versandregeln, im Marketing Gutscheine und Zusatzangebote suchen. Jede Liste hat einen eigenen Aktivfilter und 20 Einträge pro Seite. Das Umbenennen eines Zusatzangebots erhält die Leistungen und Käufe. Der Server verhindert doppelte Kürzel. |
| Kontaktanfragen | Mit `subscriptions.manage` in der Web-Handelsverwaltung **Kontaktanfragen** öffnen. In der App **Anfragen** wählen. Nach Name, Betreff oder E-Mail suchen, Status und interne Notiz bearbeiten. Stimmen die Versionen beim Speichern nicht mehr überein, verhindert HTTP 409 das Überschreiben. Der neue Webzugang erfordert diese Prüfung. Für ältere App-Versionen akzeptiert die API noch Aufrufe ohne Versionsangabe. |

**Versandkosten.** Eine weltweit gültige Regel mit leerer Freigrenze wurde umbenannt. In der Bestellberechnung nach Frankreich kostete der Versand vor und nach dem Speichern 4,90 EUR. Erst die bewusst auf null gesetzte Freigrenze machte den Versand kostenlos. Das Web bewahrt den Unterschied zwischen einer leeren und einer auf null gesetzten Grenze. Die App setzt bei einer vorhandenen weltweiten Regel keine Länder von sich aus auf Deutschland. Bestehende Regeln, die zuvor schon versehentlich gespeichert wurden, bleiben unverändert. Eine kostenlose Lieferung und eine Beschränkung auf Deutschland können bewusste Einstellungen sein.

**Zusätzlicher App-Befund.** Beim erneuten Aufbau der geöffneten Versandliste las das Suchfeld den Aufklappzustand als Scrollposition. Der verbundene Test meldete einen Typfehler. Ein eigener Speicherschlüssel trennt die Zustände. Für alle vier Listen gibt es jetzt eigene Regressionstests. Erfolgsbestätigungen bei diesen Verwaltungsaktionen verschwinden nach zwei Sekunden. Der Test wartet die Bestätigung ab und öffnet die gespeicherte Notiz erneut.

## Gemeinsamer Testlauf

Der gemeinsame Lauf mit `php scripts/qa-local.php` dauerte **271,6 Sekunden**. Webtests und Analyse endeten nach 7,2 Sekunden, der Web-Build nach 24,5 Sekunden, die Flutter-Tests nach 174,7 Sekunden und die sechs PHP-Prozesse nach 263,9 Sekunden. Die vier bedingten Tests folgten im separaten Prozess. Der Abschlusslauf `phpunit-e2ed98abebb0` ergab dieselbe Messliste der HTTP-Anfragen wie `phpunit-462468b81bf7`. Die separaten Browser- und Gerätetests sind in dieser Zeit nicht enthalten.

Im isolierten Checkout auf Windows mit PHP 8.4.27, Node und dem installierten Flutter-SDK `FLUTTER_ROOT` setzen und **`php scripts/qa-local.php`** ausführen. Abhängigkeiten müssen bereits installiert sein. Der Starter erwartet ein Testverzeichnis ohne Umgebungskonfiguration, Datenbank-URL und Konfigurationscache. Er schreibt in ein eigenes Verzeichnis unter `tmp`. Die sechs PHP-Prozesse verwenden getrennte SQLite-Datenbanken im Speicher und lokale Mail-Tests. Der Web-Build landet im Laufverzeichnis.

| Prüfung | Nachweis |
| --- | --- |
| Laravel | `php scripts/qa-php-parallel.php 6 --observe-routes` erfasste 4.556 Tests. 4.552 bestanden mit 119.454 Zusicherungen. Drei bedingte Fälle setzen die allgemeine Jetstream-API voraus, einer eine geschlossene Registrierung. Die Projektkonfiguration ist umgekehrt. |
| Abweichende Konfiguration | Der Starter gleicht die vier übersprungenen Methodennamen mit den tatsächlich ausgeführten Fällen in einem getrennten PHPUnit-Prozess ab. Vier bestanden mit neun Zusicherungen. [Testkonfiguration](../../tests/Fixtures/alternate_auth_features.php) nur im Arbeitsspeicher. Sie verändert weder die aktive Registrierung noch die Berechtigungen für [persönliche Vereinsschlüssel](club-keys-r43.md). |
| Web | 294 Node-Tests bestanden und Vite im Modus `browser-qa` erfolgreich. Nach dem ersten Durchgang wurde der Link zum Rechnungsdownload übersetzt. Die Übersetzungsprüfung und die technische Freigabeprüfung bestanden danach. Die manuelle Freigabe ist weiter offen. |
| App | `flutter test --no-pub` mit 1.470 bestandenen Tests und `flutter analyze --no-pub` ohne Befund. |
| Zusätzliche Prüfungen | 15 erfolgreiche Edge-Fälle aus vier Bereichen, davon sechs Outfit-Prüfungen mit simuliertem Transport. Verbundene lokale Flutter-Tests für Vereinsverwaltung und Handel. Die gezielten Teilprüfungen überschneiden sich mit dem Gesamtlauf. |
| Android | x64-Debugpaket separat gegen die lokale Testadresse gebaut. Kein signiertes Release. Abhängigkeiten file_picker, mobile_scanner und package_info_plus melden eine Warnung zum künftigen Kotlin-Build. PHP meldet zwei veraltete Sitzungseinstellungen. |

**Grenzen des Starters.** Die folgenden Browser- und HTTP-Tests mit eigenem Server, der Android-Build sowie externe Geräte- und Anbieterprüfungen sind separate Schritte. Die [73 Vergleiche](admin-lists-r45.md) ordnen alle untersuchten Verwaltungseinstiege zu. Für 18 wurden in dieser Runde zusätzliche Abläufe nachgewiesen. Dieser Vergleich ist keine vollständige Abnahme aller Unteraktionen.

## Die verbundenen Handelstests wiederholen

1. Einen separaten leeren QA-Pfad verwenden. In der Projektwurzel `node node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-commerce-catalog/public/browser-qa-build` und einmal `node scripts/browser-qa.mjs --commerce-catalog setup` für die isolierte SQLite-Datenbank ausführen. Die Fixture ist ausschließlich für lokale Testdaten vorgesehen.
2. `node node_modules/@playwright/test/cli.js test -c tests/Fixtures/commerce-catalog.config.cjs` startet Edge samt eigenem Server. Der Test lässt nur Verbindungen zum Testserver zu.
3. Für den verbundenen Flutter-Test separat `node scripts/browser-qa.mjs --commerce-catalog serve` starten. `QA_BRIDGE_URL` auf `http://127.0.0.1:45247` und `QA_BRIDGE_DIR` auf das absolute Verzeichnis `tmp/browser-qa-commerce-catalog` setzen. Das JSON nach `QA_MARKET_REPORTS=` aus `node scripts/browser-qa.mjs --commerce-catalog seed-market-reports` an `QA_REPORT_SAMPLE` übergeben. Im App-Verzeichnis `flutter test --no-pub test_qa/commerce_catalog_bridge_test.dart` ausführen und den Server danach stoppen. Zugangsdaten bleiben lokal.
4. [Routenbeobachtung](route-coverage-followup.md) und [Oberflächeninventar](ui-coverage-followup.md) zählen 1.630 beobachtete von 2.408 Methodenkombinationen und 1.058 Oberflächendateien. Die Zahl der beobachteten Methoden umfasst auch Weiterleitungen und Ablehnungen.

## Was zur vollständigen Abnahme fehlt

| Fälle | Fehlender Beleg |
| --- | --- |
| T01-14 | Anmeldung und Abbruch bei einem eingerichteten echten externen Anbieter. |
| T06-05, T06-10, T06-11 | Push-Zustellung über FCM und APNs auf zwei Geräten mit Wechsel der Sitzung und Wiederholung. |
| T15-01 | Aktuell gilt die allgemeine Trainerrolle ab Antrag und entfällt bei Ablehnung. Die Checkliste verlangt eine vorherige Genehmigung. Diese Produktentscheidung steht aus. |
| T33-21 | Die [73 Vergleiche](admin-lists-r45.md) haben nun konkrete App-Einstiege. Suche, Filter, Export und Detailaktion auf jeder mehrseitigen Liste sind noch nicht vollständig belegt. |
| T34-05, T34-10 | Weitere Kontowechsel ohne Verbindung, Medien- und Exportwege sowie externe Integrationen. |
| T35-01, T35-02, T35-04, T35-12, T35-15 | Eingaben, Sprachen, schmale Displays, Tastaturen und Abbruch je Formular. Kamera, Fotos, Dateien und Standort auf physischen Geräten einschließlich iOS. |
| T36-02, T36-11 | Durchgängige Bedienproben je Rolle und Ansicht sowie produktionsnahe Last. |

## Einführung

Der Gesamtpatch enthält die früheren Runden. Das Differenzpaket gilt für den unveränderten Stand von Runde 46. Den bereits aktualisierten Arbeitsbaum nicht nochmals patchen.

Den Server vor der App aktualisieren. Gemeinsamen Cache bereitstellen und die Push-Migrationen aus den Runden 36 und 40 vor der ersten Nutzung der neuen API abschließen. Bisher ungebundene Registrierungen werden erst nach dem nächsten angemeldeten Abgleich wieder genutzt. Bereits ausstehende ungebundene Sendungen werden übersprungen. Die Meldungen im Postfach bleiben erhalten. Bei der externen Anmeldung muss eine bereits verwendete E-Mail-Adresse ausdrücklich mit dem vorhandenen Konto verknüpft werden. Die [Hinweise zu bestehenden Integrationsschlüsseln](club-keys-r43.md) und die vereinbarte automatische Rolle `club_owner` gelten weiter. Kein iOS-Build und keine Veröffentlichung in dieser Runde.
