# T06-10, T06-11 und T34-10 · Versand bei zwei Sitzungen

15.12.2026 · Runde 36 · Lokal unter Windows mit Laravel, PHP 8.4.27, PHPUnit 11.5.56, SQLite im Arbeitsspeicher und synthetischen Konten. Ergänzt die Prüfungen im [Web](notifications-web-r36.md) und in der [App](notifications-app-r36.md).

## Reproduzierte Fehler

In [elf neuen Tests](../../tests/Feature/PushSessionLifecycleTest.php) wurden zunächst sieben, anschließend zweimal zwei Fehler beobachtet. Ein abgemeldetes Gerät konnte weitere Aufträge erhalten. Abgelaufene oder gelöschte Sitzungen blieben für zurückgestellte Meldungen erreichbar. Eine alte Abmeldung konnte die neue Anmeldung desselben Geräts abschalten. Ein erneut übergebenes Ereignis erzeugte zwei Aufträge. Zwei Versandprozesse konnten denselben Auftrag bearbeiten. Bereits gelesene Meldungen oder abgemeldete Geräte blieben im geladenen Stapel. Eine verspätete Ablehnung der alten Geräteadresse konnte die erneuerte Adresse sperren.

Der simulierte Firebase-Anmeldevorgang bestätigte zwei weitere Zeitfenster. Eine auf einem anderen Gerät gelesene Meldung und eine widerrufene Sitzung verhinderten den nachfolgenden Versand zunächst nicht. Separat gelangten unnötige Anwendungsdaten aus verschachtelten Feldern in den Zusatzinhalt. Der letzte Testblock simuliert ein nach der Authentifizierung pausiertes Registrieren. Bei bereits gelöschter Sitzung und bei einem noch gültigen älteren Login antwortete der Server vor der Korrektur jeweils mit HTTP 200.

## Verhalten nach der Änderung

- Die [Registrierung](../../app/Http/Controllers/Api/V1/MobilePushDeviceController.php) nutzt die vom Server authentifizierte Sitzung. Die Transaktion prüft sie erneut unter derselben Sperre, die auch das Abmelden verwendet. Ein abgelaufener Zugang erhält 401. Eine ältere Anmeldung darf eine neuere aktive Bindung bei demselben Konto und Gerät oder derselben Anbieteradresse nicht verdrängen. Sie erhält 409. Der Vergleich setzt wie in der aktuellen Sanctum-Tabelle fortlaufende numerische Schlüssel voraus. Ein unabhängiges Gerät desselben Kontos bleibt verwendbar.
- [Versand](../../app/Services/MobilePushDeliveryService.php) und Auftragserstellung berücksichtigen aktive Bindungen. Die Sperre beim Anlegen gilt je Meldung. Ein Versandprozess reserviert fällige Aufträge einzeln durch bedingtes Aktualisieren des nächsten Versuchs. Er prüft erst dann Gerät, Anmeldestatus, Kanal und Lesestatus. Nach dem separaten Abruf des Firebase-Zugangs werden Empfänger und Meldung erneut gelesen. Die HTTP-Anfragen halten keine Anwendungssperre auf den Empfänger. Ein Absturz vor Abschluss lässt nach zwei Minuten einen erneuten Versuch zu. Ein bereits vom Anbieter angenommener Auftrag kann bei einem Absturz vor dem Speichern der Bestätigung nochmals eintreffen. Der Test belegt keine garantierte Einmalzustellung beim Anbieter.
- Aus den zusätzlichen Daten gehen nur vorgesehene numerische Zielkennungen in das Versandformat ein. Auch wartende Aufträge verwenden beim Versand die neue Auswahl. Titel, vorgesehener Nachrichtentext und Ziel bleiben im Vertrag. Der Server speichert Fehlercodes und protokolliert bei einem Fehler der Auftragserstellung den Fehlertyp. Der Test deckt keine beliebigen Freitexte, Altprotokolle oder externen Systeme ab.
- Die Webzentrale und die Vorschau liefern die Kontokennung zur Prüfung beim Nachladen. Beim gemeinsamen Markieren weist der Server eine abweichende übergebene Kennung mit 403 zurück. Frühere Clients ohne diese Angabe bleiben kompatibel.

## Wiederholen

In einer isolierten Testkopie ohne produktive Konfiguration mit `APP_ENV=testing`, SQLite `:memory:`, leerer DB-URL, zufälligem App-Schlüssel, Array-Mailer und -Sitzung, synchroner Queue und deaktivierter externer Übertragung ausführen.

```text
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/PushSessionLifecycleTest.php tests/Feature/MobilePushDeliveryServiceTest.php tests/Feature/NotificationAccountIsolationTest.php tests/Feature/NotificationCenterFeatureTest.php tests/Feature/NotificationRoutingContractTest.php
```

44 Tests und 429 Assertions bestanden. Die Fälle verwenden kontrolliert verschachtelte Aufrufe, einen lokalen Transport und simulierte HTTP-Antworten. Keine echte FCM- oder APNs-Zustellung, kein Parallelversuch mit MariaDB und keine Lastmessung.

## Reihenfolge bei späterer Auslieferung

**Aktualisiert in [Runde 40](push-server-r40.md)**. Für den aktuellen Stand gelten [beide Migrationen](../PUSH_NOTIFICATIONS_RUNBOOK.md). Alte, ungebundene Geräte bleiben bis zur nächsten authentifizierten Registrierung vom Versand ausgenommen. Der folgende Absatz beschreibt den früheren Stand von Runde 36.

Zuerst die [additive Migration](../../database/migrations/2026_12_15_010000_bind_mobile_push_devices_to_sessions.php) für `mobile_device_tokens.personal_access_token_id` anwenden. Ein lokaler Testspiegel ohne die neue Spalte lieferte HTTP 500. Anschließend den zugehörigen Serverstand und die Prozesse für den Versand aktualisieren, dann den Webstand mit den neuen Kontofeldern. Vorhandene Geräte ohne bekannte Sitzung erhalten ihre Bindung beim nächsten authentifizierten Registrieren aus der App. Bis dahin kann ein serverseitiger Widerruf allein sie keiner konkreten Sitzung zuordnen. Eine automatische Zuordnung aufgrund des Kontonamens wäre bei mehreren Geräten unzuverlässig. Die Spalte darf erst nach Rücknahme des davon abhängigen Codes entfernt werden.
