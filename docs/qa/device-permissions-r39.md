# T35-15 · Fotos, Kamera und Dateien in der App

Stand 15.12.2026, Runde 39, lokaler Arbeitsstand. Ergänzung zur [Geräteprüfung aus Runde 34](device-permissions-r34.md). Die damalige Prüfung der Kamera am QR-Scanner und in der Ersteinrichtung erfasst den separaten Fotoeditor im Inventar nicht.

## Umgebung und Grenzen

Android 16, isoliertes AVD `Airmius_QA27`, 720 × 1600 Pixel bei 320 dpi, logisch 360 × 800. Start mit `-read-only -no-snapshot -no-window -camera-back emulated -camera-front none`, Flugmodus, kein WLAN, eigener ADB-Server auf Port 5094 und ausschließlich `emulator-5592`. Das bestehende Testpaket blieb unverändert. Keine physische Kamera, echten Konten, Netzabrufe oder externen Dienste.

Für Vorher- und Nachherlauf diente die getrennte Debug-App `com.airmius.app.qa39` in `tmp/qa39device/app`. Die Offline-Buildkonfiguration aus Runde 34 mit lokal verfügbaren Testabhängigkeiten und das aktuelle Flutter-`lib` wurden kopiert. Ein temporärer Einstieg öffnete direkt den Artikel-Editor für Verein 39 oder den Feed. Der lokale Testtransport lieferte leere Listen und Einstellungen. Flutter-Widgets und Android-Systemauswahl liefen dabei mit den echten Plugins. Die temporären Einstiege, Paketkennung, Offline-Konfiguration und Testdaten gehören nicht zum Produktcode. Gebaut mit `flutter pub get --offline` und Gradle 9.1.0 aus dem vorhandenen Cache im Verzeichnis `android` mit `--offline --max-workers=3 -Ptarget-platform=android-x64 -Ptarget=lib/qa39.dart assembleDebug`. Installiert mit dem auf diesen Emulator beschränkten ADB-Kanal. Kein Speichern im Verein, Medienversand oder Veröffentlichen.

## Reproduktion und Behebung

- **Artikelbild.** „Gegenstand anlegen“ → „Bild hinzufügen oder ersetzen“ → „Foto aufnehmen“ → „Don’t allow“. Vorher meldete das Android-Prozessprotokoll `Unhandled Exception: PlatformException(camera_access_denied, ...)` in `_InventoryItemEditorScreenState._pickImage`. Die App zeigte keinen Hinweis. Der Fehler war auch im Widgettest reproduzierbar. Nachher erschien bei erneuter Ablehnung eine Erklärung mit Verweis auf die App-Einstellungen, Schließen und direkter Wahl der Galerie. Das Öffnen der Galerie setzt eine ausdrückliche Auswahl voraus.
- **Galerie.** Den Android-Fotowähler über die Alternative geöffnet, mit Zurück abgebrochen, Kamera erneut gewählt und über denselben Hinweis die Galerie wieder geöffnet. Das QA-Logo wurde als Vorschau mit „Bild entfernen“ übernommen. Android meldete dabei sowohl `CAMERA` als auch `READ_MEDIA_IMAGES` als verweigert. Beim Öffnen und Abbrechen einer Ersatzwahl blieb das alte Bild erhalten.
- **Feed.** Die simulierte Plattformausnahme der Dateiauswahl lief zuvor ebenfalls unbehandelt aus `_pickAttachments`. Beim Erstellen und Bearbeiten teilen sich Bild- und Dateiauswahl jetzt die Fehlerbehandlung. Eine Meldung bietet einen erneuten Versuch an. Bei Abbruch oder Fehler bleibt die bestehende Auswahl erhalten. Ein Ergebnis nach Schließen des Dialogs wird verworfen. Ein Dateipfad bleibt wie beim Upload als Alternative zu Bytes zulässig.

## Wechsel der Android-Berechtigungen

1. Android-App-Info von „Airmius QA39“ → Permissions → Photos and videos → „Allow limited access“. Über das Zahnrad ausschließlich das synthetische Logo gewählt. Der Android-Paketstatus bestätigte `READ_MEDIA_VISUAL_USER_SELECTED=true` und `READ_MEDIA_IMAGES=false`.
2. Unter Camera „Allow only while using the app“ gesetzt und mit Zurück in denselben Editor gewechselt. Die Logo-Vorschau blieb erhalten, `CAMERA=true`. Die Kamera geöffnet und abgebrochen, erneut geöffnet, synthetisches Emulatormotiv mit dem Auslöser aufgenommen und über „Done“ bestätigt. Die neue Aufnahme ersetzte die Logo-Vorschau. Der Editor wurde ohne Speichern verlassen.

