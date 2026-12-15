# Trainerantrag und Entzug der Teamzuständigkeit

**15.12.2026 · Runde 28 · lokaler Arbeitsstand**

Anschluss an [Runde 27](training-privacy-handoff.md) und die [Prüfmatrix](airmius-web-pruefmatrix.csv). Alle Konten, Nachweise, Anträge, Vereine und Pläne waren synthetisch. Der Browser verwendete ausschließlich die isolierte Laravel-Instanz mit SQLite auf 127.0.0.1:44913. Fremde Browserziele und WebSockets waren gesperrt.

## T15-01 · Antrag bis zur Entscheidung

Die Antragsseite bot nach der Freigabe dasselbe Formular erneut an. Nach Ablehnung fehlte dort die Prüfnotiz. Die Seite zeigt jetzt die Entscheidung und die übermittelte Notiz. Bei Ablehnung bleibt ein neuer Antrag möglich. In der App war der Status im Profil nach der vorläufigen Freischaltung nicht mehr erreichbar. Unter **Profil → Mehr** lädt die App den neuesten Trainerantrag, trennt ihn von Sponsor-Anträgen und blendet die Prüfnotiz beim Kontowechsel aus.

- Für zwei Konten wurde über das echte Formular ein Antrag eingereicht. Ein drittes Konto meldete sich mit einem lokalen zweiten Faktor an und entschied die Anträge im Verwaltungsformular. In jeweils einem neuen Browserkontext folgten Anmeldung, Prüfung der Entscheidungsnotiz, Formularzustand und Cockpit in Web und API. Nach Freigabe war das Cockpit verfügbar, nach Ablehnung beim einfachen Mitglied gesperrt (403). Der genehmigte Antragsteller hatte bereits über die Vereinsfunktion Finanzkontrolle ein eigenes Cockpit-Leserecht. Die globale Trainerrolle wurde daher separat geprüft.
- Im Browser lieferte `/api/v1/me` zunächst keine globale Trainerrolle, dann während der Prüfung `coach`. Bei der Neuanmeldung blieb `player` erhalten und nur das genehmigte Konto hatte weiterhin `coach`. Flutter prüfte die Anmeldung mit einem synthetischen Token und simulierten Antworten auf `/api/v1/me` und `/api/v1/role-applications` für alle drei Zustände sowie den anschließenden Kontowechsel.
- **Regelkonflikt vom 15.12.2026**. Die Matrix erwartet Aktivierung erst nach Genehmigung. `AccountRoleApplicationService::submitTrainer` und `RoleApplicationTest::test_athlete_gets_immediate_trainer_access_while_application_is_pending` legen die sofortige Freischaltung während der Prüfung fest. Diesen Vertrag und die getrennten Vereinsrechte haben wir beibehalten. Die Anmeldung nach endgültiger Genehmigung ist belegt. Die abweichende Katalogforderung braucht eine Produktentscheidung.

## T15-12 · Offener Plan, Kopie und Entzug

Die Vereinsleitung bot demselben Mitglied die Trainerrolle in zwei Teams an. Das Mitglied nahm beide Angebote an, veröffentlichte je einen Plan und erstellte in Team A eine interne Vorlage. Bei geöffneter Planansicht setzte die Leitung das Mitglied für A auf Spieler zurück.

- Vor der Korrektur erschien der Entwurf nach dem Neuladen noch zweimal. Der PHP-Test konnte außerdem nach einem erfolgreichen Vorlagenaufruf in einer späteren Anfrage desselben Prozesses erneut eine Vorlage erzeugen (201). Der Dienst hält die Berechtigungen jetzt je Anfrage und Konto vor. Der Autorenzugriff auf Team- und Gruppenentwürfe setzt die jeweils gültige Zuständigkeit voraus.
- Nachtest über die echte Webroute für Plankopien sowie die API. Aktualisieren, Kopieren, als Vorlage sichern und Übergeben scheitern in A mit 403. Der veröffentlichte Plan bleibt für den Spieler lesbar. Die interne Vorlage fehlt in der Liste, im Detail und bei der Übernahme in einen persönlichen Plan (404). In B gelingt die Vorlagenerstellung weiterhin (201). Der PHP-Test prüft zusätzlich vollständiges Verlassen des Teams und erneute Berufung. Die bestehende Freigabe veröffentlichter Vorlagen zur persönlichen Nutzung bleibt erhalten.
- In Flutter konnte nach einem fehlgeschlagenen Speicherversuch trotzdem die Erfolgsmeldung erscheinen. Bei 403 oder 404 aktualisiert die gemeinsame Planaktion die Ansicht. Nur ein erfolgreicher Speichervorgang zeigt die Bestätigung. Der Test prüft den Erfolg und das abgelehnte Speichern einschließlich erneuter Aktionsauswahl.
- **Exportgrenze**. In `routes/auth.php`, `routes/api.php`, der Vue-Planansicht und den Flutter-Planaktionen ist kein eigenständiger Datei-Export für Trainingspläne vorhanden. Geprüft sind die tatsächlichen Kopier-, Vorlagen- und Übergabewege. Ein PDF- oder CSV-Download ist nicht belegbar. Es wurde kein Export ergänzt.

