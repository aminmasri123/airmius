# Rollen, Nutzerrollen und Einzelrechte · R48

Stand 15.12.2026, lokaler Arbeitsstand `chat-upload-hotfix`. T33-21, ergänzende Nachweise für T34-05 und T35-01/02/04/12.

## Befunde und Korrekturen

- **Nutzerrollen.** Im reproduzierten Fall blieben nach Entzug der 41. Zuweisung auf Seite 3 null Treffer stehen. Web und API sortieren bei gleichen Namen zusätzlich nach ID und liefern die letzte gültige Seite in Gruppen zu 20. Beide Oberflächen laden die gefilterte Liste beim Zurückkehren neu.
- **Rollen.** Die Zuweisung bot zuvor auch Rollen zum Entfernen an, für deren Änderung die eigenen Berechtigungen nicht reichen. Der Server liefert denselben Hinweis `can_assign` wie im Katalog. Bestehende stärkere Rollen bleiben markiert und gesperrt. Die Schreibprüfung über `UserRoleAssignmentService` einschließlich des Abgleichs mit `expected_roles` bleibt maßgeblich. Keine neuen Rechte, Trainerfreigaben oder Routen.
- **Einzelrechte.** Die in [R45](admin-lists-r45.md) genannte native Lücke zum Bearbeiten und Löschen ist nach Abgleich mit den Web- und API-Routen am 15.12.2026 keine Abweichung. Beide bieten lediglich das Anlegen einzelner Rechte durch Super-Admins und die Zuordnung vorhandener Rechte über eine Rolle. Das Ändern der Zuordnung ist eine separate Aktion. Die App prüft die erlaubten Zeichen und maximal 255 Zeichen für Namen und Beschreibung.
- **Verlassen und Sitzungswechsel.** Bei offenen Änderungen fragen Web und App vor dem Verwerfen nach. Flutter verwirft veraltete Antworten beim Sitzungswechsel und räumt nach abgelehnten Zuweisungen die alte Auswahl ab. Rollen- und Rechteänderungen werden weder vorgemerkt noch automatisch wiederholt. Bei langen Rollenlisten holt die App die Rückmeldung nach dem Speichern in den sichtbaren Bereich.

## Ausgeführte Prüfungen

Ausschließlich synthetische Konten, keine externe Zustellung. Tests mit `TEST_TOKEN=qa48roles` in der lokalen Prüfinstanz `r41-geraete`, PHP 8.4 mit `APP_ENV=testing`, SQLite `:memory:`. Die Browser- und HTTP-Proben liefen mit eigener SQLite unter `tmp/qa48roles` und dem lokalen Server auf `127.0.0.1:45218`. Das Prüfskript kontrollierte den Header `x-airmius-browser-qa` auf `isolated-sqlite`.

| Prüfung | Ergebnis |
| --- | --- |
| PHP, Web und API | 42/42, 375 Assertions. Gleichnamige Treffer mit Unicode, identische Zählung 41 → 40 → 41 und Seite 3 → 2 → 3. Geschütztes Konto auch mit direkter ID verborgen. Fremde höhere Rolle und geschützte Rolle bleiben bei verweigerter Änderung erhalten. Einzelrechte mit fehlender Berechtigung und fehlender erneuter Bestätigung verweigert, ungültiger Name und 256 Zeichen abgelehnt. |
| Edge mit Laravel | 3/3 bei 1440 × 900, 768 × 1024 und 390 × 844. Delegierte Anmeldung, Rollen und Rechte, stärkere Rolle nur lesbar, geschütztes Konto unauffindbar. Zugewiesene Personen bis Seite 3, 41. Person, Eingabe fortsetzen statt verwerfen, speichern. Zurück zu 2/2, Filter lösen, Person erneut öffnen, gesperrte Rolle bleibt erhalten. Nach Neuladen 40 Zuweisungen und kein horizontaler Seitenüberlauf. |
| Flutter, simulierte Antworten | 14/14 einschließlich vorhandener Regressionstests. Unter anderem verspätete Antwort des alten Kontos, 403, Abbruch, Auswahl mit bestehender höherer Rolle bei 360 × 800, Offline- und Antwortverlust, ungültiger Rechtename, 255/256 und Verwerfen. Analyse der beiden Screens, des Transports und der neuen Tests ohne Befund. |
| Flutter mit lokalem Laravel | 1/1 bei 390 × 844. Echte API-Anmeldung für denselben delegierten Testnutzer wie im letzten Browserlauf, Suche der 41. Person, gesperrte Rolle geprüft, zulässige Zuweisung geändert und Katalogzählung nach jeder Speicherung mit erneuter Serverabfrage geprüft. Endstand 41. Abmeldung und Prüfserver beendet. |

### Wiederholung

```powershell
php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage tests/Feature/AdminRoleListsParityTest.php tests/Feature/UserRoleAssignmentTest.php tests/Feature/RoleUserCountTest.php tests/Feature/MobilePlatformAdminApiTest.php tests/Feature/NativeAdminParityTest.php tests/Feature/AdminAreaSecurityTest.php
Set-Location mobile/airmius_mobile
dart analyze lib/screens/platform_admin_screen.dart lib/screens/role_assignment_screen.dart test/admin_role_parity_test.dart lib/core/airmius_service_container.dart
flutter test --no-pub --reporter=expanded --concurrency=1 test/admin_role_parity_test.dart test/role_assignment_screen_test.dart test/native_admin_parity_test.dart
```

Der verbundene Lauf verwendete temporäre lokale Prüfdateien. In der isolierten Testkopie wurden nacheinander `node tmp/qa48roles/isolated.mjs setup`, `node tmp/qa48roles/build.mjs`, `node tmp/qa48roles/isolated.mjs serve` und parallel dazu `node node_modules/@playwright/test/cli.js test -c tmp/qa48roles/config.cjs` ausgeführt. Danach lief in der Flutter-Prüfkopie `flutter test --no-pub --concurrency=1 test_qa/admin_roles_r48_test.dart` mit dem Verweis auf dieselbe temporäre Testinstanz. Diese Zusatzskripte sind kein Bestandteil der zentralen Testsuite.

**Grenzen.** Keine Prüfungen auf physischen Geräten, kein externer Versand, keine reale Rechteänderung. Der verbundene App-Lauf prüfte die Zuweisung und den Katalogwert per API. Die isolierten Widget- und PHP-Tests prüfen die Dialoge und Schreibrechte gesondert. Die weiteren Verwaltungslisten und die vollständige Abnahme aller T34-/T35-Oberflächen liegen außerhalb dieser Prüfung.
