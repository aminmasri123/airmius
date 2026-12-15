# Modul 11 · Vereinsorganisation und Ehrenamt

## 15.12.2026 · Runde 39 · Zusätzliche Prüfungen

Bei verweigerter Kamera ist in der Inventaransicht die Auswahl eines vorhandenen Bildes möglich. [Android- und Widget-Nachweis](device-permissions-r39.md).

## 15.12.2026 · Runde 34 · Schichtplanung

Der [Test des Vereinswechsels](worktree-review-r34.md) schützt in der Webansicht den laufenden Speichervorgang und in der App den Zugriff auf die Daten des vorigen Vereins.

## 15.12.2026 · Runde 32 · Wiederkehrende Aufgaben

T36-03 wurde für alle 38 festen Befehle, beide Konfigurationen der KI-Warteschlangen und den Mitternachtslauf lokal abgenommen. [Zeitfenster, Wirkung und Wiederholungen](scheduler-coverage-followup.md) sind einzeln dokumentiert. Die Prüfung umfasst keine Betriebsfreigabe eines externen Cron-Dienstes.

## 15.12.2026 · Runde 28 · Dienst und Familienkalender

Der [Abgleich der Menüwege und Kataloge](catalog-navigation-followup.md) ergänzt die früheren Direkteinstiege. Das Mitglied ruft den bestätigten Einsatz über die Hauptnavigation und den passenden Monat im Familienkalender auf. Das zweite Konto auf der Warteliste erhält diesen Dienst nicht als eigenen bestätigten Termin. Alle 26 Themen der fünf Kataloge sind den passenden Fällen und weiteren Prüfgrenzen zugeordnet.

## 15.12.2026 · Runde 27 · Inventarscanner

Bei verweigerter Kameranutzung erklärt die App den Zweck der Freigabe und bietet den Weg in die Geräteeinstellungen an. Ein allgemeiner Kamerafehler erhält eine eigene Meldung. Die Kamera kann nach Rückkehr neu starten. Ein abgelehnter Artikelcode fordert vor einem neuen Versuch eine ausdrückliche Aktion. Siehe [Android-Prüfung](device-android-handoff.md).

## 15.12.2026 · Runde 25 · Ausfall externer Sportdienste und Vertraulichkeit

### T36-06 · Wiederanlauf in Web, API und App

**Vorher.** Die ersten fünf neuen PHP-Fälle scheiterten. Ein simulierter Verbindungsabbruch beendete den automatischen Lauf vor dem zweiten Konto. Eine vorübergehend fehlgeschlagene Erneuerung stellte die Verbindung dauerhaft auf Fehler. Andere Fehlantworten setzten den Zeitstempel des letzten abgeschlossenen Imports auf heute. Dadurch konnte der nachgeholte Import ältere Aktivitäten übergehen. Zwei weitere Einzeltests bestätigten, dass eine erneute mobile Vormerkung eine bestehende Verbindung von `connected` auf `requested` zurücksetzte und eine nicht unterstützte direkte Garmin-Synchronisierung HTTP 200 mit Erfolg lieferte.

**Nachher.** Strava und Google Fit verwenden beim Verbindungsaufbau drei Sekunden und für den einzelnen HTTP-Aufruf zehn Sekunden als Grenzen. Vorübergehende Störungen behalten den letzten erfolgreichen Importzeitpunkt und eine bestehende Verbindung für den nächsten Durchlauf bei. Die Antwort enthält einen übersetzten Hinweis und den Typ `temporary`. Bei einem entzogenen Zugang fordert `reconnect` die erneute Verbindung an. Die API behält HTTP 422 mit `data.ok=false` für fehlgeschlagene Synchronisierung bei. Eine erneute Vormerkung lässt die bestehende Verbindung unverändert. Ohne direkte Synchronisierung bleibt der bisherige Stand bestehen.

