# Systemmitteilungen bei Kontowechsel und externem Lesen

15.12.2026 · Runde 43 · T06-05, T06-10, T06-11 und der Push-Anteil von T34-05. Lokaler Arbeitsstand im Checkout chat-upload-hotfix. Die [Android-Probe aus Runde 40](push-device-r40.md) bleibt der Nachweis für Kaltstart, Antippen und Rückweg. Der damalige Nachweis für das Leeren beim Abmelden und beim Anmelden gilt weiterhin.

## Befund am bestehenden Android-Paket

Schreibgeschützter Android-16-Emulator `Airmius_QA27`, 720 × 1600, 320 dpi, separate ADB-Instanz auf Port 5094 für `emulator-5592`, Flugmodus, WLAN aus und gesperrter Netzzugang. Die isolierte Debug-App `com.airmius.app.qa40` verwendet zwei synthetische Sitzungen und einen lokalen Transport. Der native Testempfänger veröffentlicht über Androids NotificationManager die Tags `airmius-15` und `airmius-16` für A sowie `airmius-17` für B. Die lokale Kontrollmeldung `qa-control` gehört keinem dieser Pushwege an.

1. Im Systemfach von A lagen 15, 16 und die Kontrollmeldung. Der Transport simulierte das Lesen von 15 auf einem zweiten Gerät. Nach Home und Rückkehr waren laut `adb shell cmd notification list` alle drei noch da.
2. Der Wechsel zu B entfernte wie vorgesehen 15 und 16. Erst danach trafen im Hintergrund die verspätete 15 von A und die aktuelle 17 von B ein. Nach der Rückkehr blieben neben der Kontrollmeldung beide Pushs im Systemfach sichtbar.

Die vorhandene Prüfung des Ziels beim Tippen in `airmius_push_inbox.dart` konnte diesen sichtbaren Rest im Systemfach nicht beseitigen. Die allgemeine Liste schließt Chatmeldungen aus und liefert je Abruf nur eine Seite. Aus einem fehlenden Eintrag lässt sich daher kein Lesestatus ableiten.

## Änderung und Abgrenzung

- `GET /api/v1/notifications` prüft auf Wunsch `actor_id` und eine Liste `delivered_ids` mit 1 bis 100 eindeutigen positiven IDs. Für die Kombination aus aktiver Sitzung und angefragten IDs prüft Laravel nur die eigenen ungelesenen Einträge einschließlich Chat. Die nicht mehr passenden IDs werden als `remove_ids` zurückgegeben. Unbekannte, fremde und gelesene Nummern sind dabei gleich behandelt. Die Antwort enthält zusätzlich nur die aktive Konto-ID und die Anzahl geprüfter IDs. Sie ist privat und nicht speicherbar. Der Aufruf verändert keinen Lesestatus. Die bisherige Listenabfrage bleibt unverändert.
- Flutter nutzt die bestehende Aktualisierung der Zähler beim Start, bei Rückkehr und alle fünf Sekunden im Vordergrund. Erst nach erfolgreichem Listenabruf werden die aktuellen System-IDs eingelesen. Ein leeres Fach braucht keine zusätzliche HTTP-Anfrage. Der Abgleich überträgt maximal 100 IDs pro Anfrage. Es gibt keine Einzelabrufe je Nachricht, keine neue Zeitsteuerung und keine lokale Ablage der Inhalte.
- Ein zweiter Abgleich läuft nicht parallel zur selben Sitzung. Nach Sitzungs- oder lokalem Lesestatuswechsel wird eine laufende Antwort verworfen. Bei HTTP-Fehler, fehlendem Plattformkanal, altem Antwortformat, falschem Konto, unpassender Anzahl oder fremden Rückgabe-IDs erfolgt keine selektive Entfernung für den betroffenen Block. Die reguläre Abmeldung und Behandlung einer abgelaufenen Sitzung dürfen weiterhin das ganze zugeordnete Pushfach bereinigen.
- Android berücksichtigt nur exakt passende numerische Airmius-Tags. Bei der Kanalinitialisierung ist die Sichtbarkeit privat wie in `MobilePushDeliveryService.php`. Bestehende Android-Kanäle und Nutzerentscheidungen können eigene Einstellungen behalten. iOS berücksichtigt nur zugestellte Push-Anfragen mit positivem `notification_id`, keine lokalen Erinnerungen.
- Im iOS-Vordergrund hatte `airmius_push_notifications.dart` Alarm, Badge und Ton bereits vor Prüfung der Identität aktiviert, während `airmius_push_inbox.dart` den Nachrichtenstrom nur für Android verarbeitete. Der lokale Quellstand von `firebase_messaging` 16.4.3, `FLTFirebaseMessagingPlugin.m` Zeilen 180–197 und 400–448, trennt Präsentationsoptionen und Nachrichtenstrom. Beide Plattformen verwenden nun die In-App-Rückmeldung nach geprüfter Zugehörigkeit und ungelesenem Zustand. Die vorhandene Aktion und der neutrale Text `notifications.newPush` in Deutsch, Englisch, Französisch und Arabisch bleiben verfügbar. Ein fremder Push öffnet kein Ziel und zeigt keinen Inhalt. Die serverseitigen Providertexte blieben unverändert.

