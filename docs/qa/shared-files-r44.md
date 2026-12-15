# Öffentliche und interne Dateifreigaben in App und Web

15.12.2026 · Runde 44 · T36-02 und T35-12, Teilnachweise für T34-05 und T34-10

## Reale Einstiege

Die App öffnet über „Dateien“ in `airmius_module_destination.dart` und über `module_sections.dart` den `FileManagerScreen`. Die Dateizeile öffnet `FilePreviewScreen`. Das Menü „Dateiaktionen“ enthält die interne Freigabe und das Erstellen und Widerrufen öffentlicher Links. Die Schaltfläche „Intern teilen“ öffnet die Dateiauswahl. Der bestehende `shared_file_access_screen.dart` hat keinen Import im Produkt, leitet den Status allein aus einem vorhandenen Link ab und bleibt unverdrahtet. Empfänger öffentlicher Links nutzen die Gastseite `/shared-files/{token}` mit Vorschau und explizitem Download. Die interne Freigabe erzeugt eine eigene Kopie für die ausgewählte befreundete Person.

## Befunde und Korrekturen

- Fünf neue PHP-Proben scheiterten zunächst. Der Widerruf erfasste nur eigene öffentliche Links, beide Arbeitsbereiche signalisierten auch fremde Links. Beide zeigen jetzt den eigenen widerrufbaren Bestand. Ein optionaler Kontohinweis verhindert die öffentliche Freigabe und den Widerruf aus einem alten Webtab unter einem anderen angemeldeten Konto. Die normale Berechtigungsprüfung bleibt erforderlich.
- Nach Entzug von `files.share`, dem Ende der Vereinsmitgliedschaft und einer Kontosperre lieferte die alte Freigabe noch HTTP 200. Vorschau, Inhalt und Download prüfen jetzt die Freigabeberechtigung des Herausgebers bei jedem Aufruf. Bei fehlendem Recht oder anonymisiertem Konto folgt 404. Exakt ab dem Ablaufzeitpunkt gilt 410. Fehler zeigen keine Datei- oder Kontodaten und nutzen `private, no-store` sowie `no-referrer`. Die Gastmeldung gibt es in vier Sprachen.
- Im Web war die erste befreundete Person bereits ausgewählt. Jetzt ist die Auswahl ausdrücklich erforderlich. Herausgefilterte Personen werden abgewählt. Bei ausbleibender Antwort auf eine öffentliche Freigabe lädt der Webclient den Zustand erneut.
- Flutter verwirft nach Sitzungswechsel die Vorschau und schließt offene Freigabedialoge. Verspätete Antworten gelangen nicht in die Zwischenablage. Öffentliche Freigaben und Widerrufe werden weder vorgemerkt noch automatisch erneut gesendet. Die Liste wird nach unklarem Ausgang nachgeladen. Interne Dateiauswahl und Vorschau berücksichtigen das übermittelte Freigaberecht.
- Der externe Browser hatte beim Öffnen einer privaten Dateivorschau keine App-Sitzung. Für Dateien mit ID verwendet die Downloadaktion jetzt `GET /api/v1/files/{file}/download` mit dem bestehenden Downloadrecht des Webcontrollers. Sie prüft Sitzung und aktiven Bildschirm vor der Übergabe an den Speicherdialog. Weiterleitungen, Nicht-Anhänge, unvollständige Dateien und Dateien über 50 MiB werden abgelehnt. Ein ausdrücklich untersagter Export bleibt auch bei erlaubter Vorschau blockiert.

## Nachweise

Die isolierte Instanz in `tmp/qa44files` verwendete ausschließlich synthetische Konten, eine lokale SQLite-Datei, eigenes Storage, Test-Mailer und `127.0.0.1:45214`. PHP 8.4.27 mit eigenem `TEST_TOKEN=qa44files`, `APP_ENV=testing`, SQLite `:memory:` und Fake Storage für PHPUnit.

- **37/37 PHP, 756 Assertions.** `php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage` mit `tests/Feature/{PublicFileShareAccessTest,PublicFileSharePreviewTest,FileManagerFeatureTest,SecurityHeadersTest}.php` sowie `tests/Unit/SharedFilePreviewRenderTest.php`. 401 bei fehlender Anmeldung, 403 bei fremdem Konto und entzogenem Exportrecht, zulässige Bytes, zwei Herausgeber, Fristgleichheit, ungültige und entzogene Links. Zwei bekannte Startwarnungen zu PHP-Sitzungseinstellungen.
- **12/12 Edge.** `node tmp/qa44files/build.mjs`, dann `node node_modules/@playwright/test/cli.js test -c tmp/qa44files/config.cjs`. Je vier Fälle bei 1440 × 900, 768 × 1024 und 390 × 844. Lokale Kopien von `private-files-history-live.spec.mjs` und `shared-files-live.spec.mjs` unter `tests/Browser` mit angepassten Pfaden und Port. Geprüft wurden Freundschaft, Escape, erneute Auswahl, tatsächlicher Erhalt der Kopie, verweigerte Zwischenablage, verlorene Antwort nach Speicherung, Widerruf, Gastanzeige, Downloadinhalt und der private Verlauf nach Kontowechsel.
- **6/6 Flutter** mit `QA_FILES_R44=1` und `flutter test --no-pub --concurrency=1 --reporter=expanded test/shared_files_test.dart`. Fünf reguläre Prüfungen zu Abbruch, Übertragungsunterbrechung, Offline-Verhalten und Wechsel bei geöffneter Vorschau, offener manueller Kopie sowie ausstehender Antwort. Der optionale sechste Fall verwendet nach `node tmp/qa44files/isolated.mjs seed-search` die nur lokal gespeicherte Ausgabe `tmp/qa44files/seed.txt` und prüft den Isolationsheader. Zwei App-Sitzungen, Downloadinhalt, abgewiesenes Fremdkonto, öffentliche Vorschau und Widerruf über Laravel. Zusätzlich **4/4** bestehende Widgets mit `test/widget_test.dart --name "file manager|file preview"`.

Die abschließende statische Prüfung mit `dart analyze lib/screens/file_manager_screen.dart lib/screens/file_preview_screen.dart lib/core/airmius_service_container.dart test/shared_files_test.dart` blieb ohne Befund.

## Grenzen

Die Berechtigung wird beim Abruf geprüft. Nach Wiedererteilung kann eine noch nicht abgelaufene und nicht ausdrücklich widerrufene Freigabe wieder nutzbar sein. Ein bereits ausgelieferter Inhalt, eine interne Kopie oder ein dem Betriebssystem bereits übergebener Speichervorgang kann dadurch nicht zurückgerufen werden. Der verbundene Test prüft die empfangenen Bytes. Der native Speicherdialog, physische Geräte, andere Browser und die gesamte UI-Inventarliste wurden nicht geprüft. Kein realer Versand und keine externen Dienste.
