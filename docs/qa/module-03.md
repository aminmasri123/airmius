# Modul 03 – Ernährung und Trinken

## 15.12.2026 · Runde 44 · Nachprüfung

[Mahlzeitenfoto](media-device-r44.md) mit Einwilligung, verweigerter Kamera und schmaler Anzeige geprüft.

## 15.12.2026 · Runde 37 · Tagebuch und Wasser

[Web](nutrition-web-r37.md), [Flutter](nutrition-app-r37.md) und [Laravel](nutrition-server-r37.md) wurden mit dem Kontotag, erneuter Bearbeitung, ausgeblendeten Nährwerten und der Tagesübersicht geprüft. Der [Export](nutrition-export-web-r37.md) enthält eigene Mahlzeiten und Getränke nur nach bewusster Auswahl. Die SQL-Abfragen wachsen im geprüften Bereich bis 60 Einträge nicht mehr je Eintrag. Große Auskünfte und gleichzeitige Last bleiben offen.

## Gemeinsamer Nachtest am 14.12.2026

Der separate Wasser-Endpunkt nutzt die vorhandene Kennung pro Konto und die Prüfsumme der normalisierten Daten. Ein eigener Präfix unterscheidet den Vorgang vom Anlegen einer Mahlzeit. Die Webansicht löst die Eingabesperre auch nach einer verlorenen Antwort. Flutter aktualisiert Tagesstand, Wochenwert und Liste. Beim Wechsel zum Vortag schließt die App die Rücknahme des alten Eintrags. Ein sofortiger erneuter Versuch ist auch während der Fehlermeldung möglich.

Zehn PHP-Tests mit 235 Assertions, ein Web-Komponententest bei 360 und 1280 Pixeln, Flutter-Widget-Tests und drei kombinierte HTTP-Durchläufe bei 390, 768 und 1440 Pixeln bestanden. Auf Android 36 mit lokalem Testkonto funktionierten Anmeldung, Menü, Ernährung, 250 ml hinzufügen, Rücknahme und erneutes Laden. Kein Test mit echten Gesundheitsdaten. Der vorherige Hinweis zum fehlenden Schutz bei Wasser ist damit für die aktuellen Clients erledigt. Ein Neustart ohne die im Speicher gehaltene Kennung bleibt offen.

## Vorheriger Einzelstand

14.12.2026 · Windows · Arbeitsbaum auf c7b9165e1 · synthetische Daten

## Durchgeführte Prüfungen

- T10-01/02/06/07. PHP 8.4.27 mit SQLite im Speicher, APP_ENV=testing. `php vendor/bin/phpunit --bootstrap vendor/autoload.php tests/Feature/NutritionFeatureTest.php tests/Feature/NutritionAiImageApiTest.php` bestand 10 Tests mit 163 Assertions. Neuer Test in NutritionFeatureTest mit Paris am 29.03. um 22:30 UTC. Web zeigt den 30.03. als Heute und speichert für den 29.03. Reis mit 6,5 g Protein und 350 ml Wasser als getrennte Einträge. API prüft leeres Heute und gestrige Summen, ändert Kalorien auf 300 und löscht Reis. Web prüft Änderung und erhaltenes Protein. Wasser bleibt nach Löschung erhalten. Ungültiges Webdatum erzeugt Validierungsfehler.
- T10-03/04/05/08. Derselbe Lauf prüft Lebensmittelsuche mit Treffern, Leermenge und Ausfall, Barcode mit simuliertem Anbieter, KI-Einwilligung und editierbaren Vorschlag mit Mock, fremden Kontozugriff und getrennte Tage. Ziele und Rezeptdaten im bestehenden Vertrag geprüft.
- T10-01/07, T35/46 teilweise. Flutter über lokalen flutter_tools.snapshot mit `test --no-pub --concurrency=1 test/widget_test.dart --name "nutrition|water updates inline" --reporter expanded`. Drei Tests bestanden mit simuliertem Transport, einschließlich Leerzustand, Vortag, Heute, Erfassungsmenü und Wasser mit Rücknahme. Offline-Auflösung nutzte process 5.0.5 und webdriver 3.1.0. SDK-Sperre und Schreiben des Pub-Cache-Registers in Sandbox blockiert. Test außerhalb der Sandbox mit lokal erzeugter Paketkonfiguration bestanden. Lockdatei unverändert.
- Vue-SFC mit compiler-sfc kompiliert. In Playwright Chromium den originalen Datumsblock aus Index.vue mit Vue und simuliertem Inertia-Router montiert. 1280/768/360 px, 24 px Basisschrift, bei 360 RTL. Enter auf Vorheriger Tag sendet 29.03.2026 statt 30.03., Leertaste auf Heute sendet null für aktuelle Serverermittlung. Alle drei Varianten bestanden. Kein vollständiges CSS oder Seitenlayout.

