# T37-07 · Mobile Lesbarkeit

15.12.2026 · Runde 30 · Lokaler Arbeitsstand, Windows, ausschließlich synthetische Konten.

Die Prüfmatrix vom 14.12.2026 nennt als Rest den vollständigen Webweg und die native Systemschrift. Der verbundene Webweg wurde mit 200 % Grundschrift auf drei Breiten nachgeholt. Die nachfolgenden Flutter-Prüfungen verwenden simulierte Textskalierung. Die Prüfung der Android-Systemschrift wird separat geführt.

## Beobachtungen und Korrekturen

- Bei 390 Pixeln und doppelter Grundschrift war der Inhalt der Vereinsübersicht 212 Pixel breiter als der verfügbare Bereich. Teamname, Kader, Rollen und Aktionen nutzen auf schmalen Karten jetzt mehrere Zeilen. Der Name einer Person erscheint vollständig.
- Die digitale Mitgliedskarte Süd beanspruchte 383 statt 340 Pixel. Neben dem Logo blieben dem Vereinsnamen nur 3 Pixel. Logo und Name stehen bei Platzmangel untereinander, die Karte wechselt abhängig von der eigenen Breite auf eine Spalte. Die Gegenprobe verlangt für den Namen mehr als 180 Pixel.
- Die breite Rechnungstabelle erforderte seitliches Suchen nach Betrag, Status und PDF-Aktion. Bei wenig Platz zeigt sie je Rechnung beschriftete Felder untereinander. Die Tabellenrollen und Spaltenüberschriften bleiben erhalten.
- Im Aufgabenformular konnten die Zuordnung und der Checklistenpunkt zu wenig Platz erhalten. Lange Optionen umbrechen und die Checkliste verteilt Eingabe und Aktionen bei Bedarf auf zwei Zeilen.
- Auf der Flutter-Mitgliedskarte war bei gleichen Namensanfängen das Ende der Auswahl abgeschnitten. Der deutsche Status erschien als `active`. Der ausgewählte Verein darf nun mehrzeilig sein, der Mitgliedsname erhält bei wenig Platz eine eigene Zeile. Status und Rolle nutzen vorhandene Übersetzungen. Im Aufgabeneditor entfallen die Zeilenbegrenzungen für die Auswahl langer Namen. Die Tests unterscheiden gleich beginnende Personen auch in der Checkliste.

## Ablauf im Web

Eine neue Sportlerin je Lauf gehört zwei synthetischen Vereinen und Teams mit langen, gleich beginnenden Namen an. Die Vereinsleitung hat ein separates Konto. Der Modus `seed-readability` legt diese Daten mit zwei offenen Rechnungen zusätzlich an. Die gemeinsame Test-Fixture ist auf CLI, die Umgebung `browser-qa` und den tatsächlichen SQLite-Pfad `tmp/browser-qa/airmius.sqlite` beschränkt. Im separaten Spiegel wurde der lokale Pfad an dessen eigene SQLite-Datei angepasst.

1. Über die Anmeldung `/teams` öffnen und die Grundschrift auf 200 % setzen. Beide Teams aufklappen, die eigene Identität prüfen und die Mitgliedskarte Süd über den Vereinslink öffnen.
2. Im selben Konto über `/settings?tab=billing` die Zahlungen öffnen. Verein, Nummer, Titel und Betrag prüfen. Süd mit 41,62 € und Nord mit 73,46 € getrennt auswählen. Beide PDFs herunterladen und Rechnungs-ID im Dateinamen sowie PDF-Kopf prüfen.
3. Über `/club-cockpit?club_id=…&panel=tasks` für Nord eine Aufgabe mit Beschreibung, zuständiger Person, Termin und Checklistenpunkt anlegen. Der Server antwortet mit HTTP 201. Über den Kalender das Detailfenster öffnen, Titel und Beschreibung prüfen und mit „Aufgabe bearbeiten“ ins Formular wechseln. Nach dem Speichern mit HTTP 200 bleibt der geänderte Titel auch nach Neuladen sichtbar.

Die Hauptbereiche werden über ihre URLs geöffnet. Innerhalb der Bereiche bedient der Test die regulären Links, Auswahlfelder und Schaltflächen. Der Kalender öffnet die Aufgabendetails als Dialog, bearbeitet wird im dreistufigen Formular. Der Test prüft die tatsächliche Breite ausgewählter Texte, Aktionen und Bereiche auf horizontalen Überlauf.

## Ausgeführte Prüfungen

- Edge, Deutsch, lokaler Vite-Teilbuild und Laravel auf `127.0.0.1:44913`, externe Browseranfragen und WebSockets gesperrt. `node tmp/qa15-nutrition/billing29build.mjs`, dann `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/readability30.config.cjs mobile-readability-live.spec.mjs` mit der Kopie von `tests/Browser/mobile-readability-live.spec.mjs`. **3/3 bestanden** bei 1440 × 900, 768 × 1024 und 390 × 844. Die HTML-Grundschrift betrug jeweils 32 Pixel. Die temporären Hilfsskripte gehören zum lokalen Spiegel. Im eingerichteten Standard-Browserprüfstand ist der Test über `node node_modules/@playwright/test/cli.js test tests/Browser/mobile-readability-live.spec.mjs` aufrufbar.
- PHP 8.4.27 mit `APP_ENV=testing`, eigenem Testschlüssel, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, leerer DB-URL und Mail im Speicher. `php vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/MemberBillingInvoiceAccessTest.php tests/Feature/ClubMemberCardTest.php tests/Feature/ClubTaskApiTest.php` ergab **40/40 Tests, 534 Assertions**. PHP meldete beim Start zwei veraltete session.sid-Einstellungen. PHP-Syntax der Fixture und JavaScript-Syntax der Spec waren fehlerfrei.
- Flutter in `mobile/airmius_mobile`. `flutter test --no-pub --concurrency=1 test/widget_test.dart test/member_invoices_test.dart test/club_task_editor_test.dart test/club_task_readability_test.dart test/member_card_readability_test.dart --plain-name T37-07` ergab **21/21**. Die acht neuen Fälle wechseln zwischen Nord und Süd und wählen bei Aufgaben und Checkliste die richtige Person aus. Die Aufgabensuche verwendet 300 Pixel simulierte Tastaturfläche. Geprüft wurden Deutsch, Englisch, Französisch und Arabisch einschließlich RTL.
- `flutter test --no-pub --concurrency=1 test/member_card_readability_test.dart test/club_task_readability_test.dart test/member_card_club_test.dart test/club_calendar_test.dart test/club_task_editor_test.dart test/member_invoices_test.dart` ergab **55/55**, teilweise identisch mit der gefilterten Auswahl. `flutter analyze --no-pub` für die beiden geänderten Screens und die zwei neuen Tests blieb ohne Befund.

Keine Echtzahlung, kein Versand, kein fremder Mandant und kein externer Dienst waren beteiligt. Browser-Systemzoom, native Bildschirmtastatur, Vorlesesoftware und weitere Browser-Engines sind durch diese Läufe nicht belegt.