## Automatisierte Nachweise

- PHP 8.4.27 mit `APP_ENV=testing`, `TEST_TOKEN=r43push`, SQLite `:memory:`, synthetischen Konten, Sitzung und Mail im Speicher. `php vendor/bin/phpunit --do-not-cache-result tests/Feature/PushDeliveredStatusTest.php tests/Feature/NotificationAccountIsolationTest.php tests/Feature/NotificationCenterFeatureTest.php tests/Feature/NotificationRoutingContractTest.php` ergab 25 bestandene Tests mit 342 Assertions. Die neuen Tests belegen Lesestatus vor und nach echtem POST auf die Leseroute, eigene ältere und Chat-Einträge, getrennte Konten, unbekannte Nummern, 403 bei Kontoabweichung sowie ungültige und 100/101 IDs. Die erste Testannahme zur genauen Reihenfolge der Cache-Direktiven war zu eng. Die Prüfung kontrolliert nun beide nötigen Direktiven und erlaubt den zusätzlichen bestehenden Schutz der Middleware.
- Separater Flutter-Spiegel unter `tmp/qa43device/app`. `dart analyze` der fünf betroffenen Dart-Produktdateien und des geänderten Widgettests ohne Befund. `flutter test --no-pub --concurrency=1 test/push_inbox_lifecycle_test.dart test/notification_push_transition_test.dart` bestand mit 22/22. Geprüft sind unter anderem ein leeres Fach, Filterung der IDs, Aufteilung von 101 IDs, Wiederanlauf nach 503, verspätete und unpassende Antworten, doppelte Ereignisse, Abmeldung, abgelaufene Sitzung, Kontowechsel, abgelehnte Berechtigung und der Rechnungsrückweg. Die Widgetvariante `TargetPlatform.iOS` belegt im deutschen Flutter-UI genau einen neutralen Hinweis bei eigener Meldung und keinen bei fremder Meldung.

- Ergänzend bestand `flutter test --no-pub --concurrency=1 test/notification_account_test.dart test/notification_targets_test.dart` mit 6/6 für den Übergang zwischen Konten und erreichbare oder nicht mehr zugängliche Ziele.

## Android-Nachlauf

Der eigene Spiegel `tmp/qa43device/app` enthält den gleichen Android-Kanal und Flutter-Ablauf wie die geänderten Produktdateien. Ein temporärer Einstieg `lib/qa43.dart` ergänzt einen API-Testtransport und die Testbrücke in der separaten Debug-App `com.airmius.app.qa43`. Nur im Testpaket verwaltet der Transport die lokale Zuordnung und den simulierten Lesezustand. Die Laravel-Tests darüber prüfen die wirkliche Zuordnung auf dem Server. Die Prüfung kontrolliert die Tags mit `adb -P 5094 -s emulator-5592 shell cmd notification list`. Automatisch angelegte Android-Gruppenköpfe sind keine eigenen zugestellten Nachrichten.

