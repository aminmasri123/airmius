# T02-04 · Sprache, Systemdesign und Zahlen

**15.12.2026 · Runde 30** · Die [Prüfmatrix](airmius-web-pruefmatrix.csv) und [Modul 17](module-17.md) nennen nach Runde 6 noch das automatische Design, Kontraste und Zahlenformate. Die Prüfung umfasst die Einstellungen und eine persönliche Vereinsrechnung. Die Android-Prüfung am Gerät wird getrennt erfasst.

## Web und API

Der erste Edge-Lauf zeigte in den Einstellungen neun feste Designs ohne Systemoption. Auch die beiden Laravel-Validatoren ließen `system` nicht zu. Die neue Auswahl folgt der Gerätepräferenz für Hell (Air) oder Dunkel (Dark). Das Konto und der lokale Webspeicher behalten `system`. Der Wechsel des Geräts löst dabei keinen weiteren Speichervorgang aus. Bei festem Design wird der Listener entfernt. Die vier vorhandenen Sprachdateien enthalten Name und Beschreibung.

Eine Gegenprobe nach dem Entfernen der Test-Cookies zeigte auf der öffentlichen Startseite die wirkungslose Klasse `theme-system`. Die Seite überschrieb die bereits berechneten Farben. Nach Entfernen dieser zweiten Steuerung fehlten im Build die hellen Paletten, weil Tailwind deren Klassen bisher nur anhand dieses alten Codes erkannte. Die zehn vorhandenen Paletten bleiben jetzt ausdrücklich im Build. Der Test kontrolliert zusätzlich zur Klasse die tatsächlich berechnete Hintergrundfarbe.

- Edge mit Laravel und isolierter SQLite auf 127.0.0.1:44917, synthetische Konten aus `seed-search`. Der Test sperrt fremde Ziele und WebSockets. Die einzige Änderung der Fixture setzt auf der neu erzeugten Rechnung den Betrag auf 1234,56 EUR.
- Bei 1440 × 900, 768 × 1024 und 390 × 844 von Deutsch zu Englisch wechseln. Air, Dark und System wählen, Gerätepräferenz im offenen Tab wechseln, Seite neu laden und zurück auf festes Air wechseln. Erneut auf System umstellen. Die Prüfung umfasst die Persistenz und den Wechsel über Französisch und Arabisch zurück zu Deutsch, einschließlich Schreibrichtung, Rechnungsbetrag und Gaststartseite.
- **Edge 3/3 bestanden**, ohne Wiederholungen oder ausgelassene Fälle im letzten Lauf. Die aus den berechneten CSS-Farben bestimmten Kontrastverhältnisse für Name, Beschreibung und Aktiv-Markierung waren auf allen Breiten hell 15,82 / 5,22 / 13,35 und dunkel 17,75 / 9,27 / 16,62. Der Test fordert mindestens 4,5 zu 1 für diese Texte.
- Laravel mit SQLite im Arbeitsspeicher, eigenem Testschlüssel, Array-Mailer und `TEST_TOKEN=qa30design`. **8/8 Tests mit 65 Assertions bestanden**. Der Webwechsel auf Englisch und System wurde über die API gelesen. Der API-Wechsel Air → System blieb erhalten, ungültige Werte wurden über beide Wege abgelehnt. Die private Sichtbarkeit und ein anderes Konto mit Französisch und Arena blieben unverändert.

## Flutter

**19/19 Flutter-Tests bestanden**, davon drei neue Fälle zu T02-04, zehn Rechnungsprüfungen und sechs Präferenztests. Die kleinste errechnete Kontrastrate für die geprüften Auswahlfelder betrug nach der Korrektur **9,71 zu 1**. Die Analyse und die Formatprüfung der drei geänderten Dart-Dateien blieben ohne Befund.

Die reale App-Wurzel wurde mit synthetischem API-Transport und wiederverwendetem Präferenzspeicher neu aufgebaut. Der Test öffnet die Einstellungsseiten direkt im App-Navigator, bedient die Sprache und die Auswahlfelder und ändert die vom Testsystem gemeldete Helligkeit. Hell und Dunkel bleiben fest. System folgt vor und nach dem Neuaufbau dem Gerät. Englisch und die Palette „Hoher Kontrast“ bleiben ausgewählt. Die Darstellung ist in Flutter eine lokale Gerätepräferenz. Der API-Test belegt die gespeicherte Webauswahl, keine Synchronisierung der App-Palette.

Das aktive Feld „Hell“ erreichte auf der Standardpalette im Vorlauf nur **2,07 zu 1**. Die Auswahlfelder verwenden jetzt die lesbare Textfarbe der jeweiligen Palette. Die Akzentfarbe markiert weiterhin die Auswahl. Geprüft wurden Modus, Palette, Schriftgröße und Sprachwahl für alle sieben Paletten in beiden Helligkeiten. Die Berechnung verwendet die im Widget gesetzten Textfarben und die mit der Kartenfarbe verrechneten Hintergründe.

Die Mitgliederrechnung wird in Liste und Detail über denselben Zahlenformatierer angezeigt. Die generische arabische Einstellung von Dart `intl` verwendete lateinische Ziffern. Für den Zahlenteil nutzt die App nun die arabischen Ziffern und Trennzeichen des in `intl` verfügbaren Formats `ar_EG`. Währung und Betragswert bleiben unverändert. Geprüft wurden 1.234,56 auf Deutsch, 1,234.56 auf Englisch, 1 234,56 auf Französisch und ١٬٢٣٤٫٥٦ auf Arabisch. Die Detailansicht übersetzt bekannte Statuskennungen auch bei einem deutschen Servertext. Bei einer offenen Rechnung wird eine Teilzahlung berücksichtigt, eine Überfälligkeit bleibt sichtbar. Ein unbekannter Status behält seine Serverbezeichnung.

## Wiederholung und Grenzen

Im vorbereiteten lokalen Testspiegel mit PHP 8.4 im Pfad wurden folgende Befehle verwendet. Für PHP galten zusätzlich `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, ein einmaliger `APP_KEY`, isolierte Array-Treiber und die synchrone Queue. Die Dart-Befehle laufen unter `mobile/airmius_mobile` mit dem lokalen SDK.

```text
node tmp/qa15-family/navigation-build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-family/live.config.cjs tests/Browser/language-design-live.spec.mjs --workers=1 --reporter=json
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped tests/Feature/SystemDesignSettingsTest.php tests/Feature/SettingsIsolationTest.php
flutter test --no-pub --concurrency=1 --reporter expanded test/language_design_test.dart test/member_invoices_test.dart test/preferences_test.dart
dart analyze test/language_design_test.dart lib/screens/billing_detail_screen.dart lib/widgets/airmius_widgets.dart
```

Der Browserlauf prüft reale Formulare und die Rechnungsanzeige nach dem Sprachwechsel. Der App-Test verwendet nachgebildete API-Antworten und einen Speicher im Arbeitsspeicher. Er deckt keinen echten Prozessstart, keine systemweiten Farbfilter, keine Hardwaremessung und keine vollständige Prüfung aller Beschriftungen, Zahlentypen, Währungen oder Ansichten ab. Kein realer Versand, Zahlungsvorgang oder externer Dienst.
