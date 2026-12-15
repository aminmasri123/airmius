# T06-05, T06-10 und T06-11 · Benachrichtigungen in Flutter

**15.12.2026 · Runde 36 · Lokaler Stand in chat-upload-hotfix**

Die Gegenprobe ergänzt den [Nachweis aus Runde 32](session-and-team-followup.md). Zwei Flutter-Clients nutzten getrennte Anmeldungen desselben synthetischen Kontos und getrennte lokale Speicher. Als weitere Rolle diente ein fremdes Konto. Die HTTP-Anfragen gingen an ein isoliertes Laravel. Die App erhielt Push-Ereignisse über lokale Streams. Die drei Matrixfälle bleiben hinsichtlich echter Zustellungen und physischer Geräte teilweise offen.

## Befunde und Änderungen

- **T06-05** Im ersten verbundenen Lauf führte der allgemeine Link `airmius://notifications` nur zur Liste. Bei einem solchen Link öffnet die App nun die konkrete, vom Server für dieses Konto bestätigte Meldung. Bei einem fachlichen Ziel wie der Beitragsrechnung bleibt das Ziel erhalten. Widget-Tests prüfen die Rechnung, den tatsächlichen Nachrichtentext, ein doppeltes Tippen und die Rückkehr zur vorherigen Ansicht.
- **T06-10** Die neue Abfrage zur Aktualisierung offener Ansichten gehört jeweils zu einer Sitzung. Konto- und Tokenwechsel lösen die Abonnements der alten Ansicht. Bei einer verspäteten Zustellung an das vorherige Konto lieferte das Backend für das neue Konto bei Einzelabruf und Lesebestätigung 404. Es erschien weder ein Hinweis noch ein Ziel. Die bereits vorhandenen Tests für eine verspätete Startmeldung und den Wechsel während einer ausstehenden Bestätigung liefen ebenfalls.
- **T06-11** Der erste Widget-Test zählte beim Öffnen einer ungelesenen Meldung zwei Schreibvorgänge. Die Liste bestätigte sie und übergab dennoch den alten Zustand an die Detailseite. Dort blieb die Anzeige auch nach erfolgreicher Bestätigung auf „Ungelesen“. Jetzt übernimmt die Detailseite den bestätigten Status und zeigt „Gelesen“. Ein späteres Markieren als ungelesen auf einem anderen Gerät ändert den angezeigten Status, ohne ihn beim Aktualisieren wieder zurückzusetzen.
- **T06-11** Die erste Seite und eine darauf enthaltene Detailmeldung nutzen den vorhandenen Abruf des Zählers alle fünf Sekunden im Vordergrund. Er meldet auch Änderungen, wenn die Gesamtsumme gleich geblieben ist. Die Seiten erhalten den kompletten Stand und behalten ihre Position. Für eine ältere Seite oder eine ältere geöffnete Detailmeldung kann ein zusätzlicher Leseabruf nötig sein. Beim Zurückkehren in die App wird eine Aktualisierung angestoßen. Alte Antworten von vor einer lokalen Änderung werden verworfen. Im Test wurde beim Pausieren der App nicht weiter abgefragt. Beim Fortsetzen erhielt eine ältere offene Meldung über die Einzelabfrage ihren aktuellen Status. Die Aktualisierung selbst löst kein Markieren als gelesen aus.
- **T06-11** Eine zusätzliche Gegenprobe im bereits geöffneten Menü scheiterte zunächst mit einem Schreibvorgang statt null. Zwischen Öffnen und Tippen hatte das zweite Gerät den Eintrag schon gelesen. Die App prüft jetzt die ursprünglich gewählte Aktion und schreibt bei bereits erreichtem Zustand nichts.

## Verbundene lokale Prüfung

PHP 8.4.27, `APP_ENV=browser-qa`, SQLite und Speicher unter `tmp/qa35website-app`, Testmail und lokale Gerätekennungen. FCM und APNs waren nicht angebunden. Der ältere Spiegel hatte noch keine Spalte `mobile_device_tokens.personal_access_token_id`. Das Registrieren lieferte dort zunächst HTTP 500. Als einzige ausstehende Migration wurde im Spiegel die additive Migration `2026_12_15_010000_bind_mobile_push_devices_to_sessions` angewendet. Das Schema ist Voraussetzung für die geänderte serverseitige Registrierung.

