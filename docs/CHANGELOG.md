# Airmius – Changelog

## 13.12.2026 – Airmius Gym Mode

Gym Mode in der Web-Trainingsübersicht und in Flutter ergänzt. Freies Training, letzte eigene Kraftsätze, Übungswechsel, Zusatzsätze, Satzpausen und Abschluss mit lokalem Entwurf und wiederholbarer Übertragung. Beim Übungstausch bleiben bereits dokumentierte Sätze erhalten.

## 13.12.2026 – Trainer-Cockpit T15-02

Trainer-Cockpit in der Sportnavigation, direktes Webfeedback, Filter und Wochenverlauf in Web und App sowie Schnellzugriff zur Planerstellung.

## 13.12.2026 – Kurserstellung

Eigene Seite für neue Kurse, vier Schritte für Entwürfe, Vorschau, lokale Zwischenspeicherung der ersten Eingaben, Drag-and-drop für Lektionen und private Kurskopien mit neu zugeordneten Aufgaben und Quizfragen.

### 13.12.2026 – Web-Lernraum

Nach der Einschreibung stehen Lektion, Medien und Aufgaben im Hauptbereich. Der Kursplan ist einklappbar und auf schmalen Bildschirmen zunächst geschlossen. Vor- und Zurücknavigation überspringt gesperrte Lektionen. Antworten bleiben während eines Lektionswechsels im Arbeitsspeicher. Notizen, Fragen und Bewertungen lassen sich getrennt öffnen.

### 13.12.2026 – Tutor-Studio in der Verwaltung

Plattformrollen mit Verwaltungszugriff erreichen das Tutor-Studio direkt unter „Inhalte“ im Verwaltungsmenü. Die Kursrechte bleiben unverändert.

## 13. Dezember 2026 – Airmius-Befunde an die Entwicklung

