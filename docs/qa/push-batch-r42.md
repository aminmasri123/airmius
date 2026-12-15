# T36-11 · Empfängerprüfung beim Push-Versand

Stand 15.12.2026 im lokalen Arbeitsbaum `chat-upload-hotfix`. Gemessen wurde die Verarbeitung von 500 fälligen FCM-Aufträgen in `MobilePushDeliveryService::dispatchQueued`. [Betriebsanleitung](../PUSH_NOTIFICATIONS_RUNBOOK.md) und [vorherige Zustellprüfungen](push-server-r40.md) beschreiben die Bindung an die jeweilige App-Sitzung.

## Was sich ändert

Nach der OAuth-Anfrage las `currentRecipient` für jede Zustellung Gerät mit Sitzung, Benutzereinstellungen und ungelesene Nachricht in drei Abfragen. Diese letzte Prüfung läuft weiterhin für jede einzelne Nachricht unmittelbar vor dem simulierten FCM-Aufruf. Die Abfrage der ungelesenen Nachricht bindet jetzt über `joinSub` zwei kleine Teilabfragen zu Gerät und Konto ein. Das ergibt eine SQL-Anweisung pro Prüfung.

Der Gerätefilter verwendet den bestehenden Scope `activeForPush` einschließlich Sitzungsinhaber, Ablauf und Rechteumfang. Geräte-ID, Sitzung, Empfänger, Anbieter und Token-Hash müssen weiter übereinstimmen. Nachricht und Konto werden über die Empfänger-ID verbunden. Die Geräteberechtigungen, Kanäle und Einstellungen werden mit den bisherigen Modellkonvertierungen und Regeln ausgewertet. Sie gehen nicht in die Nutzdaten ein. Zwischen Zustellungen wird kein Empfänger zwischengespeichert. Die bisherige Ruhezeitprüfung vor dem Provideraufruf blieb unverändert.

## Ergebnis

| Lauf | Simulierte Zustellungen | OAuth-Freigaben | SQL-Abfragen | Dauer der Verarbeitung |
| --- | ---: | ---: | ---: | ---: |
| Vorher, nur PushBatchTest | 500 | 1 | 5.001 | 1.097,4 ms |
| Nachher, zusammen mit drei weiteren Testsuiten | 500 | 1 | 4.001 | 1.170,4 ms |
| Nachher, Wiederholung nur PushBatchTest | 500 | 1 | 4.001 | 1.115,8 ms |

Das sind **1.000 Abfragen weniger** je 500 Aufträge, rund 20 Prozent. Eine kürzere Laufzeit lässt sich aus diesen lokalen Messwerten nicht ableiten. Die Zählung beginnt nach Erzeugung der synthetischen Testdaten und umfasst die Verarbeitung bis zur Rückkehr des ersten Aufrufs. Die separate 501. Zustellung prüft, dass der nächste Lauf eine eigene OAuth-Freigabe anfordert. Die Regression begrenzt das Abfragevolumen auf eine Auswahl der Auftrags-IDs und höchstens acht Abfragen je Auftrag.

- Vorher bestanden 4 Tests mit 1.036 Assertions. Nachher bestanden 17 Tests mit 1.126 Assertions separat und 46 Tests mit 1.283 Assertions im Verbund.
- Zwölf Gegenproben verändern den Zustand während der simulierten OAuth-Antwort. Geprüft sind Lesestatus, Wechsel des Nachrichteneigentümers, Push- und Themenwahl, deaktiviertes Gerät, Geräteberechtigung, Kanal, Token-Hash, Anbieter, Ersatzanmeldung, Ablauf und eingeschränkter Sitzungsumfang. In jedem Fall wurde der Auftrag übersprungen und kein FCM-Aufruf ausgelöst.
- Die positive Gegenprobe verwendet den aktualisierten Titel und die aktuelle kritische Priorität auch bei deaktiviertem normalen Thema. Übermittelte Daten enthalten keine Geräte- oder Benachrichtigungseinstellungen. Weitere Tests decken unter anderem den Widerruf zwischen zwei Zustellungen, die Erneuerung einer abgelehnten oder beinahe abgelaufenen OAuth-Freigabe und den Erhalt der Sitzungsbindung ab.

## Wiederholung und Grenzen

Windows, PHP 8.4.27, PHPUnit 11.5.56, SQLite im Arbeitsspeicher. Eigener Testlauf mit abgefangenen HTTP-Aufrufen, synthetischem Konto, einer Geräteanmeldung und Platzhaltern für die OAuth-Daten. Für die isolierte Wiederholung nur die erste PHP-Testdatei angeben.

```powershell
$env:TEST_TOKEN = 'r42pushperf'
$env:AIRMIUS_QA_PUSH_BATCH = '500'
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:BROADCAST_CONNECTION = 'null'
$env:MAIL_MAILER = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result tests/Feature/PushBatchTest.php tests/Feature/MobilePushDeliveryServiceTest.php tests/Feature/PushSessionLifecycleTest.php tests/Feature/PushSessionMigrationTest.php
```

Die lokale PHP-Konfiguration meldete beim Start zwei veraltete Session-Optionen. Es gab keinen externen Versand und keine Messung mit echten Geräten, MySQL oder MariaDB, konkurrierenden Servern oder Providerlatenz. Änderungen nach der abschließenden SQL-Abfrage bis zur Übernahme durch den Anbieter können damit weiterhin nicht ausgeschlossen werden. T36-11 bleibt auf diesen Testumfang begrenzt.