3. Mit eingeschränktem Fotozugriff den Feed geöffnet, „Ersten Beitrag erstellen“ gewählt und `QA39` eingegeben. Die Android-Bildauswahl mit Zurück abgebrochen, erneut geöffnet und `QA34-logo.png` gewählt. Der Dialog zeigte den Text, den Dateinamen und „Bild ausgewählt“. Der Status blieb auf eingeschränkten Zugriff gesetzt. Den Beitrag ohne Veröffentlichung abgebrochen.

4. Fotozugriff über „Don’t allow“ und anschließend Kamera widerrufen. Den Feed wieder geöffnet, einen neuen Beitrag mit `QA39` begonnen, „Video / Dateien“ mit Zurück abgebrochen, erneut geöffnet und `QA34-test.txt` (19 Byte) ausgewählt. Text und „Video / Dateien (1)“ wurden angezeigt. Android meldete `CAMERA=false`, `READ_MEDIA_IMAGES=false` und `READ_MEDIA_VISUAL_USER_SELECTED=false`.

5. Unter demselben Berechtigungsstand erneut „Bild“ geöffnet und das Logo hinzugefügt. Beide Auswahlen und der Text waren gemeinsam sichtbar. Nach getrenntem Entfernen von Datei und Bild blieb der Text erhalten. Den Beitrag abgebrochen. Der Android-Dokumentwähler gibt einzelne Dateien frei. Er bietet keinen pauschalen Schalter zum Verweigern des Zugriffs auf alle Dokumente. Der Abbruch und der simulierte Lesefehler sind getrennte Nachweise.
6. Im Inventar „Foto aufnehmen“ erneut geöffnet. Android fragte wieder nach dem Kamerazugriff. Nach „Don’t allow“ erschien abermals die Galerie-Alternative. Im aktuellen App-Prozess gab es keine ungefangene Flutter-Ausnahme. Kamera, vollständiger und eingeschränkter Fotozugriff waren abschließend deaktiviert. Der schreibgeschützte Emulatorlauf und der dedizierte ADB-Dienst wurden beendet.

## Gezielte Flutter-Prüfungen

Im Verzeichnis `mobile/airmius_mobile` mit `TEST_TOKEN=qa39device` und dem bereits vorhandenen SDK ausgeführt.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/media_picker_recovery_test.dart test/permission_onboarding_screen_test.dart test/club_inventory_isolation_test.dart test/inventory_checkout_dialog_test.dart
dart analyze lib/widgets/media_picker_error.dart lib/screens/feed_community_social_suite_screen.dart lib/screens/club_asset_inventory_checkout_suite_screen.dart test/media_picker_recovery_test.dart
```

Der Vorherlauf der beiden neuen Fehlerfälle war rot. Im Nachlauf bestanden alle 15 Tests, die Analyse der vier Dateien blieb ohne Befund. Sieben neue Widgetfälle decken die Ablehnung, die Galerie und den erneuten Kameraversuch, die Wiederholung der Dateiauswahl mit erhaltenem Text, den verspäteten Rücklauf in einen geschlossenen Beitragsdialog sowie die Bearbeitung bei 768 und 1440 logischen Pixeln ab. Drei davon prüfen die neue Kamerameldung bei 160 % Schrift und 360 Pixeln in Englisch, Französisch und Arabisch einschließlich RTL. Deutsch lief bei 360 Pixeln im Test und am Emulator. Die bestehenden acht Fälle betreffen Ersteinrichtung, Vereinsisolierung und Ausleihdialog.

## Prüfgrenze

Für T35-15 liegen damit zusätzliche Android-Nachweise vor. Standort und QR-Scanner wurden in Runde 34 am Emulator separat geprüft. In Runde 39 lief die Ersteinrichtung einschließlich Standort als Widgetregression. Die neue Geräteprüfung bestätigt die Fotoauswahl mit eingeschränktem und entzogenem Zugriff. „Always allow all“ wurde nicht benötigt und blieb aus. Der technische Ausfall eines Dateianbieters wurde im Widget simuliert. Auf dem Emulator lief der echte Android-Dokumentwähler. Offen bleiben physische Geräte, andere Android-Versionen und Herstellerdialoge, iOS und ein vollständiger Durchlauf der veröffentlichten App. Eine allgemeine Gerätefreigabe lässt sich daraus nicht ableiten.
