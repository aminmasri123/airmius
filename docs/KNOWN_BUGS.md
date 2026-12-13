# Airmius – Bekannte Fehler und Verdachtsfälle

## 13.12.2026 – Airmius Gym Mode

Behoben im Arbeitsstand auf Basis von 8464089ca. LogCreate.vue und useTrainingLogCreateForm.js kopierten nach dem letzten Satz einen neuen Satz und zählten offene Sätze beim Volumen. Der Flutter-Livebildschirm ersetzte beim Austausch die komplette Übung einschließlich bearbeiteter Sätze. Beide Pausenanzeigen zählten Timer-Aufrufe, wodurch die Anzeige nach Unterbrechungen abweichen konnte.

## 13.12.2026 – Trainer-Cockpit T15-02

T15-02, Codebefund am 13.12.2026. Die Rollen-Klickanleitung 6.1 nannte das Cockpit, in useAirmiusShellNavigation.js fehlte der direkte Eintrag unter Mein Sport. Eintrag ergänzt, Live-Abnahme offen.

## 13.12.2026 – Lokaler Start mit Dotenv blockiert

Beim Studio-Test auf Basis `3326dfbe5` meldete Dotenv einen ungültigen Variablennamen in der lokalen Umgebung. Bestätigt für den ersten PHPUnit-Start, keine Aussage zum Hosting. Eine isolierte leere `.env.testing` ermöglichte den Test ohne Änderung der lokalen `.env`.

## Behobene Flutter-Fehler

Am 12. Dezember 2026 auf dem QA-Ausgangsstand `e35db6136` mit Widget-Tests nachvollzogen.

- Fehlgeschlagene Push-Registrierungen konnten nach erfolgreicher Anmeldung eine typbedingte Folgeausnahme auslösen. Ein verspäteter Push-Token umging beim Wiederholungsversuch das Speichern der bereits erteilten Zustimmung.
- Schrittüberschriften im Sitzungsformular, Sammelaktionen und das Auswahlfeld der Website-Anfrage liefen bei schmaler Anzeige oder großer Schrift über. Auf einem Smartphone konnte auch das Menü für zusätzliche Profilaktionen unten überlaufen.
- Der Mitgliedseditor verwendete bereits freigegebene Text-Controller während der Schließanimation. Das Rechnungsformular meldete einen verdeckten Material-Hintergrund für einen Schalter.
- Der Sponsor-Arbeitsbereich zeigte ohne Organisationsauswahl den Prüfstatus nicht an. Hinterlegte Korrekturhinweise waren im Arbeitsbereich nicht sichtbar. Beim Verein fehlte der Einstieg ins persönliche Sport-Matching. [Testergebnisse](TEST_RESULTS.md).

## Webabnahme nach dem PDF-Prüfkatalog (12. Dezember 2026)

