# Schutzpostfach in Web und Flutter · Runde 41

Stand 15.12.2026 im lokalen Arbeitsbaum `chat-upload-hotfix`. Ergänzung zu [Runde 40](support-lists-r40.md) für T39-07, T33-21, T35-01 und T35-02. Geprüft wurde der authentifizierte Weg über „Support & Hilfe“ mit der Kategorie „Sicherheit & Schutz“. Das öffentliche Formular hat eigene Regeln.

## Befunde und Korrekturen

* Vor der Korrektur blieben bei einem PATCH mit `conflict_user_ids` bereits zugewiesene Bearbeitende trotz ihres Ausschlusses eingetragen. Der API-Test erhielt 200. Der Server prüft jetzt die resultierende Zuweisung auch bei ausgelassenem Feld. Ein Widerspruch ergibt 422 und keinen neuen Audit-Eintrag. Der atomare Ausschluss mit gleichzeitiger Aufhebung der Zuweisung gelingt.
* Eine anonyme Schutzmeldung gab eine Antwortmöglichkeit frei. Der Server quittierte eine Nachricht ohne In-App-Empfänger mit 201 und konnte so den Fall auf „Wartet auf deine Antwort“ setzen. Detail und Schreibweg verlangen jetzt für Schutzmeldungen ein zugeordnetes Konto und erlaubte Rückfragen. Ohne diese Bedingungen ist `can_reply` falsch und der POST liefert 422. Interne Bearbeitung und Notizen bleiben möglich. Auch eine für Rückfragen freigegebene öffentliche Kontaktadresse begründet keinen Kontobezug. Die manuelle Statusauswahl und die Rechtevergabe bleiben unverändert.
* Der Längenvergleich vom 15.12.2026 ergab einen Unterschied zwischen `SupportTicketController` und den Formularen. HTML-Längenattribute und Dart `.length` zählen UTF-16-Einheiten. Die Laravel-Validierung zählt Unicode-Codepoints. Bei 159 Buchstaben mit folgendem Emoji ließ die bisherige Webgrenze keinen Platz für das Emoji. In der App konnte ein Text mit acht Buchstaben und Emoji die lokale Mindestlänge erfüllen und beim Speichern scheitern. Die authentifizierten Formulare erhalten die vollständige Eingabe und prüfen sie nach dem Trimmen. Zu kurze Antworten erhalten eine sichtbare Rückmeldung.
* Die Flutter-Bestätigung versprach auch bei einer internen Antwort eine E-Mail. Der tatsächliche Weg über `storeMessage` legt die Antwort im Verlauf ab und benachrichtigt in der Anwendung. Die Bestätigung verweist in Deutsch, Englisch, Französisch und Arabisch auf den Verlauf. Der gesonderte Gastkontakt bleibt davon unberührt.

## Nachweise je Prüffall

| Fall | Geprüfter Weg und Beobachtung |
| --- | --- |
| T39-07 | Mitglied meldet im Web an Verein A. Das Schutzteam findet und öffnet die Meldung. Die Leitung hinterlegt eine interne Notiz und weist eine berechtigte Person zu. Diese antwortet in Flutter. Das Mitglied sieht die Antwort und den Status, keine interne Notiz. Es antwortet im Web. Die Leitung öffnet den aktualisierten Verlauf und schließt den Vorgang. Nach erneutem Laden ist die Antwort lesbar, die Eingabe entfällt. Gewöhnlicher Support sieht keine dieser Meldungen und kann im selben Verein die gesondert angelegte technische Anfrage beantworten. |
| T39-07 · Rollen | Laravel prüft zusätzlich Leserecht ohne Antwort oder Änderung, verweigerten Abschluss ohne Abschlussrecht, nicht zuweisbare Personen, Konfliktausschluss, Duplikaterkennung und eingeschränkte Benachrichtigungen. Das normale Supportkonto erhält 403 für das Schutzpostfach. Die Schutzrolle in Verein B sieht dort keine Treffer von A und darf deren Detail weder lesen noch ändern. Die Kontaktadresse einer öffentlichen Meldung gibt einem gleichnamigen Konto keinen Zugriff. |
| T33-21 | Bei 26 vorbereiteten und einer frisch eingereichten Meldung öffnen Web und Flutter über die Auswahl des Schutzpostfachs Seite 2, prüfen den ältesten Fall, suchen nach dem Anfang des langen Betreffs und öffnen den einzelnen Treffer. Die Liste zeigt zunächst 25 und danach zwei Fälle. Die API prüft zudem die Nummernsuche. Der gemeinsame Stand enthält die parallel paginierte Vereinsauswahl. Diese kleine Fixture belegt keinen Wechsel über 100 Vereine. |
| T35-01 | API, Edge und Flutter prüfen Leerzeichen und Überlängen, eine neunstellige Nachricht mit Emoji, Korrektur, die zulässigen Grenzen für Betreff 1 und 160 sowie Nachricht 10 und 10.000. Bei Antworten sind Leerzeichen, ein einzelnes Emoji und 10.001 Zeichen ungültig. Eine Antwort mit zwei Codepoints erreicht aus Flutter den Webverlauf. Die Obergrenze von 10.000 bei Antworten ist per API und normalem Web-Support geprüft. |
| T35-02 | Durchgehende Zeichenketten mit Ü, Ä, ö, É und Emoji werden zwischen Eingabe, Liste, geöffneter Nachricht und Antwort verglichen. Die Browserprüfung kontrolliert horizontale Überbreite nach Erstellung, Bearbeitung und erneuter Anzeige. Die Widgettests scrollen auch bei 10.000 Zeichen bis zum Antwortfeld. |