- **Web.** Mit frischen synthetischen Konten in den Einstellungen Strava verbunden, eine Aktivität synchronisiert und sofort in der Liste geprüft. Nach HTTP 503 und simuliertem Verbindungsabbruch blieb der letzte erfolgreiche Zeitpunkt unverändert. Der Fehlerhinweis blieb auch nach Neuladen sichtbar. Der nächste Versuch gelang. Nach HTTP 401 wurde anstelle der Synchronisierung die erneute Verbindung angeboten. Nach erneuter Freigabe und Import war der Lauf genau einmal vorhanden. Der frühere Fall T09-10 für Entfernen und Neuverbinden bestand ebenfalls.
- **Laravel.** Ein zehn Tage zurückliegender Importzeitpunkt blieb bei HTTP 503 erhalten. Der Wiederanlauf erfasste den neun Tage zurückliegenden Lauf und duplizierte ihn bei Wiederholung nicht. Ungültiges JSON, eine als Erfolg verpackte Fehlermeldung und ein ungültiges Datum in einer gemischten Antwort führten zu keinem Teilimport. Bei Google Fit ergaben HTTP 429 und zwei erfolgreiche Versuche genau einen Tageswert. Ein abgelaufenes Zugriffstoken wurde nach einem vorübergehenden Fehler erfolgreich erneuert und das neue Erneuerungstoken gespeichert. Ein später abgewiesener Zugriff verlangte eine neue Freigabe. Der Befehl `airmius:sync-sport-integrations` verarbeitete beim simulierten Abbruch das zweite Konto weiter und im Folgelauf beide erfolgreich.
- **Flutter.** Die Integrationsseite wertet bei Fehlschlag nur den Zustand des angefragten Kontos aus. Der erneute Versuch lud die Aktivitätsliste mit dem importierten Lauf neu. Der Verbindungsstatus lief bei 390 Pixeln zuvor um 34 Pixel über. Er steht jetzt bei Platzmangel in einer eigenen Zeile. Nach Entzug öffnet die Schaltfläche die Webeinstellungen des konfigurierten HTTPS-Ursprungs mit `/settings?tab=integrations`. Das Widget prüft diese Adresse mit einem simulierten Öffnen. Bei älteren Anbieterdefinitionen ohne `supports_direct_sync` bleibt die Vormerkung verfügbar.

### T34-10 · Teilbeleg für Profile und externe Verbindungen

Vor der Korrektur enthielt die HTTP-422-Antwort im Desktop-Browser den synthetischen Platzhalter aus dem Strava-Fehler. Flutter zeigte einen simulierten Anbietertext direkt als Fehlermeldung. Die bisherige OAuth-Fehlerprotokollierung schrieb außerdem Antwortkörper und Sitzungsschlüssel in Warnungen. Der Rücksprung konnte eine mehr als 15 Minuten alte Sitzungsfreigabe noch akzeptieren.

Die neuen Tests prüfen die normalen Webeinstellungen, Integrationen und Datenschutz, `/api/v1/me`, `/api/v1/privacy` und `/api/v1/sport-integrations` mit Platzhaltern für Sitzungsdaten und externe Konten. Bekannte alte Anbieterfehler werden beim Lesen ausgeblendet. Neue Fehler enthalten keine rohen Antwortkörper. Der OAuth-Rücksprung prüft Konto, Anbieter und Alter und verwirft verbrauchte oder ungültige Freigaben. Die Anwendung schreibt im geprüften Fehlerpfad keine Platzhalter oder gespeicherten Zustandswerte in Warnungen. Ein verweigerter Rücksprung oder ein fehlendes Zugriffstoken ersetzt die bisherige Verbindung nicht.

### Nachweise und Grenzen

- PHP 8.4.27, PHPUnit 11.5.56, Windows, SQLite `:memory:`, `APP_ENV=testing`, Array-Mailer, HTTP-Doppel und gesperrte unerwartete Provideranfragen im neuen Test. `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result --no-coverage` mit `SportProviderResilienceTest`, `MobileSportIntegrationApiTest`, `TeamSportIntegrationLocalizationContractTest`, `ProviderResilienceContractTest`, `IntegrationCatalogContractTest`, `MobileSportProfileApiTest` und `PrivacyCenterTest`. 28 Tests und 710 Assertions bestanden. Zwei bekannte PHP-Startwarnungen zu veralteten Session-INI-Optionen.
- Edge über Playwright mit `tests/Browser/sport-map-live.spec.mjs`, `--grep "T36-06|T09-10"`, lokaler Instanz `127.0.0.1:44913` und `tmp/qa15-nutrition/routes.config.cjs`. 6/6 in 1440 × 900, 768 × 1024 und 390 × 844. Der abschließende Nachlauf für T36-06/T34-10 nach den letzten API-Anpassungen bestand auf allen drei Breiten (3/3). Die Fixture `seed-routes` nutzt ausschließlich lokale SQLite-Daten und Anbieterantworten. Der Browser ersetzt die ausgehende OAuth-Weiterleitung vor dem Netzaufruf.
- Flutter lokal mit `--no-pub --concurrency=1`, `test/sport_provider_resilience_test.dart` 1/1 sowie `test/widget_test.dart --plain-name "sport integrations"` 3/3. Analyse der geänderten Dart-Dateien ohne Befund. Sprachschlüssel in Deutsch, Englisch, Französisch und Arabisch. Bedienabläufe auf Deutsch.
- Kein echter Anbieter, kein externer Browseraufruf, kein Gerätetest, keine Wartezeitmessung mit echtem Netz, kein konkurrierender Rücksprung in mehreren Sitzungen. Keine Aussage zu allen Anbietern oder der Zustellung über reale Hintergrunddienste. Historische Protokolle und Bestandsdaten wurden weder durchsucht noch bereinigt. Andere Freigabelinks und eine vollständige Prüfung aller Logkanäle sind für T34-10 offen.