Der erste Gradle-Aufruf scheiterte an einer von PowerShell zerlegten Projektoption. Beim zweiten Lauf versuchte der von Gradle getrennte Flutter-Build-Hook von `pdfium_dart` trotz `--offline` eine fehlende Datei abzurufen. Die TLS-Verbindung scheiterte. Für den Nachlauf wurde die bereits vorhandene x64-Bibliothek aus dem lokalen R40-Spiegel unter `.dart_tool/hooks_runner/shared/pdfium_dart/build/chromium_7811/android-x64` bereitgelegt und ein blockierender lokaler Proxy gesetzt. Es wurden weder neue Abhängigkeiten heruntergeladen noch externe Push-Dienste genutzt. Der lokale Befehl im Android-Verzeichnis lautet `gradle --offline --no-daemon --max-workers=2 '-Ptarget=lib/qa43.dart' '-Ptarget-platform=android-x64' :app:assembleDebug`.

Der Build war nach 2 Minuten und 13 Sekunden erfolgreich. Die ADB-Verbindung zum Emulator brach bei zwei Starts des neuen Pakets ab. Im zweiten Versuch fehlten außerdem temporäre PowerShell-Testfunktionen. Der vollständige Nachlauf gelang nach einem frischen, schreibgeschützten Start mit `swiftshader_indirect` sowie Flutter-Software-Rendering und deaktiviertem Impeller. Die Abbruchursache ist nicht belegt.

| Prüfpunkt | Tatsächlich im Systemfach der QA-App |
| --- | --- |
| Konto A nach Zustellung | 15, 16, Kontrolle |
| T06-11 · 15 extern gelesen, Antwort zum Abgleich 503 | 15, 16, Kontrolle |
| T06-05 und T06-11 · Home und Rückkehr nach Wiederanlauf mit HTTP 200 | 16, Kontrolle |
| T06-10 · direkter Wechsel zu B | Kontrolle |
| T06-10 und T06-11 · Hintergrund, alte 15 von A und zweimal 17 von B zugestellt | 15, einmal 17, Kontrolle |
| T34-05 und T06-10 · Rückkehr als B, Abgleich für 17 und 15 | 17, Kontrolle |
| T06-10 · Abmelden | Kontrolle |

Alle sieben automatisierten Vergleiche der Tags bestanden. Die Transportprotokolle bestätigten für A die beabsichtigte Entfernung von 15 bei 503 ohne lokale Wirkung und anschließend die Entfernung bei 200. Für B enthielt die erfolgreiche Antwort auf 17 und 15 ausschließlich die zu entfernende 15. Die Kontrollmeldung blieb durchgehend erhalten.

## Grenzen

T06-05, T06-10, T06-11 und T34-05 bleiben in der Gesamtmatrix teilbelegt. Die isolierte Android-Probe trennt den echten Systembereich vom simulierten Transport. Das Lesen am zweiten Client ist in dieser Probe simuliert. Die Prüfung mit unabhängigen Laravel-Sitzungen aus früheren Runden bleibt ein separater Nachweis. Es gab weder externe Pushdienste noch persönliche Geräte, reale Nachrichten oder Produktion. Für iOS liegen Quellprüfung und Flutter-Widgettest vor. Xcode, native iOS-Ausführung, APNs und FCM einschließlich Sperrbildschirm und Tönen sind offen.

Ein Betriebssystem kann eine bereits unterwegs befindliche Systemmeldung anzeigen, bevor die App wieder aktiv ist. Offline kann der Client die Zugehörigkeit nicht verifizieren. Das Aufräumen erfolgt dann erst nach erfolgreichem Abgleich oder über die Sitzungsbereinigung. Historische Meldungen ohne zuordenbare ID fallen nicht unter die selektive Prüfung. Der Versuch prüft keine allgemeinen Vereins-, Verlauf- oder Suchcaches.