## Offene Integration

- Flutter verwendet Gerätezeit, Web und API ohne Datum die gespeicherte Kontozone mit Server-Fallback. Abweichende Gerätezone, Tageswechsel im Hintergrund und DST auf realem Gerät prüfen. Kein durchgehender Live-Abgleich zwischen zwei Geräten.
- Kameraablehnung beim Foto konnte laut Quellcode vor der Upload-Fehlerbehandlung eine PlatformException auslösen. Jetzt abgefangen. Barcode-Scanner hat eigenen Fehlerzustand. Betriebssystemdialog, Galerie, unbekannte Codes, manuelle Korrektur und Fotoabbruch auf Gerät offen.
- T34/35/46 bleiben teilweise offen. Separate Trainer-, Vereins-, Sponsor- und Familienkonten, vollständige responsive Seiten mit großer Schrift und RTL, echte Dezimalkomma-Tastatur, Ladefehler, Offline-Wiederholung, Modulwechsel, Rezeptübernahme und Wochenverlauf im UI wurden im isolierten Komponenten- und API-Aufbau nicht durchgespielt. Keine Freigabe der Gesamtmatrix.

## Runde 2 – Rezeptübernahme und laufender Versand

14.12.2026 · gleicher Windows-Arbeitsbaum auf c7b9165e1 · T10-01/02/06/07/08, T35 und T46 teilweise. Die Rezeptübernahme aus der offenen Liste der ersten Runde ist jetzt in beiden Oberflächen geprüft.

### Befunde und Korrekturen

- In Index.vue übernahm applyRecipe Restwerte des vorherigen Entwurfs, darunter Wasser. Das Formular wird vor der Übernahme zurückgesetzt. Während des Versands und Tageswechsels sind die Eingaben gesperrt. Die Rückleitung nach Anlegen und Bearbeiten öffnet das gespeicherte Datum, auch wenn seit dem Aufruf von Heute Mitternacht vergangen ist.
- In NutritionCenterScreen zeigte das Vorschlagsfeld lediglich zwei Rezeptnamen. Alle gelieferten Rezepte öffnen nun einen prüfbaren Entwurf mit Datum, Zutaten, Zubereitung und Makros. Die Quelle bleibt recipe. Die Zutaten bleiben erhalten, ohne das Rezept als zusätzliches Lebensmittel mit 100 g anzulegen. Speichern bleibt eine eigene Aktion.
- Beide storeMeal-Methoden legten bisher bei jedem POST eine Zeile an. Web und Flutter schicken jetzt eine zufällige submission_id mit. Laravel speichert pro Konto und Kennung höchstens eine Mahlzeit. Eine exakte Wiederholung gibt den aktuellen Datensatz zurück, selbst nach Bearbeitung. Eine abweichende Nutzlast oder eine inzwischen gelöschte Mahlzeit führt zu 422 in der API. Eine neue Portion nach bestätigtem Erfolg bekommt eine neue Kennung. Schreibdaten für Mahlzeit und Wasser müssen ein gültiges Kalenderdatum im Format YYYY-MM-DD enthalten.

### Nachweise

- PHP 8.4.27 mit APP_ENV=testing und SQLite :memory:. `php vendor/bin/phpunit --bootstrap vendor/autoload.php tests/Feature/NutritionRecipeSubmissionTest.php tests/Feature/NutritionFeatureTest.php` bestand mit 9 Tests und 199 Assertions. PHP meldete veraltete session.sid-Einstellungen. Paris 31.12.2026 23:59 bis 01.01.2027 00:01, Web- und API-Wiederholung, Rückleitung zum 31.12., leerer Neujahrstag, 42,5 g Protein, Zutaten, Wasser 0, geänderte Kalorien plus zweite Portion, ungültiger 29.02., Konflikt, Löschung und zweites Konto.
- `node --test tests/Browser/nutrition-recipe.cjs` bestand in Chromium bei 1280 und 360 px. Originale Vue-Seite samt Inertia-useForm mit simuliertem Router, Layout und Übersetzung, ohne Anwendungs-CSS. Entwurf mit 500 ml Wasser, erneute Rezeptwahl, leerer Wasserwert, Enter und zusätzlicher Submit, gesperrtes Heute, Fehler und identischer zweiter Versand, danach Heute. Lokale Pakete über NODE_PATH und PLAYWRIGHT_BROWSERS_PATH=0.
- Flutter über lokalen SDK-Snapshot mit `test --no-pub --concurrency=1 test/nutrition_recipe_test.dart test/widget_test.dart --name "nutrition|water updates inline" --reporter expanded` bestand mit 4 Tests. Paketstand wie in Runde 1. Bei 390 × 844 Gestern gewählt, Haferbrei mit zwei Zutaten und 12,5 g Protein übernommen, Heute während verzögertem POST angetippt, simulierten HTTP-503-Fehler ausgelöst und erneut gespeichert. Beide Anfragen hatten identische Nutzlast und Kennung. Danach wurde zuerst Gestern neu geladen und anschließend Heute geöffnet. Die Summen wurden im Laravel-Test geprüft.
- `git diff --check` ohne Fehler. Keine externen Anbieter oder produktiven Daten.

