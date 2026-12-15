# Modul 13 – Saison und Wettkampf

14.12.2026 · Windows · c7b9165e1 mit lokalen Änderungen · synthetische Daten

## Prüfergebnisse

- Web mit Node 26 und Vue 3.5.32 aus dem Offline-Cache. `node --test tests/Frontend/planningWorkflows.test.mjs` bestand mit 12/12. Vue-Rendering und simulierte API prüfen unter anderem Finanzrechte, vier Ausschlussfälle für die Gebühr, Vereinswechsel, Sportjahranzeige und Revisionskonflikte.
- Flutter unter mobile/airmius_mobile mit `flutter test --no-pub --concurrency=1 test/planning_mobile_test.dart` bestand mit 11/11. Widget- und Transporttests mit simulierten Antworten für Saisonphasen, Terminbezug, Wettkampf, Lizenzanzeige, offene und kostenlose Meldungen, Ergebnis und Wiederladen, Leserechte und Fehler. Offline liefen process 5.0.5 und webdriver 3.1.0. Die Lockdatei wurde wiederhergestellt.
- PHP 8.4 mit php -l auf CompetitionRegistrationWorkflowService.php und CompetitionRegistrationWorkflowTest.php bestanden. PHPUnit blockiert, weil der Composer-Cache awslabs/aws-crt-php nicht vollständig enthält. Keine Datenbank oder Anbieter kontaktiert. Nachzuholen sind CompetitionRegistrationWorkflowTest, PlanningWorkflowsTest, CompetitionSportPlanningTest und CompetitionGameLineupTest mit SQLite :memory:.

## Abdeckung und Grenzen

T44-01 bleibt teilweise offen. Die Web- und App-Aktionen für die Gebührenbuchung setzen nun eine positive offene Gebühr und pending_confirmation voraus. Eine Wiederholung soll den ersten Zeitstempel erhalten. Die API-Methode registrationAction in CompetitionPlanningController kennt eligibility, paid und confirm. Die in docs/qa/airmius-web-pruefmatrix.csv beschriebene Sportlerreaktion ist darüber nicht nachgewiesen. Separate Zusage, Benachrichtigung und doppelte Meldung beim Wiederöffnen Ende zu Ende prüfen.

T44-02 bleibt teilweise offen. Der Dienst prüft die Frist auch bei erneuter Zulassungsprüfung und die aktuelle Lizenz am Wettkampfstart nochmals bei Bestätigung. Neue PHP-Fälle für Lizenzänderung und beide Lizenzstände nach Fristablauf sind ungetestet. Die vier Kombinationen im Browser fehlen.

T44-03 ist offen. GameLineupBoard.vue, competition_game_board.dart und gameLineup sind die Einstiege. Zwei Mannschaften mit Nummern, Positionen, Wechsel und erneuter Abfrage getrennt prüfen.

T34, T35 und T46 sind durch simulierte Berechtigungen, Fehler und Wiederladen teilweise abgedeckt. Echte Rollen und Mandanten, falsches Sportjahr, Einzel- und Teamsport vom Gegner über Turnier, Aufstellung, Staffel, Startliste und Spielzeiten bis zu Ergebniskorrektur, Tabelle und Kalender bleiben als integrierte Abläufe offen. Keine Browser- oder Geräteprüfung für Desktop, Tablet, Smartphone, Tastatur, große Schrift, RTL, Lade- und Leerzustände. Keine MVP-Freigabe.
