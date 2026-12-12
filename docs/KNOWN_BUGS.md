# Airmius – Bekannte Fehler und Verdachtsfälle

Stand: 12. Dezember 2026. Ein bestätigter Produktfehler braucht einen nachvollziehbaren Beleg für abweichendes Verhalten. Für eine statisch belegte Dokumentationsabweichung reichen die widersprechenden Quellen. Testhindernisse und fehlende Freigaben werden im [Testprotokoll](TEST_RESULTS.md) beziehungsweise [Backlog](BACKLOG.md) geführt.

## Bestätigte offene Produktfehler

Bei der Dokumentationsaufnahme wurde kein neuer Produktfehler reproduziert. Die Aussage gilt für die hier ausgeführten Prüfungen. Sie ersetzt weder die PHP-Feature-Suite noch eine manuelle Abnahme.

## Behobene Flutter-Fehler

Am 12. Dezember 2026 auf dem QA-Ausgangsstand `e35db6136` mit Widget-Tests nachvollzogen.

- Fehlgeschlagene Push-Registrierungen konnten nach erfolgreicher Anmeldung eine typbedingte Folgeausnahme auslösen. Ein verspäteter Push-Token umging beim Wiederholungsversuch das Speichern der bereits erteilten Zustimmung.
- Schrittüberschriften im Sitzungsformular, Sammelaktionen und das Auswahlfeld der Website-Anfrage liefen bei schmaler Anzeige oder großer Schrift über. Auf einem Smartphone konnte auch das Menü für zusätzliche Profilaktionen unten überlaufen.
- Der Mitgliedseditor verwendete bereits freigegebene Text-Controller während der Schließanimation. Das Rechnungsformular meldete einen verdeckten Material-Hintergrund für einen Schalter.
- Der Sponsor-Arbeitsbereich zeigte ohne Organisationsauswahl den Prüfstatus nicht an. Hinterlegte Korrekturhinweise waren im Arbeitsbereich nicht sichtbar. Beim Verein fehlte der Einstieg ins persönliche Sport-Matching. [Testergebnisse](TEST_RESULTS.md).

## Behobene Produktfehler aus dem Browser-Audit

### UI-01 – Cookie-Schaltfläche überdeckt Teil des Passwort-Links

Am 12. Dezember 2026 auf dem Ausgangsstand `fd3aa1548` mit Chromium bei 390×844 Pixeln reproduziert. Auf `/login` nach „Nur notwendige“ überdeckte die Cookie-Schaltfläche den linken Teil von „Passwort vergessen?“ auf 11×19 Pixeln. Auf Authentifizierungsseiten steht sie jetzt oben an der logischen Endseite. Im Nachtest gab es in keiner der zwölf Kombinationen aus Sprache und Bildschirmgröße eine Überdeckung. [Nachtest](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).

### UI-02 – Cookie-Einstellungen auf der Passwort-Reset-Seite verdeckt

Am 12. Dezember 2026 auf dem Ausgangsstand `fd3aa1548` reproduziert. Nach der Cookie-Auswahl von der Anmeldung zur Passwort-Anforderung wechseln. Die Anmeldekarte lag auf einer höheren Ebene. Der Treffertest an der Mitte der Cookie-Schaltfläche erreichte sie in allen zwölf Kombinationen nicht. Die korrigierte Schichtung lässt das Öffnen des Cookie-Dialogs wieder zu. [Nachtest](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).

### UI-03 – Sprachwechsel wird durch alten URL-Parameter überschrieben

Am 12. Dezember 2026 auf dem Ausgangsstand `fd3aa1548` reproduziert. Die Startseite mit `?locale=de` öffnen und über die Sprachauswahl zu einer anderen Sprache wechseln. Der Rücksprung verwendete weiterhin die alte Sprache aus der URL. Der Controller aktualisiert jetzt einen vorhandenen Sprachparameter und erhält die anderen Parameter. Alle vier Zielsprachen wurden über die sichtbare Sprachauswahl und auf der Folgeseite geprüft. [Nachtest](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).

## Bestätigte Dokumentationsabweichungen

### D-01 – MVP-Rollenmatrix ohne Sponsor-Persona

Die [MVP-Rollenmatrix](AIRMIUS_ROLE_MATRIX_MVP.md) vom 8. Juli 2026 führt fünf Personas auf und verweist auf `AirmiusRoleMatrix` als technische Quelle. Die [aktuelle Matrix](../app/Support/AirmiusRoleMatrix.php) enthält zusätzlich `sponsor` mit eigenem Scope sowie den Plattformrollen `sponsor` und `sponsor_manager`. Der zugehörige [Unit-Test](../tests/Unit/AirmiusRoleMatrixTest.php) wurde in diesem Auftrag ausgeführt. Folgearbeit: [DOC-02](BACKLOG.md).

### D-02 – Event-Vertrag führt implementierte Pfade als Lücken

Der [Event-Sichtbarkeitsvertrag](EVENT_VISIBILITY_CONTRACT.md#known-gaps) nennt fehlende Serienreferenzen und einen fehlenden separaten QR-Check-in-Pfad. Der heutige [EventService](../app/Services/EventService.php) schreibt `recurrence_series_id` und hat einen Pfad zur Bearbeitung zukünftiger Serientermine. Die [API](../routes/api.php) registriert einen eigenen Endpunkt für Check-in-Tokens und Check-in-Aktionen. Der Quellabgleich bestätigt die Abweichung im Text. Die vollständige fachliche Abdeckung von Serienänderungen, Absagen und QR-Check-in wurde in dieser Phase nicht ausgeführt. Folgearbeit: [DOC-01](BACKLOG.md).

## Verdachtsfälle

Aus diesem Durchlauf liegen keine neuen unbelegten Produktbefunde vor. Die offenen Provider-, Geräte- und Staging-Prüfungen sind Nachweislücken. Bei einem neuen Verdacht betroffene Plattform, Rolle, Scope, erwartetes Verhalten und nächste Prüfung festhalten. [Testplan](TEST_PLAN.md).

## Historisch behoben oder abgelöst

| Befund | Letzter dokumentierter Stand |
| --- | --- |
| Fehlende beworbene GPX-Import-/Export-Endpunkte | Das November-Audit reproduzierte HTTP 405 für den Import. Der [GPX-Fixbericht](ux-review/gpx-fix.md) dokumentiert Implementierung und Nachtest. |
| Zwei fehlerhafte Login-Sperren-Tests | Der [Testfixbericht](ux-review/lockout-test-fix.md) dokumentiert die Korrektur des Fixture-Aufbaus und den gezielten Authentifizierungs-/Reset-Nachtest. |
| Zu geringer Kontrast bei primären Air-Buttons | Die [Air-Korrektur](ux-review/air-contrast-fix.md) dokumentiert Farbtoken und Kontrast für Normal- sowie Hoverzustand. Die Frontend-Suite einschließlich Kontrastvertrag lief in dieser Phase erneut. |
| Fehlende Zeitzone bei Dashboard-Events und inkonsistenter Club-Cockpit-Kalender | Im vorgefundenen [Web-QA-Bericht](Airmius_Web_QA_Ergebnis_2026-12-06.md) als lokal behoben dokumentiert. Der zugehörige lokale Anwendungsstand war bereits vorhanden. |