## Ausführung

- Edge und Playwright, 1440 × 900, 768 × 1024 und 390 × 844. Beide Szenarien bestanden auf allen drei Breiten (6/6). Nach der Bündelung der Teamabfragen bestand T15-12 erneut auf allen drei Breiten (3/3). Der zusätzliche Rollenabgleich über `/api/v1/me` in T15-01 bestand ebenfalls auf allen drei Breiten (3/3). Die Nachläufe verwendeten denselben Befehl mit `--grep T15-12` bzw. `--grep T15-01`.
- PHP 8.4.27 mit PHPUnit 11.5.56, 122 Tests und 1.952 Assertions bestanden. Die neue Rechteprüfung erhöhte zunächst die Abfragen der Tagesansicht auf 20. Die gemeinsame Ermittlung der direkten und vereinsbezogenen Rechte hält das bestehende Limit von 16 im Test `DashboardDailyFlowTest` wieder ein. Zwei PHP-Startwarnungen zu veralteten Session-INI-Optionen blieben bestehen.
- Flutter, 11/11 Tests bestanden, davon fünf neue. Format unverändert und gezielte Analyse ohne Befund. Der erste Widgettest mit Passwortanmeldung blieb hängen und wurde abgebrochen. Die genaue Ursache ist offen. Der Nachtest nutzt `signInWithToken` und einen lokalen Testtransport. Keine echte Geräteanmeldung, kein Android-Build und kein externer Dienst.

### Lokale Befehle

Die temporären Browserdateien gehören zum isolierten Spiegel. Die Spec verwendet im Standardlauf die vorhandene Fixture `seed-club-lifecycle`. Der PHP-Lauf verwendete zusätzlich einen pro Lauf erzeugten Anwendungsschlüssel, eine leere DB-URL, eine eigene unbenutzte Konfigurationscache-Datei, Array-Mail, Array-Cache und Array-Sitzungen.

```powershell
$env:TEST_TOKEN='r28-coach'
node tmp/qa15-nutrition/build28trainer.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/lifecycle.config.cjs tests/Browser/trainer-authorization-live.spec.mjs

$env:TEST_TOKEN='r28-coach-final'
$env:APP_ENV='testing'
$env:APP_KEY=[guid]::NewGuid().ToString('N')
$env:APP_URL='http://localhost'
$env:APP_CONFIG_CACHE='tmp/qa15-nutrition/bootstrap/test-uninitialized-r26.php'
$env:DB_URL=''
$env:QUEUE_CONNECTION='sync'
$env:MAIL_MAILER='array'
$env:CACHE_STORE='array'
$env:SESSION_DRIVER='array'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage `
    tests/Feature/TrainerAuthorizationFollowupTest.php `
    tests/Feature/TrainingReportHandoffTest.php `
    tests/Feature/TrainingPrivacyBoundaryRegressionTest.php `
    tests/Feature/TrainingLogApiCrudTest.php `
    tests/Feature/TrainingWorkflowIntegrationTest.php `
    tests/Feature/TrainingAnalyticsApiTest.php `
    tests/Feature/MobileTrainerCockpitApiTest.php `
    tests/Feature/TrainingSystemTest.php `
    tests/Feature/TrainingPlanEvaluationTest.php `
    tests/Feature/TrainerCockpitWeeklyControlTest.php `
    tests/Feature/RoleApplicationTest.php `
    tests/Feature/TrainingPlanApiCrudTest.php `
    tests/Feature/TrainingSharedExerciseContentTest.php `
    tests/Feature/TrainingPlanPublicationVisibilityTest.php `
    tests/Feature/TrainingExerciseSuitabilityTest.php `
    tests/Feature/TrainingExerciseLibraryTest.php `
    tests/Feature/TrainingExerciseContentTest.php `
    tests/Feature/MaturityWebSessionApiTest.php `
    tests/Feature/DashboardDailyFlowTest.php

Set-Location mobile/airmius_mobile
$env:TEST_TOKEN='r28-coach-mobile'
flutter test --no-pub --concurrency=1 test/trainer_authorization_followup_test.dart test/training_report_privacy_test.dart test/trainer_cockpit_recovery_test.dart
flutter analyze --no-pub test/trainer_authorization_followup_test.dart lib/screens/training_plans_logs_screen.dart lib/screens/profile_screen.dart
```
