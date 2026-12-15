# T06-05, T06-10 und T06-11 · Android-Systemmitteilungen

15.12.2026 · Runde 40 · lokaler Arbeitsstand. Ergänzung zur [App-Prüfung mit zwei API-Sitzungen in Runde 36](notifications-app-r36.md).

## Aufbau und Prüfumfang

Android 16 im isolierten, schreibgeschützten AVD `Airmius_QA27`, 720 × 1600 Pixel, 320 dpi. Flugmodus aktiv, WLAN aus, eingeschränkte Netzverbindung. ADB-Server auf Port 5094 ausschließlich für `emulator-5592`. Das Gerät startete ohne Snapshot. Auf dem Gerät lief ausschließlich für die Prüfung ein separates Debugpaket `com.airmius.app.qa40` mit eigenem Speicher. Vorhandene Installationen, echte Konten, Provider und Produktion blieben unberührt.

Die normalen App-Einstiege liegen in `lib/main.dart`, `lib/airmius_app.dart` und `lib/core/airmius_push_inbox.dart`. Im Produkt liefert Firebase `onMessage` im Android-Vordergrund, `onMessageOpenedApp` beim Öffnen und `getInitialMessage` beim Start. Auch der normale Benachrichtigungseinstieg prüft die Meldungs-ID anhand der Sitzung, bevor ein Ziel geöffnet wird.

Der temporäre Spiegel `tmp/qa40device/app` enthielt eine Kopie des Flutter-Codes und der Android-Integration. Die Offline-Buildkonfiguration stammte aus Runde 34. Ein Einstieg nur in der Kopie verwendete die bestehende `AirmiusApp`, einen lokalen Speicher, einen simulierten API-Transport mit zwei synthetischen Konten und `AirmiusPushEvents`. Ein temporärer Android-Empfänger veröffentlichte neutrale Systemmitteilungen über `NotificationManager`. Der Tastendruck aus der Benachrichtigungsleiste öffnete die Aktivität über einen echten `PendingIntent`. Erst die Übergabe an die App erfolgte im Test über lokale Ereignisse anstelle von Firebase. Der Testtransport ordnete die IDs 15 und 16 Konto 1 und ID 17 Konto 2 zu. Die Anmeldung nutzte im Testpaket synthetische Tokens über den App-Anmeldeweg. Nach einem Prozessneustart wurde Konto 1 neu im Arbeitsspeicher vorbereitet. Ein echter persistenter Anmeldespeicher war nicht Bestandteil dieser Probe.

Der Testempfänger, die Steuerung der synthetischen Sitzungen, der Transport und die Brücke für simulierte Ereignisse sind auf das temporäre Paket begrenzt. Im Produkt wurde kein Testzugang ergänzt. Der neue native Kanal `com.airmius.app/push_notifications` unterstützt ausschließlich das Entfernen entsprechender zugestellter Benachrichtigungen. Er liest keine Inhalte an Flutter aus und fordert keine Rechte an.

## Beobachtungen auf dem Emulator

| Fall | Ablauf und Ergebnis |
| --- | --- |
| T06-05 · Vordergrund | Die gleiche synthetische Meldung 15 zweimal an die App übergeben. Ein Abruf, ein neutrales Banner „Neue Benachrichtigung“. „Öffnen“ zweimal unmittelbar hintereinander angetippt. Genau eine Lesebestätigung, ein Detail mit „Lokaler Pruefinhalt 15“ und „Gelesen“, einmal Android-Zurück zum Feed von Konto 1. |
| T06-05 · Hintergrund | Android-Home, lokale Systemmitteilung 17, Benachrichtigungsfeld geöffnet und die Einzelmeldung angetippt. Konto 2 sah das korrekte Detail mit ID 17 und „Gelesen“. Ein POST für die Lesebestätigung, danach Leseabrufe. Android-Zurück führte zum Feed von Konto 2. |
| T06-05 · Prozess beendet | Android-Home, lokale Systemmitteilung 16, nur den Hintergrundprozess des Testpakets mit `am kill --user 0 com.airmius.app.qa40` beendet. `pidof` zeigte vor dem Tippen keinen Prozess, `cmd notification list` den Eintrag. Tippen startete den Prozess neu. Öffnungs- und Startmeldung mit derselben ID liefen beim Start ein. Genau eine Lesebestätigung, korrektes Detail mit ID 16, „Gelesen“ und Rückweg zum Feed von Konto 1. |
| T06-10 · Betriebssystemrecht | Bei deaktiviertem `POST_NOTIFICATIONS` erschien keine Systemmeldung. Über die Android-Einstellungen nur die Benachrichtigungen für das Testpaket erlaubt. Danach war die lokale Mitteilung sichtbar. |
| T06-10 · Falsches Konto | Auf Konto 2 eine verspätete Mitteilung von Konto 1 als Einzelmeldung im Benachrichtigungsfeld angetippt. Der Testtransport wies ID 15 mit 404 zurück. Konto 2 blieb auf dem Feed, ohne Ziel und ohne Text der fremden Nachricht. |
| T06-10 · Sitzung abgelaufen | Der Testtransport meldete der App beim Wiederaufnehmen die abgelaufene Sitzung. Beim Tippen auf ID 16 war die Sitzung bereits abgelaufen. Die Anmeldung öffnete sich ohne Fachziel. Auch der alternative Ablauf mit HTTP 401 unmittelbar bei der Lesebestätigung ist im Widgettest abgedeckt. |
| T06-11 · Wiederholung | Zwei Zustellungen mit dem Android-Tag `airmius-15` und derselben System-ID ergaben genau einen fachlichen Systemeintrag. Der Kontrollhinweis mit anderem Tag blieb getrennt. Auch der doppelte Startimpuls und das Doppeltippen im Vordergrund führten je nur zu einem lesenden Zustandswechsel. Die periodischen Leseabrufe der Detailseite sind keine erneuten Lesebestätigungen. |

