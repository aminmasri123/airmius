# Android-Systemmeldungen bei Kaltstart und zweiter Sitzung

15.12.2026 · Runde 45 · T06-05, T06-10, T06-11 · Ergänzt [R40](push-device-r40.md) und [R43](push-switch-r43.md).

## Bestätigter Fehler und Korrektur

Ein zweiter Client markierte die zuvor per Systemmeldung geöffnete Nachricht 16 wieder als ungelesen. Im bereits laufenden Android-Prozess blieb beim erneuten Tipp auf die erneut zugestellte Systemmeldung der Feed sichtbar. Es gab keinen weiteren Abruf, der zweite Client zeigte weiterhin eine ungelesene Nachricht. Der neue Widget-Test erwartete zwei Lesebestätigungen für die zwei getrennten Lesevorgänge und erhielt vor der Änderung nur eine.

`AirmiusPushInbox` hatte die ID nach dem ersten Tipp in seiner begrenzten Liste der bereits verarbeiteten Ereignisse gesperrt. Nun prüft ein späterer ausdrücklicher Tipp nach bestätigtem Lesen den aktuellen Status dieser ID beim Server. Nur wenn dieselbe Meldung wieder ungelesen ist und weiterhin die gleiche Sitzung gilt, wird sie erneut gelesen und geöffnet. Gleichzeitig eintreffende Aufrufe derselben ID werden zusammengefasst. Ein Kontowechsel verwirft den bisherigen Zustand. Die erste Zustellung benötigt keinen zusätzlichen Statusabruf.

## Testumgebung und Ablauf

Android 16, schreibgeschütztes AVD `Airmius_QA27`, 720 × 1600 Pixel, 320 dpi. Flugmodus aktiv, WLAN aus. Separates Debugpaket `com.airmius.app.qa45` im temporären Spiegel `tmp/qa45push`. Nur `emulator-5592` über ADB-Port 5094. Die isolierte lokale Laravel-Instanz mit SQLite war per `adb reverse tcp:45212 tcp:45212` erreichbar. Zwei neue synthetische Konten A und B, für A zwei getrennte Anmeldungen mit eigenen Tokens. Der zweite Client nutzte die HTTP-API aus Node.

Die App verwendete die reguläre Sitzungswiederherstellung mit sicherem Tokenspeicher. Login, Logout, `me`, Meldungsliste, Statusabgleich, Details und Leseaktionen liefen über den realen lokalen Server. Das temporäre Paket ersetzte andere Fachabrufe durch leere Ergebnisse. Ein lokaler Testempfänger stellte über Androids `NotificationManager` Systemmeldungen mit `PendingIntent` zu. Die Eingaben am geöffneten Android-Benachrichtigungsfeld erfolgten über UIAutomator und ADB. Eine temporäre Brücke reichte die ID an die App weiter und simulierte beim Start die doppelte Übermittlung über `initial` und `opened`. Die Brücke, die vorbereiteten Konten und der temporäre Empfänger sind kein Bestandteil der App.

| Fall | Nachweis |
| --- | --- |
| T06-05 · Kaltstart | Konto A, beide Meldungen ungelesen. Android-Home, 16 zweimal unter gleichem Tag zustellen, genau ein Systemeintrag. Hintergrundprozess mit `am kill` für das Testpaket beenden, leere PID-Prüfung. Tipp auf „Testmitteilung 16“ startete die App nach dem Neubau mit PID 4306 statt 4096. Konto A kehrte ohne erneuten Login zurück. Genau ein erfolgreicher Lese-POST, „Testhinweis 16“, „Lokaler Pruefinhalt 16“ und „Gelesen“. Ein Android-Zurück führte zum Feed. |
| T06-11 · Zwei Clients | Der zweite Client sah 16 gelesen und 15 ungelesen. Er setzte 16 auf ungelesen und 15 auf gelesen. Trotz gleicher Gesamtzahl wechselte das offene Detail auf „Ungelesen“. Nach Zustellung von 15, 16 und nochmals 16 ergab der Abgleich beim Fortsetzen `checked_count=2` und `remove_ids=[15]`. Nur 16 blieb im Android-Fach. |
| T06-05, T06-11 · Erneuter Tipp aus dem Hintergrund | Nach der Korrektur folgten auf den zweiten Systemtipp ein Status-GET für 16, ein erfolgreicher Lese-POST und der Detailabruf. Kaltstart und erneuter Tipp zeigten dasselbe Detail. Der zweite Client meldete beide IDs gelesen und den Zähler 0. |
| T06-05, T06-11 · Vordergrund | 15 im zweiten Client auf ungelesen setzen, gleiches Ereignis zweimal einspielen. Ein Abruf, erst nach Tipp auf „Öffnen“ eine Lesebestätigung und der Detailabruf. Der zweite Client meldete anschließend 0 ungelesene Nachrichten. |
| T06-10 · Abmeldung und anderes Konto | Beim Abmelden verschwand die zugestellte Meldung 16. Eine erneute Zustellung mit Prozessende und Systemtipp führte zum Gastzustand ohne Leseaktion. Nach Anmeldung B lieferte eine verspätete Meldung von A für den Leseversuch HTTP 404. Kein fremdes Detail. Die unabhängige Sitzung A sah 16 weiterhin ungelesen. |

## Dauerhafte Regressionstests

Im Flutter-Projekt des isolierten Spiegels liefen folgende Befehle erfolgreich.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/push_inbox_lifecycle_test.dart test/notification_push_transition_test.dart test/notification_account_test.dart test/notification_sessions_test.dart
dart analyze lib/core/airmius_push_inbox.dart test/push_inbox_lifecycle_test.dart
```

27 Tests bestanden, Analyse ohne Befund. Die zwei neuen Fälle prüfen einen zweiten Tipp bei unverändert gelesenem und wieder ungelesenem Zustand sowie eine verspätete Antwort nach Kontowechsel. Der Testtransport spiegelt einen erfolgreichen Lese-POST auch bei Rechnungslinks korrekt im anschließenden GET. Die bisherigen Prüfungen auf nur eine Navigation und eine Lesebestätigung blieben bestehen.

## Grenzen

Die Android-Prüfung nutzte das lokale Offline-Debugpaket mit erteilter Benachrichtigungsberechtigung. Der verweigerte Weg ist hier als Flutter-Test abgedeckt. Echte FCM-/APNs-Zustellung, Transportduplikate beim Provider, Start über das Firebase-Plug-in, physische Geräte und iOS-Systemverhalten wurden nicht geprüft. Die zweite Sitzung war ein eigenständiger API-Client. Die Beobachtungen zu Systeminteraktionen gelten für einen Android-Emulator. Die providerabhängigen Teile bleiben offen.
