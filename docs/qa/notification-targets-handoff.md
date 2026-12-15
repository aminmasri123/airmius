# Benachrichtigungen und Fachziele · T06-04 und T06-07

15.12.2026 · Runde 29 · lokaler Arbeitsstand. Ergänzung zu [Modul 01, Runde 18](module-01.md) und den beiden Zeilen der [Web-Prüfmatrix](airmius-web-pruefmatrix.csv). Empfehlung für beide Webfälle **bestanden**.

## T06-04 · Erzeugte Nachrichten

Die frühere Probe hatte sieben vorbereitete Benachrichtigungen. Diesmal lösten getrennte, angemeldete Konten die Fachaktionen über die Laravel-API aus. Der Browser prüfte Empfänger, ungelesenen Zustand und Zieladresse, öffnete den Eintrag per Klick in der Webzentrale und prüfte Objekt und Lesestatus. Das Anlegen der Konten, Mitgliedschaften, des öffentlichen Kurses, der Einschreibung und des Veranstaltungstermins gehörte zur Testvorbereitung.

| Fachaktion | Erzeugte Meldung | Geprüftes Ziel |
|---|---|---|
| Aktives Vereinsmitglied als Spieler aufnehmen | `team.member_added` | Teamprofil mit Team-ID und Name |
| Vereinsrolle des Mitglieds ändern | `club.member.role_updated` | Profil des betroffenen Vereins |
| Gemeinsame Aufgabe zuweisen, Mitglied kommentiert | `club.task.assigned`, `club.task.comment` | Die konkrete Aufgabe beim Mitglied und bei der Leitung, trotz einer zweiten ähnlich benannten Aufgabe |
| Zweites Konto kommentiert einen Termin | `event.comment` | Richtiger Termin mit ID und Titel |
| Freundschaftsanfrage annehmen | `friend.accepted` | Profil der annehmenden Person |
| Freunde bestätigen Anfragen, Gruppe wird angelegt, weiterer Freund nimmt Einladung an | `chat.group_invite.accepted` | Betroffenes Gruppengespräch |
| Automatisch bewertete Kursaufgabe erstellen und richtige Antwort einreichen | `learning.assignment.graded` | Kurs mit Aufgaben- und Abgabe-ID sowie sichtbarem Aufgabentitel, Ergebnis `passed` |

Im Desktop-Vorlauf fehlte bei der echten Aufgabenmeldung die Web-ID. Eine angenommene Freundschaft führte wegen der gespeicherten Adresse nach `/friends`. Die Normalisierung gibt für diese Bestätigung das Personenprofil aus. Offene Einladungen behalten ihren Aktionsweg. Zuweisung, Kommentar, Fortschritt und Antwort auf eine Aufgabe verwenden Verein und Aufgaben-ID. Altbestände ohne gültige Aufgaben-ID öffnen die Vereinsliste der Aufgaben. Der Webclient fokussiert und kennzeichnet die passende offene oder erledigte Aufgabe. Flutter verlangte bisher für Aufgabenlinks keine Anmeldung und übergab die Aufgaben-ID nicht an die bereits vorhandene Detailansicht. Die App prüft jetzt die Anmeldung und öffnet die konkrete Aufgabe aus der berechtigt geladenen Liste.

## T06-07 · Konto und Verein

- Die Leitung wählte Verein B als Arbeitsbereich und erhielt eine Meldung zu einer Aufgabe in Verein A. Der berechtigte Direktlink zeigte die Aufgabe in A und benannte den weiterhin aktiven Verein B. „Verein wechseln“ aktivierte ausdrücklich A. Die Navigation behielt die Aufgabenansicht und entfernte die einzelne Aufgaben-ID aus der Adresse. Ein übernommener Verweis auf dieselbe Aufgabe im falschen Verein B zeigte keine Aufgabendetails.
- Ein nur in B berechtigtes Konto erhielt für Anzeige und Gelesen-Markierung der fremden Nachricht jeweils 404. Der Zugriff auf Aufgaben in A wurde abgewiesen. Die kopierte Zieladresse zeigte einen Hinweis zur Konto- und Vereinswahl ohne Titel oder Hervorhebung der fremden Aufgabe. Das Original blieb ungelesen, bis die berechtigte Leitung es öffnete. Die bisherige Gegenprobe für fremde Webänderungen (403), Rechteentzug und Anmeldung lief mit.
- Die bestehende serverseitige Berechtigungsprüfung bleibt maßgeblich. Eine berechtigt einsehbare Aufgabe verlangt keinen erzwungenen Wechsel der globalen Arbeitsumgebung. Bei fehlendem Zugriff oder fehlender Aufgabe zeigt Flutter einen Hinweis zum passenden Konto und Verein. Es öffnet weder ein Detailblatt noch automatisch die Aufgaben eines anderen Vereins.

