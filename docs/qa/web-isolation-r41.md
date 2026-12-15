# Webverlauf bei Kontowechsel · Runde 41

15.12.2026 · T34-05 und die Dateifreigabe sowie der Verlaufsanteil von T34-10. Wiederholung des [Nachweises der Runde 40](history-fallback-r40.md) auf dem Stand der Runde 40 in einem getrennten lokalen Worktree `r41-web/airmius`. Für den Nachtest der öffentlichen Vorschau wurden dort die korrigierte Controller-Datei und die Tests aus dem zentralen Arbeitsstand übernommen.

## Lokale Umgebung

Windows, Edge über Playwright, PHP 8.4, Laravel mit einer neu angelegten SQLite-Datei in `tmp/qa39history` des Prüf-Worktrees. Aus dem alten QA-Ordner wurden nach Durchsicht nur `isolated33.mjs`, `router33.php`, `search38build.mjs`, `playwright.config.cjs`, `spon33.config.cjs` und `responsive34.config.cjs` übernommen. Zugangsdaten, Datenbank, Dateien, Sitzungen und Ausgaben wurden lokal neu erzeugt. Die Testkonfiguration verlangt die feste Loopback-Adresse `127.0.0.1:44939` und die Bestätigung `X-Airmius-Browser-QA: isolated-sqlite` vor der Anmeldung. Fremde Browserziele und WebSockets waren gesperrt. Laravel verwendete einen Mail-Fake und sperrte unvorbereitete externe HTTP-Anfragen.

```powershell
$env:TEST_TOKEN = 'r41webhistory'
node tmp/qa39history/isolated33.mjs setup
node tmp/qa39history/search38build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa39history/responsive34.config.cjs tests/Browser/private-history-live.spec.mjs --project=tablet --project=narrow
```

Der lokale Vite-Teilbuild schrieb in den QA-Ordner. Die temporären Hilfsdateien gehören zum Prüf-Worktree und sind keine zentrale Testregistrierung.

## Vereinsrechnung und Sitzungswechsel

**4/4 bestanden in 2 Minuten.** Getestet wurden 320 × 640 und 768 × 1024 mit Touch-Emulation. Im ersten Fall war auf dem Tablet der Zugriff auf beide Webspeicher von Beginn an gesperrt. Sitzungscookies blieben nutzbar.

1. Konto A meldet sich an und öffnet über die globale Suche seine Vereinsrechnung. Offline-Zurück und -Vorwärts funktionieren im unveränderten Kontext. Der Verlauf enthält keine Rechnungsnummer, keine lesbaren Kontoprops und keinen lesbaren CSRF-Wert. Bei gesperrtem Speicher fordert ein vollständiges Neuladen den Verlauf erneut vom Server an.
2. Nach Wechsel des aktiven Vereins sind die alten Rechnungsdaten auch beim Blättern ohne Netz verborgen. Im ursprünglichen Verein ist die Rechnung nach Rückkehr wieder abrufbar. Nach Abmeldung bleibt Offline-Zurück ohne private Rechnung.
3. Das zweite Konto meldet sich in einem anderen Tab an. Der reguläre Tab aktualisiert sich. Ein alter Tab mit absichtlich unterbrochener Sitzungsabfrage und verzögertem Teilabruf der Benachrichtigungen stellt auch offline keine fremde Rechnung wieder her. Nach Rückkehr der Verbindung lädt die Seite den aktuellen Stand.
4. Die zweite Prüfung je Breite sperrt beide Webspeicher während des Abmeldens bei fehlendem Broadcast-Kanal. Nach neuer Anmeldung und serverseitig beendeter Sitzung führt die echte 401-Antwort bei gesperrtem Speicher wieder zur Anmeldemaske.

## Zusätzlich geprüfte private Datei

Die erste temporäre Prüfung bestand mit **2/2** in 25,6 Sekunden. Die wiederholbare Spec liegt jetzt im Projekt unter `tests/Browser/private-files-history-live.spec.mjs` und nutzt die bestehende `seed-search`-Fixture. Auf dem Tablet waren bei der Kontowechselprüfung beide Webspeicher schon vor der ersten Anmeldung gesperrt. Die ursprüngliche temporäre Variante wurde so gestartet.

```powershell
node node_modules/@playwright/test/cli.js test -c tmp/qa39history/r41-files.config.cjs --project=tablet --project=narrow
```

Der Ablauf kann auch manuell mit den isolierten Testkonten nachvollzogen werden.

1. Mit `seed-search` eine neue synthetische Leitung und ein zweites Konto erzeugen. Das erste Konto meldet sich mit Ziel `/files` an. Die persönliche Textdatei erscheint auf der Dateiseite und in der globalen Suche. Die Vorschau-URL des Treffers bleibt auf dem lokalen Ursprung.
2. Vorschau und Download derselben Datei über den angemeldeten Sitzungskontext aufrufen. Beide Antworten haben Status **200**, enthalten den erwarteten synthetischen Dateiinhalt und liefern `Cache-Control` mit `private` und `no-store` sowie `X-Content-Type-Options: nosniff`.
3. Abmelden, offline zurücknavigieren und die Abwesenheit des Dateinamens prüfen. Im selben Browserkontext wieder online gehen und mit dem zweiten Konto `/files` öffnen. Die Datei fehlt in der Liste. Die identische Suche liefert keine Treffer.
4. Beide ursprünglichen Direktpfade mit der neuen Sitzung erneut abrufen. Vorschau und Download liefern jeweils **403**, ohne den synthetischen Dateiinhalt. Der geprüfte serialisierte Verlauf enthält in keiner der Stichproben den Dateinamen oder das synthetische Passwort im Klartext. Die geprüften Seitenobjekte enthalten weder lesbaren angemeldeten Nutzer noch CSRF-Wert.