1. Im ersten verbundenen Fall öffnet eine Flutter-Detailseite eine bereits gelesene Meldung. Die zweite Anmeldung markiert dieselbe ID über Laravel zunächst als ungelesen und anschließend als gelesen. Die erste Anmeldung ruft jeweils die Meldungen erneut ab. Die echte HTTP-Antwort wird im Widget-Test über dieselbe Schnittstelle zugestellt wie beim Zähler. Die offene Seite wechselt von „Gelesen“ zu „Ungelesen“ und zurück. Die erste Anmeldung hat bis zu dieser Stelle ausschließlich GET-Anfragen gesendet. Der Fünf-Sekunden-Takt selbst ist getrennt mit einer vollständig gestarteten App und lokalem Testtransport geprüft.
2. Im zweiten Fall wird die Einwilligung synthetisch verweigert und anschließend erteilt. Zunächst findet keine Registrierung statt. Danach werden zwei getrennte Geräteeinträge mit verschiedenen IDs registriert. Die zweite Sitzung markiert Meldung A als gelesen und B als ungelesen. In der ersten Sitzung wechseln beide Zustände bei unverändertem Zähler. Eine doppelte Vordergrundmeldung erzeugt genau einen Hinweis. Zweifaches Öffnen erzeugt eine Navigation und einen POST auf die Lesebestätigung. Die zweite Sitzung sieht die Meldung anschließend als gelesen.
3. Der erste Client meldet sein Gerät ab und die Sitzung regulär über die API aus. Dieselbe lokale Gerätekennung wird beim anderen Konto wieder angemeldet. Der abgemeldete Token erhält 401. Die neue Sitzung bleibt gültig. Eine verspätete Nachricht des alten Kontos löst keine zusätzliche Anzeige aus und ändert den Lesestatus der weiter angemeldeten zweiten Sitzung nicht.

## Wiederholung und Grenzen

Im Projektverzeichnis startete `node tmp/qa35website-app/isolated.mjs serve` die temporäre Instanz auf `127.0.0.1:44936`. Die ausschließlich dort erweiterte Kopie von `seed-plans` erzeugte zwei Systemmeldungen für die Vereinsleitung (A ungelesen, B gelesen). Zusätzlich zu `teamToken` und `otherToken` enthielt der lokale Testdatensatz `secondDeviceToken`, `viewOne`, `viewTwo` und beide IDs unter `notifications`. Die zwei Tests erhalten jeweils eigene, zehn Minuten gültige Anmeldungen. Das JSON hinter `BROWSER_QA_PLANS=` wurde nur als Prozessvariable `QA_NOTIFICATION_SESSIONS` übergeben. Weder der gemeinsame Seed noch der Browser-Runner wurde verändert.

Die Befehle liefen im Verzeichnis `mobile/airmius_mobile` mit dem bereits vorhandenen SDK und `TEST_TOKEN=qa36mobile`.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/push_inbox_lifecycle_test.dart test/notification_sessions_test.dart test/notification_account_test.dart test/notification_push_transition_test.dart test/service_hour_notification_deep_link_test.dart test/ride_notification_test.dart test/sport_matching_notification_test.dart test/support_inbox_notification_test.dart test/trainer_notification_routing_test.dart test/learning_assignment_notification_test.dart test/notification_targets_test.dart
flutter analyze --no-pub lib/core/airmius_notification_sync.dart lib/screens/notifications_center_screen.dart lib/screens/notification_detail_screen.dart test/push_inbox_lifecycle_test.dart test/notification_sessions_test.dart lib/screens/shell_screen.dart lib/core/airmius_push_inbox.dart
```

**52/52 Prüfungen bestanden**, einschließlich der beiden verbundenen Fälle. Analyse der sieben Dateien ohne Befund. Ohne `QA_NOTIFICATION_SESSIONS` werden die zwei lokalen HTTP-Fälle nicht registriert.

**Nachtrag vom 15.12.2026.** Nach der serverseitigen Korrektur für verspätete Geräteregistrierungen bestanden beide verbundenen Flutter-Fälle mit frischen Sitzungen erneut (`flutter test --no-pub --concurrency=1 test/notification_sessions_test.dart --plain-name live`, 2/2).

Die App prüft die Berechtigung vor der Anzeige im Flutter-Prozess. Nicht geprüft sind Zustellung, Hintergrundbetrieb und beendeter Prozess auf Android oder iOS mit realen Anbietern, bereits vom Betriebssystem dargestellte Meldungen, Sperrbildschirm und echte Berechtigungsdialoge.
