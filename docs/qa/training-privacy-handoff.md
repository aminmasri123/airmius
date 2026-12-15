# Trainingsberichte und Trainerfeedback

15.12.2026 · Runde 27 · Lokaler Arbeitsbaum unter Windows. Ergänzung zum offenen Sichtbarkeitsvergleich aus [AIRMIUS_MODULVERBUND.md](AIRMIUS_MODULVERBUND.md) sowie zu [Modul 02](module-02.md) und [Modul 12](module-12.md). Alle Konten, Berichte, Notizen und Rückmeldungen waren synthetisch.

## Sichtbarkeit und Rückmeldungen

Die Testperson gehört in zwei verschiedenen Vereinen jeweils einer gleichnamigen Mannschaft an. Beide Trainer betreuen sie ausschließlich in ihrer jeweiligen Mannschaft. Eine weitere Person ist in A reguläres Teammitglied. Die Leitung von A kann die Rolle des Trainers ändern.

| Ansicht | Sportler | Trainer A | Teammitglied A | Trainer B |
| --- | --- | --- | --- | --- |
| Privat, Team A | Eigener Bericht | Gesperrt | Gesperrt | Gesperrt |
| Für Trainer, Team A | Eigener Bericht | Bericht und Feedback | Gesperrt | Gesperrt |
| Für Team A | Eigener Bericht | Bericht und Feedback | Bericht ohne geschützte Angaben | Gesperrt |
| Für Trainer, Team B | Eigener Bericht | Gesperrt | Gesperrt | Bericht und Feedback |

- **T09-07 und Sichtbarkeitsvergleich.** Für den verbundenen Lauf legte das Sportlerkonto vier Berichte über die authentifizierte API an. Der Test verglich Listen und direkte Abrufe. Nicht zugängliche Berichte ergaben über die API 404 und über den Weblink 403. Der Trainer gab im Web Feedback. Das Sportlerkonto antwortete über das Webformular. Nach Neuladen sah der Trainer die Antwort. Teammitglieder erhielten vorher im Web persönliche Notizen, Schlaf- und Schmerzangaben und ein nicht nutzbares Antwortfeld. Die Teamansicht zeigt die freigegebenen Trainingsdaten. Rückmeldungen, persönliche Notizen, Gesundheitsangaben, Medienverweise und Planinhalte bleiben geschützt. Die Berichtsdaten enthalten nur die benötigten Informationen zu beteiligten Konten.
- **T15-12.** Bei offenem Bericht stufte die Leitung den Trainer per API zum Spieler zurück. Der Schreibversuch auf dem alten Webpfad ergab 403. Nach Neuladen blieben die Teamdaten sichtbar, die Rückmeldungen und das Antwortfeld verschwanden. Der Trainerbericht aus A war nicht mehr erreichbar. Der Zugriff in B blieb erhalten. Frühere Beteiligung am Gespräch oder ein gespeicherter Trainerverweis reichten zuvor für neue Hinweise bzw. geschützten Zugriff. Der PHP-Test zählte vor der Korrektur nach dem Entzug zwei statt einer Benachrichtigung. Jetzt werden Empfänger vor der Zustellung erneut geprüft. Ein mobiler Änderungsversuch an einem im Auftrag angelegten Bericht gab zuvor 200 und konnte ihn auf den Ersteller umschreiben. Die API weist ihn nun ab. Die Prüfung umfasst die Berichte. Ein gesonderter Planexport bleibt offen.
- **T37-04.** Eigene und fremde Vereinszuordnung, direkte Links, Feedback, Entwürfe und gleichnamige Teams wurden geprüft. Teamfreigaben ohne Mannschaft konnten bisher als Trainerfreigaben gelten. Neue Berichte benötigen für die Teamfreigabe ein konkretes Team. Die Auswahl nennt auch den Verein. Bestehende mobile Berichte behalten bei ausgelassenen Feldern das bisherige Team und die Sichtbarkeit. Nicht alle Zusatzfunktionen des Teams wurden erneut getestet.
- **T15-01.** Ein reguläres Konto beantragte im Web die Trainerrolle. Nach erneutem Login blieb der Antrag in Prüfung. Der eigene Freigabeversuch über die Administrations-API scheiterte mit 403. PHP prüfte Genehmigung und Ablehnung durch ein getrenntes Konto sowie Status, Prüfnotiz und Rollenwirkung. Der Widerspruch aus [Modul 12](module-12.md) zur [Prüfmatrix](airmius-web-pruefmatrix.csv) besteht am 15.12.2026 fort. `RoleApplicationTest::test_athlete_gets_immediate_trainer_access_while_application_is_pending` verlangt vorläufigen Zugriff bereits während der Prüfung. Die Rollenregel wurde beibehalten. Ein Browserlogin nach abschließender Freigabe und die fachliche Entscheidung über diese Abweichung sind offen.

