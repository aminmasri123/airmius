# T02-07 und T35-02 · Ernährungstagebuch in der Webauskunft

**15.12.2026 · Runde 37**. Unter Einstellungen, Datenschutz, Datenschutzrechte steht unmittelbar vor dem vorhandenen Downloadlink die Option „Ernährungstagebuch einbeziehen“. Der Hinweis nennt persönliche Mahlzeiten, Getränke und Notizen sowie die einmalige Gültigkeit. Die bestehende deutsche Linkbeschriftung ist gemäß `settingsPrivacyLocalization.json` „Daten exportieren“. „Datenauskunft herunterladen“ ist die bisherige Ersatzbeschriftung im Template.

## Verhalten

Die Auswahl ist beim Öffnen deaktiviert. Ohne Auswahl verweist der Link unverändert auf `/settings/privacy/export`. Ein gesetztes Häkchen ergänzt `?include_nutrition=1`. Das Feld bleibt außerhalb der gespeicherten Einstellungsdaten. Bei Aktivierung des Downloadlinks wird die einmalige Auswahl nach der Browseraktion zurückgesetzt. Auch beim Wechsel der Einstellungsregisterkarte, des aktiven Kontos oder der Seitensichtbarkeit wird sie verworfen. Für erneutes Herunterladen mit Tagebuch ist eine neue Auswahl nötig.

## Lokale Prüfung

- Windows, Edge über Playwright, lokaler Vite-Teilbuild und Laravel mit eigener SQLite im temporären Spiegel `tmp/qa37editorial` auf `127.0.0.1:44916`. Der Test prüft die lokale Adresse und den Header `X-Airmius-Browser-QA: isolated-sqlite` vor der Anmeldung. Externe Browseraufrufe und WebSockets sind blockiert. Der Spiegel fängt Mail ab. Die beiden synthetischen Konten stammen aus dem regulären Browser-QA-Setup.
- Die Webansicht lädt Deutsch, Englisch, Französisch und Arabisch. Der Test prüft die zugängliche Beschriftung sowie die Verknüpfung des Hinweises, den Sprachwechsel, RTL für Arabisch, Tastaturbedienung mit der Leertaste und die Linkziele beim An- und Abwählen.
- Die Testdaten entstehen über die angemeldeten lokalen API-Aufrufe für Mahlzeiten und Getränke. Die Auskunft selbst wird durch den Link in Edge ausgelöst und aus der heruntergeladenen Datei als UTF-8 und JSON gelesen.
- Pro Breite wurden fünf Dateien tatsächlich heruntergeladen. Sportlerkonto ohne Tagebuch, mit Tagebuch und direkt noch einmal ohne Auswahl. Danach Abmeldung bei angehaktem Feld, Anmeldung eines Trainerkontos im selben Browserkontext und je ein Download ohne und mit Tagebuch. Der Dateiname und die Profiladresse werden dem jeweiligen Konto zugeordnet. Ein Gast ruft beide Varianten mit deaktivierter Weiterleitung auf.
- Die Dateiprüfung vergleicht den Titel einschließlich langer Umlautfolge und Emoji, den Tag, eine Notiz mit Zeilenumbruch, arabischem Text und 1.000 ununterbrochenen Umlauten, einen Bestandteil mit Name und Menge sowie ein Getränk. Das Trainerkonto muss sein eigenes Getränk erhalten. Die zuvor erfassten Mahlzeiten, Getränke und Notizen des Sportlerkontos dürfen in der zweiten Auskunft nicht erscheinen.

## Wiederholung

Im vorbereiteten temporären Browser-QA-Spiegel mit PHP 8.4 im PATH. Der lokale Playwright-Runner startet den isolierten Server mit einem Worker und drei Projekten. Der Teilbuild enthält die Anmelde- und Einstellungsseite.

```powershell
node tmp/qa37editorial/plans-build.mjs
$env:AIRMIUS_QA_NUTRITION_EXPORT='1'
$env:TEST_TOKEN='recruiting-r37nutrition'
node node_modules/@playwright/test/cli.js test -c tmp/qa37editorial/plans.config.cjs tests/Browser/nutrition-export-live.spec.mjs --max-failures=1
```

## Ergebnis und Grenzen

**3/3 in Edge bestanden** bei 1440 × 900, 768 × 1024 und 390 × 844. Insgesamt wurden 15 Dateien geprüft. Die 12 Kombinationen aus Sprache und Breite zeigten die richtige Beschriftung und den erklärenden Text ohne horizontalen Seitenüberlauf. Der Standardabruf enthielt keinen Schlüssel `nutrition`. Die Dateien mit ausdrücklicher Auswahl enthielten die eigenen Einträge in `nutrition.entries`. Die beiden Downloadziele führten für Gäste zur Anmeldung. Nach Neuladen, Download und Kontowechsel war die Auswahl aus.

Vor der Backend-Erweiterung enthielt auch der Aufruf mit gesetztem Parameter kein Tagebuch. Der erste Lauf mit neuer Serverlogik endete bei vorhandenen Zutaten mit einem Fehler. Laut lokalem Log erhielt `is_array` beim Filtern der Bestandteile zwei Argumente, obwohl die Funktion nur eines akzeptiert. Nach Korrektur des Backend-Filters wurde der verbundene Ablauf erneut ausgeführt.

Der Fall ergänzt die Datenauskunft unter T02-07 sowie T35-02 für diesen konkreten Exportweg. Die sprachliche und visuelle Kontrolle bezieht sich auf die Webansicht. Die tatsächlichen Dateidownloads liefen auf Deutsch. Keine erneute Prüfung von Berichtigungen, gelöschten Einträgen, App-Dateidialogen, den übrigen Modulen oder der Last bei sehr großen Tagebüchern.