## 15.12.2026 · Runde 23 · Vereinsabläufe, App-Abgleich und Wiederholungen

### T26-08 · Formulierungshilfe

Die Vereinsleitung oder ein berechtigter Trainer öffnet die Mitteilungen, wählt den Adressatenkreis und gibt den gewünschten Anlass ein. Bei verfügbarer KI zeigt die Anwendung eine Vorschau. „Verwerfen“ erhält den bisherigen Text. „Vorschlag übernehmen“ füllt die Eingabefelder. Speichern und Veröffentlichen bleiben eigene Schritte mit den bisherigen Berechtigungen. Die manuelle Eingabe bleibt auch ohne verfügbaren Anbieter nutzbar.

Die API prüft bei angegebenem Vereinskontext, ob die Person Entwürfe für diesen Verein oder das gewählte Team bearbeiten darf. Das Team muss zum Verein gehören. Eine Notiz aus dem bisherigen Textfeld gelangte im Test nicht in den Auftrag. Der vom Nutzer für den Vorschlag eingegebene Anlass und die Zielgruppe werden verarbeitet. Darauf achten, dass dabei keine vertraulichen Angaben eingetragen werden. Die App legt die KI-Anfrage bei fehlender Verbindung nicht in der Offline-Warteschlange ab.

Edge mit drei Fenstergrößen und getrennten Konten. Nach einmaligem HTTP 503 gelang ein neuer Versuch mit lokal simulierter Anbieterantwort. Nach Übernahme blieb die Datenbank unverändert. Erst nach manueller Korrektur, Speichern und ausdrücklicher Veröffentlichung sah das Teammitglied den vereinbarten Treffpunkt. 12/12 Kombinationen in der Mitteilungs-Suite, anschließend 3/3 für T26-08 nach Zusammenführung. PHP mit AiCommunicationDraftApiTest, ClubAnnouncementApiTest und AiGatewayServiceTest 18/18. Flutter mit club_communication_access_test.dart 5/5. Kein echter KI-Dienst, kein externer Versand.

## 14.12.2026 · Runde 21 · Material, Ehrenamt, Sitzungen und Jahresgrenzen

Lokaler Arbeitsstand im zentralen Checkout. Die Browserläufe verwenden zwei synthetische Vereine, getrennte Anmeldungen und die echte Laravel-API. Wo eine Aktion über die API erfolgte, lief sie in der angemeldeten Browsersitzung. Keine produktiven Daten, externen Zustellungen oder Zahlungen.