Als direkten Zielvergleich habe ich im letzten Paket dieselbe Meldungs-ID 15 für Konto 1 im Vordergrund mit Doppeltippen, im Hintergrund und nach bestätigtem Prozessende geöffnet. Zwischen Vordergrund und Hintergrund wurde die Anmeldung gewechselt und Konto 1 erneut angemeldet. In allen drei Fällen zeigte Android „Testhinweis 15“, „Lokaler Pruefinhalt 15“ und „Gelesen“. Pro Versuch erfolgte genau ein POST. Einmal Zurück führte jeweils zum Feed von Konto 1. Die Zustandswechsel wurden damit in separaten Sitzungen geprüft.

## Bestätigter Fehler und Korrektur

Vor der Änderung setzte Flutter beim Wechsel seine Routen und Banner zurück. Im Android-Benachrichtigungsfeld blieb die zuvor zugestellte Testmitteilung von Konto 1 sowohl nach erfolgreichem Wechsel zu Konto 2 als auch nach Abmelden sichtbar. Den Fehler zeigten der sichtbare Systemeintrag und `cmd notification list`.

Die App entfernt jetzt zugestellte Airmius-Mitteilungen bei Abmeldung, Sitzungsablauf, bestätigtem Kontowechsel sowie beim Wiederaufnehmen als Gast. Ein normales Aktualisieren des Profils lässt die Zustellungen bestehen. Android berücksichtigt nur Tags im aktuellen Serverformat `airmius-{positive Meldungs-ID}`. Der Test mit einem weiteren Eintrag `qa-control` bestätigte nach dem Wechsel, dass nur der fachliche Eintrag verschwand. Die iOS-Integration registriert beim Flutter-Engine-Start den nativen Kanal und beschränkt die Entfernung auf zugestellte Push-Mitteilungen mit positiver `notification_id`. Für iOS liegt hier nur die Codeänderung vor.

Eine zusätzliche Gegenprobe bestätigte, dass eine während der bereits geöffneten Gastansicht verspätet eintreffende Mitteilung eine anschließende Anmeldung überstehen konnte. Daher bereinigt die App auch beim nächsten erfolgreichen Anmelden aus dem Gast- oder Ablaufzustand die zugestellten Einträge. Ein normaler Kaltstart mit gültiger Sitzung löst dies nicht aus. Im letzten Android-Nachlauf zeigte die Systemliste zunächst ID 15, nach Abmeldung keinen Eintrag, in der Gastansicht die verzögerte ID 16 und nach Anmeldung von Konto 2 erneut keinen Eintrag.

## Nachlauf

Im Verzeichnis `mobile/airmius_mobile` mit dem bereits vorhandenen SDK und `TEST_TOKEN=qa40device` ausgeführt.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/push_inbox_lifecycle_test.dart test/notification_sessions_test.dart test/notification_push_transition_test.dart test/notification_account_test.dart test/notification_targets_test.dart
dart analyze lib/airmius_app.dart lib/core/airmius_push_notifications.dart test/push_inbox_lifecycle_test.dart
```

Die drei neuen Widgetfälle schlugen vor der Korrektur gezielt wegen der fehlenden Benachrichtigungsbereinigung fehl. Der zusätzliche Prüfschritt zur verspäteten Mitteilung zwischen Abmeldung und erneuter Anmeldung war zunächst ebenfalls rot. Abschließend 25/25 Tests bestanden, Analyse der drei Dart-Dateien ohne Befund. Das isolierte Debugpaket wurde mit `flutter pub get --offline` und dem lokalen Gradle 9.1.0 im kopierten Android-Verzeichnis mit `--offline --max-workers=3 -Ptarget-platform=android-x64 -Ptarget=lib/qa40.dart assembleDebug` gebaut. Der eingeschränkte Testempfänger war nur in dieser Kopie enthalten.

Zum Abschluss war kein Eintrag des QA-Pakets mehr im Benachrichtigungsfeld. Der schreibgeschützte Emulatorlauf und der dedizierte ADB-Server wurden beendet.

## Prüfgrenzen

T06-05, T06-10 und T06-11 sind für die beschriebenen lokalen App- und Android-Wege zusätzlich belegt. Es gab keine externe Pushzustellung, keinen FCM- oder APNs-Ende-zu-Ende-Test, kein physisches Zweitgerät und keinen iOS-Build. Der bereits dokumentierte Test zweier unabhängiger Flutter-Sitzungen gegen Laravel aus Runde 36 bleibt der Nachweis für das Lesen am zweiten Client. Hier war der API-Transport simuliert. Historische Android-Mitteilungen mit anderem oder fehlendem Tag sind durch die gezielte Bereinigung nicht erfasst. Eine bereits beim Provider befindliche Nachricht kann noch eintreffen, wenn kein Flutter-Prozess läuft. App-seitiges Aufräumen allein kann die vorherige Sichtbarkeit solcher Systemmeldungen nicht verhindern.
