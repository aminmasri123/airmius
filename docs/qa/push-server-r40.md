# Push bei Konto- und Gerätewechsel · Runde 40

15.12.2026 · T01-11, T02-12, T06-09 bis T06-11, T34-10 und T36-11. Ergänzt die [Prüfung aus Runde 36](notifications-server-r36.md) und die [Android-Prüfung](push-device-r40.md).

## Was sich für Nutzer ändert

Vor der Korrektur konnte ein zurückgestellter Hinweis noch einer späteren Anmeldung desselben Geräts zugerechnet werden. Auch eine alte Adresse ohne bekannte Anmeldung war versandfähig. Bei einem Aufruf mit Websitzung konnte die Verknüpfung verloren gehen. Der neue Auftrag speichert die numerische Referenz der Anmeldung bei der Einreihung. Bei einem einfachen Wechsel der Geräteadresse während derselben Anmeldung funktioniert die Nachricht weiter. Bei Abmeldung und erneuter Anmeldung geht ein alter Auftrag an keine der neuen Sitzungen. Unabhängige Geräte desselben Kontos bleiben erreichbar.

Die App registriert Geräte mit der vollständigen, widerrufbaren App-Anmeldung. Eine Browsersitzung reicht dafür nicht aus. Ein auf den Mitgliederaustausch begrenzter API-Zugang darf keine Geräte anmelden oder abmelden. Wird eine frühere Anmeldung später entsprechend eingeschränkt, endet auch die Zustellung bestehender Aufträge an diese Anmeldung. Das Postfach und der Lesestatus bleiben davon unabhängig.

## Messung und Grenzen

Die lokale Probe verwendet PHP 8.4, Laravel mit SQLite im Speicher, ein Testkonto, ein Gerät, simulierte HTTP-Antworten und 500 getrennte Nachrichten. Gemessen wurde nur der Versandlauf ab Abfrage der fälligen Aufträge.

| Stand | Anfragen für die Versandfreigabe | Simulierte Zustellungen | SQL-Abfragen | Laufzeit in diesem Durchlauf |
| --- | ---: | ---: | ---: | ---: |
| Vor der Änderung | 500 | 500 | 5.001 | 2.077,7 ms |
| Nach allen Änderungen | 1 | 500 | 5.001 | 1.154,7 ms |

Die Freigabe gilt im Arbeitsspeicher genau eines Versandlaufs und für dasselbe Dienstkonto. Ohne ausreichende Gültigkeitsangabe wird sie nicht wiederverwendet. Bei weniger als einer Minute verbleibender Gültigkeit sowie nach Ablehnung mit 401 oder 403 ist eine neue Freigabe erforderlich. Jeder Auftrag prüft weiterhin die eigene Anmeldung und den Empfänger. Eine weitere Zustellung in einem neuen Lauf benötigte wie erwartet eine neue Freigabe. Der Betriebsmonitor berücksichtigt bei der Meldung eines Rückstaus den nächsten zulässigen Versuch. Die Abfrage im Prüfbericht folgt der Auswahl fälliger Aufträge im Versandprozess.

Die Differenz der Anfragen ist in dieser Konfiguration reproduzierbar. Die Zeiten sind Einzelwerte ohne Netz und ohne echte Provider. Daraus lässt sich keine Nutzerkapazität ableiten. Die Datenbanklast bleibt messbar. Die Prüfungen während des Versands verhindern insbesondere, dass eine zwischenzeitliche Abmeldung oder ein Lesestatuswechsel durch einen alten Datenstand übergangen wird. Eine bereits an den externen Dienst übergebene Nachricht kann nicht zurückgerufen werden.

## Nachweise

* [Anmeldungen und Wiederanmeldung](../../tests/Feature/PushSessionLifecycleTest.php) mit vor der Änderung vier fehlgeschlagenen Prüfungen und zwei weiteren roten Tests zum beschränkten Zugang.
* [Versandlauf](../../tests/Feature/PushBatchTest.php) mit drei zunächst fehlgeschlagenen Tests. Für die größere Probe die Variable `AIRMIUS_QA_PUSH_BATCH=500` setzen. Der normale Prüflauf nutzt zwölf Nachrichten.
* Der erweiterte Lauf mit Versand, Gerätesitzungen, getrennten Konten, Zielen, Scheduler, Terminen, Trainingsplänen, Betriebsmonitor, Datenbankabfragen und externer Mitgliederschnittstelle bestand mit 112 Tests und 2.412 Zusicherungen.
* [Datenübernahme](../../tests/Feature/PushSessionMigrationTest.php) auf einer eigenen In-Memory-Verbindung mit den früheren Tabellendefinitionen, einer Geräteadresse und einem wartenden und einem versandten Auftrag. Beide Migrationen erhielten alle vorhandenen Felder und ließen die neue Zuordnung leer. Ein Test und zwei Zusicherungen bestanden.

Für die Auslieferung gilt die [Reihenfolge der beiden Migrationen](../PUSH_NOTIFICATIONS_RUNBOOK.md). Auf Produktionsdaten wurde nichts ausgeführt. Die Testdatenbank ersetzt keine Prüfung unter MariaDB und keine echte Zustellung über Firebase und APNs.