| Fall | Ausgeführter Ablauf und Ergebnis |
| --- | --- |
| T27-01 | Trainingsball über das Webformular angelegt, Standort auf Halle 2 und Bestand auf vier geändert. Nach Neuladen stimmte der Standort. Nach der anschließenden Entnahme blieben drei Artikel verfügbar. Die gespeicherte Historie weist den Bestand vor der Entnahme mit vier und danach mit drei aus. Zweiter Verein weiter leer. |
| T27-02 | Mitglied beantragt einen Schläger, eigene Freigabe über API 403. Leitung gibt im Web frei. Bestand fällt auf null und bleibt bis zur getrennten Bestätigung der Rückgabe dort. Danach ein Stück verfügbar und keine verantwortliche Person mehr eingetragen. |
| T27-03 | Mitglied löst den QR-Inhalt über die Scan-API auf. Leitung stellt den Code im Web neu aus. Alter Code 404, neuer Code liefert den richtigen Artikel, nach Widerruf 410. Keine physische Kamera getestet. |
| T27-04 | Verbrauch über API als Mitglied 403, fünf von vier als Leitung 422. Ein Stück ausgebucht, geringfügigen Schaden gemeldet und als Schaden in der erneut abgerufenen Wartungsliste nachgewiesen. |
| T27-05 | Hallenwartung per API angelegt und begonnen. Beide Zustände verhindern eine Buchung im Wartungsfenster mit 422. Nach Abschluss im Web konnte das zweite Konto genau diesen Zeitraum buchen. |
| T27-06 | Halle im Ressourcenbereich angelegt und am 2. Februar von 10 bis 11 Uhr in Europe/Paris über das Formular gebucht. Start 09 Uhr UTC, nach erneutem Seitenaufruf 10 bis 11 Uhr Ortszeit. Überschneidung und fehlende Zeit im zweiten Konto jeweils 422. Direkt angrenzendes Fenster nach Wartungsende 201. |
| T27-07 | Beschaffungsanträge per API einmal abgelehnt und einmal getrennt freigegeben. Selbstfreigabe 422. Bestellung über 22,50 Euro, zwei Stück für 9 Euro erhalten, Überlieferung 422, drei weitere Stück erhalten. Fünf Stück nach Neuladen im Inventar, keine Übernahme in Verein B. |
| T27-08 | Mitglied erfasst Verfügbarkeit und Fähigkeit im Ehrenamtsdialog. Leitung liest freigegebene Fähigkeit. Nach Bearbeitung und Umstellung auf privat liefert derselbe API-Aufruf 403. |
| T27-09 | Einsatz mit einem Platz im Web angelegt. Anmeldung im Web und Warteliste über API. Freigabe befördert die wartende Person und ändert den jeweiligen Familienkalender. Parallel zum offenen Tausch wird Vertretung mit 409 abgewiesen. Danach Tausch und gesonderte Vertretung durch die jeweiligen Personen angenommen. |
| T27-10 | API im Beitragsjahr mit 600 Minuten Pflicht. Bestätigung von 240 Minuten ohne Antwort 422, nach Zustimmung möglich. Korrektur um minus 30 und Befreiung von 120 ergeben 330 angerechnete und 270 offene Minuten. Neuer Eintrag nach Sperre 422. |
| T27-11 | Vorstandssitzung mit Notiz, ausgewähltem Empfänger und Beschluss per API angelegt. Zustellstatus als Testdatum gesetzt. Eingeladenes Mitglied sieht die Notiz im Web. Fremdes Konto aus Verein B erhält 403. |
| T27-12 | Eingeladenes Mitglied stimmt im Web mit Ja. Leitung schließt im Web ab. Ergebnis angenommen bei einer Stimme, nachträgliche Stimme 422. |
| T27-13 | Im Web einen zeitgesteuerten Auftrag erstellt. Einen zweiten Auftrag durch einen nur beim lokalen CLI-Start simulierten Abbruch beim zweiten Empfänger in den Fehlerstatus gebracht. Im Web wiederholt und Abschluss bei zwei Versuchen und zwei insgesamt gespeicherten Zustellungen geprüft. Der PHP-Test bestätigt genau zwei Benachrichtigungen trotz Wiederholungen und verspäteter Rückmeldung. |
| T27-14 | Teilbeleg. Eigener bestätigter Dienst nach Neuladen im Familienkalender sichtbar. Für den zweiten Verein mit synthetischem Pro-Tarif Wettkampf und Saisonplan samt Phase per API angelegt, über die Planungsansicht aufgerufen und den Plan nach Neuladen erneut gesehen. Je ein Hauptbereich in beiden Seiten. Direkteinstiege geprüft. Eine vollständige Prüfung aller Menüwege und Katalogeinträge bleibt offen. |
| T45-04 | Aufgabe am 30.06.2028 und Sitzung am 01.07.2028 in getrennten Sportjahren angelegt. Beide Berichte im Web geöffnet und API-Ergebnisse geprüft. Erstes Jahr eine Aufgabe und keine Sitzung, zweites Jahr keine Aufgabe und eine Sitzung. PHP prüft private Aufgaben, Leserechte, Empfängerzugriff, Altbestand, gesperrte Löschung und stabile Zuordnung nach Datumsänderung. |

### Korrekturen und fachliche Grenzen

- Der Server nahm unvollständige Hallenbuchungen an und verglich Zeitfenster bei abweichenden UTC-Offsets falsch. Bearbeitete Anfragen konnten Konflikte erzeugen. Eine beendete Wartung sperrte die Ressource weiter. Vier neue PHP-Regressionstests belegten die Fehler vor der Korrektur. Zeitfenster werden bei Anlage, Bearbeitung und Freigabe geprüft. Andere Sperren bleiben bestehen. Das Web übermittelt Ortszeit als UTC und zeigt sie nach dem Laden lokal an. Ältere API-Eingaben ohne Offset werden weiterhin als UTC interpretiert.
- Der Schichtplan blieb wegen einer nicht definierten Vereins-ID leer. Der Einstieg mit Vereins-ID lädt wieder. Familienkalender und Planung verwenden jeweils nur noch den Hauptbereich des gemeinsamen Layouts. Die App verwirft bei fehlgeschlagenem Vereinswechsel alte Bestände und leitet ihre Aktionsrechte aus den jeweiligen API-Berechtigungen ab.
- Die additive Migration `2026_12_14_060000_link_club_tasks_to_sport_years.php` ergänzt eine optionale Zuordnung mit Fremdschlüssel und Löschschutz. Neue Aufgaben verwenden beim Anlegen das Fälligkeitsdatum, ersatzweise den Beginn. Bestehende oder undatierte Aufgaben bleiben ohne automatische Nachzuordnung. Ohne neue Spalte greift der bisherige Pfad. Sportjahresberichte zählen nur sichtbare Aufgaben und Sitzungen, auch für unzugeordnete Daten. Web und App können weiterhin ältere Berichte lesen. Finanzvergleich und gespeicherte Finanzabschlüsse bleiben unverändert. Migration ausschließlich auf neuen lokalen Testdatenbanken geprüft.

### Nachweis

