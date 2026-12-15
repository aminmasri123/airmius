# T35-15 · Android-Berechtigungen am 15.12.2026

## Prüfumgebung und Reichweite

Android 16 im virtuellen Gerät `Airmius_QA27`, 720 × 1600 Pixel bei 320 dpi, 360 × 800 logische Pixel, Schrift 100 Prozent. App auf Deutsch, Android auf Englisch. Dedizierter ADB-Dienst auf Port 5094, ausschließlich `emulator-5592`. Flugmodus an, WLAN aus, virtuelle Rückkamera, keine Webcam. Für Feed und Training lief die installierte QA-App 1.0.309 mit dem synthetischen Trainerkonto am bestehenden lokalen Spiegel. Dessen Start im Modus `serve` bestätigte auf `127.0.0.1:43211/up` den Header `X-Airmius-Browser-QA: isolated-sqlite` und HTTP 200. Der Emulator erreichte ihn über `adb reverse`. Kein Zurücksetzen der Datenbank.

## Aufgaben auf dem Gerät

| Prüfpfad | Beobachtung |
| --- | --- |
| Feed → Beitrag erstellen → Video / Dateien | Text eingeben, Android-Auswahl „Downloads“ mit Zurück abbrechen. Text blieb unverändert. Erneut öffnen und die lokale 19-Byte-Datei `QA34-test.txt` auswählen. Anzeige „Video / Dateien (1)“. |
| Feed → Beitrag erstellen → Bild | Auswahl mit Zurück abbrechen und mit erhaltenem Text erneut öffnen. Die Kopie des Projektlogos `QA34-logo.png` auswählen. Die App zeigte Dateiname und „Bild ausgewählt“. Danach die Textdatei ergänzen, das Bild und anschließend die Datei einzeln entfernen. Text blieb erhalten. Abbruch ohne Veröffentlichung. |
| Fotos und Dateien | Vor und nach der Bildauswahl blieb `READ_MEDIA_IMAGES` laut Android-Paketstatus abgeschaltet. Der Systemdialog gab gezielt die ausgewählten Inhalte frei. Für Dokumente gab es keinen allgemeinen Speicherzugriffsdialog. Abbruch im Dokumentwähler und Ablehnung einer Laufzeitberechtigung sind verschiedene Vorgänge. |
| Training → Freien Lauf starten | Standortdienst ausgeschaltet und Hinweis zum Hintergrundzugriff bestätigt. Die App erklärte den deaktivierten Dienst und öffnete die richtige Systemseite. Dort Dienst per Emulatorbefehl wieder eingeschaltet. Zurück in der App mit simuliertem GPS-Signal „GPS bereit“. |
| Standortzugriff zurückgesetzt → Freier Lauf | Erste Systemabfrage abgelehnt. „Standortzugriff wurde nicht erlaubt“ und „GPS erneut prüfen“. Zweite Abfrage abgelehnt. „App-Einstellungen öffnen“ führte zur richtigen Android-App. Über Permissions → Location → Allow only while using the app mit präziser Position freigegeben. Rückkehr zur App und erneutes Öffnen des Laufs zeigten jeweils „GPS bereit“. Kein Lauf gestartet oder übermittelt. |
| Verein & Team → Vereine & Teams → QA Verein A → Inventar & Ausleihe → QR-Symbol | Nach Rücksetzen der Kameraerlaubnis am QA-Paket den Systemdialog abgelehnt. Der Scanner erklärte den Zugriff und bot „Einstellungen öffnen“ und „Erneut versuchen“ an. Zurück zum Inventar, Scanner erneut geöffnet und „While using the app“ ausgewählt. Die virtuelle Kamera zeigte das Testbild mit Suchrahmen und „Kamera aktiv“. Kein Ausleihvorgang. Für signierte Codes und Widerruf gilt der [frühere Nachweis](device-android-handoff.md). |

## Ersteinrichtung und Regressionstests

