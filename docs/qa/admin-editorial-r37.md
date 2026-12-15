# T33-21 und T33-10 · Redaktion zwischen Web und Flutter

**15.12.2026 · Runde 37**. Die [Bestandsaufnahme](admin-list-parity.md) nennt Suche, Status und Inhaltssprache für die Webliste. Der aktuelle Code in `EditorialManagementScreen`, `AirmiusApiClient.editorialPosts` und `EditorialController::index` unterstützt alle drei auch in der App. Die Seitengröße bleibt im Web bei 12 und in der App bei 30. Die Nutzbarkeit für eine ältere Fundstelle wurde im selben Datenbestand geprüft.

## Bestätigte Fehler und Korrekturen

- Die einzelne Ziffer „0“ ging in der Webansicht und den Datenbankabfragen als leerer Suchbegriff verloren. Im PHP-Test zeigte das Web ein leeres Suchfeld, die API lieferte zwei statt eines passenden Beitrags. Beide Clients verwenden nun die gleiche Redaktionsabfrage mit einem expliziten Leerwerttest.
- Fällt durch einen Statuswechsel der letzte Treffer der letzten Seite weg, lieferten Web und API eine leere Seite außerhalb des verfügbaren Bereichs. Der Test erhielt im Web Seite 6 statt 5 und über die API Seite 3 statt 2. Die bestehende Seitennavigation des Verwaltungsbereichs ermittelt jetzt die letzte verfügbare Seite. Flutter blättert von dieser zurückgemeldeten Seite aus weiter. Ein alter Seitenparameter kann beim Laden noch in der Webadresse stehen.
- Bei einer erfolglosen Suche sprach die Oberfläche von fehlenden Blogbeiträgen oder fehlenden Artikeln dieses Status. Beide Listen kennzeichnen leere Suchergebnisse jetzt als solche und bieten einen gemeinsamen Filterreset. Sie nennen die Zahl der passenden Beiträge. Die Webfilter sind beschriftet und nicht verfügbare Seitenziele sind keine anklickbaren Platzhalter mehr. Die App übernimmt die eingegebene Suche beim Anwenden und prüft die bestehende Grenze von 120 Zeichen vor dem Senden.

## Verbundener Ablauf

Der isolierte Browserlauf verwendete für jede Breite ein eigenes synthetisches Redaktionskonto mit den regulären Rechten `blog.view`, `blog.create` und `blog.update`. Die Fixture prüft, dass kein Veröffentlichungsrecht besteht. Pro Lauf wurden 64 unveröffentlichte Beiträge angelegt. Eine neue Serienkennung trennte die Gruppen. Zwei Sitzungen desselben Kontos arbeiteten nacheinander am selben Beitrag.

1. Web und Flutter suchten nach der Kennung. Aus 63 Treffern wurden mit „Entwurf“ 62 und mit Inhaltssprache Französisch 61. Je ein anderer Titel, anderer Status und anderer Sprachwert dienten als Gegenproben.
2. Edge öffnete über Seite 2 und 6 das älteste Ergebnis. Die App erreichte denselben Titel über die Seiten 2 und 3. Beide Editoren erlaubten die Bearbeitung ohne Veröffentlichung. Flutter änderte den Titel und wählte „Review“. Der Test prüfte das Ziel des PUT-Aufrufs, die Sprache `fr` und den neuen Status.
3. Danach blieben 60 passende Entwürfe. Die App zeigte Seite 2 von 2, die Zurück-Taste der Liste führte direkt auf 1 von 2. Web lud die alte Adresse neu und zeigte Seite 5 von 5 mit zwölf Beiträgen.
4. Über „Review“ fanden beide Clients den bearbeiteten Titel unter genau zwei Treffern. Der Webeditor zeigte weiterhin den fett ausgezeichneten Text. Die Redaktion änderte den Titel erneut und kontrollierte das Ergebnis nach Neuladen. Beide Clients prüften leere Ergebnisse und das Zurücksetzen aller drei Filter.

## Nachweise und Wiederholung