- Edge in deutscher Sprache auf 1440 × 900, 768 × 1024 und 390 × 844. In fallweisen Läufen von `tests/Browser/club-operations-live.spec.mjs` insgesamt acht Abläufe auf jeweils drei Breiten erfolgreich. Lokaler separater Vite-Build, `127.0.0.1:44913`, isolierte SQLite-Datei in `tmp/qa15-nutrition`, `seed-operations` aus `tests/Fixtures/browser_qa_operations.php`. Wiederholung im eingerichteten Browser-QA-Profil mit `node node_modules/@playwright/test/cli.js test tests/Browser/club-operations-live.spec.mjs --workers=1`. Während einer zusätzlichen gleichzeitigen CLI-Prüfung trat bei der mobilen Abstimmung eine SQLite-Schreibsperre auf. Der separate Nachlauf bestand. Keine Aussage über konkurrierende Datenbankprozesse im Produktivbetrieb.
- PHP 8.4.27, PHPUnit 11.5.56, frische SQLite-Datenbank im Arbeitsspeicher, `--do-not-cache-result --no-coverage`. 167 Tests mit 2.487 Assertions bestanden. Ausgeführt wurden `ClubOperationsFlowTest`, `ClubTaskApiTest`, `ClubInventoryApiTest`, `ClubInventoryWebContractTest`, `ClubGovernanceMeetingTest`, `ClubGovernanceStructureTest`, `ClubYearPeriodReportTest`, `ClubYearPeriodTest`, `ClubYearPeriodOperationalLinkTest`, `ClubServiceHourLedgerTest`, `ClubShiftCalendarTest`, `ClubStaffSchedulingTest`, `ClubProcurementWorkflowTest`, `ClubVolunteerProfileTest`, `WorkAutomationJobTest`, `PlanningWorkflowsTest`, `ClubOrganizationFlowTest`. Zwei PHP-Startwarnungen zu veralteten Session-Einstellungen.
- Zentral ausgeführte Flutter-Prüfung mit 40 bestandenen Tests zu Inventar, Vereinswechsel, QR, Ausleihe, Jahresberichten, Schichten, Gremien, Dienststunden und Arbeitsautomation. Analyse der vier geänderten Dart-Dateien ohne Befund. Keine physischen Geräte, Produktionsdatenbank oder externen Warteschlangen geprüft.

## 14.12.2026 · Runde 16 · Chat, Training, Vereinskommunikation, Veranstaltungen und Mitfahrten

**T26-01 bis T26-03.** Unter Vereine & Teams eine Mitteilung als Entwurf für ein Team angelegt. Nach Freigabe hat das Mitglied bestätigt, der zweite Verein war ausgeschlossen. Die Leitung sah eine Lesebestätigung. Anschließend Rücknahme und Altlink geprüft. Für eine zweite Nachricht die Planung auf Ortszeit gesetzt, bearbeitet und vor Fälligkeit zurückgezogen. PHP belegt zusätzlich die Sichtbarkeit trotz 50 neuerer Entwürfe, die Fälligkeit und die getrennten Berechtigungen bei der ursprünglichen und neuen Zielgruppe.

**T26-04/05.** Drei lokale Anmeldungen im isolierten CLI-Test vorbereitet. Die Bestätigungslinks wurden im Browser geöffnet, die Leitung hat die erste Kampagne bestätigt. Danach meldete sich ein Mitglied ab und eine zweite Testadresse erhielt über die API einen dauerhaften Zustellfehler. Der zweite Versand zeigte und erfasste nur die verbleibende Adresse. Alle Mailer waren lokal isoliert.

**T26-06/07.** Zwei identische Antworten abgewiesen, Teamumfrage vor der ersten Stimme geändert, einmal abgestimmt und die Auswahl gewechselt. Leitung außerhalb des Teams blieb ohne Stimme. Nach dem Schließen wurde die Anfrage einer noch geöffneten Seite abgewiesen. Eine zweite, unbenutzte Umfrage wurde gelöscht und der alte Abstimmungslink ergab HTTP 404. Eine bereits verwendete Umfrage bleibt geschützt.

Die drei Playwright-Abläufe in tests/Browser/club-communications-live.spec.mjs bestanden in Edge bei 1440, 768 und 390 Pixeln. Flutter-Widgets prüfen zusätzlich die Rechte für Abstimmung und Lesebestätigung, zurückgezogene Mitteilungen und die Newsletterverwaltung mit lokalem Transport. Keine vollständige App-Geräteabnahme, kein externer Versand. Die KI-Formulierung T26-08 bleibt offen.

## 14.12.2026 · Runde 11 · Fehlende Bestätigungen und Vereinsrechte

