# Geplante Chatnachrichten und Kanalzugriff · Runde 42

Stand 15.12.2026 im lokalen Arbeitsbaum `chat-upload-hotfix`. Ergänzung zu [Routenabdeckung](route-coverage-followup.md) und [Zeitsteuerung](scheduler-coverage-followup.md). Der Test bezieht sich auf den Chat. Andere Arbeitsbereiche und Formulare sind damit nicht vollständig geprüft.

## Reproduzierte Befunde

Der erste Lauf von `ChatScheduledDeliveryTest` hatte sechs Fehlschläge bei sieben Tests und 117 Assertions. Fünf davon waren Produktfehler. Der sechste beruhte auf einer noch gültigen Teamzuordnung des Testkontos.

- T34-05. Die Chatliste zeigte die geplante Startnachricht nur ihrem Verfasser. Über den Detailweg `GET /api/v1/chat/messages/{message}` erhielt ein anderes Chatmitglied trotzdem den Text vor der Veröffentlichung mit HTTP 200. Das widersprach dem Hinweis in `Auth/Dashboard/Chat/Index.vue`, dass nur der Verfasser die Planung sieht. Der Detailabruf und Reaktionen auf noch geplante Nachrichten liefern jetzt 404. Eigene Pläne aus einer früheren Gruppenmitgliedschaft erscheinen nach Wiedereintritt weder im Web noch in der App.
- R30-14. Die reguläre Sendeprüfung in `ChatService::sendMessage` berücksichtigte die aktuelle Freigabe. Der Sofortversand antwortete nach einer Blockierung mit 201. Auch der zeitgesteuerte Weg stellte den gesperrten Fall zu. Beide Wege prüfen den gesperrten Datensatz und die aktuellen Beteiligten, Schreibregeln, Gesprächsfreigabe, Gruppeneintritt und Direktnachrichtenfreigabe vor Veröffentlichung. Beim Entzug liefert der manuelle Weg 403. Die Zeitsteuerung überspringt den Eintrag und erreicht auch den nächsten fälligen Fall bei Limit 1. Der abgelehnte Plan bleibt geplant und wird bei späteren Läufen erneut auf die dann geltende Berechtigung geprüft.
- R30-14. Bei einer zwischenzeitlich jüngeren Nachricht lieferte der App-Abruf mit `after_id` für die nachträglich gesendete Planung null Treffer. Wurde ein Plan durch den Nachrichtenstand oder eine frühere Löschmarke überholt, bekommt die Veröffentlichung jetzt eine aktuelle ID. Der Ablauf verschiebt die bestehenden Beziehungen in derselben Transaktion und entfernt die alte Planung per Soft Delete. Der Test prüft synthetische Dateizuordnung, Meldung, Moderationsmarkierung, Reaktion, Ausblendung, einen Empfänger und genau ein Sendeereignis. Im regulären Fall bleibt die ID erhalten. Die Delta-Abfrage bleibt unverändert.
- T35-12. „Verlauf leeren“ konnte die eigene noch geplante Nachricht im API-Versand mit 404 blockieren. Die Verlaufsmarkierung bezieht sich jetzt auf bereits veröffentlichte Nachrichten. Die neue Option `scheduled_only=1` beim Abbrechen verhindert, dass ein überholter Abbruch eine bereits gesendete Nachricht löscht. Gewöhnliches Löschen und ältere Clients ohne Zusatzparameter behalten ihre Aufrufform.
- T35-12. Beim expliziten Offlinebetrieb gab der Flutter-Transport vor der Korrektur für Sofortversand `{"queued":true}` zurück. Die App speichert diese Aktion und den ausdrücklich auf eine Planung beschränkten Abbruch jetzt nicht zur späteren Ausführung. Ein gewöhnlicher DELETE bleibt unverändert. Die bestehende Sperre für den Präfix `/api/v1/auth/` umfasst auch den Social-Login-Austausch und gilt ebenso beim Laden der Warteschlange.

## Ergebnisse und Wiederholung

**R30-14.** Die echten POST-Routen `/messages/{message}/send-now` und `/api/v1/chat/messages/{message}/send-now` liefern dem Verfasser 201. Weder ein anderes Chatmitglied noch ein fremdes Konto kann die Planung absenden. Wiederholungen im selben oder im jeweils anderen Client ergeben 422 bei bereits veröffentlichter ID oder 404 bei einer abgelösten Plan-ID. Der spätere Scheduler-Lauf erzeugt keine zweite Zustellung. Beide Erstellrouten wurden mit einer zukünftigen Startnachricht und anschließendem Abbruch über den anderen Client geprüft.

