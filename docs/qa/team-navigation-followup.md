# Teamnavigation und Vereinswechsel

**15.12.2026 · Runde 29 · lokaler Arbeitsstand**

Fortsetzung von [Modul 12](module-12.md), [Modul 08](module-08.md) und [Trainerzugriff](training-privacy-handoff.md). Die [Prüfmatrix](airmius-web-pruefmatrix.csv) ließ nach Runde 18 weitere App-Aktionen und nach Runde 27 weitere Teamwege offen.

## T23-11 · Vom Team in die Zusatzfunktionen und zurück

Bei einer offenen Beitrittsanfrage wechselte die App bei jedem Aufbau der Kaderansicht zu „Einladen“. Der Kader bleibt jetzt erreichbar. Die Einladen-Schaltfläche nennt die Zahl offener Anfragen. Drei Schalter – „Beitrittsanfragen erlauben“, „Teamchat aktiv“ und „Jugendschutz prüfen“ – änderten nur den lokalen Bildschirmzustand. Beim nächsten Öffnen standen sie erneut auf aktiv. Das Teammodell und der Aktualisierungsweg bieten dafür keine Einstellungen. Die Schalter wurden entfernt, der Jugendschutzhinweis bleibt lesbar. Keine Rechte oder Freigaberegeln geändert.

Der Kalender aus dem Team verlor beim Öffnen die Team-ID. Die App übernimmt sie nun bis zum Kalender und gibt beim Erstellen ein privates Teamereignis mit dem ausgewählten Team vor. Fehlt das Team in der Antwort oder ist private Sichtbarkeit nicht verfügbar, öffnet dieser Einstieg kein öffentlich voreingestelltes Formular. Die beiden Planungseinträge übergeben Verein und Team. Bei verlorener oder widersprüchlicher Zuordnung wartet die Planung auf die erneute gültige Zuordnung oder eine bewusste Auswahl.

Die Flutter-Widgets durchliefen bei 390, 768 und 1440 Pixeln mit synthetischen API-Antworten die Vereinsliste der Teams, Profil, Kader, Rollen, Einladen, Kalender, Dateien, Chat, Strafen und Wettbewerb. Geprüft wurden auch die Kurzwege aus dem Profil, Zusatzfelder für das richtige Team, Dateiverwaltung, Nachrichtenübersicht, Kalender, Saison- und Wettkampfplanung, Abbrechen der Löschbestätigung und die Rückkehr zur selben gefilterten Teamliste mit einem Zurückschritt. Die Teamvorschau filterte den Chat des anderen Teams aus. Separate Gegenproben prüften die Voreinstellung des Ereignisformulars, ein fehlendes Team, ein widersprüchliches Verein-Team-Paar, explizite Neuauswahl und erneuten Abruf nach wiederhergestelltem Zugriff.

## T37-04 · Zwei Vereine, gleichnamige Teams

Die Web-Tagesaktion „Teamübersicht“ verlinkte auf das bereits geöffnete Profil. Sie und der reguläre Rückweg führen für das Teammitglied jetzt zur Teamliste des Vereins. Beim Teamwechsel leert das Tagesmodul die alten Angaben. Der Kalenderlink des Trainers enthält die Team-ID. Ein zusätzliches Vereinsfilter würde private Teamtermine ohne eigene Vereins-ID ausschließen. Der PHP-Test bestätigt mit einem gemeinsamen Spieler und zwei privaten Terminen, dass jede Teamabfrage allein den richtigen Termin liefert.

Die Browserprüfung nutzte getrennte Konten für beide Trainer und ein Mitglied in beiden Vereinen. Sie öffnete beide Kader, folgte den Rückwegen, prüfte die 30-Tage-Anwesenheit, aktualisierte die Kasse und öffnete Kalender, Saison- und Wettkampfplanung. Der jeweils andere Trainer erhielt für fremde Tagesdaten, Wettbewerbsdaten, Anwesenheit, Strafen und Saisonplanung 403 oder 404 bei gleichzeitig erfolgreichem eigenem Zugriff. Teamdateien, fremde Vereinsliste, Websuche und direkter Profilaufruf wurden gegengeprüft.