## Weitere Befunde

Bei identischer Berechtigung verweigerte der Direktlink den privaten Bericht, während die Webliste im Test zwei statt eines zulässigen Eintrags zurückgab. Die Webliste, Statusangaben im Trainingsplan, Einzelansicht der Einheit und Vorschläge für spätere Einträge verwenden jetzt die Zugriffsprüfung der Berichte. Die Gegenprobe erhält die eigenen Einträge des Sportlers.

Die Flutter-Detailansicht zeigte Unberechtigten die Feedbackaktion. Beim Absenden griff das Textfeld während der Schließanimation auf einen bereits freigegebenen Controller zu. Die Eingabe wird jetzt im Dialog verwaltet, eine abgelehnte Antwort lädt den Berechtigungsstand neu und beim Kontowechsel schließt sich der offene Dialog. Der Server liefert `can_feedback` für die Aktionsanzeige und prüft unabhängig davon jedes Schreiben.

## Testumgebung und Grenzen

Im letzten PHP-Verbund bestanden 75/75 Tests mit 969 Assertions. Der Sichtbarkeitsvergleich über die Webliste war vor der Korrektur mit zwei sichtbaren Berichten statt einem fehlgeschlagen. Die Listen-, Plan- und Vorschlagsprüfungen liefen abschließend in Laravel.

Im Browser bestanden über Hauptlauf und Nachlauf alle neun Kombinationen aus drei Abläufen und den Größen 1440 × 900, 768 × 1024 und 390 × 844. Im Hauptlauf waren 5/6 grün. Der Tablet-Test wählte die ausgeblendete mobile Überschrift. Mit dem sichtbaren Titel sowie der zusätzlich geprüften Teamwahl auf allen drei Breiten bestanden im Nachlauf 4/4. Die zusätzliche Prüfung auf fehlende E-Mail im API-Bericht und die erneute Kontrolle der persönlichen Notiz liefen im Browser nur beim Tablet-Nachtest. Die vorangegangene Mobilprüfung hatte das unerlaubte Antwortfeld und die persönlichen Angaben tatsächlich gezeigt.

- Edge und Playwright, lokaler Vite-Build, `127.0.0.1:44913` mit eigener SQLite-Datei unter `tmp/qa15-nutrition`, vorhandene Fixture `seed-isolation`, keine externen Browseranfragen. `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/isolation.config.cjs tests/Browser/training-privacy-live.spec.mjs`.
- PHP 8.4.27 mit `TEST_TOKEN=r27-reports` bzw. `r27-final-reports`, Testschlüssel je Prozess, `APP_ENV=testing`, SQLite `:memory:`, leere DB-URL, Mail, Sitzung und Cache im Speicher. `php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage` für TrainingReportHandoffTest, TrainingPrivacyBoundaryRegressionTest, TrainingLogApiCrudTest, TrainingWorkflowIntegrationTest, TrainingAnalyticsApiTest, MobileTrainerCockpitApiTest, TrainingSystemTest, TrainingPlanEvaluationTest, TrainerCockpitWeeklyControlTest, RoleApplicationTest und TrainingPlanApiCrudTest. Zwei bekannte INI-Hinweise zur PHP-Sitzung.
- Flutter mit `--no-pub --concurrency=1` für `training_report_privacy_test.dart`, `training_plan_completed_logs_test.dart`, `training_plan_evaluation_test.dart` und `training_live_workout_widget_test.dart`. 15/15 bestanden. Die fünf neuen Widgettests waren vor der Korrektur rot. Sie prüfen Teamzugriff, Senden und Neuladen aus beiden Rollen, Entzug bei geöffneter Eingabe und Kontowechsel bei 390 × 844. Analyse der beiden Dart-Dateien ohne Befund.

Kein Android-Build oder physisches Gerät. Flutter nutzte einen synthetischen Transport. Die tatsächliche Zustellung auf einem Gerät, externe Dienste und parallele Schreibvorgänge waren nicht Teil des Laufs.
