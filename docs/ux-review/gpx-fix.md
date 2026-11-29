# GPX-Fix zu Funktionsaudit F-01

Stand: 28.11.2026. Lokal implementiert und gezielt geprüft; kein Deployment.

## Ergebnis

Die beworbenen GPX-Importendpunkte sind jetzt in Web und API registriert. Fehlende/ungültige Uploads erreichen die Validierung statt mit 405 am Routing zu scheitern. Erfolgreiche API-Imports liefern 201 und die vorhandenen Ressourcen; Web-Imports leiten mit Erfolgsmeldung zurück. Zusätzlich sind die bislang fehlenden, im Integrationsvertrag beworbenen GPX-Exporttemplates angebunden.

| Aktion | Webname / URL | API-URL |
|---|---|---|
| Route importieren | `auth.sport-routes.import-gpx` / POST `/sport-routes/import-gpx` | POST `/api/v1/sport-routes/import-gpx` |
| Track importieren | `auth.sport-tracks.import-gpx` / POST `/sport-tracks/import-gpx` | POST `/api/v1/sport-tracks/import-gpx` |
| Route exportieren | `auth.sport-routes.gpx` / GET `/sport-routes/{sportRoute}/gpx` | GET `/api/v1/sport-routes/{sportRoute}/gpx` |
| Track exportieren | `auth.sport-tracks.gpx` / GET `/sport-tracks/{sportRouteTrack}/gpx` | GET `/api/v1/sport-tracks/{sportRouteTrack}/gpx` |

Der bestehende `SportMapGpxService` übernimmt Lesen und Schreiben der GPX-Dateien. `ManagesSportMapPayloads` validiert die normalisierten Importdaten mit denselben Regeln wie die bisherigen Erstellungsaktionen. Routenmetriken werden aus den importierten Punkten lokal berechnet; es erfolgt keine Neuberechnung über einen externen Routinganbieter. Koordinaten, Höhen und Trackzeitstempel bleiben erhalten. Mitgeschickte fremde Nutzer-IDs, Geometrie oder Distanz ersetzen nicht die Daten aus der Datei.

Uploadgrenzen: `.gpx`, unterstützter XML-/GPX-/Text-/Binär-MIME-Typ, maximal 5.120 KiB. Die vorhandenen Punktgrenzen bleiben bestehen: Routen 2–200 Punkte, Tracks 1–5.000 Punkte. Sportart, Koordinatenbereiche, Datumswerte und verknüpfte IDs unterliegen der vorhandenen Validierung. Der Parser weist ungültige XML-Dokumente, falsche Wurzelelemente, DTD-/Entity-Deklarationen und nichtnumerische Koordinaten zurück; Parserfehler sind dem Feld `gpx_file` zugeordnet. Die Datei wird nicht dauerhaft als Upload gespeichert.

## Zugriffsschutz und Web/API-Parität

Alle acht Routen liegen in den vorhandenen authentifizierten Gruppen. Web behält die bestehende E-Mail-Verifikation und CSRF-Verarbeitung. Eigentümer ist immer der angemeldete Nutzer. Private Routen sind der Standard; Teamfreigaben benötigen Mitgliedschaft. Ein importierter Track darf nur eine für den Nutzer sichtbare Route referenzieren; sein Teamkontext folgt wie bisher der verknüpften Route.

Der gemeinsame `SportMapGpxExportController` verwendet die vorhandenen `visibleTo`-Scopes für das konkrete Objekt. Fremde private Objekte, unberechtigte Teamobjekte und gelöschte Objekte liefern 404. Berechtigte Teammitglieder können exportieren; nach Austritt erlischt dieser Zugriff. Öffentliche Routen bleiben gemäß bestehender Leseregel für angemeldete Nutzer exportierbar. Downloads liefern `application/gpx+xml`, Attachment-Dateinamen und private/no-store-Header.