## Öffentliche Freigabe und tatsächliche Dokumentanzeige

**Befund am 15.12.2026.** Der vorhandene `PublicFileSharePreviewTest` bestand mit zwei Tests und 47 Assertions. In Edge lieferte die freigegebene Textvorschau zwar HTTP 200, im eingebetteten Fenster stand auf beiden Breiten „127.0.0.1 ist blockiert“. `resources/views/files/shared-preview.blade.php` zeigt Text und PDF im Iframe. Der allgemeine Header aus `ApplySecurityHeaders` verbot zugleich jede Einbettung.

In `FileController::sharedContent` ist die Einbettung ausschließlich für die öffentliche Inhaltsantwort von `text/plain` und `application/pdf` auf denselben Ursprung beschränkt. Es gelten `X-Frame-Options: SAMEORIGIN` und `frame-ancestors 'self'`. Die vorhandenen Einschränkungen `default-src 'none'`, `sandbox`, `nosniff`, `private` und `no-store` bleiben wirksam. Die umgebende HTML-Seite, andere Inhaltstypen, Downloads und angemeldete Dateiseiten behalten ihre bisherigen Regeln. Der zentrale Header-Middleware-Code blieb unverändert.

### Nachtests ohne Austausch der Serverantworten

* **PHP 7/7 mit 109 Assertions** über `php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/PublicFileSharePreviewTest.php tests/Feature/SecurityHeadersTest.php` mit `APP_ENV=testing`, SQLite `:memory:`, eigenem Testtoken und Fake Storage. Der hinzugefügte Test deckt die Textvorschau und die Gegenproben für angemeldete Dateiliste, Vorschau, Download und den Bildtyp ab. Die bestehende PDF-Prüfung prüft zusätzlich die Header der Vorschauseite, des Inhalts und des Downloads. Der Test umfasst auch den Ablauf und Widerruf sowie das Verhalten bei einer nicht unterstützten ZIP-Datei.
* **Dashboard 1/1 mit vier Assertions** in der separaten lokalen PHPUnit-Probe `tmp/qa39history/DashboardFrameTest.php`. Ein synthetischer angemeldeter Nutzer erhält bei `GET /dashboard` HTTP 200 mit `X-Frame-Options: DENY` und `frame-ancestors 'none'`.
* **Edge 4/4 in 36,8 Sekunden** mit einer bytegleichen Kopie der neuen zentralen Spec in `tmp/qa39history/r41combined.spec.mjs` bei 320 × 640 und 768 × 1024. Pro Breite ein Kontowechsel mit privater Datei und eine neue öffentliche Freigabe. Der Runner verwendete `node node_modules/@playwright/test/cli.js test -c tmp/qa39history/r41combined.config.cjs --project=tablet --project=narrow`.
* Die Leitung klickt „Öffentlichen Link kopieren“. Nur die Systemzwischenablage ist im Test ersetzt. Der Server erzeugt den Link regulär. Ein getrennter Gastkontext ohne Anmeldecookies sieht den konkreten Text im Iframe. Name und E-Mail der Leitung, interner Dateipfad und Anmeldepasswort fehlen im Vorschau-HTML. Es wird kein Referrer an den Inhaltsabruf gesendet. Erst der bewusste Klick auf „Datei herunterladen“ löst einen Download aus. Der Dateiname und die empfangenen Bytes entsprechen der Testdatei.
* Die Leitung widerruft den Link auf der Dateiseite. Vorschau, Inhalt und Download geben beim Gast anschließend **404** ohne den Dateiinhalt zurück. Auch ein erneutes Laden der geöffneten Vorschau zeigt keine Datei mehr.
* **Edge 4/4 in weiteren 19,2 Sekunden** mit `node node_modules/@playwright/test/cli.js test -c tmp/qa39history/r41pdf.config.cjs --project=tablet --project=narrow`. Diese beiden Zusatzprüfungen liegen nur im Prüf-Worktree. Pro Breite wurde eine bereits abgelaufene Freigabe zu einer frischen Testdatei angelegt. Vorschauseite, Inhalt und Download lieferten jeweils **410** ohne Dateiinhalt. Der zweite Test erzeugte mit Edge eine gültige einseitige PDF-Datei mit 20.387 Byte. Inhaltsabruf und angeforderter Download waren bytegleich mit dem Original. Die Sichtprüfung der lokalen Aufnahmen `tmp/qa39history/document-narrow.png` und `document-tablet.png` bestätigte im eingebetteten Betrachter die Überschrift „Airmius QA PDF 41“ und den Text „Lokale Sichtprobe“ bei weiterhin aktiver Sandbox.

## Abgrenzung

Die Prüfung umfasst die genannten Dateiseiten, authentifizierte Direktlinks und öffentliche Freigaben. Der Widerruf verhindert neue Abrufe. Eine bereits heruntergeladene Kopie wurde nicht zurückgerufen. Externe Verbindungen, Provider-Tokens, vollständige Log- und Speicheranalysen, die ältere API-Verwaltungsoberfläche, weitere Browser, Flutter und physische Geräte bleiben außerhalb dieses Laufs. Die temporären Skripte und Messprotokolle verbleiben im lokalen QA-Ordner des separaten Worktrees.