Im Web gingen die Bestätigungen für eine Vereinsaufgabe und einen Kommentar nach dem Speichern verloren. Beide blieben bei Wiederholung einmalig. Beim folgenden Dateifehler blieb die Aufgabe erhalten. Flutter verwendet im Aufgabenformular und im geöffneten Kommentarbereich bei unveränderter Wiederholung dieselbe Kennung. Entfällt der Zugriff, verschwinden alte Inhalte auch bei einem zweiten Netzfehler. Ein Teamwechsel während des Uploads beendet das Verknüpfen mit einem Konflikt. Die zusätzliche Prüfung der Helferschichten aus dem Arbeitsbaum 3c9a bleibt separat. [Nachweise](../TEST_RESULTS.md)

## 14.12.2026 · Runde 9 · Vereinsaufgaben in Web und App

Alle zwölf T24-Fälle und T37-05 sind lokal bestanden. Die Rollenprüfung umfasst auch den Entzug während der Bearbeitung, gesperrte Dateilinks und zwei Bearbeitungsstände. Bei einem Konflikt bleibt der Entwurf erhalten. In T37-05 wurde die Flutter-Oberfläche im Widget-Test über echtes lokales HTTP bedient. Geräte und MariaDB bleiben offen. [Nachweise](../TEST_RESULTS.md).

## 14.12.2026 · Runde 8 · Navigation und Vereinsaufgaben

Die App erhält ungespeicherte Eingaben bei einem fehlgeschlagenen Speicherversuch. Sie fragt vor dem Verwerfen nach und unterscheidet eine gespeicherte Aufgabe mit fehlendem Anhang von einem fehlgeschlagenen Speichervorgang. Bei einem Vereinswechsel fragt das Web vor dem Verwerfen nach. Eine Datei lässt sich an derselben Aufgabe erneut hochladen. Erledigte Aufgaben zeigen Kommentare und Anhänge auf Wunsch an. Im Webkalender steht der Status neben dem Datum.

Im gemeinsamen Test erstellte die Vereinsleitung eine geteilte Aufgabe mit Datum und Datei. Das Mitglied nahm über den Flutter-API-Client an, kommentierte und erledigte die Aufgabe. Web zeigte den Kommentar, den Anhang und den Status am richtigen Kalendertag. Der Flutter-Client des zweiten Vereins erhielt die Aufgabe nicht. Für T37-05 fehlt noch der vollständige Durchlauf über die sichtbare App-Oberfläche.

Dateivorschauen richten sich nach Aufgabe und aktiver Mitgliedschaft. Nur der Ersteller darf einen Anhang entfernen. Die neue Migration markiert noch verknüpfte Standardanhänge in der Datenbank als aufgabengebunden. Eine entfernte Verknüpfung gibt die Datei nicht für den allgemeinen Dateibereich frei. Der Speicherinhalt wird beim Abhängen nicht automatisch gelöscht. Bereits früher abgetrennte Dateien ohne eindeutige Zuordnung bleiben zur Prüfung offen.

14.12.2026 · Windows · c7b9165e1 mit lokalen Änderungen · isolierter Worktree 5591. Keine Gesamtfreigabe der Matrix.

## Ergebnisse

- T27-09, T34, T35, T46. Der direkte Wartelisteneintrag ließ Zielgruppe und Frist aus. Dublettenprüfung und Nachrücken verglichen nur Verein, Zeit und Rolle. ClubStaffSchedulingController prüft unter Sperre und verwendet die Schichtkennung. Bei Altdaten ohne Kennung gehören auch Team und Veranstaltung zum Vergleich. Der Regressionstest trennt parallele Einlässe und prüft 403 und 422.
- T27-09. Inertia-Einstieg auth.club-staff-scheduling.index und API mit einem Mitglied ausschließlich im zweiten freigegebenen Team. Lesen und Anmeldung erlaubt, Erstellen verweigert, Dienst nach Anmeldung im persönlichen Familienkalender und nach Abmeldung entfernt. Weitere Tests prüfen Reserve, Nachrücken, Tausch, Vertretung, Konflikte, Kommentare und inaktive Mitgliedschaft.
- Web und Flutter verwerfen alte Abrufe einschließlich Fehlern über eine laufende Anfragenummer. Während des Speicherns bleibt die Vereinsauswahl gesperrt. Beim Wechsel verschwinden Schichten, Rechte, Personen, Kommentare, externe Auswahl und offene Anfragen. Vue verwirft auch Entwürfe und Alternativauswahl. Flutter blendet im Editor die alten Termine und Zielgruppen während des Ladens aus. Abgelaufene Fristen sind vor der Anmeldung sichtbar. Bei einem Ladefehler erscheint keine irreführende Leermeldung. Kein Nachweis eines serverseitigen Vereinsdurchgriffs durch den Anzeigewechsel.
- T22-06/10, T27-11/12. Laravel prüft Gremiensichtbarkeit, vereinsfremde Zuweisungen, Sitzungen, Beschlüsse, Stimmen und Richtliniendokumente. Flutter prüft Sitzungsdialoge und Stimmrechte.
- T24-01–12, T37-05. Aufgaben-API einschließlich Rechte, Zuweisung, Status, konkurrierende Änderungen, Kommentare und Anhänge sowie Flutter-Aufgabeneditor geprüft. Keine durchgehende Übergabe Web → App → Web mit derselben Sitzung und kein vollständiger Nachweis für Formular-Tabs, Checklisten, Systemaufgaben und Kalender.
- T26-01–08. Entwurf, Planung, Lesebestätigung, Empfängersegment, Newsletteranmeldung, Zustellfehler, Umfragen und Schließen in den unten genannten Tests. KI-Formulierung und vollständiger Rückzug über beide Oberflächen offen. Kein externer Versand.
- T27-01–08 und 10. Inventar, Ausleihe, QR-Neuausstellung und Widerruf, Schaden, Wartung, Ressourcenkonflikte, Beschaffung, Ehrenamtsprofil und Stundenledger in Laravel. Flutter prüft QR-Format, Ausleihdialog und Perioden. Keine physische Kamera oder Geräte-Neustarts.
- T27-13, T36-03, T45-05. Automationsjobs mit Berechtigungen, Empfängern, Teilerfolg und Wiederholung getestet. Kein vollständiger Durchlauf aller Schedulerbefehle mit Zeitreise. T27-14 bleibt für die lückenlose Menüinventur offen.