## Nachweise und Grenzen

- **Edge und Laravel, 15/15 in 5,4 Minuten.** Lokaler Spiegel auf `127.0.0.1:44917` mit isolierter SQLite, synthetischen Konten, simuliertem Mailversand und blockierten externen Browseranfragen. Mit `QA_NOTIFICATION_TARGETS=1` lief `node node_modules/@playwright/test/cli.js test -c tmp/qa15-family/live.config.cjs tests/Browser/notification-transitions-live.spec.mjs --grep "T06-04|T06-07" --workers=1`. Je fünf Fälle bei 1440 × 900, 768 × 1024 und 390 × 844. Die zwei kleineren Breiten nutzten Touch-Emulation. Im gewohnten Browser-QA-Aufbau ist derselbe Spec-Filter mit dem vorhandenen Seed `seed-search` nutzbar. Die optionale JSON-Ausgabe ist auf den eigenen Spiegel beschränkt.
- **Vue, 1/1.** `node --test tests/Frontend/club-cockpit-context.test.cjs` mit `QA_EDGE` auf das lokale Edge. Der Test prüft Vereinswechsel, alte Antworten und Rechteentzug. `node --check tests/Browser/notification-transitions-live.spec.mjs` fehlerfrei.
- **PHP 8.4.27, 51/51 und 753 Assertions.** `APP_ENV=testing`, temporärer Testschlüssel, `TEST_TOKEN=qa29notifications`, SQLite `:memory:`, Array-Mailer und synchrone Testqueue. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped` mit den Dateien in `tests/Feature` für NotificationTaskTargetTest, NotificationRoutingContractTest, NotificationAccountIsolationTest, NotificationCenterFeatureTest, ClubTaskApiTest, MobileDeepLinkContractTest und LearningAutomaticAssignmentTest. Der erste Lauf ohne Testschlüssel konnte die verschlüsselten Webabläufe nicht ausführen.
- **Flutter, 37/37.** Aus `mobile/airmius_mobile` mit `QA_NOTIFICATION_TARGETS_DIR` auf den absoluten Spiegelordner und `flutter test --no-pub --concurrency=1 --reporter expanded test/notification_targets_test.dart test/notification_account_test.dart test/notification_push_transition_test.dart test/club_task_editor_test.dart test/learning_assignment_notification_test.dart`. Im Erstversuch blieb im Test ein Timer der automatischen Push-Anmeldung offen. Die synthetische Sitzung deaktiviert diese Anmeldung. Gezielter Nachlauf mit zusätzlichen ID-Prüfungen an den Zielwidgets 10/10, separater Standardlauf ohne JSON 4/4. Die Zahlen überschneiden sich. Format und Dart-Analyse für die vier geänderten Dart-Dateien ohne Befund.

Flutter nutzte die aus dem Browserlauf gespeicherten synthetischen API-Antworten über einen Testtransport. Alle sieben Typen wurden über die echte Nachrichtenliste geöffnet und an den Zielwidgets anhand der IDs geprüft. Für die Vereinsaufgabe wurden auch Vereinsdaten, Aufgabenliste und Detailblatt geprüft. Bei den sechs übrigen Zielen beschränkt sich der App-Nachweis auf Navigation und Objektübergabe. Der Test prüft dort keine weiteren Detailabfragen. Kontoablehnung und fehlende Aufgabe wurden in der App simuliert. Kein physisches Gerät, kein externer Push, kein Livezugriff und kein neuer Nachweis für die plattformweite Synchronisation des Vereinswechsels.
