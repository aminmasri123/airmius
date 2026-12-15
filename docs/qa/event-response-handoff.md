# Rückmeldung zu einem privaten Teamtermin

## Runde 26 am 15.12.2026

Der Test ergänzt T25-07 und T25-08. Im bisherigen Browserlauf in `tests/Browser/airmius.spec.mjs` folgte auf die Teilnahmeaktion ein Neuladen. `EventParticipationWebFlowTest` prüft die gespeicherte Absage und das Entfernen der Teilnehmerzeile. Ob der Eingabewert beim Zurückziehen im offenen Formular stehen bleibt, war damit ungeklärt.

### Befunde und Änderungen

- **Begründung im Web.** Das Mitglied konnte mit Leerzeichen keine Absage senden. Nach Absage mit Text verschwand das Feld. Ein weiterer Klick auf „Absage“ nahm die Rückmeldung zurück. Das Feld war direkt im selben Formular leer und die Absage gesperrt. Die API meldete keine eigene Antwort und eine leere Teilnehmerliste. Der Ersteller sah nach Aktualisierung ebenfalls keine Antwort. Der bestehende Erfolgsablauf in `Events/Show.vue` genügte.
- **Absage des gesamten Termins.** Der durchgestrichene Termin zeigte im ausgewählten Kalendertag nach der Absage noch „1 Zusagen“. Web und Flutter zeigen jetzt „Abgesagt“. Die Listen blenden nach der Absage die Kapazitätsanzeige aus. In Flutter entfällt auch die deaktivierte Aktionszeile. Die frühere Teilnahme bleibt im Datenmodell als Historie erhalten.
- **Flutter-Schnellantwort.** Die Liste sendete bei einer neuen Absage trotz Pflicht zur Begründung nur den Status. Die Detailansicht und die Liste verwenden nun denselben Dialog für den Grund. Beim Zurückziehen gibt es keine erneute Nachfrage.

### Ablauf und Testumgebung

Lokaler Stand vom 15.12.2026. Nur neue synthetische Konten pro Breite über `seed-workspace`, eigener Spiegel `tmp/qa15-learning` mit SQLite auf `127.0.0.1:44916`. Der Ersteller legt über die authentifizierte Wettbewerbs-API einen privaten Teamtermin mit Rückmeldepflicht an. Die beteiligten Konten öffnen im Web Kalender, Tag und Detail. Nach der zurückgezogenen Absage sagt das Mitglied zu. Der Ersteller prüft die Liste und sagt anschließend den Termin mit Grund ab. Beide öffnen Kalender und Detail neu. Beide Kalenderdateien enthalten `STATUS:CANCELLED`. Der API-Status ist `cancelled`, `can_join` ist falsch und die eigene aktive Antwort leer. Ein anderes Teammitglied aus einem fremden Verein erhält keinen Detailzugriff und keinen Treffer in der API-Liste.

- Edge und Playwright über `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/events.config.cjs tests/Browser/event-response-live.spec.mjs` mit isoliertem Vite-Build. Tablet 768 × 1024 und Smartphone 390 × 844 bestanden im gemeinsamen Lauf. Desktop 1440 × 900 bestand mit `AIRMIUS_QA_FLUTTER_BRIDGE=1`. Für alle drei Breiten wurden der leere Eingabewert und die Kalender beider Konten vor und nach der Absage geprüft. Die Screenshots liegen im lokalen Spiegel unter `eventc` und `evente`.
- `mobile/airmius_mobile/test_qa/event_response_bridge_test.dart` bestand im Desktop-Ablauf in vier getrennten Flutter-Sitzungen mit 390 × 844 und echter lokaler API. Das Mitglied öffnete nach dem Web-Rückzug den Tag, wechselte in die Liste, prüfte die Sperre bei Leerzeichen, sagte mit Grund ab und zog die Absage zurück. Der erneut geöffnete Dialog enthielt keinen Text und erlaubte kein Speichern. Nach der Web-Zusage bestätigte das Erstellerkonto eine Zusage per API und öffnete den Kalendertag. Nach der Terminabsage öffneten beide Konten den Tag, die Liste und das Detail. Beide sahen den Absagegrund und keine aktive Zusage. Der Test beschränkt den Klick auf das Kalenderraster, weil derselbe Titel auch im Suchfilter und im nächsten Termin angezeigt wird.
- PHP 8.4.27 mit `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `TEST_TOKEN=recruiting-r26` und Array-Mailer. `vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Feature/EventParticipationLifecycleTest.php tests/Feature/EventParticipationWebFlowTest.php tests/Feature/MobileEventApiTest.php` bestand mit 37 Tests und 473 Assertions.
- Flutter mit `test --no-pub --concurrency=1 test/event_calendar_window_test.dart test/event_last_place_test.dart` bestand mit vier Tests. Die gezielte Dart-Analyse der beiden Screens und des verbundenen Tests meldete keine Probleme.

- Ein ergänzender lokaler Desktoplauf mit einem weiteren privaten Teamtermin prüfte die Web-Liste über die Schaltfläche „Liste“ in beiden Konten. Der Eintrag zeigte „Abgesagt“, keine Zusagenzahl und keine Antworttasten. Der erste Selektor übersah das Symbol vor dem Schaltflächentext. Der Nachtest mit `tmp/qa15-learning/list-check.spec.mjs` bestand. Die Screenshots liegen im Spiegel unter `eventg`.

### Grenzen

Die Ergebnisse gelten für den beschriebenen deutschen Teamtermin. Die Web-Liste wurde separat nur auf Desktop geprüft. Keine allgemeine Aussage über konkurrierende Datenbankzugriffe, bereits bezahlte Teilnahmen oder Ersatzpersonen. Aktualisierung über erneutes Öffnen beziehungsweise Nachladen, ohne Echtzeittransport. Keine realen Geräte, Mailzustellung, Push-Zustellung oder Einbindung in einen externen Kalender.