**T36-07.** Der Test verwendet die registrierten Kanalregeln und den Laravel-Reverb-Treiber zum lokalen Signieren mit Platzhalterschlüsseln. `GET`, `POST` und `HEAD /broadcasting/auth` wurden für die sechs privaten Kanäle Gespräch je Mitglied, eigene Chats, eigene Benachrichtigungen, eigener Status, Vereins- und Teamereignisse geprüft. Erlaubt ergibt 200, fremd 403. Bei GET und POST wurde die Signatur geprüft. Nach Entfernung aus dem Gespräch, Entfernung aus dem Team und inaktiver Vereinszuordnung verweigern alle drei Methoden die betroffenen Kanäle. Der Befund des ersten Versuchs mit inaktiver direkter Vereinszuordnung und weiterhin aktiver Teamzuordnung folgt der bestehenden Regel in `ClubActiveMembership::allows`. Kein Rollenwechsel und keine Änderung dieser Regel. Die Prüfung umfasst die Anmeldung. Offene Websocket-Verbindungen oder direkte Ereigniszustellung werden in diesem Lauf nicht simuliert.

**T34-05 und T35-12.** Flutter prüft bei 390 × 844 mit synthetischem Transport eine verspätete Rückmeldung nach Sitzungswechsel, die nächste Aktualisierung nach Rechteentzug, eine fremde Planung, ein anderes Gespräch, Doppeltipp, Erfolg mit neuer ID und den ausdrücklichen Abbruch. Die Bestätigung einer alten Sitzung wird im neuen Konto nicht angezeigt. Der App-Versand prüft den zurückgegebenen Absenderbezug und das Gespräch. Der HTTP-Vertrag wurde getrennt in Laravel geprüft.

Der verbundene lokale Edge-Test arbeitet in zwei Browserkontexten auf demselben Direktchat. Zwei synthetische Planungen und eine danach veröffentlichte Nachricht werden lokal vorbereitet. Das Gegenkonto sieht zunächst nur die bereits gesendete Nachricht. Während der erste Sofortversand angehalten ist, sind beide Aktionen des Eintrags gesperrt. Ein Doppelklick führt zu einem einzigen POST. Der andere Eintrag wird ausdrücklich abgebrochen. Nach Neuladen sieht der Empfänger ausschließlich die freigegebene Nachricht zusätzlich. Der verbundene Lauf bestand bei 1440, 768 und 390 Pixeln Breite. Im ersten Versuch fand der Test die Schaltfläche wegen des zusätzlichen Symbols im zugänglichen Namen nicht. Der korrigierte Selektor löste den Versand tatsächlich aus.

Im ergänzenden Test mit Browser-Zurück und Vorwärts vor dem absichtlichen Versand blieben beide Planungen verfügbar. Es gab dabei keinen Versand und keinen Abbruch. Nach den beiden ausdrücklichen Aktionen und erneutem Laden blieb die bestätigte Nachricht auch beim Verfasser sichtbar. Die abgebrochene Planung war entfernt. Alle drei Breiten bestanden erneut in 19,8, 20,0 und 19,6 Sekunden.

Windows, PHP 8.4.27 mit SQLite `:memory:`, eigener `TEST_TOKEN`, kein externer Dienst. PHPUnit 11.5.56 bestand mit **63 Tests und 1.078 Assertions**. Die lokale PHP-Konfiguration meldete zwei veraltete Session-Optionen.

```powershell
$env:TEST_TOKEN = 'r42-chat'
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:MAIL_MAILER = 'array'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result tests/Feature/ChatScheduledDeliveryTest.php tests/Feature/ChatSecurityTest.php tests/Feature/MobileChatMessageApiTest.php tests/Feature/MobileChatRealtimeContractTest.php tests/Feature/SchedulerDueEffectsTest.php
```

Dart-Analyse der vier Dateien ohne Befunde und **13 von 13 Flutter-Tests** im lokalen SDK-Spiegel aus Runde 41 mit aktualisierten Chatquellen. Für eine Wiederholung im Flutter-Projekt mit vorbereiteten lokalen Abhängigkeiten gelten die folgenden Befehle.

```powershell
dart analyze lib/core/airmius_service_container.dart lib/screens/chat_detail_screen.dart lib/core/airmius_api_client.dart test/chat_scheduled_delivery_test.dart
flutter test --no-pub --concurrency=1 --reporter=expanded test/chat_scheduled_delivery_test.dart test/chat_send_recovery_test.dart
```

Für den Weblauf wurden die isolierten Testkonten aus Runde 41 im separaten, temporären Ordner `tmp/qa42chat` mit eigener SQLite-Datei, abgeschaltetem Mailversand, lokalem Vite-Teilbuild und Port 44942 verwendet. Der Browser lief gegen echte Laravel-Routen. Die temporären Hilfsdateien liegen außerhalb des Patches. Der oben beschriebene Ablauf dient der manuellen Wiederholung. Die dauerhaften Regressionstests liegen in `tests/Feature/ChatScheduledDeliveryTest.php` und `mobile/airmius_mobile/test/chat_scheduled_delivery_test.dart`.

Keine Provider, produktiven Konten, echten Geräte oder Push-Prüfung. Das zeitlich versetzte Doppelklicken und die erneuten Requests sind keine Lastprüfung paralleler Datenbanktransaktionen. Der Scheduler-Test betrifft die fachliche Verarbeitung. Ein alter Client kann den zusätzlichen Schutz gegen einen bereits überholten Abbruch erst nutzen, wenn er das neue Abbruchmerkmal mitsendet.
