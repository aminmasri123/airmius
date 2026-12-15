# Nutzer, Mitglieder und Verwarnungen in der Verwaltung

**15.12.2026 · Runde 48 · T33-21, T34-05, T35-01/02/04/12**

Geprüfter Stand war der Arbeitsbaum `chat-upload-hotfix` in lokalen Testkopien. Grundlage sind die noch offenen Rückwege für `/admin/members` und `/admin/users` aus [Runde 45](admin-lists-r45.md). Beide Adressen verwenden dieselben Nutzerakten. Es geht hier um Plattformkonten, nicht um die Mitgliederverwaltung eines einzelnen Vereins.

## Befunde und Änderungen

- Beim Bearbeiten gingen Webadresse, gewählter Reiter, Filter und Seite verloren. Beim Blättern der Inaktiven aktualisierte eine Teilabfrage nur die normale Nutzerliste. Dieselbe Seite zeigte bei fehlendem `system.manage` außerdem die falsche Reiterauswahl. Beide Adressen behalten nun beim Speichern und Abbrechen die jeweils aktiven, serverseitig zugelassenen Listenparameter. Fremde Rücksprungziele werden verworfen. Leere letzte Seiten nach einer Änderung führen zur letzten belegten Seite. Bei der Inaktivitätsliste ist die Nutzerakte nun auch im Web erreichbar.
- Die allgemeine Freigabe für Administratoren griff vor der bereits bestehenden Zielprüfung aus `UserPolicy::update`. Im lokalen Test mit gültigem zweitem Faktor konnte ein gewöhnlicher Administrator die Bearbeitungsdaten eines Superadmins abrufen (HTTP 200). Der Controller prüft die bestehende Regel beim Öffnen, vor der Änderung und noch einmal am gesperrten Datensatz. Der Nachtest ergibt 403 für Lesen der Bearbeitungsdaten und Schreiben. Ein normales Ziel bleibt erreichbar. Die Listen tragen die Entscheidung pro Konto auch bei Verwarnungen und Inaktivität. Die Freigaberegeln für Trainer und die Rollen bleiben unverändert.
- Flutter aktualisiert die Liste nach der Rückkehr einschließlich Abbrechen und verweigerter Änderung. Sitzung und angezeigte Akte sind gekoppelt. Die Eingabeprüfung erfasst auch herausgescrollte Felder. Sie zählt Unicode-Codepunkte und erhält zu lange Eingaben zur Korrektur. Der Statusfilter wird nur bei normalen Nutzern angezeigt.
- Die Prüfung des Inaktivitätshinweises lief gegen einen simulierten Versand. Ein Fehlschlag hinterließ keinen Erfolgszeitpunkt. Die Wiederholung markierte genau das ausgewählte Konto. Ohne Berechtigung blieb die Liste leer und der Versuch endete mit 403. Es gab keinen echten Versand.

## Verbundener Weblauf

Lokaler Laravel-Server in `r41-web`, isolierte SQLite-Datei in `tmp/qa48users`, nur `127.0.0.1:45220`, gesperrte Fremdressourcen und WebSockets. Die temporäre Playwright-Spec nutzte Edge mit deutscher Oberfläche und je Breite einen frischen synthetischen Datensatz aus `Tests\Fixtures\AdminMemberNavigationSamples`. 3/3 bestanden bei 320 × 640, 768 × 1024 und 1440 × 900. Der temporäre Aufbau ist kein Teil des zentralen Runners.

1. Mit `users.view`, `users.edit` und `system.manage` anmelden. Unter `/admin/users` nach dem Datensatzschlüssel suchen, aktiv wählen und aus 26 Treffern Seite 2 öffnen. Den ältesten Treffer bearbeiten. Nur Leerzeichen im Namen und 1001 Basketball-Emoji in der Biografie verursachen zwei Feldfehler und bewahren die Eingabe. Korrigieren, „München 🏀“ speichern und die gefilterte Folgeseite prüfen.
2. Unter `/admin/members` die nach Suchbegriff und Kategorie gefilterten Verwarnungen auf Seite 5 öffnen. Bei 101 Hinweisen führt der letzte zur gleichen Akte. Die erste Änderung prüfen, „Änderung 🏀“ speichern und die Anzeige „5 / 5 · 101“ kontrollieren.
3. Unter `/admin/users` die nach Schlüssel und Stufe 12 gefilterten Inaktiven öffnen, Seite 2 anklicken, einen neuen Text verwerfen und die Akte erneut öffnen. Die vorherige Biografie bleibt erhalten. Erneut speichern, Filter und Treffer nach Neuladen prüfen.
4. Dem synthetischen Konto zuerst `users.edit` entziehen und neu laden. Die Aktion verschwindet und der direkte Aufruf der Bearbeitungsseite liefert 403. Nach Entzug von `system.manage` bleibt die normale Nutzersuche anstelle der Inaktivitätsauswahl.

## Wiederholbare Tests

PHP 8.4, Laravel im Testmodus mit eigenem `TEST_TOKEN`, SQLite `:memory:`, blockierten externen HTTP-Aufrufen im neuen Test sowie simulierten Benachrichtigungen. **27 Tests, 522 Assertions bestanden**, darin vier neue Tests. Die sechs Kombinationen aus den zwei Adressen und drei Reitern sind serverseitig geprüft. Weitere Gegenproben umfassen einen unsichtbaren Namen, 1000 und 1001 Emoji, das Wegfallen des letzten Treffers, fehlende Abo- und Änderungsrechte und das geschützte Zielkonto.

```sh
php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/AdminMemberNavigationTest.php tests/Feature/AdminMemberWarningsTest.php tests/Feature/AdminManagementBoundaryTest.php tests/Feature/MobilePlatformAdminApiTest.php
```

Flutter in separater lokaler Kopie mit vorhandenem Paketcache. **4/4 Fachtests und 4/4 bestehende Widget-Tests bestanden**, Analyse ohne Hinweise. Die neue Testansicht nutzt 320 × 940. Abgedeckt sind das Wiederöffnen der gefilterten Verwarnungsseite nach Korrektur, Abbrechen und verweigerte Änderung auf Inaktivitätsseite 2 sowie Sitzungsablauf mit offenem Entwurf. Die vorhandenen Fälle ergänzen die späte Warnung, Löschbestätigung, Inaktivitätsregeln, Abo-Bearbeitung und große Schrift.

```sh
dart analyze lib/screens/admin_members_screen.dart test/admin_member_navigation_test.dart
flutter test --no-pub --concurrency=1 test/admin_member_navigation_test.dart test/admin_member_warnings_test.dart
flutter test --no-pub --concurrency=1 test/widget_test.dart --name 'native admin (user|member|inactivity)'
```

**Grenzen.** Die Flutter-Widgets nutzten den API-Client mit simuliertem Transport. Die echten HTTP-Verträge wurden getrennt in Laravel geprüft. Kein Gerätetest, keine echte Kontolöschung, kein produktiver Abo-Wechsel und kein Versand. Der Weblauf prüfte den Rechteentzug nach Neuladen, keinen Kontowechsel über den Browser-Verlauf. Die Teilnachweise beziehen sich auf die beschriebenen Listen und Formulare. Sie schließen andere Verwaltungsmodule, Eingabefelder und allgemeine Sitzungswechsel nicht ein.