## Ausführung

Der verbundene Lauf bestand in Edge dreimal mit jeweils zwei Flutter-Widgettests gegen dasselbe lokale Laravel und dieselben synthetischen Konten. Der Desktop lief separat mit `--project=desktop` in 45,3 Sekunden, Tablet und Smartphone mit `--project=mobile --project=tablet` in 46,6 und 51,0 Sekunden. Die Ansichten beider Clients waren 1440 × 900, 768 × 900 und 390 × 900 Pixel groß. Im ersten Testentwurf wurde die Antwort unter einer sehr langen Nachricht vor dem Abschluss des Scrollens angetippt. Der Nachlauf scrollt nach dem Fokussieren erneut zur sichtbaren Schaltfläche und prüft die gespeicherte Antwort im zweiten Client.

Zur Gegenprobe reproduzierte ein isoliertes Edge-Dokument die bisherigen HTML-Attribute. Beim Befüllen von `input[maxlength=160]` mit 159 Ü und einem Emoji blieben 159 Zeichen ohne das Emoji übrig. Bei `textarea[minlength=10]` galten acht é und ein Emoji bereits als gültig. In der verbundenen Fassung wurde der lange Betreff einschließlich Emoji gespeichert und der zu kurze Text vor einem POST zurückgewiesen.

Weitere 13 von 13 Flutter-Regressionstests bestanden im selben SDK-Spiegel mit `flutter test --no-pub --concurrency=1 --reporter=expanded test/admin_support_pagination_test.dart test/support_inbox_notification_test.dart test/support_ticket_lifecycle_test.dart`.

Windows, PHP 8.4.27, PHPUnit 11.5.56, SQLite, lokales Edge, lokales Flutter-SDK und bereits installierte Abhängigkeiten. Der erste Lauf vor der Serverkorrektur hatte zwei gezielt reproduzierte Fehlschläge bei drei Tests mit 87 Assertions. Der vollständige PHP-Nachlauf mit den zusätzlichen Grenz- und Kontaktfällen bestand mit 68 Tests und 1.402 Assertions. Die lokale PHP-Konfiguration meldete beim Start zwei veraltete Session-Optionen.

```powershell
$env:TEST_TOKEN = 'r41-safety'
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:MAIL_MAILER = 'array'
$env:CACHE_STORE = 'array'
$env:SESSION_DRIVER = 'array'
$env:QUEUE_CONNECTION = 'sync'
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result tests/Feature/SafetyInboxWorkflowTest.php tests/Feature/SupportTicketApiTest.php tests/Feature/SupportInboxNotificationTest.php tests/Feature/SupportTicketLifecycleTest.php tests/Feature/SupportInboxFilterTest.php tests/Feature/SupportCenterWebTest.php tests/Feature/ClubSupportAccessContractTest.php tests/Feature/MobileSupportContactTest.php tests/Feature/LocalizationIntegrityTest.php
```

Für die verbundene Wiederholung eine eigene Shell mit PHP im Pfad, `FLUTTER_ROOT` für das lokale SDK und freiem Port 44941 verwenden. Die Fixture erzeugt bei Bedarf eine eigene SQLite-Datei unter `tmp/qa41safety` und pro Ablauf neue Testkonten. Beide Clients prüfen vor dem Login die Kennungen `isolated-sqlite` und `safety-inbox`.

```powershell
$env:TEST_TOKEN = 'r41-safety'
$env:AIRMIUS_QA_SAFETY_INBOX = '1'
node tests/Fixtures/SafetyInbox.mjs setup
node --max-old-space-size=6144 node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/qa41safety/public/browser-qa-build
node node_modules/@playwright/test/cli.js test -c tests/Fixtures/SafetyInbox.config.cjs
```

Für diesen parallelen Durchlauf wurde der lokale Vite-Teilbuild `node tmp/qa41safety/build.mjs` für die benötigten Seiten verwendet. Die angegebene vollständige Build-Variante ist für die Wiederholung vorgesehen. Der Standardlauf verwendet `mobile/airmius_mobile`. Hier lief eine identische Kopie der geprüften Flutter-Quellen mit lokalen Abhängigkeiten unter `tmp/qa41safety/mobile` und `AIRMIUS_QA_SAFETY_MIRROR=1`. Das Widget verbindet sich über das echte lokale API-Login und die normale HTTP-Anbindung. `dart analyze lib/screens/support_helpdesk_screen.dart test_qa/SafetyInbox/safety_inbox_bridge_test.dart lib/core/airmius_l10n.dart` meldete keine Befunde.

## Grenzen

Alle Konten, Vereine und Texte sind synthetisch. Mailversand ist abgefangen und der lokale Server verhindert ausgehende Laravel-HTTP-Anfragen. Kein echter Versand, keine produktiven Daten, kein mobiles Gerät, keine Prüfung einer externen Zustellung. Die verbundenen Abläufe liefen in deutscher Sprache. Die anderen Sprachen erhielten eine statische Lokalisierungsprüfung. Der öffentliche Meldeweg wurde hier nur per API geprüft. Im Schutzpostfach ist keine Exportaktion vorgesehen. Die Ergebnisse beziehen sich auf den Supportbereich und schließen weder andere Listen noch andere Formulare ab.