Ein gezielt widersprüchlicher Planungslink mit Verein A und Team B wählte vor der Korrektur im Smartphone-Browser die erste Mannschaft von A aus. Die Seite meldet den Konflikt jetzt in den vier Oberflächensprachen und fordert eine ausdrückliche Auswahl an. Der Browser prüft in beiden Planungsarten, dass vor der bewussten Neuauswahl keine Saisonpläne oder Wettbewerbe angefordert werden. Die Neuauswahl verwirft die alte Team-ID.

## Testläufe am 15.12.2026

- Edge und Playwright mit `TEST_TOKEN=r29-navigation`. `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/isolation.config.cjs tests/Browser/team-navigation-live.spec.mjs` bestand zunächst 6/6 für Rückwege und Trainerwege. Die zusätzlich geschriebene Gegenprobe zum Planungslink schlug zunächst bei 390 Pixeln fehl. Nach der Korrektur und einem erneuten Build bestand der Lauf mit `--grep 'Teamkalender|Fremde'` alle 6 Prüfungen der Trainerwege und widersprüchlichen Links. Insgesamt 9 unterschiedliche Kombinationen aus Szenario und Breite. Die unveränderten Rückwege wurden beim zweiten Lauf nicht wiederholt.
- PHP 8.4.27 mit `APP_ENV=testing`, `TEST_TOKEN=r29-navigation-php`, eigenem flüchtigem Anwendungsschlüssel und SQLite `:memory:`. `php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage` mit den nachstehenden zwölf Dateien bestand 53/53 Tests mit 818 Assertions. Die PHP-Installation meldete beim Start veraltete INI-Einstellungen für Session-IDs.
- Flutter im Ordner `mobile/airmius_mobile` mit `TEST_TOKEN=r29-navigation-mobile`. `flutter test --no-pub --concurrency=1 test/team_navigation_followup_test.dart test/team_workspace_scope_test.dart test/team_role_offers_test.dart test/planning_mobile_test.dart` bestand 29/29, davon neun neue. `flutter test --no-pub --concurrency=1 test/widget_test.dart --name "team detail|team calendar|team invites|team roster"` bestand weitere 6/6 inklusive großer RTL-Schrift. `dart format` und `flutter analyze --no-pub` für die vier geänderten Screens und die neue Testdatei ohne Befund.

Die PHP-Dateien im Ordner `tests/Feature` waren

```text
TeamNavigationFollowupTest.php
TeamWorkspaceBoundaryTest.php
TeamDailyLifeApiTest.php
TeamCompetitivenessInsightsTest.php
TeamSportYearPlanningTest.php
TeamIndexApiTest.php
TeamListPerformanceTest.php
MobileTeamPenaltyApiTest.php
MobileTeamInvitationApiTest.php
TeamRoleOfferTest.php
ClubIsolationRegressionTest.php
TeamMemberManagementTest.php
```

## Umgebung und Grenzen

Nur synthetische Konten und isolierte Daten. Edge in deutscher Sprache auf 1440 × 900, 768 × 1024 und 390 × 844 mit Laravel und SQLite auf 127.0.0.1:44913. Der Test verwendet die bestehende Fixture `seed-isolation`, prüft den QA-Header und sperrt externe Browserziele sowie WebSockets. Die lokale Teilkompilierung nutzte `node tmp/qa15-nutrition/build22.mjs`.

Die Navigation ist auf Ebene des Browsers und der Flutter-Widgets belegt. Keine native Geräte- oder Emulatorprüfung, keine Kamera oder Systemdateiauswahl, kein echter Chatversand, keine Löschung und keine Abrechnung. Der Browser prüfte die deutschen Texte. Englisch, Französisch und Arabisch der neuen Planungsmeldung wurden nicht im Browser durchgespielt. Das App-Formular wurde bis zur Team- und Sichtbarkeitsauswahl geprüft. Der API-Test legte die privaten Termine getrennt davon an.