## Reproduktion

PHP 8.4.27 mit lokal kopiertem vendor, APP_ENV testing, SQLite :memory:, Array-Mail, keine Produktion. PHPUnit über php -d memory_limit=512M vendor/bin/phpunit --no-progress mit folgenden Argumenten.

1. tests/Feature/ClubStaffSchedulingTest.php tests/Feature/ClubTaskApiTest.php tests/Feature/ClubInventoryApiTest.php tests/Feature/ClubServiceHourLedgerTest.php tests/Feature/ClubNewsletterTest.php tests/Feature/ClubSurveyApiTest.php tests/Feature/ClubAnnouncementApiTest.php tests/Feature/ClubGovernanceMeetingTest.php tests/Feature/ClubGovernanceStructureTest.php tests/Feature/ClubProcurementWorkflowTest.php tests/Feature/ClubVolunteerProfileTest.php tests/Feature/ClubWorkforcePersonModelTest.php tests/Feature/WorkAutomationJobTest.php — 130 Tests, 1708 Assertions bestanden.
2. tests/Feature/ClubStaffSchedulingTest.php tests/Feature/ClubPolicyDocumentTest.php tests/Feature/ClubPolicyDocumentReadinessTest.php tests/Feature/PublicClubNewsletterSubscriptionTest.php — 31 Tests, 327 Assertions bestanden, einschließlich der zehn erneut geprüften Schichttests mit erweitertem Kalenderfall. Erster Gesamtversuch bei 128 MB in MediaOptimizer abgebrochen, PHP meldet veraltete session.sid-Einstellungen.

Flutter im Unterordner mobile/airmius_mobile mit lokalem Paketcache und lokaler PDFium-DLL nach fehlgeschlagenem TLS-Abruf. Keine SDK-Aktualisierung.

- flutter test --no-pub --concurrency=1 test/club_inventory_qr_scanner_test.dart test/inventory_checkout_dialog_test.dart test/club_task_editor_test.dart test/club_newsletter_management_test.dart test/club_service_hours_periods_test.dart test/club_governance_meetings_mobile_test.dart test/work_automation_mobile_test.dart — 38 bestanden.
- flutter test --no-pub --concurrency=1 test/club_shift_isolation_test.dart — 1 bestanden. 360 × 800, Scrollen, abgelaufene Frist, verspätete Aktualisierung aus A nach 403 in B, keine alten Rechte oder Vertretung. Synthetischer Transport.

Web über node --test tests/Browser/club-shift-isolation.test.cjs mit lokalem NODE_PATH und PLAYWRIGHT_BROWSERS_PATH=0. Ein Chromium-Test bestanden, 360/768/1366 px, Tastaturwechsel, bei 360 px RTL und 24 px Basisschrift. Vue-Komponente kompiliert, Navigation, Übersetzung und HTTP simuliert. Kein vollständiges Layout mit Produktions-CSS, kein Nachweis für native Geräte, Screenreader oder echten Verbindungsabbruch. git diff --check bestanden.

## Offene Integration

ClubStaffSchedulingController::signupAssignment schreibt die Schicht. FamilyCalendarController liest sie. Keine automatische Kopplung an ClubTask oder ClubServiceHourRecord im geprüften Pfad gefunden. ClubServiceHourLedger wertet bestätigte Leistungen gesondert aus. Vor einer Umsetzung sind Verantwortlichkeit für die Aufgabe, geplante Minuten, tatsächliche Leistung bei Vertretung, Storno und gesperrte Perioden zu klären. Keine automatische Gutschrift für bloße Anmeldung eingeführt. Die Einzeltests für Aufgaben und Stunden ersetzen diese Nutzerreise nicht.

