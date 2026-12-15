# T35-15 · Kamera, Belege und Anhänge

15.12.2026 · Runde 44 · lokaler Arbeitsstand. Ergänzung zur [Foto- und Dateiauswahl im Inventar und im Feed](device-permissions-r39.md) und zum [Standortwechsel](location-device-r41.md).

## Aufbau

Android 16, schreibgeschütztes AVD `Airmius_QA27`, 720 × 1600 Pixel bei 320 dpi. Der dedizierte ADB-Server auf Port 5094 sprach ausschließlich `emulator-5592` an. Beide Kameras sind im QA-Profil emuliert. Flugmodus und ausgeschaltetes WLAN wurden vor den App-Prüfungen geprüft. Zwei Startversuche endeten bereits beim Booten. Der erfolgreiche Kaltstart erfolgte ohne Snapshot und Fenster mit `swiftshader_indirect`. Die Debug-App lief mit Software-Rendering.

Die getrennte Kopie unter `tmp/qa44media/app` nutzte die Produktseiten, die normalen Android-Plugins und einen temporären Einstieg für die Test-App `com.airmius.app.qa44`. Der API-Testtransport lieferte einen synthetischen Verein mit Verwaltungsrechten, einen Chat und einen Ernährungstag. Diese Probe verwendet weder echte Anmeldedaten noch eine produktive Datenbank. Das Testlogo `QA44.png` stammt aus den vorhandenen App-Assets. `QA44.txt` enthält ausschließlich Testtext. Es wurden weder Buchungen noch Nachrichten versendet, kein Bild zur Analyse übertragen und keine externen Dienste genutzt.

Die lokalen Android- und Windows-PDF-Bibliotheken stammen aus dem R43-Cache. Der erste Windows-Teststart mit fehlender DLL wurde vom blockierenden lokalen Proxy abgewiesen. Für die Flutter-Testverbindung war zusätzlich die lokale Loopback-Ausnahme nötig. Der Android-Befehl lautete im kopierten Android-Verzeichnis `gradle --offline --no-daemon --max-workers=2 '-Ptarget=lib/qa44.dart' '-Ptarget-platform=android-x64' :app:assembleDebug`.

## Bestätigte Befunde und Korrekturen

- **Kassenbuch.** Vorher im Emulator Beiträge & Zahlungen → Ausgabe buchen → Fotografieren → „Don’t allow“. Android meldete `CAMERA=false` und das Prozessprotokoll `Unhandled Exception: PlatformException(camera_access_denied, ...)` aus `_pickFinanceReceipt`. Der Fehler erschien auch im Widgettest. Eine nach dem Schließen des Editors zurückgekehrte Dateiauswahl löste im zweiten Widgettest `setState() called after dispose()` aus. Die Auswahl prüft nun den offenen Editor, die Sitzung und den Verein. Ein Kamerafehler erklärt die Alternative, die erst nach ausdrücklicher Auswahl startet. „Datei wählen“ ist vom späteren „Hochladen“ getrennt. Bestehende, übersetzte Texte ersetzen die festen deutschen Beschriftungen. Während der Auswahl sind konkurrierende Aktionen gesperrt. Abbruch lässt die vorige Auswahl und die Formulardaten bestehen.
- **Chat.** Die simulierte Plattformausnahme eines Dateianbieters lief vor der Änderung ungefangen aus dem Auswahlaufruf. Der neue Dialog bietet Schließen oder einen erneuten Versuch an. Nach vier bereits gewählten Dateien wurden aus zwei weiteren zuvor stillschweigend nur fünf Anhänge insgesamt. Jetzt weist die App in allen vier Sprachen auf die vorhandene Obergrenze hin. Bei fünf Anhängen öffnet sie keine weitere Auswahl. Die Größenmeldung bleibt getrennt. Fehlender Zugriff auf einen Chat verhindert die Übernahme eines nachgereichten Ergebnisses.
- **Mahlzeitenfoto.** Vorher führte eine verweigerte Kamera lediglich zum allgemeinen Hinweis, dass die Kamera nicht geöffnet werden konnte. Im Widgettest bei 360 logischen Pixeln lief zudem die Auswahl der Mahlzeitenart in der Einwilligung um 5,6 Pixel über. Das Feld passt nun in die verfügbare Breite, das Auswahlblatt ist scrollbar und die Kamera bietet bei Ablehnung eine ausdrücklich zu wählende Alternative. Der Weg beginnt weiterhin mit der einmaligen Einwilligung. Die Dateiauswahl darf abgebrochen werden.
- **Gemeinsame Grenze.** Der Helfer in `lib/widgets/media_picker_error.dart` unterscheidet Abbruch, abgelehnte und nicht verfügbare Kamera sowie Dateifehler. Er verwirft nach Schließen, Sitzungs- oder Routenwechsel zurückgekehrte Ergebnisse. Es kamen keine neuen Geräteberechtigungen hinzu.