- **T03-08, bestätigt und lokal korrigiert.** Die globale Suche interpretierte Eingaben wie `%_` als Platzhalter und lieferte fachlich unpassende Treffer. Die Suche behandelt beide Zeichen jetzt als Teil des Suchbegriffs. Überlange Begriffe zeigen die zulässige Länge an. Drei Chromium-Läufe bestätigten die Rückmeldungen und die erwartete Zahl der Anfragen.
- **T48-01, bestätigt und lokal korrigiert.** Der Dialog für die manuelle Mitgliedsbeitragsüberweisung zeigte bei einer Teilzahlung die ursprüngliche Rechnungssumme. Er zeigt nun den noch offenen Betrag an. Zwei unabhängige Browser-Sitzungen bestätigten die 70 € nach einer Teilzahlung von 10 € auf eine Rechnung von 80 €.
- **T37-01, bestätigt und lokal korrigiert.** Die Vereinsbewerbung bot eine allgemeine Anfrage an. Bei einem Verein ohne veröffentlichte Mitgliedschaftstypen blockierte das Webformular dennoch den nächsten Schritt mit einer Pflichtfeldmeldung. Die allgemeine Anfrage bleibt in diesem Fall möglich.
- **T37-10, bestätigt und lokal korrigiert.** Das Trainer-Cockpit bezog den neuen Feedbackverlauf bei offenen Rückmeldungen nicht ein. Die Warteliste berücksichtigt jetzt, wer zuletzt geantwortet hat. Ein erneuter Beitrag des Sportlers öffnet den Eintrag wieder.
- **T48-02, bestätigt und lokal korrigiert.** Ein betroffener Beitragsautor konnte gegen die Entfernung über die Webroute keinen Einspruch einlegen und erhielt eine 403-Antwort. Die Web-Korrektur verknüpft Entscheidung, Nachricht, Einspruch und Ergebnis mit demselben Fall und schützt die private Entscheidung vor unbeteiligten Konten.
- **T48-03, bestätigte Lücke der Weboberfläche, lokal ergänzt.** Vereinsverantwortliche mit Bearbeitungsrecht erreichen den auf dieses Mitglied beschränkten Widerruf jetzt in der Mitgliederverwaltung.
- **T02-07, Altbefund aus dem PDF vom 28. November.** Eigene Datenauskunft und Berichtigung wurden in der isolierten Web-Serverprüfung bestätigt. Die im PDF erwartete nachvollziehbare Anzeige eines Bearbeitungsstatus muss noch im Browser abgeglichen werden. [Prüfmatrix](qa/airmius-web-pruefmatrix.csv)

## Live-Ehrenamtsauftrag meldete offene Abnahmepunkte trotz bestandener Prüfungen

**Bestätigt, lokal korrigiert am 12. Dezember 2026.** Der erste Live-Auftrag stoppte bei der Validierung von Plantextfeldern. Bei der Wiederholung führte die alte Bürositzung bereits die korrigierten Browserprüfungen aus. Der Planungskatalog in dieser Sitzung beschrieb deren Rollenabdeckung und Bildschirmgrößen jedoch unvollständig. Die Planvalidierung verarbeitet jetzt längere Erläuterungen und fehlende optionale Felder. Der Profilkatalog beschreibt die tatsächlich geprüften Fälle. Ein vorhandener offener Projektauftrag kann mit diesem Katalog neu geplant werden. [Prüfnachweis](TEST_RESULTS.md#12-dezember-2026--live-ehrenamtsauftrag-im-virtuellen-büro)

## Projektauftrag blieb trotz aktiver Codex-Anmeldung gesperrt

**Bestätigt und lokal korrigiert am 12. Dezember 2026.** Die Codex-CLI lag innerhalb des registrierten Windows-Desktop-Pakets, während der normale Windows-PATH keinen passenden Eintrag enthielt. AI Office findet diese Installation jetzt und prüft die Anmeldung auch im geöffneten Projektauftrag. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--codex-verbindung-bei-projektaufträgen)

## AI Office zeigte den allgemeinen Auftragsabschluss ohne sichtbares Prüfprofil

**Bestätigt, lokal korrigiert (12. Dezember 2026).** Ein Auftragstext zum Ehrenamt stand über einem bestandenen Lauf für die Web-Grundfunktionen. Der Verlauf zeigte „Abgeschlossen“, obwohl die Prüfnachweise Gastweiterleitung, Sportleranmeldung und Vereinszugriff belegten. Die Detailansicht und der exportierte Bericht nennen jetzt das tatsächlich gewählte Profil. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--ehrenamtsangebot-und-bewerbungen-im-browser)

## Automatische Mitarbeiterzuweisung in AI Office

**Bestätigt, lokal korrigiert (12. Dezember 2026).** Unter Node 24.22.3 schlug der Start eines Airmius-Auftrags ohne vorgegebene Mitarbeiter-ID beim Binden der leeren ID an SQLite fehl. Der lokale Nachtest bestand über „Neuer Auftrag“ mit automatischer Zuweisung. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--ai-office-zuweisung-und-ehrenamtsangebote)

## Nachrichtenanfrage verschwindet aus der Liste beim Öffnen

