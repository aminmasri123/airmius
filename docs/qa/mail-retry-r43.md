# T34-10 · Administration des Mailversands · Runde 43

Stand 15.12.2026 im lokalen Arbeitsbaum `chat-upload-hotfix`. Synthetische Konten, PHP 8.4, Laravel mit `APP_ENV=testing`, separatem `TEST_TOKEN`, SQLite `:memory:` und ausschließlich dem In-Memory-Transport `array` bzw. Mail-Fakes. Ausgehende HTTP-Aufrufe im neuen Feature-Test gesperrt. Kein realer Versand.

## Beobachtung und Korrektur

Die bisherigen API-Methoden werteten auch eine Web-Rückleitung nach einem Fehler als `processed=true`. Web und API prüfen jetzt gemeinsam den Rückgabewert des Mailtransports. Ein Abbruch im Versandereignis und eine Ausnahme führen in der API zu HTTP 422 ohne positive Empfangsbestätigung. Web zeigt den Fehler beim Absender oder bei der Zustellung. Ein fehlendes Recht führt weiterhin zu HTTP 403. Die technischen Fehlerdetails gelangen weder in die Antwort noch als neue Transportdiagnose in Fehlerzeile oder Prüfprotokoll.

Manuell wiederholbar sind nur fehlgeschlagene oder übersprungene Einträge mit unterstütztem Nachrichtentyp, aktueller passender E-Mail-Adresse und bei Rechnungen bestehender Zuordnung über `MailInvoiceRecipient::find`. Der Server reserviert die ursprüngliche Zeile vor dem Versand als `processing`. Das Erledigen prüft die Zeile unter Sperre erneut. Ein Transportfehler macht dieselbe Zeile wieder bearbeitbar. Bei Erfolg erhält sie den Zustand `resolved` und einen getrennten Versandbeleg mit Verweis auf den ursprünglichen Eintrag.

Beide Oberflächen blockieren überlappende Eingaben. In Flutter dürfen schreibende Mailcenter-Aufrufe weder in die Offline-Warteschlange noch nach Verbindungsfehlern automatisch erneut abgeschickt werden. Ein leeres Ersatzpasswort behält das bisherige Passwort. Ein absichtlich gesetztes Passwort behält seine Leerzeichen am Rand und verschwindet nach dem Absenden aus der Webeingabe.

## Gezielte Nachweise

- `php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/AdminMailRetryTest.php tests/Feature/MailCenterControllerTest.php tests/Feature/MobileAdminMailApiTest.php tests/Feature/MailDeliveryListParityTest.php` ergab 23 bestandene Tests und 400 Assertions. Die fünf neuen Fälle enthalten unter anderem die sechs gesperrten Zustände, geänderte Adresse, fehlenden Empfänger, geänderten und wiederhergestellten Rechnungseigentümer, mangelnde Berechtigungen, Fehlermeldung ohne Diagnose, Abbruch des Versandereignisses, zweite Anforderung während reservierter Zustellung, erneuten Aufruf nach Erfolg und optionale SMTP-Felder. Das Passwort blieb verschlüsselt gespeichert und wurde in der API-Antwort nicht ausgegeben.
- `node --test --test-concurrency=1 tests/Frontend/adminMailRetry.test.mjs` ergab 2 bestandene Tests. Vue-Kompilierung und Aufrufe der Originalaktionen mit lokalem Inertia-Testdouble. Doppelanforderung, Fehlerzuordnung, Kategorie, Feldleerung und Auslassen eines leeren Passworts geprüft.
- In einer eigenen Flutter-Kopie ergab `flutter test --no-pub --concurrency=1 --reporter=expanded test/admin_mail_retry_test.dart test/admin_mail_pagination_test.dart` 3 bestandene Tests. Bei 390 × 844 wurde die Wiederholung mit negativer und positiver Bestätigung bedient. Für Testversand, Wiederholung und Absenderänderung gab es offline null Aufrufe, nach abgebrochener Verbindung je einen Versuch. `dart analyze lib/screens/admin_mail_center_screen.dart lib/core/airmius_service_container.dart test/admin_mail_retry_test.dart` ohne Befund.

## Grenzen

Die Transportbestätigung belegt die Annahme durch den lokalen Transport. Die Zustellung an externe Postfächer und ein Antwortverlust nach Annahme durch einen realen SMTP-Server bleiben ungeprüft. Ein zweiter Aufruf im Versandereignis simuliert die Überlappung. Es liefen keine parallelen produktiven Datenbankverbindungen. Bei Abbruch zwischen erfolgreichem Transport und Speicherung des Belegs bleibt die Reservierung zur Prüfung bestehen. Die Webtests dieses Nachlaufs prüfen Laravel-HTTP und Vue-Aktionen getrennt. Es gab keinen verbundenen Browser- oder Geräteversand.

## Ergänzung zum Versand im Hintergrund

Auch die Warteschlange prüft die Rechnungszuordnung beim Versand neu. Eine inzwischen fremde Rechnung wird übersprungen. Der Statuswechsel einer Rechnung gibt den bisherigen Zustand als benannten Eintrag weiter. Fehlermeldungen aus dem Transport, Empfängeradressen und der Schlüssel für den Doppelversandschutz entfallen in den neuen Protokollzeilen des transaktionalen Versands. Historische Protokolle und benötigte Zustelladressen im Mailverlauf bleiben erhalten. `MailPrivacyRerunTest` prüft den Zuordnungswechsel und die Trennung von Diagnosen und Adressdaten.
