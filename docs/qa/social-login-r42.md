# Externe Anmeldung in Web und Flutter · Runde 42

15.12.2026 · T01-14 bleibt für die Freigabe mit einem echten Anbieter blockiert. Lokal wurden die Antwort des Anbieters und die Identität simuliert. Die Anmeldung über Laravel, die Sitzungsprüfung, die Weiterleitung und der Abruf des Kontos in Flutter liefen gegen die Anwendung. Kein Google- oder Microsoft-Konto wurde angemeldet oder verknüpft.

## Beobachtungen und Änderungen

Alle zwölf zusätzlichen Fälle in [SocialLoginWorkflowTest](../../tests/Feature/SocialLoginWorkflowTest.php) scheiterten zunächst. Unter anderem führte der Abbruch beim Anbieter zu einer Fehlerseite. Eine offene Browseranmeldung konnte bei der Anmeldung aus der App als zu verknüpfendes Konto behandelt werden.

- Der Server ordnet den Rückweg dem laufenden Versuch, dem Anbieter und bei Webanmeldungen dem ursprünglichen Konto zu. Ein abweichender oder veralteter Rückweg verbraucht keinen neueren Versuch. Nach 15 Minuten ist ein neuer Versuch erforderlich. Ein Abbruch hat eine übersetzte Meldung.
- Bereits verknüpfte Identitäten führen zum bisherigen Konto. Bei einer erstmalig vorgelegten, bereits bekannten E-Mail meldet sich der Inhaber auf dem bisherigen Weg an und verbindet den Anbieter in den Einstellungen. Eine unbestätigte E-Mail wird durch den Anmeldevorgang allein nicht bestätigt. Die allgemeinen Rollenregeln bleiben bestehen.
- Die App legt beim Start einen zufälligen Nachweis im geschützten Speicher ab und sendet seinen SHA-256-Prüfwert. Der Server gibt in der neuen App-Version einen einmaligen Code zurück. Dieser ist zwei Minuten gültig. Die App tauscht ihn über `POST /api/v1/auth/social/exchange` mit dem ursprünglichen Nachweis ein. Der Server prüft die bestehende Zuordnung und den Kontozugriff erneut. Bei aktivierter Zwei-Faktor-Anmeldung ist zuerst der zweite Faktor nötig. Eine bestehende Browsersitzung bleibt getrennt.
- Betrieblich ist ein gemeinsamer, über mehrere Anfragen verfügbarer Cache mit atomarem Hinzufügen erforderlich. Zuerst Server und Web, dann die neue App ausliefern. Für ältere Apps ohne Prüfnachweis bleibt vorübergehend die bisherige Tokenrückgabe im URL-Fragment für Konten ohne zweiten Faktor bestehen. Ältere Apps mit Zwei-Faktor-Anmeldung benötigen für diesen Weg das Update. Der neue Client akzeptiert ein einzelnes übergebenes Token nicht als Anmeldung.

## Nachweise und Grenzen

Die zwölf Fälle bestanden im Gesamtlauf. Gegenproben umfassen einen falschen Anbieter, abgelaufenen oder wiederholten Code, entzogene Verknüpfung, fremdes Browserkonto und fehlende Bestätigung. Für beide Anbieternamen wird im PHP-Test dieselbe kontrollierte Socialite-Testklasse verwendet. Die konkreten Antworten, Scopes und Einwilligungsseiten der beiden Anbieter sind damit offen.

[Edge](../../tests/Browser/social-login-live.spec.mjs) prüfte die Google-Schaltfläche mit Abbruch, Zustimmung und erneutem Login nach Entfernen der Sitzung bei 320, 768 und 1.440 Pixeln. Kein horizontaler Überlauf. Bei der Wiederholung auf dem getrennten Port 45193 holte [Flutter](../../mobile/airmius_mobile/test_qa/social_handoff_bridge_test.dart) über den echten lokalen Codeaustausch dasselbe synthetische Profil ab und meldete sich ab. Die HTTP-Weiterleitungen wurden lokal nachvollzogen. Der sichere Speicher war ein Testersatz. Offen bleiben App-Link-Übergabe durch Android und iOS, echte Gerätespeicher und Zustimmung beim Anbieter.

## Wiederholung

Lokale Testinstallation mit PHP 8.4, SQLite, Node, Edge, installiertem Flutter-SDK und vorbereiteten Abhängigkeiten. Nur in einem getrennten QA-Arbeitsbaum ausführen. Die Einrichtung erzeugt die synthetische Datenbank im eigenen Verzeichnis `tmp/browser-qa-social`.

```powershell
node scripts/browser-qa.mjs --social setup
node node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-social/public/browser-qa-build
node node_modules/@playwright/test/cli.js test -c tests/Fixtures/social-login.config.cjs
$env:AIRMIUS_QA_SOCIAL='1'
node node_modules/@playwright/test/cli.js test -c tests/Fixtures/social-login.config.cjs --project=desktop
```

Der zweite Lauf benötigt `FLUTTER_ROOT`. Die [lokale Anbieterantwort](../../tests/Fixtures/browser_qa_social.php) ist auf den PHP-Testserver, die Browser-Testumgebung, die separate Suite, die lokale URL und SQLite begrenzt. Die Browserkonfiguration verwendet keinen bereits gestarteten Server.