**Bestätigt, lokal korrigiert (12. Dezember 2026):** Der Anfragefilter sprang nach dem Öffnen einer ausstehenden Direktnachricht auf „Alle“, während offene Anfragen dort ausgeschlossen werden; dadurch zeigte die Liste einen irreführenden Leerzustand neben der geöffneten Anfrage. Lokal bleibt der Anfragefilter aktiv und nach Annahme wird auf „Alle“ gewechselt. Desktop, Tablet- und Smartphone-Browserprüfung bestanden; Flutter und Live-Deployment offen. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfrage-auf-tablet-und-smartphone).

## Chat-Avatare bei fehlgeschlagenem Bildladen

**Bestätigt, lokal korrigiert (12. Dezember 2026):** Im Webchat zeigten Profilbilder bei absichtlich blockierter Bildquelle ein defektes Bildsymbol. Der lokale Stand zeigt stattdessen Initialen und wurde im isolierten Desktop-Browserlauf geprüft. Andere Geräte, erfolgreiche Bilder und Flutter bleiben offen. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--avatar-fallback-und-chat-handbuch).

## Privatsphäre-Speicherbestätigung im Web

**Bestätigt, lokal korrigiert (12. Dezember 2026):** Das Privatsphäre-Formular rief die Adress-Speicherfunktion auf, deren Rückmeldung nur im Adressbereich angezeigt wurde. Der lokale Stand zeigt eine eigene Rückmeldung; der Erfolgsfall wurde in drei Web-Bildschirmgrößen und ein Validierungsfehler auf Desktop in vier Sprachen getestet. Weitere Fehlerarten, visuelle RTL-Abnahme und Live-Deployment sind offen. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--sprach--und-fehlerprüfung-der-privatsphäre-rückmeldung).

Stand: 12. Dezember 2026. Ein bestätigter Produktfehler braucht einen nachvollziehbaren Beleg für abweichendes Verhalten. Für eine statisch belegte Dokumentationsabweichung reichen die widersprechenden Quellen. Testhindernisse und fehlende Freigaben werden im [Testprotokoll](TEST_RESULTS.md) beziehungsweise [Backlog](BACKLOG.md) geführt.

## Bestätigte offene Produktfehler

### UI-04 – Partnerschaftsbenachrichtigung öffnet die Anfrage nicht

Am 12. Dezember 2026 in der isolierten Browser-QA-Instanz mit synthetischen Konten reproduziert: Nach einer Sponsorenanfrage erhielt der Eigentümer von QA Verein A die Benachrichtigung „Neue Partnerschaftsanfrage“. Ihr Link führte nach `/teams?club_id=1&section=sponsors` zur Übersicht „Vereine & Teams“; dort war die konkrete Anfrage und keine unmittelbare Annahmeaktion sichtbar. Die Benachrichtigungs-URL wird in [SponsorPartnershipService.php](../app/Services/SponsorPartnershipService.php) erzeugt. Ob und über welchen anderen Weg der Verein die Anfrage bearbeiten kann, ist noch zu prüfen. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--vereinsbenachrichtigung-für-eine-sponsorpartnerschaft).

Codeprüfung: Der vorhandene Entscheidungsdialog liegt in der globalen [Sponsorenverwaltung](../resources/js/Pages/Auth/Dashboard/Sponsors/Index.vue); deren [Controller](../app/Http/Controllers/SponsorController.php) verlangt globale Verwaltungsrechte. Lokal wurden eine vereinsbezogene Freigabeseite und eine Liste mit serverseitiger Vereins- und Rechteprüfung ergänzt. Neue Benachrichtigungen zielen auf die Anfrage, alte Links leiten zur Liste weiter. Annahme, Ablehnung, ein neuer Benachrichtigungsklick, gefüllte Liste und Vereinslink wurden mit Testkonten geprüft; URL und Mandantengrenze zusätzlich automatisiert. **Offen:** Die mobile Anwendung, weitere Bildschirmgrößen, Sprachen und Assistenztechnik sind nicht manuell nachgeprüft. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--neue-sponsoring-benachrichtigung-und-ablehnung).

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

