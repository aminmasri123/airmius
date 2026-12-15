# Mobile Vereinsprüfung · T17-05

15.12.2026 · Runde 28 · Lokaler Arbeitsstand. Ergänzung zum [Webablauf aus Runde 24](module-08.md). Nur lokale synthetische Konten und Vereine, kein externer Dienst.

## Befund und Korrektur

Das mobile Cockpit meldete eine abgelehnte Registrierung und führte zum Vereinsprofil. Der Editor zeigte weder die Begründung noch die für die Prüfung eingereichte Nummer. Die Registernummer ist ein eigenes Feld. Ihre Änderung allein löst gemäß [ClubService](../../app/Services/ClubService.php) keine neue Prüfung aus.

Der erste Blick auf die allgemeinen Felder der API ließ die Prüfnotiz vermissen. Die Detailantwort von `GET /api/v1/clubs/{id}` enthält sie bereits geschützt unter `data.profile`. [ClubProfilePayloadService](../../app/Services/ClubProfilePayloadService.php) verwendet dafür das konkrete Recht `CLUB_LEGAL_EDIT`. Dieses Recht hat Vorrang vor der allgemeineren Beschreibung in [CLUB_LEGAL_MASTER_DATA.md](../CLUB_LEGAL_MASTER_DATA.md). Die API und die Rollen blieben unverändert.

- Das mobile Profil zeigt den Status, die Prüfnotiz und das Eingabefeld für die Vereinsnummer nur mit ausdrücklicher Berechtigung und passender Vereins-ID. Die App übernimmt bei bestätigtem Status vorrangig die bestätigte Nummer. Bei einer offenen oder abgelehnten Prüfung zeigt sie die zuletzt beantragte Nummer.
- Beim Speichern sendet der Editor `official_club_number` nur bei einer Änderung. Die Bestätigung kommt aus der neu abgerufenen Detailansicht. Ein verweigerter Schreibversuch führt ebenfalls zu einem erneuten Abruf. Vereins- und Kontowechsel verwerfen die bisherigen Eingaben einschließlich ungespeicherter Änderungen. Verspätete Antworten dürfen die neue Ansicht nicht befüllen.
- Eine nicht leere Prüfnummer darf bei Neuanlage oder Korrektur nicht in die Offline-Warteschlange gelangen. Die App verlangt eine Verbindung. Ein leeres oder fehlendes Nummernfeld lässt normale Änderungen weiter zu.
- Die Beschriftung „Interne Notiz“ im Freigabedialog widersprach dem sichtbaren Hinweis in der [Webprüfung](../../resources/js/Pages/Auth/Dashboard/Admin/ClubVerifications/Index.vue) und der tatsächlichen Ausgabe. Der gleiche Text wird bei Trainer- und Sponsoranträgen genutzt. Auch diese Hinweise sind für die Antragsteller sichtbar. Die Beschriftung wurde auf Deutsch, Englisch, Französisch und Arabisch korrigiert.

## Nachweise

- PHP 8.4.27 mit PHPUnit 11.5.56, SQLite im Arbeitsspeicher, 28 Tests und 360 Assertions bestanden. Der neue Test prüft Besitzer, gesondert berechtigten Bearbeiter, Entzug bei weiter erlaubter Profilbearbeitung und einfaches Mitglied im selben Prozess. Die Liste enthält weder beantragte Nummer noch Prüfnotiz. Unberechtigte erhalten keine Prüfdetails und beim Ändern 403. Nach Korrektur durch den Besitzer bleibt der Verein in Prüfung, die alte Notiz verschwindet. Ein mitgesendeter Freigabestatus wird ignoriert.
- Flutter mit lokalem Testtransport. 46/46 Tests bestanden, davon acht neue. Die gezielte Analyse der fünf Dart-Dateien ergab keine Befunde. Die neuen Widgettests bei 390 × 844 prüfen Korrektur, Neuladen, allgemeine Profiländerungen, bestätigte Nummer, verweigerte Änderung, Vereinswechsel und neues Konto einschließlich verspäteter Antwort. Weitere Tests prüfen Offline-Speicherung und die vier Sprachfassungen. Ein Klick außerhalb des sichtbaren Bereichs im ersten Testlauf wurde durch Abwarten des Fokuswechsels korrigiert.

### Lokale Befehle

```powershell
$env:TEST_TOKEN='r28-verification'
$env:APP_ENV='testing'
$env:APP_KEY=[guid]::NewGuid().ToString('N')
$env:APP_URL='http://localhost'
$env:APP_CONFIG_CACHE='tmp/qa15-nutrition/bootstrap/test-uninitialized-r26.php'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:QUEUE_CONNECTION='sync'
$env:MAIL_MAILER='array'
$env:CACHE_STORE='array'
$env:SESSION_DRIVER='array'
php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage `
    tests/Feature/ClubVerificationFollowupTest.php tests/Feature/ClubSetupPrivacyTest.php `
    tests/Feature/ClubLegalMasterDataTest.php tests/Feature/ClubProfileSplitPermissionsTest.php `
    tests/Feature/RoleApplicationTest.php

Set-Location mobile/airmius_mobile
$env:TEST_TOKEN='r28-verification-mobile'
flutter test --no-pub --concurrency=1 test/club_verification_followup_test.dart `
    test/club_settings_selected_club_test.dart test/club_legal_master_data_test.dart `
    test/offline_queue_recovery_test.dart test/club_deletion_test.dart test/platform_admin_lists_test.dart
flutter analyze --no-pub lib/core/airmius_api_models.dart lib/core/airmius_service_container.dart `
    lib/core/airmius_l10n.dart test/club_verification_followup_test.dart lib/screens/club_profile_editor_screen.dart
```

**Grenzen.** Kein erneuter Weblauf, keine Geräteanmeldung, kein Android-Build und keine Registerabfrage. Flutter und Laravel wurden getrennt geprüft. Die Anwendung bietet keinen separaten Upload von Verifikationsbelegen. T17-01 und die automatische Rolle `club_owner` blieben unberührt.