**UI-Grenze:** `useSportMapRoutePlanner.js` und `useSportMapTrackingSession.js` rufen die jetzt vorhandenen Webnamen auf. In `resources/js/Pages/Auth/Dashboard/SportMap/Index.vue` werden Importfunktion, Dateiauswahl und Formularzustand nur im Script übernommen (Zeilen 82–142); das Template beginnt bei Zeile 279 und bindet diese Funktionen nicht an sichtbare Importformulare. **Der Web-Import hat weiterhin keine sichtbare Formularanbindung.** Diese Änderung fügt keine neue Bedienoberfläche hinzu und behauptet keine Browser-Klickabnahme. Der API-Fähigkeitsvertrag einschließlich seiner Exporttemplates ist hingegen durch HTTP-Tests geprüft.

## Regressionstests und Belege

Neu: `tests/Feature/SportMapGpxImportTest.php` mit **31 bestandenen Tests / 357 Assertions**. Geprüft sind Web/API-Import und -Export, GPX-Inhalt und XML-Escaping, Eigentümerzuordnung, Manipulationsversuche neben der Datei, ungültige Dateien/Metadaten/Koordinaten, Größen-/Punktgrenzen, Gastzugriff, Teamzugriff einschließlich Entzug, fremde private Routen, gelöschte Objekte sowie echte MIME-Erkennung und tatsächlich aus dem API-Vertrag gelesene Exporttemplates. HTTP-Aufrufe werden gefakt und `assertNothingSent()` geprüft; automatisches Routing ist im Importtest ausdrücklich verboten.

Zusätzlich gemeinsamer Lauf mit vorhandenen Sportkarten-/Sportintegrationstests: **58 Tests entdeckt, 55 bestanden, 1.032 Assertions, 3 Skips**. Die drei SMTP-Fälle wurden nur durch das breite Namensmuster `SportIntegration` mit ausgewählt und mangels `RUN_LOCAL_SMTP_TESTS=1` übersprungen. Dieser Lauf erfolgte vor Ergänzung des letzten MIME-/Contract-Tests; der nachfolgende GPX-Lauf enthält die endgültigen 31 Fälle. Keine Wiederholung der vollständigen Backend-Suite für diesen begrenzten Fix, kein neuer Frontendbuild erforderlich, da keine Frontenddatei geändert wurde.

Ausgeführt in `C:/Users/pcc/Documents/Codex/airmius/artifacts/ux-review/qa/sandbox` mit synchronisierten GPX-Produktdateien und dem neuen Test, SQLite im Speicher, Mail-Array und gesperrten ungefake­ten HTTP-Aufrufen:

```powershell
php -c ../php.ini vendor/phpunit/phpunit/phpunit --filter 'SportMapGpxImportTest|SportMapFeatureTest|SportIntegration' --log-junit ../gpx-fix-regression.xml --do-not-cache-result *> ../gpx-fix-regression.log
php -c ../php.ini vendor/phpunit/phpunit/phpunit --filter SportMapGpxImportTest --log-junit ../gpx-real-upload-confirmation.xml --do-not-cache-result *> ../gpx-real-upload-confirmation.log
```

Belege: [gemeinsamer Lauf](../../artifacts/ux-review/qa/gpx-fix-regression.log), [JUnit](../../artifacts/ux-review/qa/gpx-fix-regression.xml), [abschließender GPX-Lauf](../../artifacts/ux-review/qa/gpx-real-upload-confirmation.log), [abschließendes JUnit](../../artifacts/ux-review/qa/gpx-real-upload-confirmation.xml). `git diff --check` für die betroffenen Produktdateien ist ohne Fehler.

Ein zwischenzeitlicher Teststart wurde wegen eines Nutzungslimits der automatischen Freigabeprüfung nicht ausgeführt. Nach dem Fortsetzungswunsch gelang derselbe Freigabeweg. Ein bereits belegter Logname wurde nicht überschrieben; der finale eigene Nachweis verwendet deshalb `gpx-real-upload-confirmation.*`.

Fremde parallele Änderungen an Farben, Adminansichten und Login-Lockout-Testfixtures wurden nicht überschrieben. Der historische Funktionsaudit bleibt als Vorher-Nachweis erhalten; dieses Dokument beschreibt die Behebung von F-01 einschließlich der zusätzlich autorisierten Exportziele.
