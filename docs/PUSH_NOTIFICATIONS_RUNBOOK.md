# Mobile Push Notifications

Stand 15.12.2026

## Architektur

Die Flutter-App fordert nach ausdrücklichem Opt-in einen Firebase-Messaging-Token an und registriert ihn über `POST /api/v1/mobile/push-devices`. Eine aktive App-Anmeldung ist erforderlich. Laravel erfasst die Zustellungen zunächst als `queued`. Der Scheduler ruft jede Minute `airmius:mobile-push-dispatch --limit=500` auf. Nur eine erfolgreiche FCM- oder Expo-Antwort führt zu `sent`. Bei vorübergehenden Fehlern bleibt der Auftrag bis zum nächsten Versuch in der Warteschlange. Endgültige Fehler erhalten `failed`. Für nicht mehr erlaubte Zustellungen gilt `skipped`. Firebase leitet Nachrichten für iOS über die im Projekt hinterlegte APNs-Konfiguration weiter.

## Aktualisierung bestehender Installationen

1. Vor dem Wechsel die alten Versandprozesse anhalten und laufende Aufträge kontrolliert abschließen. Zuerst [die Zuordnung des Geräts](../database/migrations/2026_12_15_010000_bind_mobile_push_devices_to_sessions.php), anschließend [die Zuordnung des Versandauftrags](../database/migrations/2026_12_15_020000_bind_push_deliveries_to_sessions.php) migrieren. Beide Spalten müssen vor der neuen API und dem neuen Versandprozess vorhanden sein.
2. API und Versandprozesse auf denselben Stand bringen, lang laufende Prozesse neu starten und den Scheduler prüfen. Alte Geräte ohne bekannte Sitzung erhalten bis zur nächsten authentifizierten Registrierung keine neuen Push-Aufträge. Die App erneuert eine erlaubte Registrierung nach Anmeldung oder Wiederaufnahme. Bereits wartende Aufträge ohne Zuordnung werden übersprungen. Der Posteingang bleibt erhalten. Keine Zuordnungen anhand des Kontonamens oder der letzten Anmeldung ergänzen.
3. Mit zwei getrennten Anmeldungen kontrollieren, dass die zweite Anmeldung nach Widerruf der ersten weiter erreichbar ist. Nach erneuter Anmeldung dürfen alte wartende Aufträge nicht zugestellt werden. Bei einem Wechsel der Geräteadresse während derselben Sitzung muss ein gültiger Auftrag weiterhin ankommen. Bei einer Rücknahme des Releases zuerst die abhängigen Prozesse und die API zurücknehmen, bevor die neuen Spalten entfernt werden.

Die [lokalen Serverprüfungen](qa/push-server-r40.md) und die [Android-Probe](qa/push-device-r40.md) dokumentieren die Grenzen. Bei dauerhaft abgemeldeten Altgeräten ist ohne erneute Registrierung keine Zustellung vorgesehen.

## Serverkonfiguration

1. Im Firebase-Projekt ein Servicekonto mit der minimal notwendigen Firebase-Messaging-Berechtigung anlegen.
2. Die JSON-Datei außerhalb von Repository und Webroot mit Dateirechten `0600` ablegen.
3. Produktionswerte setzen:

```dotenv
FIREBASE_CREDENTIALS=/secure/path/airmius-firebase-service-account.json
FIREBASE_PROJECT_ID=airmius-app
```

4. Queue-Worker und Laravel-Scheduler dauerhaft über Supervisor/systemd betreiben.
5. Einen Testnutzer und ein reales Gerät registrieren und anschließend `php artisan airmius:mobile-push-dispatch` ausführen.

Die Servicekonto-Datei darf niemals committed, in Logs ausgegeben oder über das Web ausgeliefert werden.

## Flutter/Firebase-Konfiguration

Im Verzeichnis `mobile/airmius_mobile` gegen das richtige Firebase-Projekt ausführen:

```bash
flutterfire configure
```

Danach müssen Android-Paketname, iOS-Bundle-ID, APNs-Key beziehungsweise Zertifikat und die Firebase-App-IDs mit den signierten Store-Apps übereinstimmen. Die erzeugten nicht geheimen Firebase-Optionen dürfen versioniert werden; Servicekonto- und APNs-Private-Keys nicht.

## Release-Abnahme

Auf mindestens einem echten Android- und iOS-Gerät prüfen:

1. Opt-in und Betriebssystemberechtigung.
2. Tokenregistrierung und Tokenwechsel nach Neuinstallation.
3. Nachricht im Vordergrund, Hintergrund und bei beendeter App.
4. Deep Link für Event, Chat, Training, Bestellung und Vereinsabrechnung.
5. Opt-out und serverseitige Deaktivierung des Tokens.
6. Vorübergehende und endgültige Fehler, Ruhezeiten und übersprungene Zustellungen getrennt prüfen.
7. Bei Konto- und Gerätewechsel bereits angezeigte und verspätet eintreffende Meldungen prüfen. Nur die zu Airmius gehörenden Meldungen mit passender Kennzeichnung dürfen verschwinden.

Ohne diese Geräteabnahme ist Push technisch implementiert, aber nicht für den öffentlichen Release freigegeben.
