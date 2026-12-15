# T30-16 · Teamsammelbestellung und Datenschutz

**15.12.2026 · Runde 34 · Der Webfall ist erneut bestanden.** Die Flutter-Prüfung verwendete eine simulierte API. Der verbundene Lauf verwendete Edge, Laravel und eine eigene lokale SQLite-Datenbank. Sämtliche Angaben waren synthetisch.

## Zwei Konten und ein Auftrag

1. Die Verwaltung öffnet im Shop den Bereich Sammelbestellungen und legt einen neuen Auftrag an. Die Auswahl enthält 51 verwaltete Vereine und im gewählten Verein je 51 Teams und freigegebene Teamwear-Produkte. Alle drei Zielwerte liegen hinter den ersten 50 Einträgen.
2. Nach dem Anlegen lässt sich zwischen zwei Seiten mit insgesamt 26 Bestellungen wechseln. Auf Seite zwei steht genau der älteste Testauftrag. Der neue Auftrag bleibt nach dem Zurückblättern erreichbar.
3. Das Mitglied erfasst zwei Trikots in Größe M mit Name und Nummer 10. Der gespeicherte Preis pro Trikot beträgt nach dem Zuschuss von 10 Euro noch 39,99 Euro. Der Lieferantenexport bleibt für das Mitglied ausgeblendet. Die direkte Anfrage erhält HTTP 403.
4. Die Verwaltung öffnet die Bestellungen erneut und exportiert genau eine passende Position. Geprüft sind Menge, Größe, Name, Nummer und Zuordnung zum Lieferanten. Der Test prüft die Antwort des Servers. Die Weitergabe an einen Lieferanten ist kein Teil des Tests.

## Änderungen

In der Detailantwort waren zuvor auch die personalisierten Positionen anderer Mitglieder lesbar. In der Detailansicht erhält ein Mitglied jetzt nur die eigene Position. Berechtigte Verwalter erhalten die vollständigen Positionen. Die Gesamtsumme der Stückzahlen bleibt unabhängig vom sichtbaren Ausschnitt korrekt.

Die Listen berücksichtigen die Vereinsrechte und sortieren bei gleicher Frist zusätzlich nach ID. Die Auswahl lädt weitere Seiten mit kompakten Vereins-, Team- und Produktdaten. Bei einem Vereinswechsel verwerfen Web und App verspätete Ergebnisse. Die Erfassung ist erst ab dem Beginn des Bestellfensters möglich. Die App fragt vor dem Kopieren der Lieferantendaten in die Zwischenablage nach.

## Nachweise und Grenzen

- [Laravel und API](../../tests/Feature/TeamBulkOrderApiTest.php) sowie die zwei Marketplace-Vertragsdateien bestanden mit 12 Tests und 113 Assertions. Die Regressionen für fremde Positionen und die mehrseitige Auswahl schlugen vor dem Fix fehl.
- [Browserablauf T30-16](../../tests/Browser/market-live.spec.mjs) bestand bei 1440 × 900, 768 × 1024 und 390 × 844 Pixeln. Der [Datensatz](../../tests/Fixtures/browser_qa_market.php) nutzt den Zusatz `bulk-pages` nur bei diesem Szenario. Die übrigen Marktplatzfälle behalten die kleine Ausgangsmenge.
- [Flutter](../../mobile/airmius_mobile/test/team_choices_test.dart) bestand mit acht Prüfungen zum gemeinsamen Auswahlverfahren. Darunter sind verspäteter Erfolg und Fehler nach Vereinswechsel, Wahl von Team 51, gesperrte Erfassung vor Beginn, Seitenwechsel, fehlende Verwaltungsaktionen und Abbruch der Exportfreigabe. Die Auswahl wurde bei 320 logischen Pixeln geprüft.
- Der Lauf belegt die richtige Auswahl über Seitengrenzen. Für sehr große Kataloge bleiben der Vergleich mit einer serverseitigen Suche und die Messung unter gleichzeitiger Last offen. Für die App stehen ein verbundener Bestelllauf auf physischer Hardware und die Prüfung der Zwischenablage auf iOS aus.
