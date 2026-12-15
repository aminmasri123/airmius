# Persönliche Vereinsschlüssel und Erstanlage

15.12.2026 · Runde 43 · T02-12, T17-01 und T17-05 · Windows, lokaler Arbeitsstand auf `c7b9165e1`. Alle Adressen, Konten und Vereine sind synthetisch.

## Bedienung

Im Web öffnet man **Einstellungen → Sicherheit → Persönliche API-Schlüssel**. In der Flutter-App liegt der Einstieg in der **Kontoverwaltung** bei den Sitzungen. Bei der Anlage wählt man den Verein, gibt eine Bezeichnung mit bis zu 60 Zeichen ein und wählt **Nur lesen** oder **Nur schreiben**. Zum Bestätigen ist das aktuelle Kontopasswort erforderlich. Wer über einen externen Anbieter angemeldet ist und noch kein Kontopasswort besitzt, braucht zuerst ein eigenes Passwort.

Der Schlüssel wird einmal angezeigt. Er lässt sich bewusst kopieren und in der Vereinssoftware eintragen. Der Inhalt der Systemzwischenablage liegt anschließend außerhalb der Kontrolle von Airmius. Nach dem Schließen ist nur die Liste mit den Metadaten zugänglich. Bei Verlust oder unklarer Rückmeldung zuerst die Liste prüfen, einen nicht mehr verwendbaren Schlüssel widerrufen und bei Bedarf neu ausstellen. Eine externe Anbindung nutzt den vollständigen Wert als Bearer im Authorization-Header über HTTPS, nie im Link. Der Widerruf wirkt ab der nächsten Anfrage.

## Zugriffsgrenzen

Die persönliche Verwaltung verwendet `GET`, `POST` und `DELETE` unter `/api/v1/me/club-keys`. Für den Widerruf wird die Schlüssel-ID angehängt. Es gibt keine freie Auswahl von Plattformrechten. Die allgemeine Jetstream-Ausgabe unter `/user/api-tokens` bleibt deaktiviert. Diese Trennung ersetzt den früheren Befund aus [Runde 41](parallel-16-r41.md) zur fehlenden Selbstverwaltung. Die Freigabe ist an konkrete Vereinsrechte gebunden und hat keine zusätzliche Tarifbedingung.

Neue Schlüssel setzen eine bestätigte E-Mail voraus. Berechtigt ist das Besitzerkonto oder ein aktives, direkt zugeordnetes Vereinsmitglied mit erhöhter Rolle und Mitgliederverwaltung. Lesen setzt den Mitgliederexport und Schreiben das Bearbeitungsrecht voraus. Die App listet nur freigegebene Optionen. Bei Verlust des Zugangs bleibt der eigene Widerruf möglich. Die aktuelle Berechtigung und die genaue Vereinsbindung werden bei jedem Zugriff geprüft. Ein Schlüssel für Verein A funktioniert auch dann nicht für B, wenn beide demselben Inhaber gehören.

| Zweck | Erlaubter Weg |
| --- | --- |
| Lesen | GET der Liste oder eines Datensatzes unter `/api/v1/external/clubs/{club}/members` |
| Schreiben | POST der Sammlung oder PUT eines Datensatzes. Die Antwort enthält die ID und Metadaten, keine Mitgliedsdetails. Keine erhöhten Rollen und keine Änderung verknüpfter, eingeladener oder zur Entfernung vorgemerkter Konten. |
| Konto, andere Vereine, Geräte und Schlüsselverwaltung | Gesperrt. Die bisherigen serverseitig vergebenen Integrationsschlüssel mit expliziten Rechten `external.members:read` oder `external.members:write` werden ebenfalls nur an den vier Austauschwegen akzeptiert. Ihre bisherige Vereinsprüfung bleibt bestehen. |

Die Gültigkeit für neue Schlüssel beträgt 90 Tage. Die Ausgabe ist auf sechs Anfragen pro Minute begrenzt. Sanctum speichert den Hash. Die Ausgabe umgeht die Speicherung wiederholbarer API-Antworten und trägt `private, no-store`. Flutter speichert die Ausgabe nicht in der Offline-Warteschlange und wiederholt die Ausstellung bei Verbindungsverlust nicht automatisch. Ein Passwortwechsel widerruft auch die Schlüssel. Beim Abmelden anderer Geräte bleiben die eigenständig verwalteten Schlüssel bestehen. Für die Schlüssel sind keine zusätzlichen Tabellen erforderlich. Bei der Einführung zuerst den Server aktualisieren. Bestehende Integrationen prüfen, wenn sie einen Austauschschlüssel bisher auch an anderen Endpunkten genutzt haben.

## Vereinsgründung

Die Produktentscheidung vom 15.12.2026 behält `club_owner` bei. Damit entfällt die bisherige gegenteilige Erwartung in T17-01. Die Referenz im ursprünglichen PDF bleibt als Historie erhalten. Ein Sportler ohne eigenen Verein registrierte über **Teams → Verein registrieren** einen Verein mit Prüfung. Das Konto hatte anschließend genau `player` und `club_owner`, keine Systemverwaltung. Der Verein wartete auf Prüfung und trug noch kein offizielles Kennzeichen. Die Selbstfreigabe scheiterte mit 403. Ein getrenntes Konto mit Zweifaktorprüfung lehnte ab und genehmigte nach der Korrektur. Erst dann war der Verein offiziell.

## Nachweise

- PHP 8.4 und In-Memory-SQLite. `ClubMemberKeyTest`, `ExternalApiContractTest`, `PushSessionLifecycleTest` zusammen 29 Tests mit 292 Assertions. Die Fälle umfassen auch abgelaufene Schlüssel, ungeprüfte Konten, fehlende Rechte und zwischenzeitlich pausierte Mitgliedschaft. Der Aufruf der Geräteschnittstelle mit einem Integrationsschlüssel endet nun schon bei der Anmeldung mit 401.
- In einer frischen Umgebung `node scripts/browser-qa.mjs --club-keys setup`, dann `node node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-club-keys/public/browser-qa-build` und `node node_modules/@playwright/test/cli.js test -c tests/Fixtures/club-keys.config.cjs`. Edge auf 127.0.0.1, Port 45243 mit separater SQLite-Datei, Mail-Fake und gesperrten externen Seitenanfragen. Schlüssel über die Oberfläche erstellt, aus einem getrennten Client gelesen, falscher Verein und Schreibzugriff verweigert, nach Neuladen kein erneuter Klartext, Widerruf über die Oberfläche und 401 am echten lokalen Endpunkt. Die Vereinsgründung wartet im Test vor dem API-Abgleich auf das Laden der Anwendung. Die ersten Testläufe zeigten eine falsche Auswahl des Eingabefelds, einen nicht freigegebenen Testpfad und einen zu frühen Aufruf. Nach den Korrekturen waren alle drei Abläufe einschließlich [Verkäuferberichte](admin-market-r43.md) bei 320, 768 und 1.440 Pixeln erfolgreich, einschließlich des einzeln wiederholten Smartphonefalls.
- Flutter unter `mobile/airmius_mobile` mit `flutter test --no-pub test/club_keys_test.dart`. Zehn reguläre Tests und ein separater Lauf mit `QA_KEYS_R43=1` am isolierten Laravel-Server auf Port 45213. Zwei Konten, fremder Widerruf 404, eigene Ausgabe und Rücknahme, Rechteentzug, verlorene Antwort, Konto- und Sprachwechsel, Querformat und RTL. Für die Schlüssel keine native Geräteprüfung, kein produktiver Schlüssel und keine reale Vereinssoftware.