### Integration und Grenzen

Die neue additive Migration `2026_12_14_030001_add_submission_to_nutrition_meals.php` muss vor Nutzung der neuen Schreiblogik vorhanden sein. Sie ergänzt zwei optionale Felder und den eindeutigen Index pro Konto. Kennung und SHA-256-Prüfsumme der ursprünglichen Nutzlast sind bei der Modellserialisierung verborgen und folgen der Aufbewahrung der Mahlzeit einschließlich Soft Delete. Nur die isolierte SQLite-Testdatenbank wurde migriert.

Der Schutz gilt für das Anlegen von Mahlzeiten mit derselben Kennung. Bei getrennten Entwürfen, nach Neustart ohne erhaltenen Auftrag, bei älteren Clients ohne Kennung und beim separaten Wasser-POST gibt es keine inhaltliche Dublettensuche. Die Oberflächen halten jeweils den letzten unbestätigten Mahlzeitenversand im Speicher. Ein echter gleichzeitiger Datenbankzugriff mit mehreren Prozessen, produktionsgleiche Datenbank, Offline-Queue nach App-Neustart und ein durchgehender Live-Gerätewechsel bleiben offen.

## Runde 15 – Ernährungstagebuch, Portionen und Privatheit

14.12.2026 · zentraler Windows-Arbeitsbaum · lokale Laravel-Instanz auf `127.0.0.1:44913` mit eigener SQLite-Datei unter `tmp/qa15-nutrition`, synthetischem Sportler und Trainer im selben Team. Die Instanz bindet `tests/Fixtures/browser_qa_nutrition.php` nach dem Sperren externer HTTP-Anfragen ein. Nur die Lebensmitteldaten und die Bildanalyse sind im Ernährungsablauf simuliert. Die Browser bedienen die Formulare der gebauten Vue-Seite und prüfen gespeicherte Werte zusätzlich über die lokale API.

### Befunde und Einzelbelege

| Fall | Nachweis am 14.12.2026 |
| --- | --- |
| T10-01 | Vorheriger Tag, Rückkehr, nächster Tag und erneute Rückkehr über die Datumsschalter. Der gewählte Tag zeigt 360 kcal und den Eintrag, beide Nachbartage 0 kcal und keinen Eintrag. Das Ziel bleibt gleich. PHP prüft zusätzlich die Pariser Zeitumstellung und den Jahreswechsel. |
| T10-02 | Vor der Korrektur blieben im Browser nach dem Wechsel von 50 auf 100 g fälschlich 180 kcal stehen. Das Mengenfeld berechnet jetzt aus der Ausgangsportion 360 kcal und 12 g Protein. Webanzeige, gespeicherte Menge und API-Summe stimmen überein. PHP prüft zusätzlich 100-g-Werte einer 500-g-Packung, 50 g pro Stück mit Calcium und 0,25 l als 250 ml. |
| T10-03 | Die Suche zeigt einen eigenen Leerzustand, meldet HTTP 503 und liefert beim erneuten Suchen zwei gleichnamige Haferprodukte mit verschiedenen Marken. Erst die Wahl von QA Korn befüllt das Formular. Der PHP-Test deckt die automatische Wiederholung ab. |
| T10-04 | Eingabe mit zu wenigen Ziffern trotz Trennzeichen abgewiesen. Bekannter Code liefert einen auswählbaren Treffer. Unbekannter Code und Antwort mit abweichender Produktnummer liefern 404, Ausfall und Verbindungsfehler 503. Nach erneutem Abruf kann der Nutzer das richtige Produkt übernehmen. Flutter prüft eine simulierte Kameraverweigerung, Rückkehr über die Schaltfläche für die Barcode-Nummer, ungültige, unbekannte und bekannte Nummer sowie die spätere Portionskorrektur. |
| T10-05 | Ein zweites synthetisches PNG hebt die Zustimmung für das erste Bild auf. Ohne neue Zustimmung bleibt die Analyse gesperrt. Mit Zustimmung erscheinen eine Schätzung von 420 kcal, 70 % Sicherheit und ein Prüfhinweis. Vor dem Speichern ist das Tagebuch leer. Erst der korrigierte Entwurf erzeugt einen Eintrag mit 390 kcal, Reis und der Quelle `photo_estimate`. Kohlenhydrate des vorherigen Haferentwurfs werden nicht übernommen. Die PHP-Tarifprüfung deckt Zustimmung und Ablehnung für 13 Tarifvarianten ab. |
| T10-06 | Bearbeitung von 100 auf 25 g ergibt 90 kcal und 3 g Protein. Nach Löschen sind Tageswerte und Eintragsliste leer. Der Flutter-Test prüft zudem, dass bei der Korrektur genau eine Zutat erhalten bleibt und Calcium von 100 auf 25 mg sinkt. |
| T10-07 | Im Web 2400 kcal, manuell 2700 ml und zwei Erinnerungen von 9 bis 18 Uhr eingestellt. Eintrag von 250 ml bleibt nach dem Neuladen erhalten. Am Folgetag bleiben Ziel und Zeiten bestehen, die Wasser- und Kalorienwerte sind null. PHP prüft die Erinnerungslogik einschließlich Zustimmung, Doppelversand, kürzlichem Trinken und erreichtem Ziel. |
| T10-08 | Der Trainer sieht in eigener Sitzung keinen fremden Eintrag. PATCH und DELETE auf dessen ID scheitern in Web und API jeweils mit 403. Die 360 kcal des Sportlers bleiben erhalten. Ein PHP-Test prüft zusätzlich einen zweiten Sportler desselben Teams mit fremder `user_id`, leeren Tageswerten und unveränderter privater Notiz des Eigentümers. |