## Zweite Runde · Helferschicht und Familienkalender

14.12.2026 · c7b9165e1 mit den bisherigen Änderungen in 5591 · T27-09, T27-14, T34, T35, T46. Bericht aus 5ebf nur zum Vergleich gelesen. Bei der Zusammenführung mit Modul 14 betreffen die Anpassungen in FamilyCalendarController, Planning/FamilyCalendar.vue und family_calendar_screen.dart die Dienste, ihre Navigation und die Monatsauswahl über Schichtlinks.

### Befund und Korrektur

- FamilyCalendarController lieferte nur Dienste des ursprünglichen Inhabers. Die angenommene Vertretung fehlte. Ein Tausch speichert den früheren Inhaber ebenfalls in substitute_user_id. Deshalb bestimmt ClubStaffAssignment::servingUserId die diensthabende Person anhand der letzten angenommenen Änderung und der aktuellen Belegung. Eine bloße Anfrage, eine Ablehnung oder ein hinterlegter Ersatzname schalten die Zuordnung nicht um. Besitz und Bearbeitungsrechte bleiben unverändert.
- Kalender und Überschneidungsprüfung verwenden dieselbe Zuordnung. Beim Nachrücken eines Ersatzplatzes mit Vertretung oder laufendem Wechsel bleibt die ID mit ihrer Anfrage verbunden. Die Platztypen wechseln. Die bestehende Nachrückmeldung geht an die diensthabende Person. Keine automatische Stundenbuchung, Aufgabenanlage oder neue Verpflichtung.
- Die Webansicht zeigte die API-Dienste bisher nicht. Sie zeigt nun Person, Verein, Zeit, Ort und gegebenenfalls Vertretung oder Reserve. Beide Clients öffnen eigene Dienste im passenden Verein und fokussieren die Schicht. Zurück führt der Kalenderlink in den Monat der Kontozeitzone. Bei der Rückkehr werden Daten neu gelesen. Nach einem fehlerhaften Abruf gibt es keine alten Bestätigungen. Kinderdienste sind im Kalender nur lesbar. In Flutter gilt der Filter für die Kombination aus Kind und Verein.

### Gezielte Nachweise

Windows, PHP 8.4.27, SQLite im Speicher, Array-Mail, synthetische Konten und Testtransporte. Keine externen Nachrichten. Die Zahlen enthalten Wiederholungen aus Runde eins.

- php -d memory_limit=512M vendor/bin/phpunit --no-progress tests/Feature/ClubShiftCalendarTest.php tests/Feature/ClubStaffSchedulingTest.php tests/Feature/PlanningWorkflowsTest.php --filter 'ClubShiftCalendarTest|ClubStaffSchedulingTest|test_family_' — 18 Tests, 250 Assertions bestanden. Einschließlich Team zwei, Monatsgrenze UTC/Paris, Tausch, Vertretung, Nachrücken, Konflikt, Freigabe, stornierter Dienst, Warteliste, fremder Verein und Widerruf des Familienzugriffs. Der erste neue Test legte den von der Factory erzeugten Eigentümer doppelt an. Fixture korrigiert und erneut ausgeführt.
- node --test --test-concurrency=1 tests/Browser/club-shift-calendar.test.cjs tests/Browser/club-shift-isolation.test.cjs — beide Chromium-Tests bestanden. Kompilierte Vue-Komponenten mit lokal abgefangenen Seiten, simulierten Routen und HTTP. Bei 360 px Schicht → Kontomonat → Personenfilter → Schicht → Fehler bei Wiederherstellung → neuer Abruf → Abmeldung → zurück. Vereinswechsel zusätzlich bei 768 und 1366 px.
- flutter test --no-pub --concurrency=1 test/club_shift_calendar_test.dart test/club_shift_isolation_test.dart — vier Widgettests bestanden. Navigation in beide Richtungen, Freigabe, Rückkehr mit Fehler und Wiederholung, Vereinswechsel bei laufendem Abruf.
- flutter test --no-pub --concurrency=1 test/planning_mobile_test.dart --plain-name 'private family appointment' — ein bestehender Test für private Termine und Kinderrückmeldung bestanden.
- git diff --check bestanden. Lokale Hinweise zur Zeilenendennormalisierung in den vier Dokumentationsdateien.

### Grenzen

Die Web- und App-Tests simulieren die API getrennt vom Laravel-Lauf. Kein gemeinsamer Geräte- oder Produktionslauf, keine native Prüfung von Push-Links. Die Änderung behandelt Schichtfreigabe und stornierte Schichten. Eine automatische Stornierung aller Dienste durch Absage einer übergeordneten Veranstaltung wurde weder eingeführt noch geprüft. Die im ersten Abschnitt genannten offenen Aufgaben- und Stundenfragen bleiben getrennt. Kein Commit, Push oder Deployment.