## Tatsächlicher Android-Nachlauf

1. Das korrigierte Debugpaket wurde mit der gleichen Paket-ID auf dem isolierten AVD aktualisiert. Der zweite Kameraversuch über „Foto aufnehmen“ und „Don’t allow“ zeigte den deutschen Hinweis zum Kamerazugriff mit den Aktionen „Schließen“ und „Datei wählen“. Erst die zweite Aktion öffnete den Android-Dokumentwähler.
2. Der Abbruch mit Zurück führte in den Belegeditor. Ein erneuter Versuch mit „Datei wählen“ übernahm `QA44.png` als Zahlungsbeleg. Das Paket hatte laut `dumpsys package` weder Kamera- noch allgemeine oder eingeschränkte Fotorechte. Die Systemauswahl gewährte den einzelnen Dateizugriff. „Hochladen“ wurde erst nach der Auswahl sichtbar.
3. Über Android-App-Info → Permissions → Camera → „Allow only while using the app“ wurde der Zugriff für das Testpaket erlaubt. Android bestätigte `CAMERA=true` bei weiterhin deaktiviertem Fotozugriff. Nach Rückkehr und Abbruch der Kamera blieb `QA44.png` unverändert. Eine erneute Aufnahme des Emulatormotivs mit Auslöser und „Done“ ersetzte die PNG-Datei durch eine JPG-Datei. Der lange Kameradateiname wurde vollständig umgebrochen. Der Editor wurde ohne Speichern geschlossen.

4. Im Chat über die Büroklammer den Android-Dokumentwähler geöffnet. `QA44.txt` erschien nach der Auswahl als entfernbarer Anhang. Bei nochmaligem Öffnen und Abbruch über Zurück blieb der Anhang erhalten. Die Screenshots vor und nach dem Abbruch waren identisch. Der Transport erhielt keinen Nachrichtenversand. Im Nachlauf zeigte das Protokoll des App-Prozesses keine ungefangene Ausnahme. Emulator und dedizierter ADB-Server wurden beendet.

## Widgettests

Mit lokalem Flutter-SDK, `TEST_TOKEN=qa44media` und getrenntem Spiegel. Alle fünf neuen Tests reproduzierten vor den Korrekturen die jeweiligen Fehler. Beim Testaufbau waren die noch uninitialisierte FilePicker-Plattform und der auf Windows pfadbasierte Dateiname des synthetischen Kamerabilds zu berücksichtigen. Der erste Nachlauf deckte zudem ein nicht zur Ruhe kommendes Ladezeichen bei geöffneter Fehlermeldung im Chat auf. Die Sperre gegen parallele Auswahl ist nun von der Ladeanzeige beim tatsächlichen Senden getrennt.

`flutter test --no-pub --concurrency=1 --reporter=expanded test/media_device_recovery_test.dart` bestand mit 5/5 ohne Warnung über verfehlte Berührungen. Die Tests decken die Ablehnung der Belegkamera, explizite Alternative, erhaltenen Beleg bei Abbruch, erneute Kameraauswahl, verspätete Dateirückkehr nach Verlassen, Anbieterfehler mit erhaltenem Chattext und Anhang, die Fünfergrenze über mehrere Vorgänge und den Abbruch nach Kameraablehnung bei der Mahlzeit ab. Die Breiten betragen 360 und 768 logische Pixel.

Drei weitere getrennte Läufe dieser Suite bestanden jeweils mit 5/5, einschließlich des zuvor von der Ladeanzeige blockierten Chatfalls. Die Wiederholungen zählen nicht als zusätzliche Fälle.

`flutter test --no-pub --concurrency=1 --reporter=expanded test/media_picker_recovery_test.dart test/permission_onboarding_screen_test.dart test/club_payment_ledger_test.dart test/chat_send_recovery_test.dart test/nutrition_barcode_test.dart` bestand mit 30/30. Zusammen wurden 35 unterschiedliche Tests geprüft. `dart analyze` der Testdatei, des gemeinsamen Helfers, der drei Screens und von `airmius_l10n.dart` brachte keine Beanstandungen.

## Grenzen

T35-15 bleibt insgesamt teilbelegt. Die Kameraverweigerung, spätere Freigabe und Aufnahme sowie die Auswahl einer PNG- und einer Textdatei liefen auf dem Android-Emulator. Der Dokumentwähler vergibt einen Einzelzugriff. Er bietet keinen allgemeinen Schalter zum Ablehnen aller Dateien. Der technische Ausfall eines Dateianbieters, die verspätete Rückkehr und die Mahlzeiten-Einwilligung liefen im Widgettest. Die älteren Prüfungen zu eingeschränktem Fotozugriff, Kamerawiderruf und Standort wurden hier nicht wiederholt. Physische Geräte, weitere Android-Versionen, iOS und ein signierter Produktiv-Build blieben ungeprüft.