- AI Office weist bestätigte Prüfbefunde und gemeldete fehlende Funktionen der passenden Entwicklungsrolle zu. Ein passender freigegebener Dateistand erlaubt automatische Vorschläge. Der Diff wird nach Freigabe lokal übernommen und über das hinterlegte Profil geprüft. [Bedienung](../ai-office/README.md#team-und-freie-aufträge)

## 13. Dezember 2026 – Parallele Aufträge im AI Office

- Unabhängige Aufträge laufen gemeinsam. Für kollidierende lokale Prüfungen zeigt der Verlauf den Wartegrund und startet sie automatisch, sobald ihre Arbeitsmittel frei sind. Die Dauerprüfung reserviert ihre Testressourcen je Phase. [Bedienung](../ai-office/README.md#mehrere-aufträge-gleichzeitig)

## 13. Dezember 2026 – Gemeinsame Live-Ansicht im Prüfbüro

- Die Dauerprüfung zeigt die Browserbilder aller gestarteten Arbeitsplätze in einer gemeinsamen Ansicht. Jede Sitzung kann einzeln geöffnet werden. [Bedienung](../ai-office/README.md#automatische-dauerprüfung)

## 13. Dezember 2026 – Team-Browser in der Airmius-Dauerprüfung

- Nach dem lokalen Web-Build startet die Dauerprüfung bis zu zwölf interaktive Browserprüfungen parallel. Jeder Arbeitsplatz hat eine eigene Live-Ansicht und einen Nachweis im gemeinsamen Prüfauftrag. [Testplan](TEST_PLAN.md#laufende-prüfung-im-ai-office)

## 13. Dezember 2026 – Parallele Webprüfungen im AI Office

- Ein Teamlauf startet bis zu zwölf getrennte Chromium-Sitzungen. Das Büro zeigt pro Arbeitsplatz laufende Schritte, Browserbilder und den letzten Prüfnachweis. [Testplan](TEST_PLAN.md#paralleler-browserlauf-im-ai-office)

## 13. Dezember 2026 – Sichtbare Airmius-Prüfungen im AI Office

- Der Prüfkatalog zeigt alle 490 Fälle der Webabnahme. Sieben Fälle sind mit startbaren Profilen verknüpft.
- Laufende Browserprüfungen zeigen Schritte und Aufnahmen pro Mitarbeiter. Ein sichtbares lokales Chromium-Fenster kann für Einzelprüfungen aktiviert werden.
- Ein gemeinsamer API-Prüflauf deckt 300 Sportler in fünf Vereinen, fünf Trainer und drei getrennte Sponsororganisationen ab. [Testplan](TEST_PLAN.md#rollenübergreifende-qa-wellen)

## 13. Dezember 2026 – Airmius-Dauerprüfung im AI Office

- Das Büro startet wiederkehrende Sportler-, Vereins- und Sponsorprüfungen und legt Folgeaufträge für offene Ergebnisse an.
- Die gemeinsame Funktionsprüfung nutzt den Sportartenkatalog und prüft je Eintrag Vereinsaufnahme, Team, Training und Sponsoring mit getrennten Testkonten. [Testplan](TEST_PLAN.md#laufende-prüfung-im-ai-office)

## 13. Dezember 2026 – Flutter-Analyse

- Unbenutzten Material-Import aus dem lokalen Onboarding-Test entfernt. [Testergebnisse](TEST_RESULTS.md#13-dezember-2026--flutter-analyse-nach-dem-main-push)

## 12. Dezember 2026 – Dashboard und Prüfstand auf main

- Das Dashboard zeigt anstehende Ereignisse in ihrer gespeicherten Zeitzone. Das Vereins-Cockpit bietet den Aufgabenbereich auch in weiteren internen Ansichten an.
- Die Datenschutzeinstellungen laden ihre Übersetzungen beim Öffnen der Seite. Das arabische Startpaket bleibt unter dem Größenlimit.
- Der Navigationstest prüft das Vereinsverzeichnis unter „Entdecken“ und die Zugriffsgrenze für die Teamverwaltung. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--integration-auf-main)

## 12. Dezember 2026 – Flutter-Regressionen repariert

- Die Push-Registrierung behandelt Fehler bei der Anmeldung wieder im vorgesehenen Hintergrundablauf und prüft bei jedem Wiederholungsversuch die gespeicherte Zustimmung.
- Sitzungsformulare, Mitgliederverwaltung, Website-Anfrage und Profilaktionen passen sich an schmale Fenster und große Schrift an. Der Mitgliedseditor gibt seine Controller nach der Schließanimation frei.
- Der Sponsor-Arbeitsbereich zeigt den Prüfstatus und hinterlegte Korrekturhinweise wieder an. Die Vereinsnavigation bietet wieder den Einstieg in das persönliche Sport-Matching.
- Die Widget-Tests öffnen aktuelle Dialoge, Seiten und Auswahlfelder. Die API-Fakes bilden unter anderem Rechnungsaktualisierung, Club-Berechtigungen, Benachrichtigungen und den Upload ins ausgewählte Team ab. [Testergebnisse](TEST_RESULTS.md).

## 12. Dezember 2026 – Webabnahme mit den vorrangigen PDF-Fällen

- Die globale Websuche behandelt Prozentzeichen und Unterstriche als eingegebene Zeichen. Die Rückgabe unpassender Treffer durch ungewollte Platzhaltersuche ist korrigiert.
- Das Webformular für die Vereinsaufnahme kann die allgemeine Anfrage auch bei einem Verein ohne veröffentlichte Mitgliedschaftstypen absenden.
- Das Trainer-Cockpit berücksichtigt den Feedbackverlauf bei offenen Rückmeldungen und in der Wochenübersicht.
- Bei der Beitragsmoderation kann der betroffene Autor von der Entscheidung zum Einspruch wechseln. Die Moderation kann den Einspruch mit Begründung entscheiden. Berechtigte Vereinsverantwortliche können in der Mitgliederverwaltung den Familienzugriff für das betroffene Kind widerrufen.
- Der Überweisungsdialog für Vereinsrechnungen zeigt bei einer bereits verbuchten Teilzahlung den offenen Restbetrag.
- AI Office bietet sechs PDF-bezogene Prüfprofile mit eigenem Prüfumfang an. Die [Webprüfmatrix](qa/airmius-web-pruefmatrix.csv) führt alle Fälle mit Verantwortlichen und aktuellem Nachweis.

## 12. Dezember 2026 – Ehrenamtsauftrag in AI Office und Zugriff fremder Vereine

- Die Live-Planung verarbeitet längere beschreibende Antworten. Offene Projektaufträge können mit aktualisierten Profilen erneut geplant werden. Das Mitgliederprofil prüft Sichtbarkeit und die Ablehnung von Bewerbungen durch Gäste und Mitglieder eines anderen Vereins auf drei Webansichtsgrößen.

## 12. Dezember 2026 – Codex-Verbindung beim Start eines Projektauftrags

- AI Office findet die CLI der installierten Codex-Desktop-App unter Windows. Im Projektauftrag lässt sich die Anmeldung prüfen, während der Entwurf geöffnet bleibt. [Fehlerbehebung](../ai-office/TROUBLESHOOTING.md)

## 12. Dezember 2026 – Freier Auftragstext als Standard in AI Office

- **Neuer Auftrag** öffnet direkt die Projektleitung. Die manuelle Profilwahl steht unter **Einzelprüfung**. Die Projektleitung berücksichtigt namentliche Zuweisungen passend zur Rolle. [Anleitung](../ai-office/README.md#ein-ziel-an-die-projektleitung-geben)

## 12. Dezember 2026 – AI-Office-Projektleitung und Ehrenamt für Mitglieder

- Projektziele an die Projektleitung übergeben. AI Office plant, weist Prüf- und Entwicklungsaufgaben zu und startet die Nachprüfung nach freigegebenen Änderungen. [Anleitung](../ai-office/README.md#ein-ziel-an-die-projektleitung-geben)
- Vereine können bei Jobs und Ehrenamt öffentlich oder nur für aktive Vereinsmitglieder veröffentlichen. Die Zielgruppe gilt für Sichtbarkeit und Interessenbekundung auf Web und API. Die App-Verwaltung kann die Einstellung bearbeiten.

## 12. Dezember 2026 – Ehrenamtsangebot in AI Office prüfen

- Browserprofil für Vereinsveröffentlichung, Sportler- und Gastbewerbung sowie den Eingang im Vereinscockpit ergänzt. AI Office weist das tatsächliche Profil im Auftragsdetail und im Bericht aus. [AI-Office-Anleitung](../ai-office/README.md#mit-airmius-arbeiten)

## 12. Dezember 2026 – AI-Office-Auftragsstart und Canva-Zuständigkeit

- Automatische Zuweisung in AI Office unter Node 24 korrigiert. Beim Canva-Handbuch verantwortet die gewählte Dokumentationskraft den Auftrag. Die Sponsor- und Vereinsprüfung wird im Dialog separat ausgewiesen. [AI-Office-Anleitung](../ai-office/README.md#mit-airmius-arbeiten)

## 12. Dezember 2026 – AI-Office-Team und Entwicklungsfreigaben

- Mitarbeiterverwaltung, dateibezogene Airmius-Entwicklungsaufträge mit Codex und lokaler Diff-Freigabe sowie Canva-Handbuchanbindung ergänzt. Die Canva-Verbindung benötigt eine registrierte App. [AI-Office-Anleitung](../ai-office/README.md#team-und-freie-aufträge), [Prüfprotokoll](../ai-office/TESTING.md#teamverwaltung-entwicklungsauftrag-und-canva--12-dezember-2026)

## 12. Dezember 2026 – Airmius-Rollenaufträge und Canva-Handbuch

- Das lokale Airmius-Repository mit rollenbasierten Prüfprofilen in AI Office verknüpft. Lumen Notes archiviert und den ersten Auftrag für das bestehende Canva-Handbuch eingerichtet. [AI-Office-Anleitung](../ai-office/README.md#mit-airmius-arbeiten)
- In der Liste offener Vereinspartnerschaften erhält jeder Prüflink den Sponsornamen im zugänglichen Linktext. Den Klickweg auf Desktop, Tablet und Smartphone geprüft und auf Seite 47 der Canva-Bedienungsanleitung dokumentiert. [Testnachweis](TEST_RESULTS.md#12-dezember-2026--offene-sponsor-anfragen-und-canva-handbuch), [Canva-Bedienungsanleitung](https://www.canva.com/d/MYZl65sxSvshdTc)

## 12. Dezember 2026 – Eigenständiger Arbeitsbereich für AI Office

- Unter `ai-office/` ein lokales Pixel-Art-Büro mit echten Codex-Ausführungen, einem synthetischen Testprojekt und einem freigabegesteuerten Playwright-Fehlerbehebungsablauf ergänzt. [AI-Office-Changelog](../ai-office/CHANGELOG.md), [Testnachweise](../ai-office/TESTING.md)

## 12. Dezember 2026 – Android-Aufnahmeversuch

- Android-Aufnahme für die Anmeldeseite versucht; Testplugin nicht registriert beziehungsweise Emulator später offline. Keine Aufnahme übernommen. Diagnose und Korrektur der verwendeten lokalen Flutter-Version sind in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--android-bildschirmaufnahme-noch-offen) dokumentiert.

## 12. Dezember 2026 – Android-Anmeldung im Handbuch

- Android-Anmeldung eines synthetischen Sportlerkontos gegen den isolierten Testserver erfolgreich auf dem Emulator geprüft. Canva-Handbuch Seite 44 und Wegweiser ergänzt; Testumfang und offene Punkte in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--android-anmeldung-mit-synthetischem-sportlerkonto).

## 12. Dezember 2026 – Android-Integrationstest für den Start

- Flutter-SDK-Integrationstest für isolierten lokalen Server, optionalen Berechtigungsdialog und Anmeldemaske ergänzt und erfolgreich auf Android-Emulator ausgeführt. Entwicklungsabhängigkeit und Windows-Symlink-Einschränkung sind in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--android-start-und-anmeldemaske) dokumentiert.

## 12. Dezember 2026 – Netzwerkgrenze des Testemulators

- WLAN und mobile Daten des Testemulators für die vorbereitete Android-QA vorübergehend deaktiviert; fehlendes Standardnetz und lokale TCP-Portweiterleitung überprüft. Die HTTP-Verbindung der App und der vollständige Ablauf bleiben offen. [Nachweis](TEST_RESULTS.md#12-dezember-2026--netzwerkgrenze-des-android-testemulators).

## 12. Dezember 2026 – Android-Testumgebung vorbereitet

- Android-Emulator und lokalen isolierten Testserver vorbereitet; separate Debug-App mit lokaler API-Adresse gebaut und installiert. Weitere Netzwerkdienste und vollständige App-Abläufe bleiben vor der Nutzung zu prüfen. [Nachweis](TEST_RESULTS.md#12-dezember-2026--android-testumgebung-vorbereitet).

## 12. Dezember 2026 – Flutter-Rollenangebote mehrsprachig geprüft

- Widget-Test für Annahme und Ablehnung eines Teamrollenangebots auf schmaler Oberfläche in DE, EN, FR und AR mit RTL ergänzt und ausgeführt; Umfang und Grenzen in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--flutter-rollenangebote-in-vier-sprachen).

## 12. Dezember 2026 – Sprachregeln im redaktionellen Leitfaden

- Den [Canva-Leitfaden](https://www.canva.com/d/Yj2YYJFpdWgS3bd) auf Seite 12 um konkrete Prüfpunkte für verständliche Formulierungen, einheitliche Begriffe, DE/EN/FR/AR und RTL ergänzt. Auf Seite 5 den Hinweis präzisiert, dass Einwilligung gegebenenfalls zu prüfen ist. Die Inhalte bleiben ein Entwurf zur Abstimmung.

## 12. Dezember 2026 – Teamrollenangebote überprüft

- Ablehnung eines Teamrollenangebots auf Desktop, Tablet und Smartphone im lokalen Browser getestet und Canva-Seite 42 entsprechend ergänzt. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--teamrollenangebot-im-web-ablehnen).
- Browserprüfung für Angebot und Annahme einer Teamrolle auf Desktop, Tablet und Smartphone mit getrennten synthetischen Konten ergänzt; Details und Grenzen in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--teamrollenangebot-im-web-annehmen).
- Canva-Handbuch auf Seite 42 um eine Smartphoneaufnahme und die geprüfte Klickfolge zum Rollenangebot ergänzt; Wegweiser aktualisiert.
- Bestehende serverseitige Tests für Annahme, Ablehnung, Zugriffsgrenzen und Widerruf von Teamrollenangeboten ausgeführt; Ergebnis und Testgrenzen sind in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--teamrollenangebote-und-berechtigungen) dokumentiert.

## 12. Dezember 2026 – Ablehnung von Nachrichtenanfragen

- Browserprüfung für das Ablehnen einer Nachrichtenanfrage auf Desktop, Tablet und Smartphone ergänzt; Anfrageliste nach Ablehnung und erneutem Laden geprüft. Details und Grenzen stehen in [TEST_RESULTS.md](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfrage-im-browser-ablehnen).
- Canva-Handbuch um die Klickfolge zum Ablehnen auf Seite 40 und den entsprechenden Verweis im Wegweiser ergänzt.
- Wegweiser um Teams und Rollen auf Seite 39 ergänzt; auf Seite 37 den inzwischen auch im Web geprüften Ablehnungsablauf mit Verweis auf Seite 40 aktualisiert.

## 12. Dezember 2026 – Nachrichtenanfragen im Handbuch

- Den Webchat-Filter für geöffnete Nachrichtenanfragen und angenommene Chats lokal korrigiert und den ausgewählten Filter zugänglich markiert. Eine bebilderte Anleitung unterscheidet lokal getestete Annahme von serverseitig geprüfter Ablehnung. Benannte Mailtransporte der isolierten Browser-Fixture werden zusätzlich gefälscht. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfragen-und-jugendschutz).
- Die Annahme und Rückkehr zur Chatliste auf Tablet und Smartphone geprüft und eine mobile Testaufnahme im Handbuch ergänzt. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfrage-auf-tablet-und-smartphone).

## 12. Dezember 2026 – Chat-Bildausfall und Anleitung

- Das Webchat zeigt bei fehlgeschlagenen Avatar-Bildquellen Initialen. Eine getestete, bebilderte Direktchat-Anleitung wurde in Canva ergänzt; die Abbildung kennzeichnet den lokalen Fallback. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--avatar-fallback-und-chat-handbuch).
- Den Austausch und Avatar-Fallback auf Tablet und Smartphone nachgeprüft und eine gesonderte Smartphone-Seite mit synthetischer Testaufnahme ergänzt. [Testumfang](TEST_RESULTS.md#12-dezember-2026--direktchat-auf-tablet-und-smartphone).

## 12. Dezember 2026 – Chat-Kontaktauswahl

- E-Mail-Adressen aus der Web-Teilnehmerauswahl entfernt und die Serverantwort auf ID und Namen begrenzt. Ein isolierter Regressionstest prüft die Datenminimierung; ein Browserlauf prüfte den Nachrichtenaustausch zwischen synthetischen Kontakten. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--direktchat-und-kontakt-datenminimierung).

## 12. Dezember 2026 – Lernkurs-Anleitung

- Die Canva-Bedienungsanleitung um eine bebilderte Klickfolge für einen kostenlos belegbaren Kurs ergänzt. Kurs und Lektion wurden über eine ausdrücklich isolierte Browser-QA-Fixture angelegt und im Desktop-Web getestet. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--kostenlosen-lernkurs-im-web-nutzen).
- Den Test wiederholbar gemacht und auf Tablet und Smartphone erweitert; den geprüften Umfang und den Seitenverweis in Canva ergänzt. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--lernkurs-auf-drei-bildschirmgrößen).

## 12. Dezember 2026 – Rückmeldung zu Privatsphäre-Einstellungen

- Das Webformular zeigt nach dem Speichern der Privatsphäre-Einstellungen eine eigene Erfolgs- oder Fehlermeldung statt der im Privatsphäre-Reiter unsichtbaren Adressmeldung. Texte für DE, EN, FR und AR ergänzt. Die Canva-Anleitung enthält eine neue Testaufnahme. [Testumfang und offene Prüfungen](TEST_RESULTS.md#12-dezember-2026--privatsphäre-einstellungen-im-web).
- Erfolgs- und Validierungsfehlerfall im Desktop-Web in vier Sprachen geprüft und den lokalen Stand auf der Testaufnahme gekennzeichnet. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--sprach--und-fehlerprüfung-der-privatsphäre-rückmeldung).

## 12. Dezember 2026 – Privatsphäre-Hinweis in der Bedienungsanleitung

- Den Hinweis zu privaten Profilen in der Canva-Anleitung präzisiert und die Webantwort für Profilinhaber und fremde Personen mit einem Regressionstest geprüft. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--privates-webprofil-und-handbuchhinweis).
- Auf Seite 30 die schmale Schrift durch Inter ersetzt und die beiden Überschriften hervorgehoben; die Darstellung anschließend im Canva-Editor kontrolliert.

## 12. Dezember 2026 – Vereinsfreigabe für Sponsoring

- Neue Benachrichtigungen zu Sponsorenpartnerschaften verweisen lokal auf eine vereinsbezogene Ansicht mit Annahme oder Ablehnung; alte Links führen zur Übersicht offener Anfragen. Ein Link in der Vereinsübersicht erschließt dieselbe Liste für berechtigte Personen. Liste, Ansicht und Entscheidung prüfen das Sponsoren-Bearbeitungsrecht und den Vereinskontext serverseitig. [Testumfang und offene Punkte](TEST_RESULTS.md#12-dezember-2026--alte-sponsoring-links-und-vereinsübersicht).

## 12. Dezember 2026 – Canva-Anleitung und Markenleitfäden

- Das [Corporate Design Manual](https://canva.link/t3a03cy9d3ryzjm) unterscheidet den grün-marinefarbenen Gestaltungsvorschlag von den bestehenden Web- und App-Themes. Original-Logos, ausgewählte Kontrastwerte und offene Validierungen sind dokumentiert.
- Den [redaktionellen Leitfaden mit Moodboard](https://www.canva.com/d/9fWfKYcLJwTpjuH) um Hinweise zu Zielgruppen, Jugendschutz und den Sprachen DE, EN, FR und AR ergänzt. Alternative Farben und Schriften sind gekennzeichnet; das Bild-Moodboard weist auf die Prüfung von Bildrechten und Freigaben hin. Ausgewählte Seiten wurden gestalterisch an das vorgeschlagene Airmius-Grün angepasst und in Canva visuell kontrolliert.
- In der neuen [Bedienungsanleitung](https://www.canva.com/d/4lbgKfltiUA5HBg) Original-Wortmarken ergänzt und schematische Darstellungen gekennzeichnet. Die öffentliche Sponsorensuche wurde lokal geprüft; ergänzende echte Testaufnahmen zeigen die Suche, die Anmeldung und die Vereinsverwaltung. Der Umfang der [Sponsorensuche-Prüfung](TEST_RESULTS.md#12-dezember-2026--öffentliche-sponsorensuche-für-die-bedienungsanleitung) ist begrenzt; eine vollständige Rollen- und Funktionsanleitung steht noch aus.
- Die Bedienungsanleitung um eine als Server-Test gekennzeichnete Seite zu Sponsoring-Rechten und offenen Anfragen ergänzt. Grundlage sind [isolierte Feature-Tests](TEST_RESULTS.md#12-dezember-2026--sponsoring-anfragen-und-organisationskontexte), keine vollständige Prüfung der Benutzeroberfläche.
- Die lokal getesteten Schritte zur Vereinsentscheidung und eine beschriftete Testaufnahme mit synthetischen Daten in der Bedienungsanleitung ergänzt. Die neue Freigabeansicht ist im lokalen Arbeitsstand; weitere Gerätegrößen und Flutter sind noch offen. [Testnachweis](TEST_RESULTS.md#12-dezember-2026--neue-sponsoring-benachrichtigung-und-ablehnung).

## 12. Dezember 2026 – Corporate Design Manual

- Das neue [Canva-Manual](https://canva.link/t3a03cy9d3ryzjm) um Original-Logos, Gestaltungsrichtlinien, eine echte Android-App-Aufnahme und einen begrenzten Logo-Sichtprüfungsbefund ergänzt. Offene Prüfungen sind als solche gekennzeichnet. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--logo-sichtprüfung-für-das-design-manual).

## 12. Dezember 2026 – Playwright-Checkout repariert

- Der Playwright-Job verwendet den Standard-Checkout und entfernt den GitHub-HTTP-Header direkt danach. Dadurch bleibt die Runner-Anmeldung auf den Checkout beschränkt und die frühe Submodule-Bereinigung blockiert den Job nicht. [CI-Workflow](../.github/workflows/airmius-mvp-ci.yml).

## 12. Dezember 2026 – UI/UX-Audit und Browserprüfungen in CI

- Die Cookie-Schaltfläche auf Authentifizierungsseiten oben platziert. Passwort-Link und Cookie-Einstellungen bleiben erreichbar. Die Zurück-Schaltflächen haben übersetzte Beschriftungen für Assistenztechnik und folgen der Leserichtung.
- Beim Sprachwechsel einen vorhandenen `locale`-Parameter auf die neue Auswahl gesetzt. Weitere URL-Parameter bleiben erhalten. [Audit und Testergebnisse](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).
- Den [MVP-Workflow](../.github/workflows/airmius-mvp-ci.yml) um den Chromium-Job mit eigener SQLite-Instanz, isoliertem Web-Build und Playwright-Bericht ergänzt.

## 12. Dezember 2026 – Wiederholbare Browsersteuerung

- `npm run test:browser` für Playwright-Smokes gegen die isolierte Airmius-Instanz eingerichtet. Der Lauf prüft Gastumleitung, Anmeldung und Mitgliederverwaltung in Chromium und erzeugt einen lokalen HTML-Bericht mit Screenshots. [Testplan](TEST_PLAN.md#playwright-browserlauf).

## 12. Dezember 2026 – Isolierte Airmius-Browser-Testumgebung

- Eine lokale Laravel-Instanz mit eigener SQLite-Datenbank, eigenem Speicher und synthetischen Konten für Sportler, Trainer, Vereine, Sponsoren und eine Testfamilie eingerichtet. [Testplan](TEST_PLAN.md#lokale-airmius-instanz-für-browsertests), [Testkonten](TEST_ACCOUNTS.md#lokale-browser-qa-konten).

## 12. Dezember 2026 – Lokales Playwright-Setup

- Playwright als npm-Entwicklungsabhängigkeit aufgenommen. Die Windows-Einrichtung mit projektlokalem Chromium und den Ablauf für spätere isolierte Airmius-Browsertests im [Testplan](TEST_PLAN.md#playwright-unter-windows) dokumentiert.

## 12. Dezember 2026 – Projektgedächtnis

- Arbeitsregeln in [AGENTS.md](../AGENTS.md) verankert. Einstieg, Architektur, Datenmodell, Rollen, Funktions- und UI-Pfade in [Projektübersicht](PROJECT_OVERVIEW.md), [Architektur](ARCHITECTURE.md), [Funktionen](FEATURES.md) und [UI/UX](UI_UX_GUIDELINES.md) dokumentiert.
- Die Free-/Premium-Prüfreihenfolge in den zentralen [Testplan](TEST_PLAN.md) übernommen. Den [früheren Einzelplan](Airmius_Testplan_Free_Premium.md) als historische Quelle mit einem Hinweis auf die aktuellen Matrixquellen wiederhergestellt.
- Die Rollenmatrix- und Event-Vertragsabweichungen in [bekannten Fehlern](KNOWN_BUGS.md) erfasst. Offene Abnahmen und nächste Prüfungen sind im [Backlog](BACKLOG.md) nachvollziehbar.
- Die aktuellen 198 Frontend- und 15 gezielt ausgewählten PHP-Tests sowie die Prüfgrenzen in [TEST_RESULTS.md](TEST_RESULTS.md) erfasst.
- Die automatische Übernahme der Airmius-Arbeitsregeln in einem neuen lokalen Codex-Chat geprüft. [Testergebnisse](TEST_RESULTS.md#12-dezember-2026--projektgedächtnis-im-neuen-codex-chat).
- Dauerhafte Arbeitsregeln zu DSGVO, Kinder- und Jugendschutz, Rollenperspektiven und Sportarten ergänzt. Die dazugehörigen Prüffälle stehen im [Testplan](TEST_PLAN.md#regression-rund-um-die-änderung). [Arbeitsanweisungen](../AGENTS.md#datenschutz-jugendschutz-und-sportpraxis).

## 6.–12. Dezember 2026 – Git-Verlauf als Ausgangspunkt

Diese Auswahl beschreibt Repository-Änderungen. Sie enthält keine Angaben über veröffentlichte Releases.

| Datum | Referenz | Änderung |
| --- | --- | --- |
| 12.12.2026 | `fd3aa1548` | Web-Build-Artefakte, bereits vorgefundene Dashboard- und PHPUnit-Änderungen sowie Web-QA-Bericht eingecheckt. |
| 07.12.2026 | `c177627f1` | Eigentümer können eigene SportMatching-Angebote im Web bearbeiten und löschen. |
| 07.12.2026 | `9582db0fa` | Web-Teilnahmeansichten für E-Learning mit Änderungen an Kursübersicht, Kursdetail und Aufgabenabgabe. |
| 07.12.2026 | `0149e7b69`, `2b24334af` | Web-Angleichung in SportMatching und Challenges sowie in der Angebotserstellung. |
| 07.12.2026 | `76f523b12`, `67f43dc72`, `2459a6598` | Web-Sportkarte mit aktualisierter Routengeometrie und Streckenberechnung beim Verschieben von Punkten sowie korrigierten Aktionsübersetzungen. |
| 06.12.2026 | `8a183cb7f`, `bef011953` | Lokale Zusammenstellung aerober Laufpläne und Verarbeitung wartender KI-Trainingspläne mit persistierenden Workern. |

Bei wesentlichen Folgeänderungen unter dem jeweiligen Datum die konkrete Auswirkung, den Beleg und gegebenenfalls die zugehörigen Fach- oder Testdokumente ergänzen.

## 12. Dezember 2026 – Ergänzung zur lokalen Vereinsprüfung

Die lokale Detailansicht für Sponsoring-Anfragen zeigt zusätzlich Verlängerungsfrist, Kündigungsfrist und Vertragsversion. Die Datumsreihenfolge bleibt auch in der arabischen RTL-Ansicht korrekt; Prüfumfang und offene Punkte stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Interaktionsprinzipien im Design Manual

Das neue Canva-Corporate-Design-Manual wurde auf 27 Seiten erweitert: Seite 27 beschreibt Orientierung, Rückmeldungen, Bedienbarkeit und Vertrauen für Web und App als Gestaltungsvorschlag. Die Agenda verweist auf die zusätzliche Seite. Seite und Agenda wurden in Canva visuell angesehen; die gespeicherten Texte und die Seitenzahl wurden anschließend über Canva erneut gelesen. Dies ist keine Prüfung der tatsächlichen Umsetzung oder Barrierefreiheit der Anwendung.

## 12. Dezember 2026 – Oberflächenzustände im Design Manual

Seite 28 ergänzt Gestaltungsvorschläge für Laden, leere Ansichten, Fehler und Erfolg; die Agenda wurde angepasst. Die Seite wurde in Canva visuell kontrolliert und anschließend samt Text und Seite 28 über die Canva-Abfrage wiedergefunden. Die Canva-Metadaten zeigten unmittelbar danach noch 27 Seiten, obwohl die Seitenabfrage und der Editor Seite 28 bestätigten. Eine Prüfung der Anwendung selbst ist daraus nicht abzuleiten.

## 12. Dezember 2026 – Formularbeispiel im Design Manual

Auf Seite 19 des Canva-Corporate-Design-Manuals wurde die allgemeine Beispielmeldung durch einen konkreten Hinweis zum Passwortfeld ersetzt und größer dargestellt. Für die Textfarbe #A12F2F auf Weiß ergibt die Kontrastberechnung 7,09:1. Die Folie wurde visuell kontrolliert und der gespeicherte Text erneut über Canva gelesen. Die Prüfung betrifft nur dieses Beispiel, keine produktive Formularimplementierung.

## 12. Dezember 2026 – Moodboard und Tonalität

Im Canva-Leitfaden wurde die Bildseite neutral als „Sportliche Bildsprache“ bezeichnet; Herkunft und Authentizität der Beispielbilder werden damit nicht behauptet. Die Hinweise auf Entwurfsstatus und Rechteprüfung bleiben bestehen. Die Tonalitätsseite enthält ein konkretes Beispiel für eine verständliche Handlungsaufforderung. Beide Seiten wurden visuell geprüft und die gespeicherten Texte erneut aus Canva gelesen.

## 12. Dezember 2026 – Eventfilter in der Bedienungsanleitung

Die Canva-Bedienungsanleitung um eine bebilderte Seite zum Wechsel zwischen Kalender und Liste sowie zum Anwenden und Zurücksetzen des Eventtyps ergänzt. Der lokale Test und seine Grenzen stehen in TEST_RESULTS.md; die Eventerstellung ist nicht als geprüft dargestellt.

## 12. Dezember 2026 – Eventerstellung und Teilnahme

Die Canva-Bedienungsanleitung enthält auf Seite 19 den lokal getesteten Ablauf zur Erstellung eines teaminternen Events und zur Zusage. Die Eventdetailseite zeigt die fünf Teilnahmezustände und den Teilnehmerstatus nun in DE, EN, FR und AR statt teilweise roher oder fester deutscher Werte. Die noch vorhandenen fremdsprachigen Lücken und der begrenzte Prüfumfang stehen in KNOWN_BUGS.md und TEST_RESULTS.md.

## 12. Dezember 2026 – Eventdetails: Sprachkorrektur

Zeitraum-Verbindung, Eventstatus, Sichtbarkeit, Teilnahmeüberschriften und einzelne Teilnehmerstatistiken in der Webdetailansicht für DE, EN, FR und AR ergänzt. Der verbleibende Übersetzungsbefund UI-05 bleibt offen; Umfang und Grenzen des Nachtests stehen in TEST_RESULTS.md. Keine Veröffentlichung.

## 12. Dezember 2026 – Regressionstest für Eventsprachen

Ein Playwright-Test prüft die fünf Teilnahmezustände und den Hinweis zur unbegrenzten Teilnehmerzahl in DE, EN, FR und AR auf drei Bildschirmgrößen. Ergebnis und Grenzen stehen in TEST_RESULTS.md; die bekannten übrigen Übersetzungslücken bleiben offen.

## 12. Dezember 2026 – Trainer-Cockpit in der Bedienungsanleitung

Die Canva-Bedienungsanleitung enthält eine neue Seite mit synthetischer Testaufnahme und geprüfter Navigation zu Teams, Planung und Feedback. Die Prüfung umfasst die sichtbaren Übersichten und Leerzustände; weitere Traineraktionen bleiben offen. Nachweis in TEST_RESULTS.md.

## 12. Dezember 2026 – Anwesenheit in der Bedienungsanleitung

Die Canva-Bedienungsanleitung zeigt den lokal mit synthetischen Konten geprüften Ablauf zum Speichern der Trainingsanwesenheit. Die Prüfung einschließlich Neuladen und Grenzen ist in TEST_RESULTS.md dokumentiert.

## 12. Dezember 2026 – Trainingsabschluss in der Bedienungsanleitung

Die Canva-Bedienungsanleitung wurde um den lokal geprüften Ablauf zum Trainingsabschluss mit synthetischer Testaufnahme ergänzt. Zeit- und Anwesenheitsvoraussetzungen wurden beobachtet; ein möglicher Widerspruch des Kopfstatus ist als UI-06 dokumentiert.

## 12. Dezember 2026 – Abschlussstatus der Eventdetailseite

Die Webdetailansicht kennzeichnet lokal abgeschlossene Trainings auch im Kopf. Bestehende Event- und Abschlussdaten bleiben unverändert. Browser- und Backendtests sowie offene Prüfungen sind in TEST_RESULTS.md dokumentiert.

## 12. Dezember 2026 – Rollenwegweiser in der Bedienungsanleitung

Die Canva-Bedienungsanleitung enthält auf Seite 24 einen Rollenwegweiser; das Titelblatt verweist darauf. Die angegebenen Seiten wurden einzeln mit dem zum Änderungszeitpunkt gespeicherten Canva-Inhalt abgeglichen. Der Wegweiser ist bei späteren Einfügungen oder Umstellungen auf aktuelle Seitenzahlen zu überprüfen. Er ist keine Aussage, dass alle Funktionen und Rollen vollständig dokumentiert oder geprüft sind.

## 12. Dezember 2026 – Trainingsplan in der Bedienungsanleitung

Die Canva-Bedienungsanleitung zeigt auf Seite 25 einen lokal getesteten Weg zum Anlegen eines Trainingsplanentwurfs mit Testteam und erster Einheit. Der Rollenwegweiser verweist darauf. Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Trainingsplanfreigabe im Handbuch

Die Canva-Bedienungsanleitung erläutert auf Seite 26 die lokal geprüfte Freigabe eines Trainingsplans und seine Anzeige im zugeordneten Sportlerkonto. Der Rollenwegweiser verweist auf die Seiten 25–26. Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Logo-Regeln im Corporate Design Manual präzisiert

Auf Seite 5 des neuen Canva-Corporate-Design-Manuals verweist die Regel zu Schutzraum und Mindestgröße auf den Vorschlag auf Seite 7 und kennzeichnet endgültige Werte als offen. Die gespeicherten Texte beider Seiten und das Layout auf Seite 5 wurden geprüft. Die ursprünglichen Canva-Unterlagen und Original-Logodateien bleiben erhalten.

## 12. Dezember 2026 – Redaktionelle Beispiele für Rollen und Meldungen

Der neue Canva-Leitfaden enthält auf Seite 10 beispielhafte Formulierungen für Sportler, Trainer, Vereine, Sponsoren und Tester und auf Seite 11 Beispiele für Erfolg, Fehler, Leerzustand und Feldhinweis. Beide Seiten wurden visuell im Editor sowie anhand des gespeicherten Canva-Inhalts geprüft. Die Formulierungen sind Vorschläge; Anwendung und Übersetzungen wurden dadurch nicht geändert oder getestet.

## 12. Dezember 2026 – Trainingsdokumentation in der Anleitung

Die Canva-Bedienungsanleitung zeigt auf Seite 27 einen lokal geprüften Sportlerablauf zur Dokumentation einer freigegebenen Planeinheit. Der Rollenwegweiser verweist darauf. Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Datenschutztests für Trainingslogs

Bestehende API- und Webtests für synthetische private Trainingslogs wurden gezielt ausgeführt. Ergebnisse und Grenzen stehen in TEST_RESULTS.md; es wurden keine Anwendungscodeänderungen vorgenommen.

## 12. Dezember 2026 – Trainerbenachrichtigung in der Anleitung

Seite 27 der Canva-Bedienungsanleitung weist bei der Trainingsdokumentation zusätzlich darauf hin, die Trainerbenachrichtigung zu prüfen. Das Formular hatte diesen Schalter im vorangegangenen lokalen Sportlertest standardmäßig aktiviert; dort wurde er für den synthetischen Test deaktiviert. Die aktualisierte Seite wurde visuell geprüft. Ein zusätzlicher Browserzugriff des Trainerkontos auf genau diesen Testeintrag wurde in diesem Durchlauf nicht abgeschlossen; die automatisierten Datenschutztest-Ergebnisse bleiben davon unberührt.

## 12. Dezember 2026 – Lesbarkeit des Rollenwegweisers

Seite 24 der Canva-Bedienungsanleitung erhielt für beide Spalten die im Dokument bereits vorhandene Schrift Open Sauce; Rollen und Überschriften wurden fett hervorgehoben. Die Anordnung und die vorhandenen Seitenverweise wurden im Editor visuell geprüft. Canva zeigte während der Bearbeitung vorübergehend eine zusätzliche Seitenminiatur, während die gespeicherte Designabfrage weiterhin 27 Seiten meldete; Seitenbestand vor weiteren Änderungen erneut prüfen.

## 12. Dezember 2026 – Seitenbestand und Trainingswegweiser

Die Canva-Bedienungsanleitung enthielt bei erneuter Abfrage 29 Seiten. Neben Seite 27 behandeln die zwischenzeitlich vorhandenen Seiten 28 und 29 Sichtbarkeit und Feedback zu Trainingsberichten. Der Rollenwegweiser auf Seite 24 verweist nun auf Seiten 27–29; Darstellung und Seiteninhalt wurden abgeglichen. Die weitergehenden Prüfnachweise der zwischenzeitlich ergänzten Seiten wurden in diesem Durchlauf nicht selbst ausgeführt.

## 12. Dezember 2026 – Integrationstest für Trainingsfeedback

Zwei bestehende Integrationstests für Trainingsberichte, Sichtbarkeit und Feedback liefen erfolgreich in isolierter SQLite-Speicherumgebung. Die konkreten Prüfungen und nicht abgedeckte Oberflächen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Browserprüfung Trainingsfeedback

Ein neuer gezielter Playwright-Test prüft lokal das Speichern eines für Trainer sichtbaren Trainingsberichts und den anschließenden Feedbackaustausch zwischen getrennten synthetischen Sitzungen. Desktop-Ergebnis, Voraussetzungen und Prüfgrenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Feedback-Browsertest unabhängig vom Handbuchplan

Der gezielte Playwright-Test legt seinen synthetischen Teamplan selbst an und wurde erneut erfolgreich auf Desktop ausgeführt. Voraussetzungen und Grenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Sichtbarkeit für mobile Trainingsberichte

Im responsiven Webformular sind Sichtbarkeit und Trainerbenachrichtigung jetzt auch auf schmalen Bildschirmen erreichbar. Die bisherigen Voreinstellungen bleiben unverändert. Isolierter Build und Browser-Nachtests für Smartphone, Tablet und Desktop stehen in TEST_RESULTS.md; UI-07 dokumentiert den Befund und die offenen Prüfungen. Kein Deployment.

## 12. Dezember 2026 – Live-Status auf der Sichtbarkeitsseite

Seite 28 der Canva-Bedienungsanleitung kennzeichnet die Smartphone-Korrektur von UI-07 als lokal und noch nicht live. Die Seite wurde im Editor visuell kontrolliert. Der Hinweis muss nach einem später ausdrücklich genehmigten Deployment und dessen Prüfung anhand des tatsächlichen Live-Standes aktualisiert werden.

## 12. Dezember 2026 – Navigationsweg zum Trainingsfeedback

Seite 29 der Canva-Bedienungsanleitung nennt für Trainer den Weg Training → Logs → Details. Der ergänzte Desktop-Browsertest und seine Grenzen stehen in TEST_RESULTS.md; das Canva-Layout wurde visuell geprüft.

## 12. Dezember 2026 – Feedbackweg für Smartphone und Tablet geprüft

Der bestehende Feedback-Browsertest prüft nun den in der Anleitung genannten „Details“-Link ausdrücklich und bestand auf Smartphone- und Tabletgröße. Einzelheiten und Grenzen stehen in TEST_RESULTS.md.

## 12. Dezember 2026 – Feedbackaufnahme im Handbuch

Seite 29 der Canva-Bedienungsanleitung zeigt jetzt den Feedbackbereich eines synthetischen Trainerkontos statt einer allgemeinen Berichtansicht. Die Aufnahme wurde in der isolierten Browser-QA-Instanz erstellt und im Canva-Layout visuell kontrolliert. Der zugehörige Desktop-Testlauf ist in TEST_RESULTS.md dokumentiert.

## 12. Dezember 2026 – Profilseite im Rollenwegweiser

Die inzwischen vorhandene Seite 30 der Canva-Bedienungsanleitung behandelt Profilbearbeitung und Profilsichtbarkeit. Seite 24 verweist unter „Für alle“ nun darauf. Der gespeicherte Text beider Seiten und das Layout des Wegweisers wurden abgeglichen. Die weitergehenden Profil- und Privatsphärefunktionen wurden in diesem Durchlauf nicht erneut getestet.


## 13. Dezember 2026 – KI-Team im Projektauftrag

Unter **Neuer Auftrag → Ganzes KI-Team einsetzen** plant jede aktive Fachkraft mit eigenen Anweisungen und bis zu acht dauerhaft gespeicherten Merksätzen. Die Projektleitung erhält Vorschläge und Prüfstatus. Für Entwicklung gelten weiterhin Quellfreigabe, Diff-Prüfung und lokale Übernahme.


## 13. Dezember 2026 – Autonome Auswertung und Prüferfahrung

Unter **Aufträge & Tests → Automatische Dauerprüfung → Autonomes KI-Team einschalten** beginnt die tägliche Prüfung bei bisher ausgeschalteter Automatik sofort, sonst zum nächsten Termin. AI Office muss laufen. Das Team wiederholt offene Zusatzprofile, wertet Prüfstatus aus und wählt weitere lokale Tests. Die Projektleitung priorisiert die Vorschläge. **KI-Team pausieren** stoppt weitere KI-Aufrufe der Dauerprüfung. Lokale Prüfungen laufen weiter.


## 13. Dezember 2026 – Automatische Reparatur mit Nachprüfung

Unter **Aufträge & Tests → Automatische Dauerprüfung → Automatische Fehlerbehebung** zeigt das Büro die erlaubten Dateien je Profil. **Quellübermittlung und lokale Reparaturen erlauben** aktiviert die Bearbeitung bestehender und neuer bestätigter Fehler mit offener Dateiauswahl. Die Testrolle wiederholt das Profil vor der Korrektur. Bei Erfolg endet der Auftrag ohne Änderung. Bei erneut bestätigtem Fehler erstellt die Entwicklung einen lokalen Patch. Nach der Übernahme prüft die Testrolle erneut. Bei Fehlschlag nimmt das Büro den Patch zurück, sofern der Arbeitsstand noch übereinstimmt.


## 13. Dezember 2026 – Fortlaufende Praxisrunden

Unter **Aufträge & Tests → Automatische Dauerprüfung → Fortlaufende Praxisrunden starten** wechseln sieben Runden zwischen Vereinsbeitritt, Training, Sponsoring, Ehrenamt, Beiträgen, Familie und Bedienung. Nach Build und Team-Browsern kommen offene Fachprüfungen zuerst. Die tägliche Gesamtprüfung behält ihren Termin. **Weitere Praxisrunden pausieren** lässt den aktiven Lauf enden. Bei laufendem Büro startet die nächste Runde nach etwa einer Minute, nach Blockierung oder Abbruch nach fünf Minuten. Not-Aus pausiert den Betrieb.


## 13. Dezember 2026 – Eigene Testfälle und zusätzliche Praxisteams

Die Projektleitung stellt für Praxisrunden zwei bis fünf zusätzliche Paare aus Sportlern und Vereinsleitungen zusammen. Die Personen behalten ihre Anweisungen und ihr Gedächtnis. In jedem Lauf arbeiten sie mit neuen synthetischen Konten, getrennten Sitzungen, Vereinen und Teams. Bis zu 22 Arbeitsplätze laufen parallel. Die KI wertet bis zu drei Fachbeiträge gleichzeitig aus. Danach erhält die Projektleitung die Ergebnisse. Unter **Aufträge & Tests → Automatische Dauerprüfung → Erkundung** stehen die entdeckten Kombinationen aus Rolle, Seite und Bildschirmbreite. **Eigene Testfälle** im Auftrag zeigt die konkreten Nachweise. Die Erkundung folgt sichtbaren internen Links und prüft Darstellung, zugängliche Namen und Reiter. Die KI kann für eine spätere Runde eine Prüfung der Hauptüberschrift, Linknamen oder Bildalternativen einplanen. Die Zähler beziehen sich nur auf erkundete Ziele. Die 490 fachlichen Katalogfälle behalten ihre eigenen Nachweise.


## 13.12.2026 · Training und AI Office

Trainingsentwürfe und gespeicherte Einheiten übertragen die Ortszeit als UTC. Zukünftige oder gleichzeitige Einträge verdrängen neue aktuelle Einheiten im Trainer-Cockpit nicht mehr. Nach einem Serverneustart nimmt das Office unterbrochene Aufträge mit derselben ID wieder auf. Ein laufender Einzeltest beginnt erneut. Team und Projektleitung behalten abgeschlossene Prüfungen. Die automatische Reparatur wiederholt vor einem neuen Entwurf die Ausgangsprüfung. Liegt bereits ein Patch vor, prüft das Office den Dateistand und setzt die Nachprüfung ohne erneuten Codex-Aufruf fort. Not-Aus, archivierte Projekte und widerrufene Reparaturfreigaben bleiben gesperrt. Abgebrochene Aufträge starten nicht erneut. Einmalige Quellfreigaben müssen vor einem erneuten Versand bestätigt werden.


## 13.12.2026 · Laufende Aufgabenverteilung

Unter **Aufträge & Tests → Automatische Dauerprüfung** aktiviert „Fortlaufende Praxisrunden starten“ die Aufgabenverteilung. Die aktive Projektleitung prüft alle zwei Sekunden, wer passende lokale Testprofile übernehmen kann. Bis zu zwei Zusatzaufträge laufen neben der Runde. Die Vergabe berücksichtigt Rollen, frühere Befunde, reservierte Personen, laufende Prüfungen und gemeinsame Arbeitsmittel. Sichtbar sind die Projektleitung, der zuletzt abgerufene Prüfzeitpunkt und laufende Zusatzaufträge. Die Pause unterbindet neue Zusatzaufträge und lässt begonnene Arbeit auslaufen.


## 13.12.2026 · Entwicklung, Nachtest und Aufgabenverteilung

Die Projektleitung reserviert den Checkout nur während der tatsächlichen Prüfphasen. Eine wartende automatische Reparatur erhält zwischen diesen Phasen exklusiven Zugriff. Salvatore verteilt nach erfolgreicher Teamrunde weitere Seiten an freie Browserrollen, einschließlich zusätzlicher Sportler und Vereine, in Gruppen bis zwölf Personen mit getrennten Konten. Pro Person und Runde gibt es höchstens einen solchen Zusatzauftrag. Laufende Prüfungen, belegte Ressourcen, Not-Aus und Pausen haben Vorrang. Offene Entwicklungsaufträge werden nach Rolle und Auslastung verteilt.

Luna kann bestätigte namenlose Schaltflächen in der Bildnavigation von /login lokal korrigieren. Die Regel für AuthVisualSlider.vue sendet keine Quellen. Frühere wegen ungültigem Vorschlag blockierte Fälle dieses Typs werden erneut geprüft. Bei ungültigem Antwortformat anderer automatischer Reparaturen ist nach erneuter Freigabeprüfung ein zweiter Modellaufruf möglich. Bei leerem Entwurf bleibt die Begründung sichtbar. Für Flutter-Teamrollen übernimmt die Sportler-QA den Nachtest. Im Auftragsdetail stehen Übernahme, Rücknahme oder Abschluss ohne Änderung getrennt vom Tokenverbrauch.


## 13.12.2026 · Zusatzaufträge während der Entwicklung

Bei laufenden Praxisrunden vergibt die Projektleitung auch während eines automatischen Codex-Entwurfs lokale Prüfaufträge. Ist der Web-Build des Browserprofils erfolgreich, können freie Rollen parallel weitere Seiten erkunden. Die zugewiesene Entwicklung und der zuständige Tester bleiben reserviert. Die Übernahme wartet auf laufende Lesezugriffe. Der Nachtest prüft den neuen Stand, bevor weitere Änderungen zugelassen werden.


## 13.12.2026 · Verbesserungen nach bestandenen Tests

Unter **Aufträge & Tests → Automatische Dauerprüfung → Verbesserungen nach bestandenen Prüfungen** ist eine separate Freigabe verfügbar. Bei laufenden Praxisrunden und aktiver Fehlerbehebung vergibt die Projektleitung auch nach bestandenen Fachprüfungen einen Verbesserungsauftrag. Web, App und Backend wechseln sich ab. Ein Teamvorschlag kann die Prüfung ergänzen. Die bisherige Fehlerbehebung behält Vorrang. Eine andere Rolle prüft denselben Ablauf vor und nach der Änderung. Das Ergebnis, der Diff und eine mögliche Rücknahme stehen im Auftrag. Ohne klaren Nutzen bleibt der Code unverändert. Die Arbeit läuft weiter, solange der Server läuft und der Betrieb freigegeben ist.


## 13.12.2026 · Anmeldung, Teamrollen und Sponsoring

Die Anmeldung verknüpft Hinweise zu E-Mail und Passwort mit den Formularfeldern für Screenreader. Die Flutter-Ansicht liest das Ablaufdatum eines Rollenangebots einmal ein und kann nicht lesbare Werte unverändert anzeigen. Die Liste offener Sponsoring-Anfragen lädt nur die für Liste und Sponsorzuordnung benötigten Felder. Die Detailansicht und Zugriffsprüfungen bleiben erhalten.

## 13.12.2026 · Entwicklungsfortschritt im AI Office

Neue Registerkarte mit Tages-, Sieben- und Dreißigtagebilanz, Gesamtverlauf, Teamstatus, Rücknahmen, Bildvergleich, Diff und Testbericht. Die Projektleitung erkennt laufende Tests ohne lokale Übernahme nach zwei Stunden und vergibt unter den bestehenden Freigaben begrenzte Zusatzaufträge. Die Serveränderung erfordert einen Neustart.

### 13.12.2026 – Öffentliche Testdaten

ClubsTeamsUsersSeeder, FeedChatSeeder und MarketplaceDemoSeeder laufen nur in local und testing. Bestehende Einträge bleiben zunächst unverändert. Nach freigegebenem Deployment zeigt php artisan airmius:hide-public-test-data Kandidaten an. Vor der Anwendung Ziel, Eigentümer, Buchungen, Teilnehmer und ursprüngliche Werte prüfen und sichern. Nur ausdrücklich freigegebene Schlüssel einzeln mit --apply=Tabelle/ID angeben. Bei abweichenden Treffern wird die gesamte Auswahl abgelehnt. Vereine werden ausgelistet, Artikel und Produkte auf Entwurf gesetzt, Termine privat geschaltet. Die direkte Änderung versendet keine Nachrichten. Bei Terminen ohne Team vorab die Bearbeitbarkeit klären, da der EventController für private Termine ein Team verlangt. Anschließend Listen, Suche, Detailseiten und Sitemap nach Cacheablauf anonym nachprüfen. Rücknahme anhand der gesicherten Einzelwerte.
### 13.12.2026 – Eingeloggte Suche und sichtbare Bedienelemente

Die globale Suche berücksichtigt jetzt Sportarten in Vereins- und Teamdatensätzen und löst die Synonyme Fußball, Fussball und Soccer auf. Der Marketplace-Button „Entdecken“ erhält auf mobilen Promo-Karten einen kontrastreichen grünen Hintergrund. Die Cookie-Einstellungs-Schaltfläche sitzt auf kleinen Bildschirmen mit größerem Abstand über der unteren Navigation.
### 13.12.2026 – Freigegebene Profildaten bei Jobbewerbungen

Die Recruiting-Pipeline zeigt bei einer Bewerbung jetzt die vom Bewerber ausdrücklich freigegebenen Sportarten und Erfahrungsstufen an. Ohne gesetzte Profilfreigabe bleibt die Anzeige verborgen. Die bestehende serverseitige Prüfung und Einwilligung bleiben maßgeblich.
### 13.12.2026 – Benachrichtigung bei neuer Jobbewerbung

Bei einer neuen Bewerbung erhalten der Vereinsinhaber und die Vereinsadministratoren jetzt eine ungelesene Airmius-Benachrichtigung mit direktem Link zur Recruiting-Pipeline. Der Bewerbungsvorgang versendet dafür keine E-Mail. Die Empfänger bleiben auf den betroffenen Verein begrenzt.
### 13.12.2026 – Challenge-Kommentarzähler

Nach dem erfolgreichen Absenden eines Challenge-Kommentars wird der sichtbare Kommentarzähler sofort im lokalen Challenge-Zustand erhöht. Eine Seitenaktualisierung ist dafür nicht mehr erforderlich.