### UI-05 – Eventdetails enthalten bei Fremdsprachen weiterhin deutsche Texte

Am 12. Dezember 2026 mit synthetischem Sportlerkonto in der isolierten Browser-QA-Instanz auf der Eventdetailseite nachgewiesen: Bei EN, FR und AR bleiben unter anderem „Zusagen, unbegrenzt“, „Verspätet“ in der Statistik und „bis“ zwischen den Zeitangaben deutsch. Die fünf Teilnahme-Schaltflächen und der Teilnehmerstatus wurden im selben Arbeitsstand übersetzt und manuell nachgeprüft. Weitere Texte, andere Zustände und Flutter sind noch nicht vollständig geprüft. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--event-erstellen-und-teilnahme).

Nachtrag 12. Dezember 2026: Die oben genannten Angaben zu Zeitraum, Eventstatus, Sichtbarkeit und Teilnahme wurden lokal ergänzt und teilweise in vier Sprachen nachgeprüft. Weitere Texte, etwa Sportjahr und Rücknavigation, bleiben auf der Eventdetailseite bei Fremdsprachen teils deutsch; UI-05 bleibt daher offen. Details und Nachtestgrenzen: TEST_RESULTS.md, „Eventdetails: Sprachkorrektur“.

### UI-06 – Abgeschlossenes Training zeigt zusätzlich „Geplant“

Am 12. Dezember 2026 in der isolierten Browser-QA-Instanz nachgewiesen: Die Detailseite des synthetischen Testtrainings zeigt nach erfolgreichem Abschluss und Neuladen im Teilnehmerbereich „Anwesenheit geprüft und Training abgeschlossen“, im Kopf aber weiterhin „Geplant“. Ob der Kopf bewusst einen separaten Terminstatus darstellen soll, ist fachlich zu klären; die Kombination kann missverständlich sein. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--trainer-training-abschließen).

Nachtrag 12. Dezember 2026: Die Webdetailansicht zeigt im lokalen Arbeitsstand bei vorhandenem Abschlussdatum „Abgeschlossen“; ein abgesagter Termin behält im Code Vorrang. Browsernachtest und Regressionstest stehen in TEST_RESULTS.md. Listenansichten, abgesagte abgeschlossene Termine und Flutter sind noch nicht nachgeprüft; daher bleibt UI-06 für diese Bereiche offen.

### UI-07 – Sichtbarkeit im mobilen Trainingsformular verborgen

Am 12. Dezember 2026 in der isolierten Browser-QA-Instanz mit synthetischem Sportlerkonto bei 390 × 844 CSS-px bestätigt: Die Auswahl „Sichtbarkeit“ und der Schalter zur Trainerbenachrichtigung waren im Webformular für die Trainingsdokumentation unterhalb des Tablet-Breakpoints ausgeblendet. Der ursprüngliche Playwright-Lauf blieb an der unsichtbaren Auswahl stehen. Im lokalen Arbeitsstand sind beide Felder auf kleinen Anzeigen sichtbar; der erneute Smartphone-Test sowie Desktop und Tablet bestanden. Die Vorgabewerte wurden nicht verändert. Nicht geprüft: echte Geräte, Flutter, weitere Sprachen, Schutzrechte Minderjähriger und vollständige Berechtigungsprüfung. Details in TEST_RESULTS.md; kein Deployment.

### UI-08 – Gleiche zugängliche Prüflinks bei mehreren Sponsorenanfragen

Am 12. Dezember 2026 im Quellcode der Vereinsliste bestätigt. Jeder Eintrag lieferte denselben zugänglichen Linknamen „Anfrage prüfen“. Lokal ergänzt der Link jetzt den Sponsornamen. Der Chromium-Test findet und öffnet „Anfrage prüfen – QA Sponsor B“ auf Desktop, Tablet und Smartphone. Mehrere gleichzeitig offene Einträge und Assistenztechnik wurden nicht separat manuell abgenommen. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--offene-sponsor-anfragen-und-canva-handbuch)