In `lib/screens/permission_onboarding_screen.dart` blieb die Anzeige nach der Rückkehr aus den Systemeinstellungen veraltet. Ein zweiter Tipp während einer laufenden Anfrage konnte den nativen Dialog erneut anfordern. Im ersten Widget-Lauf erschienen ein statt zwei Freigabehinweisen und zwei statt einer Standortanfrage. Beide Fälle schlugen vor der Korrektur fehl. Die Seite fragt beim Wiederaufnehmen den aktuellen Zustand ab, ignoriert überholte Statusantworten, sperrt weitere Aktionen während einer laufenden Anfrage und erlaubt nach einer Ablehnung oder einem Plattformfehler weiterhin die freiwillige Fortsetzung. Die Sammelaktion überspringt erteilte, dauerhaft abgelehnte und systemseitig eingeschränkte Rechte.

Die folgenden Befehle wurden sinngleich über die lokal installierten Dart- und Flutter-SDK-Binaries unter `mobile/airmius_mobile` ausgeführt.

```text
dart analyze lib/screens/permission_onboarding_screen.dart test/permission_onboarding_screen_test.dart
flutter test --no-pub --concurrency=1 --reporter=expanded test/permission_onboarding_screen_test.dart test/club_inventory_qr_scanner_test.dart test/free_run_draft_store_test.dart test/airmius_preferences_store_io_test.dart
flutter test --no-pub --concurrency=1 --reporter=expanded test/widget_test.dart --plain-name "free run starts from a GPS-ready compact mobile layout"
```

Analyse ohne Befund. 12 von 12 Tests im ersten gemeinsamen Lauf nach der Korrektur, davon vier neue Widget-Tests mit simuliertem Permission-Channel. Beide GPS-Widgetfälle mit und ohne Strecke bestanden ebenfalls. Diese Tests enthalten keine echte Sensoraufnahme.

## Nachtest der Änderung mit Android-Systemdialogen

Die bestehende QA-Installation hatte die Ersteinrichtung schon abgeschlossen. In einer getrennten temporären Kopie unter `tmp/qa34-permissions/onboard` lief daher ein zweites Debug-Paket `com.airmius.app.qa34`. Die Startseite bestand aus dem per SHA-256 abgeglichenen aktuellen `PermissionOnboardingScreen` im deutschen `AirmiusScope` mit einem lokalen Abschlussbildschirm. Der Build lief mit `flutter pub get --offline` und Gradle 9.1.0 im Modus `--offline --max-workers=3 -Ptarget-platform=android-x64` mit eigenem Einstieg und `assembleDebug` in 2 Minuten und 37 Sekunden. Kein externer Dienst oder Konto war für diese Kontrollseite nötig. Der lokale Offline-Cache wählte für die temporäre Kopie ältere Testabhängigkeiten `process 5.0.5` und `webdriver 3.1.0`.

1. Kamera zweimal verweigert. Nach der ersten Ablehnung blieb „Zulassen“, nach der zweiten erschien „Einstellungen öffnen“.
2. Android → Permissions → Camera → Ask every time. Nach zweimaliger Ablehnung bot die Ersteinrichtung bei dieser Zwischenoption weiter „Einstellungen öffnen“ an. Sie zeigte keine Freigabe an. Das erneute Nachfragen aus der Zwischenoption wurde für den Scanner nicht getestet.
3. „Einstellungen öffnen“ erneut gewählt und „Allow only while using the app“ gesetzt. Direkt nach Android-Zurück stand auf der Kamerakarte „Zugelassen“.
4. Standort abgelehnt, Benachrichtigungen unangetastet gelassen. „Später / Weiter zur Anmeldung“ rief den lokalen Abschlussbildschirm auf. Android bestätigte Kamera erlaubt, Standort und Benachrichtigungen deaktiviert.

Für T35-15 sind die genannten Android-Pfade einschließlich erneuter Verwendung und gezielter Dateifreigabe belegt. Offen bleiben physische Geräte, iOS, abweichende Android-Versionen und Herstellerdialoge. Der zweite Build prüfte nur die geänderte Ersteinrichtung mit nativen Systemdialogen. Er war kein vollständiger App-Neubau für den Regressionstest aller Fachfunktionen. Es gab keinen Medienversand, keinen Außeneinsatz mit echter Position oder Karte und keine Hintergrundaufzeichnung.

Zum Abschluss waren die Rechte der bisherigen QA-App und der Standortdienst wieder im Ausgangszustand. Das zweite Paket wurde entfernt und Emulator, ADB-Testdienst sowie lokaler PHP-Spiegel beendet. Die zwei synthetischen Testdateien bleiben im Downloadordner des QA-Emulators für Wiederholungen.