### Testläufe und Grenzen

- Edge mit Playwright, 1440 × 900, 768 × 1024 mit Touch und 390 × 844 mit Touch. Je Breite ein verbundener Durchlauf mit acht Schritten. Lokaler Vite-Teilbuild über `node tmp/qa15-nutrition/build.mjs`, anschließend `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/live.config.cjs tests/Browser/nutrition-diary-live.spec.mjs`. Drei von drei bestanden. Im anschließenden gemeinsamen QA-Build liefen dieselben drei Prüfungen erneut erfolgreich. Die Spec funktioniert jetzt über den regulären Browser-QA-Einstieg. Nur Anfragen an den lokalen Ernährungsbereich mit `X-Airmius-QA-Nutrition: local` aktivieren die isolierten Testantworten. Die temporären Hilfsdateien werden für weitere Läufe nicht benötigt.
- Rezeptregression über `node --test tmp/qa15-nutrition/recipe.cjs` bestanden. Für diese lokale Kopie von `tests/Browser/nutrition-recipe.cjs` wurde nur der Browserkanal auf Edge gesetzt. Vue mit simuliertem Router bei 1280 und 360 px.
- PHP 8.4.27 mit `APP_ENV=testing`, SQLite `:memory:` und `vendor/bin/phpunit --do-not-cache-result --no-coverage` auf `NutritionFeatureTest.php`, `NutritionRecipeSubmissionTest.php`, `NutritionAiImageApiTest.php` und `WaterReminderTest.php` in `tests/Feature`. 20 Tests mit 321 Assertions bestanden. Zusätzlich `tests/Feature/TariffAccountAccessTest.php --filter test_meal_photo_entitlement_and_consent` mit lokalen HTTP-Antworten, 13 Tests mit 311 Assertions bestanden. PHP meldete veraltete session.sid-Einstellungen.
- Zentraler Flutter-Lauf mit `test/nutrition_barcode_test.dart` und `test/nutrition_recipe_test.dart` bestanden, zwei Tests. Der erste Lauf deckte einen nach dem Laden deaktivierten Erfassungsbutton in der App-Leiste auf. Nach der Zustandsaktualisierung lässt sich der Dialog sofort öffnen. Der Test verwendet 390 × 844, lokalen Transport und ein Plattformdouble für den Scanner.
- Die automatische Mengenumrechnung gilt für einzelne Produkte mit metrischer Bezugsmenge. Gemischte Mahlzeiten und Bildschätzungen haben keine verlässlich ableitbare Gesamtmenge. Es gab keinen echten Kameradialog, keine Bilderkennung oder Lebensmittelsuche bei externen Anbietern, keinen Push-Versand und keinen Live-Abgleich auf zwei Geräten. Der Browser prüft die manuelle Barcodeeingabe. Die simulierte Kameraverweigerung betrifft Flutter.
