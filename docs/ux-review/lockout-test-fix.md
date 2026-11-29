# Q-01: Login-Sperrentests repariert

Stand: 28.11.2026 (Europe/Paris).

## Ursache und Änderung

Die beiden Fälle in `tests/Feature/ProgressiveLoginLockoutTest.php` lösten `PasswordReset` mit nicht persistierten User-Objekten aus. Der zusätzliche Sicherheitsbenachrichtigungs-Listener benötigt bei realer Queue-Verarbeitung einen Datenbanknutzer. Ohne Datenbankfixture scheiterte daher der Testaufbau (`no such table: users`, ID 0), bevor ein verlässlicher Reset-Nachweis entstand.

Die Testklasse verwendet jetzt `RefreshDatabase` und pro Fall einen durch `User::factory()->create()` persistierten Nutzer. Ausschließlich `AccountSecurityNotice` wird über `Notification::fake([AccountSecurityNotice::class])` abgefangen; `assertSentTo` prüft weiterhin den Benachrichtigungsauftrag für diesen Nutzer. Das `PasswordReset`-Event und sämtliche Eventlistener werden nicht gefaket, die produktive Lockout-/Reset-Implementierung bleibt unverändert.

Alle bisherigen Assertions zu fünf Fehlversuchen, 180/600/3600/3600 Sekunden Eskalation, blockierten Zusatzversuchen, HTTP-Status 429, E-Mail-Normalisierung und Neustart bei einem Versuch bleiben bestehen. Im aktiven Reset-Fall werden zusätzlich fünf Versuche und 180 Sekunden Restzeit vor dem Reset sowie null Restzeit danach geprüft. Die Groß-/Kleinschreibungsvariante des Nutzers bleibt erhalten.

## Sichere Ausführung und Ergebnis

Nur die geänderte Testdatei wurde in die vorhandene isolierte QA-Kopie übernommen. `tests/TestCase.php` im Checkout und in der QA-Kopie wurden nicht verändert; insbesondere bleibt `Http::preventStrayRequests()` in der QA-Kopie erhalten. SQLite `:memory:`, Mail/Cache/Session `array`, Queue `sync`, separate `.env.testing` und umgeleitete temporäre Dateien unter QA bleiben aktiv. Keine produktive `.env` gelesen/kopiert, keine externen Nachrichten, keine produktiven Datenänderungen.

Die bekannte Sandbox-Dateilesbarkeitsstörung blockierte zunächst PHPUnit beim Bootstrap. Derselbe gezielte Befehl lief anschließend mit automatisch genehmigter Eskalation in der isolierten QA-Kopie erfolgreich:

```powershell
# Arbeitsverzeichnis: artifacts/ux-review/qa/sandbox
$env:TMP = Join-Path (Get-Location) 'storage/framework/qa-temp'
$env:TEMP = $env:TMP
php -c ../php.ini vendor/phpunit/phpunit/phpunit --filter 'ProgressiveLoginLockoutTest|PasswordResetTest|AuthenticationTest' --log-junit ../lockout-test-fix.xml --do-not-cache-result
```

**13 Tests, 110 Assertions, keine Fehler, Failures oder Skips; 11,627 Sekunden.** Enthalten sind beide reparierten Lockout-Fälle sowie bestehende Authentifizierungs- und Passwortreset-Regressionstests. `git diff --check -- tests/Feature/ProgressiveLoginLockoutTest.php` ebenfalls erfolgreich.

Belege: [Laufprotokoll](../../artifacts/ux-review/qa/lockout-test-fix.log), [JUnit](../../artifacts/ux-review/qa/lockout-test-fix.xml).

## Umfang und Grenzen

Q-01 ist für die beiden dokumentierten Testfälle behoben und gezielt grün nachgewiesen. Dies ist kein neuer Gesamtlauf und keine pauschale Aktualisierung der historischen Suite-Zahlen im Funktionsaudit. Echte Mailzustellung und Queue-Worker werden durch den gezielt begrenzten Notification-Fake nicht geprüft. Keine Produktdateien geändert, kein Deployment. Fremde Änderungen an `MobileClubMembershipParityApiTest.php`, Admin-UI sowie parallele GPX-/Theme-Arbeit bleiben unangetastet.
