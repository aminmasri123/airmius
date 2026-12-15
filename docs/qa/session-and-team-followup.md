# Push-Nachrichten und lange Teamlisten

15.12.2026 · Runde 32 · Lokale Prüfung mit synthetischen Konten, ohne produktive Daten, Firebase-Zugangsdaten oder externe Nachrichten.

## T06-05, T06-10, T06-11 und T34-05

Beim Tippen auf eine Push-Nachricht übernahm die App das mitgelieferte Ziel unmittelbar. Der Einstieg prüfte weder die Zuordnung zum aktuellen Konto noch bestätigte er den Lesestatus. Der Listener für geöffnete Nachrichten überlebte das Ende der App-Ansicht.

Die [Push-Verarbeitung](../../mobile/airmius_mobile/lib/core/airmius_push_inbox.dart) wartet beim Start auf Sitzung, Einstellungen und gegebenenfalls das Einführungsfenster. Eine Meldung braucht eine gültige Benachrichtigungs-ID. Beim Tippen prüft der vorhandene Lese-Endpunkt das Konto. Erst die zugehörige Antwort öffnet das Ziel. Bei einem vorübergehenden Fehler kann der Nutzer es erneut versuchen. Ein abgemeldetes, eingeschränktes oder gewechseltes Konto erhält keinen verspäteten Einstieg. Ein Login-Callback aus einer Nachricht löst keine Anmeldung aus.

Im Android-Vordergrund prüft ein Lesezugriff ohne Statuswechsel, ob die Meldung noch ungelesen ist. Ein kurzer Hinweis mit „Öffnen“ enthält keinen privaten Nachrichtentext. Auf iOS bleibt die native Präsentation aktiv. Nur ein ausdrückliches Öffnen bestätigt die Meldung. Die App merkt sich bis zu 128 Zustell- und Öffnungsereignisse der laufenden Sitzung. Ein Kontowechsel verwirft diese Liste und ersetzt den Navigationsverlauf und offene Hinweise.

Der Versand überspringt inzwischen gelesene Meldungen, etwa nach dem Öffnen im Web während der Ruhezeit. Pro Benachrichtigung setzt der Versand eine stabile Kennung für [Firebase auf Android](https://firebase.google.com/docs/reference/fcm/rest/v1/projects.messages) und [APNs auf iOS](https://developer.apple.com/library/archive/documentation/NetworkingInternet/Conceptual/RemoteNotificationsPG/CommunicatingwithAPNs.html). Die Android-Sichtbarkeit wechselt auf `PRIVATE`. Die Tests prüfen die versendeten Felder an einem simulierten Anbieter. Sie belegen weder das Verhalten des Sperrbildschirms noch den Rückruf bereits ausgelieferter Meldungen.

Die sechs [Flutter-Prüfungen](../../mobile/airmius_mobile/test/push_inbox_lifecycle_test.dart) starten die App mit lokalen Ereignisströmen. Sie öffnen die Rechnung V-41, prüfen den Zurückweg, eine doppelte Meldung, den Kontowechsel während einer Anfrage, einen verzögerten App-Start, einen fremden Eintrag, einen bereits gelesenen Eintrag und den Wiederanlauf nach HTTP 503. Die [PHP-Prüfung](../../tests/Feature/MobilePushDeliveryServiceTest.php) ergänzt die Zustellung vor dem Versand. Die 48 laufbezogenen PHP-Fälle waren grün.

Noch ausstehend sind echte Geräte mit FCM und APNs, Vordergrund, Hintergrund, beendeter Prozess und der Live-Abgleich zweier Geräte. Die allgemeine Prüfung der Suche nach einem Kontowechsel ohne Netz bleibt für weitere Arbeitsbereiche offen.

## T35-04 und T36-11

Der Einstieg über „Teams“ lud maximal 50 Teams. In der App fehlte der Seitenwechsel. Jetzt kann der Nutzer bei mehreren Seiten vor und zurück blättern. Bei langen Seiten gibt es die Navigation auch unter der Liste. Nach dem Öffnen einer Detailseite bleibt die vorherige Seite erhalten. Wird das letzte Team einer Seite entfernt, lädt die Aktualisierung die letzte vorhandene Seite. Gleichnamige Teams haben mit der ID eine stabile zweite Sortierung.

Im [Flutter-Test](../../mobile/airmius_mobile/test/team_navigation_followup_test.dart) bei 320 Pixeln lief die Kopfzeile vor der Änderung 9,4 Pixel über. Sie bricht jetzt um. Der Test scrollt zu Team 50, öffnet auf der zweiten Seite Team 51, geht zurück, lädt nach Wegfall dieses Teams neu und prüft beim Vereinswechsel eine neue erste Seite. 18 Tests zu Navigation, Rollen und Vereinsgrenzen bestanden.

Der [API-Test](../../tests/Feature/TeamListPerformanceTest.php) verwendet 300 Sportler in 15 Teams und ergänzt 36 weitere Teams. Am Schluss tragen alle 51 denselben Namen. Die zusammengeführten Seiten ergeben sämtliche Team-IDs genau einmal. Mit `QA_TEAM_METRICS=1` protokolliert der Test Anzahl, unkomprimierte JSON-Bytes, SQL-Abfragen und Zeit im lokalen Laravel-Prozess.

| Sicht eines Mitglieds | Teams | Byte | SQL-Abfragen | Millisekunden |
| --- | ---: | ---: | ---: | ---: |
| Vor der Erweiterung | 15 | 84.507 | 47 | 234,5 |
| Gleichnamige Teams, Seite 1 | 50 | 225.005 | 47 | 594,0 |
| Gleichnamige Teams, Seite 2 | 1 | 4.669 | 47 | 52,9 |

Einzelmessung unter Windows mit SQLite im Speicher bei parallelen lokalen Tests. Sie enthält keine Netzwerkstrecke und liefert keine Aussage zu P95, gleichzeitigen Nutzern oder Bildraten auf Geräten. Der Widget-Test verwendet eine eigene lokale Antwort mit je sechs Spielern. Weitere Teamauswahlen außerhalb der Teamübersicht müssen separat geprüft werden.
