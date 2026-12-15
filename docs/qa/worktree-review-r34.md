# Vergleich der Arbeitsbäume · Runde 34

**Stand 15.12.2026.** Der Vergleich fand 73 erreichbare Git-Arbeitsbäume. Alle Zeilen der 29 externen Modulberichte standen in den 19 zentralen Berichten oder deren Ergänzungen. Zusätzlich wurden die Namen geänderter und neuer Dateien in den Bereichen Dokumentation, Tests und Flutter-Tests in den übrigen 72 Arbeitsbäumen abgeglichen. In 41 Arbeitsbäumen wurden zusammen 379 Statuseinträge gefunden. 49 Dateien hatten keinen gleichnamigen zentralen Pfad, davon 22 PNG-Nachweise und 27 Test- oder Hilfsdateien. Die Zählung bezieht sich auf den Stand vor der Übernahme in dieser Runde.

Der Vergleich nach Dateinamen erfasst weder alle abweichenden Zeilen in gleichnamigen Dateien noch jede Änderung an einem älteren Branch. Die anderen Arbeitsbäume wurden nur gelesen. Die folgenden Entscheidungen beziehen sich auf die Funktion der Tests.

## Ergänzte und erneut geprüfte Bereiche

| Arbeitsbaum | Abgleich und Ergebnis |
| --- | --- |
| 3c9a | Die Schichtplanung lässt im Web während des Ladens oder Speicherns keinen Vereinswechsel über das Formular mehr zu. Der [Node-Test](../../tests/Frontend/staff-club-switch.test.mjs) und die [Flutter-Prüfung](../../mobile/airmius_mobile/test/staff_club_switch_test.dart) prüfen den Wechsel. Die App behält ihre schnelle Vereinsumschaltung, entzieht aber die alten Rechte sofort. LTR, RTL und abgelehnte Freigabe geprüft. |
| 5ff6 | Das vorhandene Kalenderraster bestand die übertragenen Tests. [Web](../../tests/Frontend/eventCalendarWindow.test.mjs) und [App](../../mobile/airmius_mobile/test/event_calendar_window_test.dart) prüfen jetzt explizit alle 42 Tage bei der Zeitumstellung im März und Oktober. |
| contrast-fixes | Der [Test für die Rückmeldung](../../tests/Frontend/feedbackDismissal.test.mjs) bestätigt 4,5 Sekunden, manuelles Schließen und den Erhalt nachfolgender Fehler. Der [Reaktionstest](../../tests/Frontend/helpfulState.test.mjs) schlug in beiden Feed-Ansichten vor der Korrektur fehl. Jetzt zeigen beide einen Doppelhaken, einen Rahmen und den ausgewählten Zustand für Hilfstechnik. Der [verbundene Feed-Test](../../tests/Browser/community-feed-live.spec.mjs) bestand auf 1440, 768 und 390 Pixeln. Für den ersten Lauf fehlte die Feed-Seite im lokalen Teilbuild. Nach Aufnahme in den Testbuild liefen Anmeldung, Bild, Rechte, Reaktionen, Kommentare, Bearbeitung und Löschung durch. |
| 711e | Die [gemeinsamen Meldegründe](../../resources/js/Components/ReportReasonOptions.vue) wurden mit neun Optionen auf Deutsch, Englisch, Französisch und Arabisch einschließlich Tastatur und RTL geprüft. [Laravel](../../tests/Feature/CommunityMediaRulesTest.php) prüft Berechtigung und Priorisierung. Die abweichenden Rechtstexte aus diesem Arbeitsbaum sind eine separate inhaltliche Entscheidung. Die dortige Erwartung zu ausdrücklich aufgeführten Medienverboten in den AGB ist hier nicht erfüllt. |
| Hauptarbeitsbaum | Die [Demodatenprüfung](../../tests/Feature/DemoSeederEnvironmentTest.php) erfasst drei Seeder. Sie führen bei simuliertem Staging oder Produktion keine Datenbankabfrage aus. Das separate Werkzeug zum Verbergen bereits veröffentlichter Datensätze wurde nicht übernommen oder ausgeführt. Der [Trainertest](../../tests/Browser/trainer-cockpit-live.spec.mjs) enthält bereits Team-, Personen-, Kalenderwochen- und Zeitraumwechsel. Zwei zusätzliche Prüfungen zum Zusammenspiel der Module liefen mit SQLite im Speicher. |

### Zusatzlauf über Sportarten und Vereine

[136 Sportarten](../../tests/Office/OfficeSportLifecycleTest.php) aus dem gemeinsamen Katalog durchliefen den Vereinsablauf mit privatem Sportprofil, Mitgliedsantrag, Teamzuordnung, Terminantwort und Sponsoring. Der [zweite Test](../../tests/Office/OfficeTeamPopulationTest.php) prüfte fünf Vereine, 300 Sportler, 313 Konten insgesamt, drei Sponsoren und die Zuordnung der Antworten. Je Termin blieben nach Änderung und Wiederholung genau 60 Antworten erhalten. Dieser sequenzielle Datenbanktest belegt keine Anzahl gleichzeitiger Nutzer.

Der Zusatzlauf mit `tests/Feature/DemoSeederEnvironmentTest.php` und `tests/Office` bestand mit 138 Tests und 6.721 Assertions. Der Demodatentest gehört auch zum regulären Laravel-Lauf. Daher zählen außerhalb der regulären Suite 137 weitere Prüfungen. Die beiden Office-Dateien setzen eine isolierte SQLite-Datenbank im Speicher voraus. Externe HTTP-Anfragen und echte Zustellung sind abgeschaltet.

## Weitere Browserdateien aus f7e3

Der Arbeitsbaum enthält 14 Szenariodateien und einen eigenen Sitzungshelfer. Folgende zentrale Tests decken die jeweiligen Themen bereits ab. Der Vergleich prüft die Testinhalte. Eine identische Wiederholung sämtlicher Varianten aus dem Handbuch ist damit nicht belegt.

| Thema | Zentraler Einstieg |
| --- | --- |
| Teamtermin und Rückmeldung | [Antwort und Absage](../../tests/Browser/event-response-live.spec.mjs), [Terminserien](../../tests/Browser/event-series-live.spec.mjs) |
| Sponsor entscheidet mit Verein | [Benachrichtigung, Annahme und Ablehnung](../../tests/Browser/sponsor-reply-live.spec.mjs) |
| Passwort und Profilsichtbarkeit | [Anmeldung und Profildaten](../../tests/Browser/identity-live.spec.mjs) |
| Sportprofil und Sprachwechsel | [Sprachen und RTL](../../tests/Browser/sport-profile-locales-live.spec.mjs), [Privatsphäre und Änderungen](../../tests/Browser/community-bridge.spec.mjs) |
| Teamanlage, Einladung, Beitritt, Austritt und Ausschluss | [Arbeitsbereich](../../tests/Browser/team-workspace-live.spec.mjs), [Rollen](../../tests/Browser/team-role-handbook.spec.mjs), [Austritt und alte Einladung](../../tests/Browser/team-return-live.spec.mjs), [offene Rechnung](../../tests/Browser/community-bridge.spec.mjs) |
| Trainingszeit, Plan und Berichtsrechte | [Zeitzonen](../../tests/Browser/community-bridge.spec.mjs), [Trainingsbericht](../../tests/Browser/training-day-live.spec.mjs), [Sichtbarkeit](../../tests/Browser/training-privacy-live.spec.mjs) |
| Isolierte Sitzungen | [Sitzungshelfer](../../tests/Browser/bridge-session.mjs) und die eigenen Anmeldeabläufe der verbundenen Tests |