- Laravel, PHP 8.4.27 mit SQLite im Arbeitsspeicher, eigener APP_KEY und TEST_TOKEN, Array-Mailer und getrenntem Cache. Zwei neue Fälle scheiterten zunächst an den Web-Assertions und nach der Webkorrektur an denselben Erwartungen für die API. Nach der gemeinsamen Korrektur **27/27 Tests mit 362 Assertions**. Der zusätzliche Test der Zugriffsrechte prüfte ein unberechtigtes Konto im Web und in der API auf HTTP 403 für Lesen und Ändern. Der Prüfstatus blieb erhalten.
- **3/3 verbundene Läufe** mit Edge bei 1440 × 900, 768 × 1024 und 390 × 844. Pro Lauf eine eigene Anmeldung mit dem echten Flutter-HTTP-Client und dem gerenderten Redaktionsbildschirm bei 390 × 844. Im ersten Versuch traf der Widget-Test nach Texteingabe den außerhalb des Bildschirms liegenden Status nicht. Der Test beendet die Eingabe nun vor dem Scrollen im Formular. Der komplette Nachlauf bestand in 1,2 Minuten.
- **16/16 normale Flutter-Tests**, einschließlich der neuen Kombination aus Ziffernsuche, Sprache, Status, leerer Trefferliste und Zurücksetzen. Analyse aller vier Dart-Dateien ohne Befund. Lokaler Vite-Teilbuild sowie JavaScript-Syntaxprüfung der Spec erfolgreich.

Der eigene temporäre Spiegel `tmp/qa37editorial` verwendet `127.0.0.1:44916`, eine ausschließlich lokale SQLite-Datei, eigenes Storage, unterbundene externe HTTP-Aufrufe und abgefangene E-Mails. Die Kopie des QA-Runners und der lokale Router binden den CLI-Modus `seed-editorial-lists` an `tests/Fixtures/browser_qa_editorial_lists.php`. Die zentrale Registrierung bleibt unverändert. Im Vite-Teilbuild sind Anmeldung, Feed und `Auth/Dashboard/Blogs/Index` enthalten. Die lokale Playwright-Konfiguration startet `node isolated.mjs serve` und verwendet die drei üblichen Projekte mit einem Worker. Das installierte Flutter-SDK und der Paketcache stehen in `FLUTTER_ROOT` und `PUB_CACHE`.

```powershell
# Im frischen temporären Spiegel und mit PHP 8.4 im PATH
node tmp/qa37editorial/isolated.mjs setup
node tmp/qa37editorial/plans-build.mjs
$env:AIRMIUS_QA_EDITORIAL_LISTS='1'
$env:TEST_TOKEN='recruiting-r37editorial'
node node_modules/@playwright/test/cli.js test -c tmp/qa37editorial/plans.config.cjs tests/Browser/editorial-lists-live.spec.mjs --max-failures=1

# In der isolierten Testumgebung mit APP_ENV=testing und DB_DATABASE=:memory:
php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/EditorialListParityTest.php tests/Feature/MobileEditorialSponsorApiTest.php tests/Feature/NativeEditorialRichContentTest.php tests/Feature/EditorialReleaseBoundaryTest.php

Set-Location mobile/airmius_mobile
flutter test --no-pub --concurrency=1 test/editorial_release_test.dart test/editorial_quality_test.dart test/native_admin_parity_test.dart test/public_blog_navigation_test.dart
dart analyze lib/screens/editorial_management_screen.dart lib/widgets/editorial_labels.dart test_qa/editorial_lists_bridge_test.dart test/editorial_release_test.dart
```

Der Browserlauf startet `test_qa/editorial_lists_bridge_test.dart` mit dem Schlüssel und der Beitrags-ID der aktuellen Fixture. Zugangsdaten kommen ausschließlich aus der geschützten QA-Konfiguration.

## Grenzen

T33-21 bleibt insgesamt teilbelegt. Die Redaktionsliste hat keinen eigenen Listenexport. Kategorien, weitere Listen, alle Sprachkombinationen und echte Geräte waren nicht Teil dieses Laufs. T33-10 erhält einen zusätzlichen Nachweis der nativen Titel- und Statusbearbeitung sowie der erhaltenen Fettschrift bei einem bestehenden Entwurf. Keine Freigabe, Rücknahme, neue Übersetzung, Mediendatei oder öffentliche Veröffentlichung im verbundenen Ablauf. Frühere Webnachweise in [Modul 19](module-19.md) gelten weiter.
