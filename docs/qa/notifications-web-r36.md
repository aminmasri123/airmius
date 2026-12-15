# Runde 36 · Benachrichtigungszentrale, Glocke und Seitenleiste

15.12.2026 · Lokaler Arbeitsbaum · T34-05, T06-10 und T06-11

## Befund und Korrektur

In der [früheren Prüfung](module-01.md) stimmte der Zähler nach einem vollständigen Neuladen. Im neuen Edge-Lauf wurden bei 21 Hinweisen zwei verspätete Ereignisse für einen bereits gezählten, älteren Eintrag ausgelöst. Die Glocke zeigte drei statt zwei ungelesene Einträge und schob den älteren Hinweis in die Vorschau. Nach dem Lesen in der zweiten Sitzung und der Rückkehr zur ersten blieb die Anzeige bei drei statt eins. Im Offlinezustand blieb der alte Listeneintrag sichtbar.

Der Fehler entstand, weil die Glocke Ereignisse mit den fünf Vorschauzeilen verglich und vermeintlich neue Ereignisse zum vollständigen Serverzähler addierte. Die Ereignisse lösen jetzt einen gebündelten Abruf aus. Der Server liefert Vorschau, Zähler und bei geöffneter Zentrale die aktuelle Seite. Bei Fokus, Wiederverbindung und Rückkehr im Verlauf werden die Daten abgeglichen. Die geöffnete Zentrale und eine ausgeklappte Glocke prüfen auch bei verbundenem Echtzeitkanal regelmäßig auf Änderungen aus einer zweiten Sitzung.

Glocke, Seitenleiste und Zentrale berücksichtigen die vom Server mitgelieferte Konto-ID. Offline und während der Wiederherstellung bleibt die Liste verborgen. Bei einem abweichenden Sitzungskonto lädt die Zentrale die vollständige Seite neu. Die Sammelaktion zum Lesen überträgt die angezeigte Konto-ID. Ausstehende Weiterleitungen prüfen den Kontext erneut. Die optionale Abbruchfunktion des Teilabrufs verhindert, dass die Antwort für eine frühere Seite den aktuellen Stand überschreibt.

Bei 640 × 320 verdeckte die untere Navigation die Schaltfläche für Seite zwei und den letzten Eintrag der Vorschau. Das Layout reserviert zwischen 640 und 767 CSS-Pixeln auch nach dem Wechsel der Innenabstände Platz für diese Navigation. Die eigene Höhenvorgabe des Chats mit `viewportLocked` bleibt unverändert. Das geöffnete Menü ist im Querformat durch die verfügbare Fensterhöhe begrenzt und liegt oberhalb der Navigationsleiste.

## Einzelbelege

| Fall | Geprüfter Weg |
| --- | --- |
| T06-11 | Zwei getrennte Browsersitzungen desselben synthetischen Kontos. Doppelte Zustellung für die ältere Meldung auf Seite zwei, Vorschau bis zum letzten Eintrag bedient, Lesen auf dem zweiten Gerät simuliert. Abgleich bei Fokus und nach Wiederverbindung. Zähler in Glocke und Seitenleiste von zwei auf eins und null. |
| T34-05 | Langsame Antwort für Seite eins abgefangen, währenddessen Seite zwei geöffnet und Abbruch der alten Anfrage geprüft. Offline vor und zurück navigiert. Keine alten Listeneinträge und kein Zähler während der Unterbrechung. Online wieder die richtige Seite und den aktualisierten Lesestatus erreicht. |
| T06-10 | Anmeldung im zusätzlichen Tab desselben Browserkontexts auf ein anderes synthetisches Konto gewechselt. Nach Abgleich nur die Meldung des neuen Kontos. Der frühere Kanal fügt keine Meldung hinzu. Beide Schaltflächen für „Alle als gelesen markieren“ senden die neue Konto-ID und aktualisieren die Liste. |

## Umgebung und Grenzen

Windows, Edge und Laravel mit PHP 8.4 auf `127.0.0.1:44913` im separaten Spiegel `tmp/qa15-nutrition`. Vor dem Seeding werden die lokale Adresse, der Antwortheader `X-Airmius-Browser-QA: isolated-sqlite` und der SQLite-Pfad geprüft. Frische synthetische Konten über `seed-members`. Anmeldung, Sitzungswechsel, Listen und Schreibvorgänge verwenden Laravel. Der Browser simuliert den Echo-Kanal und blockiert externe Anfragen und WebSockets. Die Offlinephase verwendet die Netzwerkumschaltung von Playwright.

Keine echten Push-Dienste, Geräteberechtigungen oder physischen Zweitgeräte. Das Offlineverhalten anderer Module und der Chat sind keine eigenständigen Testfälle dieses Laufs. Alle drei übergreifenden Matrixfälle bleiben teilbelegt.

## Testbefehle

Der lokale Build enthält die für diesen Test benötigten Inertia-Seiten. Die vorübergehende Kopie von `tests/Browser/notification-transitions-live.spec.mjs` für T06-01 verwendet die lokalen Spiegelpfade und Port 44913. Der neue Test `tests/Browser/notification-resume-live.spec.mjs` unterstützt zusätzlich den Standardprüfstand über `scripts/browser-qa.mjs`.

```powershell
$env:TEST_TOKEN='r36-notification'
node tmp/qa15-nutrition/responsive34build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/resume36.config.cjs notification-resume-live.spec.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/spon33.config.cjs notification-prior36.spec.mjs -g 'T06-01'
node --test --test-concurrency=1 tests/Frontend/navigationUx.test.mjs tests/notifications-partial-reload.test.mjs
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
php vendor/bin/phpunit --do-not-cache-result tests/Feature/CoreWorkspaceAjaxContractTest.php tests/Feature/AccessibilitySmokeTest.php tests/Feature/LocalizationIntegrityTest.php
```

Edge **4/4** für den neuen Ablauf bei 320 × 640, 640 × 320, 768 × 1024 und 1440 × 900. Zusätzlich **3/3** für T06-01 mit 390 × 844, 768 × 1024 und 1440 × 900 einschließlich Einzelaktion, Gelesen und Ungelesen, unverändertem Chat und Rückkehr zur vorherigen Seite nach Entfernen des letzten Hinweises auf Seite zwei.

Node **13/13** einschließlich der beiden Abbruchtests. Das Standardverhalten von `cancel()` verwirft weiter nur vorgemerkte Aktualisierungen. `cancel({ abort: true })` bricht auch den laufenden Abruf ab und ignoriert dessen späte Rückmeldungen. PHP 8.4 **22/22** mit **257 Assertions**.

Der Webstand verwendet die neuen Serverfelder `notificationCenter.actor_id` und `notifications.actor_id`. Fehlt die passende Zuordnung zum angemeldeten Konto, werden keine Meldungen angezeigt. Für den abgestimmten Betrieb ist der zugehörige Laravel-Stand erforderlich.
