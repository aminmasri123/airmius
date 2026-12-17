# Airmius – Backlog

## 17.12.2026 · Hostinger-Zugang und Test-Baselines

- [ ] SSH-Zeitüberschreitung im Hostinger-Veröffentlichungsschritt nachweisen und beheben: Erreichbarkeit, Port, Firewall und freigegebene Runner-Adressen mit dem Hostingzugang abgleichen. Danach einen erfolgreichen Release-SHA bestätigen.
- [ ] UI-Inventarabweichung (99 erwartet, 100 vorhanden) und Flutter-Golden-Abweichung des Trainingsbildschirms getrennt reproduzieren. Testdaten nur nach geprüftem Sollstand aktualisieren.

## 17.12.2026 · Teamtermine vor Geräteabnahme

- [ ] Die Freigabe und schreibgeschützte Anzeige mit synthetischen Konten im Browser auf Desktop, Tablet und Smartphone sowie in FR/AR mit RTL prüfen. Auf physischen Android- und iOS-Geräten die Flutter-Eingabe und Teamwahl abnehmen.
- [ ] Die neue Team-Fremdschlüssel-Migration mit bestehenden Kalendereinträgen in einer isolierten MariaDB/MySQL-Testdatenbank einschließlich Rollback prüfen. Keine produktive Migration ohne ausdrückliche Zustimmung.
- [ ] Die Teamseiten-Navigation für Saison- und Wettkampfplanung mit den API-Leserechten abgleichen: `TeamController::show` blendet die Links ohne `EVENTS_EDIT`/`TRAINING_PLANS_EDIT` aus; `SeasonPlanningController::authorizeRead` prüft Teamzugriff, `CompetitionPlanningController::index` dagegen den Clubzugriff über `PlanningWorkspaceService::authorizeClub`. Klären, ob lesende Coaches die Links erhalten oder die Scoped Grants maßgeblich bleiben sollen; danach mit getrennten Rollen testen.

## 15.12.2026 · Runde 49 · Kontozuordnung, Zahlungen und Verwaltung

Noch 12 teilweise belegte Webfälle sowie T01-14 mit echter externer Anmeldung. Die nächsten lokalen Vergleiche betreffen die Bearbeitung von Länderpreisen, weitere Exportwege und Eingaben in vier Sprachen. Die [Aufstellung der Restfälle](qa/runde-49.md) trennt externe Abhängigkeiten und lokale Prüfungen.

## 15.12.2026 · Trainerfreigabe und Arbeitsbereichwechsel

- [x] T15-01 und T34-05 im [gemeinsamen Stand](qa/freigabe-und-wechsel.md) belegt.
- [ ] Vor Rollout ältere offene Traineranträge mit `role_activated=true` getrennt prüfen. Keine pauschale Löschung von Trainerrechten.
- [ ] T35-01 Pflichtfelder für Traineranträge zwischen Web, Flutter und API abstimmen. Übrige Teilprüfungen und benötigte Testzugänge siehe [Nachweis](qa/freigabe-und-wechsel.md).

## 15.12.2026 · Runde 48 · Chat und Verwaltung

[Runde 48](qa/runde-48.md) hat zehn weitere Verwaltungsvergleiche vertieft. Die [73 Vergleiche](qa/admin-lists-r45.md) nennen die verbleibenden Aktionen. Noch zu prüfen sind insbesondere mehrere gleichzeitige Bearbeitungen, Kontowechsel über den Browserverlauf, Gerätezugriffe, echter Login, Push und produktionsnahe Last. Trainerfreigabe nach Zusammenführung der parallelen Arbeiten erneut prüfen.

## 15.12.2026 · Runde 47 · Verbleibende Bedienproben

- Bei T33-21 die [weiteren Exporte und Detailaktionen](qa/admin-lists-r45.md) auf späten Seiten prüfen. Unterschiede zwischen `moderation.manage` und `system.manage` vor einer Rollenänderung fachlich klären. Nach dem Umstieg aller Clients Versionsangabe bei Kontaktanfragen auch in der API verpflichtend machen.
- Reale Dateiauswahl, zwei Geräte mit Push-Anbieter, externe Anmeldung, Trainerentscheidung und Last mit realistischen Daten bleiben Teil der [offenen Nachweise](qa/runde-47.md). Die neue Prüfroutine ersetzt diese manuellen Nachweise nicht.

## 15.12.2026 · Runde 46 · Handelsverwaltung weiter prüfen

Die sechs fehlenden App-Einstiege der [Verwaltungsliste](qa/admin-lists-r45.md) sind ergänzt. T33-21 bleibt teilweise belegt. Bei allen 73 Vergleichen sind große Bestände, Rollen, Filter, Export und Detailaktionen einzeln nachzuweisen. Die vier Regelkataloge und der Webzugriff auf öffentliche Kontaktanfragen verdienen besondere Aufmerksamkeit. [Restliche Abnahmefälle](qa/runde-46.md).

## 15.12.2026 · Runde 45 · Verbleibende Nachweise

Die [Übersicht](qa/runde-45.md) unterscheidet 14 Teilnachweise und den extern blockierten Login. In der [Verwaltung](qa/admin-lists-r45.md) sind sechs Flutter-Entsprechungen zu klären. Die Trainerregel bleibt bis zur Entscheidung unverändert. Echte Provider, Gerätepaar, iOS und produktionsnahe Last stehen aus.

## 15.12.2026 · Runde 44 · Ausstehende Nachweise

[14 teilweise geprüfte Fachfälle und ein echter Anbieterlogin](qa/runde-44.md) bleiben separat erfasst. Für die Trainerrolle gilt weiter der bestehende Zeitpunkt. Gerätezustellung, iOS und Lastbedingungen sind unabhängig von der Anzahl paralleler lokaler Testprozesse zu prüfen.

## 15.12.2026 · Runde 43 · Rest der Abnahme

Die Entscheidungen zu T02-12 und T17-01 sind umgesetzt. Die [14 Teilnachweise und T01-14](qa/runde-43.md) benennen den jeweiligen Rest. Vor der Veröffentlichung insbesondere bestehende Austauschzugänge, native iOS-Ausführung, echte Zustellung und die externe Testanmeldung prüfen. Die fachliche Entscheidung zur Trainerfreischaltung steht noch aus. Bestehende Tarife und die deaktivierte allgemeine Jetstream-Ausgabe bleiben unverändert.

## 15.12.2026 · Runde 42 · Ausstehende Abnahmen

Für [T01-14](qa/social-login-r42.md) stehen echte Anbieter-Testkonten und der Rückweg auf Geräten aus. Für die [16 Teilprüfungen](qa/parallel-16-r41.md) fehlen unter anderem die Rollenentscheidungen, echte Push-Zustellung und ein Lastprofil mit vereinbarten Zielen. Die [Versandmessung](qa/push-batch-r42.md) im Arbeitsspeicher erlaubt keine Hochrechnung auf Produktion. Nach Umstellung der Apps den alten Anmeldeweg mit dem Token im Fragment überprüfen.

## 15.12.2026 · Runde 41 · Nächste Entscheidungen und Nachweise

[Alle 16 teilbelegten Fälle](qa/parallel-16-r41.md) wurden parallel überprüft. Für T15-01 und T17-01 unterscheiden sich die Vorgaben der Abnahme von den bisherigen Rollenregeln. Vor Änderungen festlegen, ab wann die Trainerrolle gilt und ob ein eigener Verein eine Plattformrolle auslösen soll. Weitere Schwerpunkte sind die echte Anbieteranmeldung, Zustellung auf Android und iOS, zusätzliche Listen und Formulare sowie verbindliche Messziele für Last und Antwortgröße. Die persönliche Schlüsselausgabe ist derzeit deaktiviert.

## 15.12.2026 · Runde 40 · Verbleibende Prüfungen

- [ ] T06-05, T06-10 und T06-11 · Echte Zustellung über Firebase und APNs auf getrennten Android- und iOS-Geräten, mit abgemeldeter App und verzögertem Eingang. Aktuell [Emulator und Testtransport](qa/push-device-r40.md).
- [ ] T33-21 und T36-11 · Mehr als 100 berechtigte Vereine in der Filterauswahl, gesonderter Schutzposteingang, Abteilungen und Teams, Listen und Exporte über beide Clients. [Messwerte](qa/support-lists-r40.md) unter realistischen Datenbankbedingungen wiederholen.
- [ ] T34-05 und T34-10 · Weitere private Seiten in Firefox und WebKit, Wiederaufnahme bei gleichzeitig blockiertem Tabverkehr und unterbrochener Netzwerkverbindung.
- [ ] Vor Auslieferung beide [Push-Migrationen](PUSH_NOTIFICATIONS_RUNBOOK.md) unter MariaDB in einer isolierten Datenbank mit Altbestand prüfen. Keine Zuordnung alter Geräte anhand der letzten Anmeldung.

## 15.12.2026 · Runde 39 · Verbleibende Gegenproben

- [ ] T33-21 · Weitere Listen einschließlich Exportfunktionen prüfen. Die beiden Antragslisten besitzen keinen Export. Die umgekehrte Kombination der Entscheidungen im gleichen verbundenen Ablauf steht aus.
- [ ] T34-05, T34-10 · Dokumentcache in anderen Browsern, Offline-Wechsel weiterer privater Ansichten und Ausgaben außerhalb des Auszahlungsindex prüfen.
- [ ] T35-15 · Fotoauswahl, Kamera und Dateien auf physischen Geräten einschließlich iOS mit Widerruf wiederholen.
- [ ] T36-02, T36-11 · Die 140 beobachteten Inertia-Seiten um interaktive Bedienung und fachliche Speicherung ergänzen. Unklare Einstiege prüfen. Leistungsziele und gleichzeitige Last pro Modul messen.
- [ ] T01-14, T06 und T15-01, T17-01 · Externe Testanbindung, tatsächliche Zustellung sowie Zeitpunkt der Rollenvergabe weiter getrennt behandeln.

## 15.12.2026 · Runde 38 · Noch ausstehende Gegenproben

- [ ] T34-05 · Browserhistorie außerhalb der globalen Suche und weitere Detailansichten bei aktiven und blockierten Tabs nach einem Wechsel des Kontos prüfen. Alte Offline-Aufträge getrennt betrachten.
- [ ] T33-21 und T34-10 · Weitere Administrationslisten mit später Seite, Rechteentzug und minimalen Antwortfeldern verbinden. Separat die Verwaltung der Absenderkonfiguration und die Aufbewahrung älterer technischer Diagnosen prüfen.
- [ ] T36-11 · Den Rechnungseingang in einer freigegebenen isolierten MariaDB mit einem realistischen Bestand und gleichzeitigen Zugriffen über die vereinbarten Messzeiträume prüfen. Browserzeiten und Servermessungen getrennt ausweisen. [Vergleich](qa/invoice-window-r38.md).

## 15.12.2026 · Runde 37 · Weitere Prüfungen

- Tagesübersicht, Trinkziel und Erinnerungen unter MariaDB mit verschiedenen Kontozeitzonen und vielen gleichzeitigen Anfragen vergleichen. Den Speicherverbrauch bei sehr großen Auskünften messen. [Lokale Ausgangswerte](qa/nutrition-server-r37.md).
- Den Schutz geänderter Mahlzeiten in Browsern ohne abbrechbare Navigation und auf physischen Geräten mit Bildschirmtastatur testen. Die Exportvorschau nach einem tatsächlichen Fehler des nativen Dateidialogs prüfen.
- T33-21 für weitere [Verwaltungslisten](qa/admin-list-parity.md), Kategorien, Dateiaktionen und Exporte fortführen. Titel und Status der [Redaktion](qa/admin-editorial-r37.md) wurden erneut verbunden geprüft.

## 15.12.2026 · Runde 36 · Anschlussprüfungen

- Vor Auslieferung die [Migration und Gerätebindung](qa/notifications-server-r36.md) unter MariaDB mit gleichzeitiger Registrierung, Widerruf, Wiederanmeldung und zwei Versandprozessen prüfen. Alte Installationen ohne Zuordnung separat berücksichtigen.
- T06-05, T06-10 und T06-11 auf getrennten Android- und iOS-Geräten mit realer Zustellung, gesperrtem Telefon, beendeter App und Wiederanlauf nach Netzverlust wiederholen.
- T33-21 für weitere Verwaltungslisten, Dateiaktionen und ältere Clients fortsetzen. Die [Prüfung der Zahlungsreferenzen und Abostatus](qa/admin-parity-r36.md) liegt vor.

## 15.12.2026 · Runde 35 · Nachprüfung Websiteprojekte

T45-06 ist lokal abgeschlossen. Als verbleibende Gegenproben die native Dateiauswahl mit realen Geräten, Speichergrenzen mit großen Dateien und gleichzeitig schreibende MariaDB-Sitzungen in einer isolierten Testumgebung prüfen. Die Versionsprüfung betrifft Anhänge. Eine Zusammenführung gleichzeitiger Textänderungen ist nicht implementiert.

## 15.12.2026 · Runde 34 · Verbleibende Prüfungen

- Für T01-14 eine getrennte Testanbindung der externen Anmeldung bereitstellen. Die [Abnahmeliste](qa/AIRMIUS_WEB_ABNAHME.md) hält 17 weitere Teilnachweise fest.
- Regeln zur Trainerfreigabe, zur automatischen Plattformrolle bei der Vereinsgründung und zu privaten Entwurfsanhängen klären. Die abweichenden AGB-Texte und das Werkzeug für Bestandsdaten aus anderen Arbeitsbäumen bleiben gesonderte Entscheidungen.
- [Geräteprüfungen](qa/device-permissions-r34.md) um physische Geräte und iOS erweitern. Zustellung, unabhängige Sitzungen, Offline-Rückwege, große Datenmengen unter Last und die übrigen Listen und Exporte weiter prüfen.

## 15.12.2026 · Runde 33 · Übrige Nachweise

Die [Matrix](qa/airmius-web-pruefmatrix.csv) enthält weiterhin 17 Teilnachweise und einen blockierten externen Login. Offen bleiben etwa ältere App-Versionen und Exporte, die getrennten Produkt- und Vereinslisten der Sammelbestellung, weitere Formulare mit Browser-Zurück im selben Dokument, echte Geräte mit Push und Lastmessungen. Die Abweichungen zwischen Prüfkatalog und Produktregeln bei Trainerfreigabe, erstem Verein und Anhängen im privaten Websiteentwurf sind offen.

## 15.12.2026 · Runde 32 · Restumfang der Abnahme

- 17 Fälle sind teilweise belegt. Bei T01-14 fehlt eine Testanbindung für den externen Login. Die [Abnahmeliste](qa/airmius-web-pruefmatrix.csv) enthält den Stand aller 490 Fälle.
- T33-21 als Nächstes bei Sponsoren, Anfragen, Vereinsauswahl und weiteren Berichten prüfen. Filter, letzte Seite, Export und Detailaktion nach einem Rechtewechsel auch nativ wiederholen.
- T06 auf Android und iOS mit realen Zustellungen, zwei Geräten und gelesenen Nachrichten prüfen. T34 und T35 auf weitere Arbeitsbereiche, Suche ohne Netz, Tastatur, Zurückweg und Gerätefunktionen ausdehnen.
- T36-02 hat 350 Dateien ohne statisch belegten Einstieg. Rollenzugang, Aktion und Speicherung vor einer Einstufung prüfen. Für T36-11 die Nutzdaten und Antwortzeit mit repräsentativer Last und die Bildraten auf Geräten messen.
- Die Regeln für Trainerstatus, ersten Verein und Anhänge vor Einreichung eines Websiteprojekts mit dem Produktverantwortlichen klären. Der lokale Nachweis für T36-03 ist abgeschlossen. Den echten Cronbetrieb und den Rückstand bei der Protokollbereinigung im Betrieb separat beobachten.

## 15.12.2026 · Runde 31 · Verbleibende Prüfungen

18 teilweise belegte Fälle und T01-14 mit fehlender externer Testanbindung. Weitere Verwaltungslisten samt Suche, Filter und Export vergleichen. Die 26 übrigen festen Schedulerbefehle und die konfigurierbaren Läufe mit kontrollierter Uhr und geeigneten Testdaten ausführen. Für die 350 unklaren Einstiegspfade aus dem [UI-Inventar](qa/ui-coverage-followup.md) zuerst dynamische Aufrufe und die tatsächliche Rolle prüfen. Keine Dateien allein anhand der statischen Zuordnung entfernen.

Bei bereits gesetzten Warnungszeitpunkten ohne unabhängigen Versandnachweis die verfügbaren Protokolle fachlich bewerten. Kein automatischer Neuversand an Bestandskonten. Reale Geräte und Push-Anbindung gesondert prüfen.

## 15.12.2026 · Runde 30 · Offene Prüfungen

19 Fälle sind teilweise belegt. Für T01-14 fehlt eine isolierte externe Testanbindung. Vorrang haben weitere Vergleiche der App- und Weblisten, Gerätezustände, weitere Abbruch- und Tastaturwege, Scheduler und Testlast. Das [Routeninventar](qa/route-coverage-followup.md) benennt 868 bisher unbeobachtete Methoden und 40 mit ausschließlich Fehlerantworten. Für diese Kombinationen jeweils fachlich passende erlaubte und abgelehnte Anfragen nachweisen. Die Entscheidungen zu Trainerfreigabe, Vereinsgründung und Anhängen im Entwurf sind unverändert offen.

## 15.12.2026 · Runde 29 · Restliche Nachweise

24 teilweise belegte Fälle und ein blockierter externer Login. Schwerpunkte sind echte Geräte- und Zustellwege, vollständige Sprach- und Layoutprüfungen, die fachliche Zuordnung der Routen und Bedienelemente sowie wiederholbare Lastmessungen. Die Freischaltung der allgemeinen Trainerrolle vor oder nach Genehmigung bleibt eine offene Produktentscheidung. [Einzelfälle](qa/airmius-web-pruefmatrix.csv)

## 15.12.2026 · Nach Runde 28

- Produktregeln zu vorläufiger Trainerfreigabe, automatischer Besitzerrolle und privaten Entwurfsanhängen klären. Die vorhandenen Rollen und Rechte bis zu einer Entscheidung beibehalten.
- Externe Anmeldung mit eigener Testanbindung, Push-Empfang auf zwei Geräten, Wiederanlauf bei GPS-Unterbrechung sowie Systemdialoge für Fotos, Dateien und Standort prüfen.
- Ältere Vertragsantwort direkt aus einer Benachrichtigung mit mehr als 50 Verträgen durchspielen. Download und Speichern von Käuferbelegen auf physischen Geräten prüfen. Den vollständigen Abgleich mehrseitiger Verwaltungslisten fortführen.
- Die Querverweise aus den 73 Arbeitsbäumen sind im [Modulverbund](qa/AIRMIUS_MODULVERBUND.md) erfasst. Der aktuelle Stand kommt aus der [Abnahmematrix](qa/airmius-web-pruefmatrix.csv).

## 15.12.2026 · Nach Runde 27

- T35-07 und T46-02 mit tatsächlicher Sprachausgabe, Rückkehr zum Pflichtfeld und Eventzusage prüfen. T35-15 um Medien-, Datei- und Standortzugriffe ergänzen.
- T15-01 mit der vorgesehenen Trainerfreigabe abgleichen, Anmeldung nach der Entscheidung im Browser prüfen und für T15-12 den Planexport nach Entzug kontrollieren.
- T33-14 um Einlösung und angewandte Regeln erweitern. Für ältere Partnerschaften einen autorisierten Direktabruf jenseits der ersten 50 Verträge prüfen. Externe Anmeldung T01-14 erfordert eine geeignete Testanbindung.

## 15.12.2026 · Runde 26 · Noch ausstehende Prüfungen

T34-07 und T36-07 sind mit lokaler Zustellung, alten Downloadlinks und Rechteentzug nachgewiesen. Für den Betrieb stehen Lastmessungen mit großen Gruppen, mehrere Reverb-Instanzen und Sitzungsende bei aktivem Transport aus. Bei Terminkanälen lässt sich weiterhin der Zeitpunkt eines leeren Signals erkennen.

Die sechs offenen Webmatrixfälle T35-07, T35-15, T35-16, T46-02, T46-04 und T46-06 betreffen Screenreader, Berechtigungswechsel und Aktualisierungen mit Altbestand. Der externe Testzugang für T01-14 und 42 teilbelegte Fälle sind getrennt zu behandeln. Die späteren Prüfungen der Teamaufnahme, des Sportprofils und der Terminantwort ersetzen die betreffenden offenen Punkte aus Runde 25.

## 15.12.2026 · Runde 25 · Nächste Nachweise

- T34-07 und T36-07 mit lokalem Broadcast-Dienst, zwei getrennten Konten, bereits aktiven Abonnements und anschließendem Rechteentzug prüfen. Alte Dateilinks sind separat abgedeckt.
- Die sechs offenen Gerätefälle aus T35 und T46 benötigen unter anderem Screenreader, einen Berechtigungswechsel in den Systemeinstellungen oder ein Update von einem Vorgängerbuild. Für T01-14 fehlt weiterhin ein freigegebener externer Testzugang.
- Die [Abweichungen der alten Browserfälle](qa/AIRMIUS_MODULVERBUND.md) mit aktuellen Testdaten nachstellen. T35-01, T35-02 und T34-10 über die geprüften Formulare und Protokolle hinaus fortführen.
- T36-11 mit Last, Nutzdatengröße und realem Scrollen prüfen. Für den Betrieb stehen ein Update mit repräsentativem Altbestand, ein separater MySQL-Server und Nachweise über Speicher und Aufbewahrung aus.

## 15.12.2026 · Runde 24 · Offene Abnahmen

- T05-01 und T14-04 auf zwei physischen Geräten wiederholen. Die Folgelektion auch nach Ablauf der Sperre prüfen.
- T15-12 klären, ob ein eigenständiger Trainingsexport vorgesehen ist. Bei T17-01 die Abnahme zur automatischen Vereinsinhaberrolle mit der Fachregel abstimmen. Bei T17-05 gesonderten Dokumentnachweis klären.
- T02-12 bleibt ohne aktivierte externe Schlüsselverwaltung teilweise belegt. Bei Kinderprofilen die Frage der erneuten Zustimmung nach Entfernung der alten Kontaktdaten und Entscheidungen fachlich klären. Keine zusätzliche Speicherung ohne festgelegte Grundlage.
- T36-01 und T36-02 Routen und Ansichten den tatsächlich durchlaufenen Rollenprüfungen zuordnen. T36-11 mit MariaDB und echten Geräten unter Last wiederholen. T01-14 braucht einen freigegebenen externen Testanbieter.

## 15.12.2026 · Runde 23 · Vereinsabläufe, App-Abgleich und Wiederholungen

Die Webmatrix enthält 418 bestandene, 52 teilweise belegte, 19 offene Fälle und einen blockierten Fall. Von 38 erneut geprüften Fällen sind jetzt 33 bestanden und fünf teilweise belegt. 18 Fälle sind erstmals vollständig belegt.

Ausstehend bleiben insbesondere reale Geräte mit Screenreader, Kamera, Betriebssystemwechsel und Hintergrundbetrieb, automatische Übergänge zwischen Online- und Offlinebetrieb, der externe Anmeldeanbieter, echte Zustellung, kombinierte MariaDB-Last und die technische Vollprüfung der Routen, Oberflächen und geplanten Befehle. Bei der Elternfreigabe die Zeit bis zur Aktualisierung bereits geöffneter Inhalte untersuchen. Für Vereinslöschungen die Statusanzeige älterer App-Versionen bei fehlendem Termin prüfen. Vollständige Liste in der [Matrix](qa/airmius-web-pruefmatrix.csv).

## 14.12.2026 · Runde 22 · Rechnungen, Vereinswechsel, Eingaben und Redaktion

Die Webmatrix enthält 400 bestandene, 55 teilweise belegte, 34 offene und einen blockierten Fall. 27 Fälle wurden erneut geprüft, davon sind jetzt 18 bestanden und neun teilweise belegt. 16 Fälle sind erstmals vollständig belegt.

- T37-02 auf einem Gerät mit echter Zustellung, PDF-Ansicht und Teilzahlung prüfen. T37-07 mit nativer Schriftvergrößerung und echter Tastatur ergänzen.
- T34-05 und T37-04 auf weitere Vereinsansichten ausdehnen. Alte Verknüpfungen mit fehlenden Rechnungszuordnungen separat und ohne automatische Zuordnung nach Namen untersuchen.
- T35-01 bei sehr langen Titeln die Zeichenzählung von Web, Flutter und API vereinheitlichen. T46-05 mit nativem Kalender und den Richtungspfeilen fortführen.
- T33-12 tatsächliche Punktevergabe und Sportartenzyklus ergänzen. Rücknahme redaktioneller Inhalte mit externem Cache separat prüfen.

## 14.12.2026 · Runde 21 · Vereinsfinanzen, Organisation, Abos und Administration

- Gleichzeitige Gutscheinreservierungen über zwei getrennte MariaDB-Verbindungen prüfen. Aufträge ohne Zahlungsabschluss haben bislang keine automatische Verfallsfrist. Fachliche Regel für ausstehende Überweisungen vor einer Änderung festlegen.
- Vor der Übernahme die Migration der Aufgabenzuordnung zum Sportjahr mit Altbestand in einer getrennten Datenbank prüfen. Ältere Aufgaben ohne belastbares Datum nicht rückwirkend raten.
- QR-Scan mit Kamera, tatsächliche Zustellung aus der Sitzung, Dokumentnachweise zur Vereinsprüfung, weitere Adminseiten und die plattformübergreifenden Finanzwege T37-02/03 prüfen. Die restlichen Nachweise stehen in der [Matrix](qa/airmius-web-pruefmatrix.csv).

## 14.12.2026 · Runde 20 · Konten, Vereinsverwaltung, Finanzen und Marktplatz

- [ ] Historische Profilbilder und Miniaturen erfassen, private Ablage und Rückfall prüfen, separat freigegebene Migration vorbereiten. Alte Direktlinks und CDN prüfen.
- [ ] T45-04 Zuordnung von Aufgaben zum Vereinsjahr sowie Aufgaben und Sitzungen im Jahresbericht ergänzen. Historische Zuordnungen bei verschobenen Jahresgrenzen prüfen.
- [ ] T21-05, 07, 17 Auswertung von Spenden, Vorschüssen und Beiträgen verbinden. Förderprogramm im Web zugänglich machen. Vorperiode, Abschluss und Saldo im Browser vergleichen.
- [ ] T30-06, 09, 14 Externen Zahlungsabbruch und Rückkehr in die App, PDF-Inhalte und zwei zeitgleiche Transaktionen auf einer isolierten MariaDB prüfen.
- [ ] T01-07, T02-08 und T02-09 Neustart auf echtem Gerät und erfolgreiche Löschabläufe auf dafür freigegebenen isolierten Testkonten nachweisen. T01-14 erfordert weiterhin einen externen Anbieter.

## 14.12.2026 · Runde 19 · Vereinsbeiträge, Sportkarte, Sponsoren und Gastzugang

- [ ] T08-09/10 und T20-14 im Browser über den tatsächlichen Austrittszeitpunkt hinweg prüfen. Kalender, Vereinsrechte und persönliche Rechnung vor und nach dem Stichtag vergleichen.
- [ ] T19-02 am letzten und ersten Tag derselben geänderten Regel und T29-02 mit beiden Logos in beiden Farbschemata abschließen. Kopfzeile und Zeitverlauf im vollständigen Build gegenprüfen.
- [ ] T09-11 durch den vollständigen Assistenten und T11-05 mit echter Displaysperre, stillem GPS-Ausfall und Hintergrundbetrieb prüfen.
- [ ] Vor Auslieferung den zweistufigen Gastweg mit allen Clients, gemeinsamem Cache und echtem Testpostfach prüfen. Ablauf und Ersetzung bestehender Statuslinks, Schutz von URL-Protokollen, Jugendschutz und Einstieg nach der ersten Passwortvergabe gesondert bewerten.
- [ ] Server vor der neuen App bereitstellen. Alte App-Versionen bei geschützten Projektdateien, nativen Dateidialog und erneutes Öffnen mit abgelaufener Sitzung prüfen. Keine echten Zahlungsvorgänge im lokalen Test.

## 14.12.2026 · Runde 18 · Vereinsanträge, Teams, Benachrichtigungen und Lernstudio

- [ ] T06-04 und T06-07 mit direkt ausgelösten Ereignissen einschließlich Aufgabenfokus und erklärtem Wechsel des Arbeitsbereichs prüfen.
- [ ] T06-05, T06-10 und T06-11 auf Android und iOS im Vordergrund, Hintergrund und nach Kaltstart mit zwei Geräten und freigegebenem Testversand abnehmen.
- [ ] T16-08 mit den vollständigen Prüfmasken beider Clients und T23-11 mit allen Zusatzaktionen am Gerät nachweisen.
- [ ] Sammeländerungen in zwei zeitgleichen MariaDB-Transaktionen prüfen. Speicherbedarf und Serverpagination für große Vereine messen.
- [ ] Einmalige Gutscheine bei echtem Parallelzugriff sowie Abbruch während der serverseitigen Medienspeicherung prüfen. Für kostenlose Einlösungen ist ein eigener, bestätigter Bestellablauf offen.

## 14.12.2026 · Runde 17 · Community, Trainer, Vereine und Mitglieder

- [ ] Bestehende öffentliche Story-Dateien ermitteln, geschützte Übernahme und Löschung alter Kopien einschließlich CDN getrennt planen. Vor einem Eingriff Herkunft und Rechte klären.
- [ ] T15-01 und T17-01 betreffen bestehende Rollenregeln bei der Registrierung, die vom Prüfkatalog abweichen. T15-09 benötigt einen nachträglichen Teilnehmerwechsel, T15-12 den administrativen Entzug mit Exportprüfung und T17-05 einen separaten Nachweis-Upload.
- [ ] Zeitraum der Trainervertretung fachlich klären und Ablauf des Schreibrechts mit zwei Sitzungen prüfen.
- [ ] Story-Video, Dateiauswahl, Einladungszustellung, jugendliche und verknüpfte Familienkonten auf physischen Geräten sowie parallele Mitgliedsimporte auf MariaDB nachprüfen.

## 14.12.2026 · Runde 16 · Chat, Training, Vereinskommunikation, Veranstaltungen und Mitfahrten

T05-01, T05-08 und T05-10 mit zwei physischen Geräten und durchgehend in Flutter abschließen. Wiederholungen nach Prozessende, echte Netzwechsel, Push und Dateiauswahl separat testen. Die Wiederholungskennung eines offenen Chats ersetzt keine dauerhafte Offline-Warteschlange.

T09-10/11 und T26-08 bleiben offen. Beim Abbrechen einer künftigen Verfügbarkeit den vorherigen Zeitraum und die fachlich gewünschte Wiederherstellung klären. Die manuelle Aktivität lässt sich im Web umbenennen. Weitere Korrekturmöglichkeiten, die Auswahl einer Ersatzperson in Flutter und der durchgehende App-Ablauf zum Zurückziehen einer Mitteilung sind noch zu prüfen.

Parallelbelegung, spätes Nachrücken, XP und Veröffentlichungen auf einer freigegebenen isolierten MariaDB-Instanz mit konkurrierenden Verbindungen nachstellen. Reale Mailzustellung, Bounce-Anbieter und Zahlungen sind separat abzunehmen. Umfangreiche Vereinslisten mit vielen unterschiedlichen Teams und sehr vielen Entwürfen unter Last messen.

## 14.12.2026 · Runde 15 · Dateien, Ernährung, Kurse und Elternfreigaben

- [x] Freigaben und Mitgliedschaft mit getrennten Konten bis zum gespeicherten Dateilink prüfen.
- [x] Portionswechsel, Barcodefehler, leere Tage und private Ernährungsdaten in Web und App prüfen.
- [x] Gemischtes Quiz bis zum PDF, geschützte Lektionsvideos und Fälligkeit in Web und Flutter prüfen.
- [x] Elternfreigabe bis zum offenen Chat und zur Teammitfahrt nach Widerruf prüfen.
- [ ] Frühere öffentliche Medien, vor der Korrektur geteilte Vereinsdateien und alte Elternzuordnungen getrennt ermitteln. Eine beabsichtigte Zielgruppe lässt sich aus einem fehlenden Feld nachträglich nicht ableiten.
- [ ] Wechsel zwischen physischen Geräten, native Videowiedergabe, Kamera, echte Zustellung und verlorene Antwort nach gespeichertem Upload prüfen. [Einzelbelege](TEST_RESULTS.md).

## 14.12.2026 · Runde 14 · Feed, Support, Finanzen, Mitfahren und Versand

- [ ] **Hohe Priorität** · Den Bestand alter Beitragsbilder, Anhänge und Miniaturen zunächst rein lesend nach Sichtbarkeit und Eigentümer inventarisieren. Einen reversiblen Wechsel auf geschützte Auslieferung samt Cache-Prüfung vorbereiten. Keine bestehenden Medien pauschal verschieben oder löschen.
- [ ] Frist und Bereinigung verwaister Bildentwürfe festlegen. Fehlschläge beim Löschen einer früheren Datei nach einer erfolgreichen Änderung mit dem vorgesehenen Speicherdienst nachstellen und den sicheren Wiederanlauf prüfen.
- [ ] Wiederholungen von Supportvorgängen mit getrennten MariaDB-Verbindungen prüfen. Auf echten Telefonen den Wechsel in den Hintergrund und das Schließen des Formulars zwischen Absenden und Bestätigung prüfen.
- [ ] Aktualisierung in den übrigen Flutter-Ansichten gezielt unter Serverausfall und Rechtewechsel nachstellen. Shop und Zahlungsjournal mit parallelen Buchungen in einer freigegebenen isolierten Datenbank testen. Die globale Rechnungssuche bietet Suche nach Titel und Nummer. Eine Suche nach Mitgliedsnamen innerhalb aller Vereinsrechnungen ist noch offen.

## 14.12.2026 · Runde 13 · Termine, Wettkampf, Sport-Matching, Mitfahrten und Bewerbungen

Offen bleiben der vollständige Ersatzweg im Browser für T25-08 und der belastbare letzte Platz unter wirklich gleichzeitig schreibenden Verbindungen in T25-09 und T38-04. Dafür eine isolierte MariaDB-Instanz und getrennte PHP-Prozesse verwenden. Die Anwesenheitsprüfung mit echten Kameras und mobile Systembenachrichtigungen sind gesondert zu prüfen. Für Sport-Matching ohne Endzeit ist noch zu klären, wie lange eine Rückmeldung nach Beginn möglich sein soll.

## 14.12.2026 · Runde 12 · Vereinskalender, Wettkampf, Recruiting und Mitfahrten

- Beim letzten Mitfahrplatz zwei tatsächlich gleichzeitig schreibende Verbindungen in einer isolierten MariaDB prüfen. Den Rückzug bei inzwischen entzogenem Zugriff auch über die Oberflächen abnehmen. Nach dem Rechteentzug bleiben Buchungen bestehen, bis Mitfahrer oder Fahrer sie lösen.
- Bewerbung und Recruiting mit getrennten Browsersitzungen von Bewerber und Verein durchspielen. Aufbewahrung bei Rückzug, Altbestände, bestehende Chats und Benachrichtigungen bleiben fachlich und datenschutzrechtlich zu klären.
- T25-06 bis T25-12 und T25-15 mit Erstellung, Änderungen, Teilnahme, Kapazität, Anwesenheit, Kommentaren und Serien fortsetzen. Die bestehende Terminabfrage des Vereinskalenders berücksichtigt maximal 500 geplante Termine mit Beginn innerhalb eines Jahres vor oder nach dem aktuellen Datum. Für stark belegte Kalender und weiter entfernte Zeiträume gezielt abgrenzen und testen.
- Geräte und assistive Technik ergänzen. Das Web wurde mit Tastatur und Browserzoom, Flutter mit Widgets und synthetischen Konten geprüft. Reale Geräte, Screenreader und Betriebssystem-Push bleiben offen.

## 14.12.2026 · Runde 11 · Fehlende Bestätigungen und Vereinsrechte

- T34-06 und T46-01 sind für die beschriebenen Abläufe lokal bestanden. Damit ist der in Runde 10 vorgemerkte Verbindungsabbruch beim Erstellen einer Challenge abgedeckt. Details in [TEST_RESULTS.md](TEST_RESULTS.md).
- Bei einem Dialogwechsel, nach einem Neustart und nach Ablauf der Bestätigung den Serverstand wiedererkennen. Dazu nur eine kontogebundene Referenz vorhalten, keine privaten Freitexte dauerhaft im Browser ablegen.
- Den Ausfall während der Dateiübertragung von der verlorenen Bestätigung nach erfolgreichem Upload trennen. Die Bereinigung nach einem harten Prozessabbruch und eine erneute Zustellung ohne doppelte Anhänge prüfen.
- Zwei parallele Sitzungen mit gleichem Schlüssel auf isolierter MariaDB prüfen. Die getrennten Wege für Benachrichtigungen, Einladungen und andere Formulare einschließlich des Schnellzugriffs aus dem Posteingang gesondert vergleichen.
- T46-03 · Kalenderdialog ausschließlich per Tastatur bedienen. Bei 200 % Zoom müssen Fokus, Abbruch, Schließen und Rückkehr zum Auslöser funktionieren. T46-02 benötigt zusätzlich eine Prüfung mit VoiceOver oder TalkBack.

## 14.12.2026 · Runde 10 · Challenges und Auszeichnungen

- [x] T13-01 bis T13-06 lokal mit Web, App-Client, gerenderten Flutter-Ansichten und separaten Konten prüfen. [Nachweise](TEST_RESULTS.md)
- [ ] T46-01 erweitert prüfen. Nach einem erfolgreichen Erstellen oder Kommentieren die Antwort im Test unterbrechen und bei erneuter Übermittlung die Zahl der gespeicherten Einträge und Hinweise kontrollieren.
- [ ] Gleichzeitigen Check-in und Absage auf einer isolierten MariaDB prüfen. Tageswechsel mit zwei Zeitzonen und App-Fortsetzung auf physischen Geräten abdecken.

## 14.12.2026 · Runde 9 · Vereinsaufgaben in Web und App

- [x] T24-01 bis T24-12 und T37-05 lokal prüfen. Rollen, Fristen, Listen, Dateizugriff und Konfliktfälle mitprüfen.
- [ ] Zwei physische Geräte mit wechselnder Verbindung und entzogenem Vereinszugriff während der Bearbeitung prüfen.
- [ ] In einer isolierten MariaDB-Instanz parallele Schreibvorgänge inklusive Statuswechsel, Kommentar und Anhang zeitgleich ausführen. Unabhängige Änderungen müssen erhalten bleiben.
- [ ] Ausstehende Fälle der [Web-Prüfmatrix](qa/airmius-web-pruefmatrix.csv) weiter abnehmen. T35-12 bleibt teilweise belegt.

## 14.12.2026 · Runde 8 · Navigation und Vereinsaufgaben

Vor einer Veröffentlichung die Migration mit einer isolierten MariaDB-Kopie prüfen. Früher entfernte Anhänge ohne eindeutige Herkunft gesondert bewerten und ein Aufbewahrungskonzept für verwaiste Dateien festlegen. Die aktuelle Änderung entfernt keine gespeicherten Dateien. T37-05 auf Geräten mit zwei sichtbaren Oberflächen wiederholen. T35-12 für weitere Formulare und die Verlaufstasten des Browsers ausbauen. T24-02 bis 06 und 10 bis 12 separat abnehmen.

## 14.12.2026 · Runde 7 · Web und Flutter

- [x] T03-04, 05, 06, 07, 09 und 10 lokal im Web prüfen. Nutzerwege und Grenzen stehen im [Prüfprotokoll](TEST_RESULTS.md).
- [ ] T03-01 um Hin- und Rückwege aller sichtbaren Menüeinträge je Rolle erweitern.
- [ ] Vor dem Vereinswechsel auf ungespeicherte Eingaben hinweisen oder das Zwischenspeichern je Konto und Verein ermöglichen. Die automatische Übernahme in einen anderen Verein bleibt ausgeschlossen.
- [ ] Auf physischen Geräten Belegsuche, Sitzungswechsel, Tastatur und Screenreader prüfen. Für T01-14 fehlt eine Testanbindung zum externen Login.

## 14.12.2026 · Nach der sechsten Modulprüfung

- Konto und Navigation. Die offenen Einzelprüfungen in T02-03, T02-04 und T03-01 umfassen Altdaten und Länderformate, Systemdesign, Kontraste und alle Rückwege im Menü. Einen Widerruf auf einem physischen Gerät wiederholen. Übernahme des Fußmenüs nach einem Kontoabruf und gespeicherte Sprache bei erneuter Anmeldung prüfen.
- Modulwechsel. Die nächsten Prüfschritte in T03-04 bis T03-07 und T03-09 betreffen das Admin-Menü, zwei Vereine, einen leeren Verein, die globale Suche nach verschiedenen Datensätzen und eine geänderte Rolle während der Sitzung. Die bisherigen Wege für Sportler und Vereine stehen im [Prüfprotokoll](TEST_RESULTS.md).

## 14.12.2026 – Verbleibende gemeinsame Abnahmen

- Die neun Browser- und Flutter-Client-Prüfungen aus der vierten Runde auf physischen Android- und iOS-Geräten mit großer Schrift und Screenreader ergänzen. Empfang und Wiederverbindung mit dem tatsächlichen Push-Dienst separat prüfen.
- Gleichzeitige Teamaufnahme und Mitgliedsentfernung sowie doppelte Zahlung in einer isolierten MariaDB-Instanz mit den produktionsnahen Sperren verifizieren. Rechnung, Chatmitgliedschaft und Vereinsrolle gemeinsam kontrollieren.
- Vor der Freigabe den zusammengeführten Stand mit der Migration für Mahlzeiten und Getränke in einer Testumgebung abnehmen. Nur die tatsächlich vollständig belegten Fälle aus der 490er-Matrix umstufen.

## 14.12.2026 – Nach der dritten gemeinsamen Prüfung

- Wiederholungsversuche bei Mahlzeiten und Getränken nach einem App-Neustart prüfen. Die letzte unbestätigte Buchung liegt im Arbeitsspeicher. Physische Geräte, Zeitzonenwechsel auf Reisen und Funkunterbrechung ergänzen. Android 36 im Emulator deckt Anmeldung, Eintragen und Rücknahme ab.
- Bei Geräten ohne benannte Zeitzone bleibt der gemeldete UTC-Versatz eine Annäherung an frühere und künftige Kalendertage. Die Gerätezone für Reisen und Sommerzeit weiter prüfen.
- QR-Scan nach Austritt und Wechsel des Kontos mit echter Kamera testen. Benachrichtigungen bei beendeter App sowie Screenreader und Betriebssystemdialoge auf Geräten prüfen.
- Gleichzeitige Buchungen und erneute Übermittlung auf einer isolierten MariaDB mit repräsentativen Daten prüfen. Der Zweiprozess-Test auf SQLite deckt die produktive Sperrlogik nur teilweise ab. Aufbewahrung zurückgezogener Bewerbungen fachlich entscheiden.
- Ladezeiten der Moderation erneut unter Last messen. Die 490 Fälle der Abnahmematrix weiterhin einzeln gegen konkrete Nachweise abgleichen.

## 14.12.2026 – Abnahme der Modulübergänge

Die [Nutzerwege](qa/AIRMIUS_MODULVERBUND.md) nach der lokalen Integrationsprüfung mit gemeinsamem Testserver, realen Android- und iOS-Geräten sowie getrennten Rollen nachprüfen. Offene Einzelfälle der Web-Prüfmatrix erst mit szenariospezifischem Nachweis aktualisieren. Vor Freigabe des Bewerbungsrückzugs klären, was mit der Bewerbung, zugehörigen Gesprächen und Benachrichtigungen passieren soll. Der getestete Entwurf löscht die zurückgezogene Bewerbung. Weitere offene Punkte betreffen parallele Buchungen und die Verknüpfung von Helfereinsätzen mit Pflichtstunden.

## 13.12.2026 – Airmius Gym Mode

Auf echten Geräten bei gesperrtem Display, App-Neustart, längerer Netzunterbrechung und eingeschaltetem Energiesparmodus prüfen. Ein dauerhaft laufender Hintergrunddienst und der Wechsel eines laufenden Entwurfs zwischen Geräten sind nicht Teil der lokalen Wiederaufnahme.

## 13.12.2026 – Trainer-Cockpit T15-02

T15-02 mit zwei betreuten Teams und getrenntem Trainerkonto auf Desktop, Tablet, Android und iOS prüfen. Auch RTL, Planwechsel und Feedbackversand abnehmen. Individuell fehlende Protokolle für Teilgruppen gesondert prüfen.

## 13.12.2026 – Web-Lernraum (Layout umgesetzt, Abnahme offen)

Die schmale Seitenleiste für Aufgaben und der irreführende Auswahlhinweis sind entfernt. Den erweiterten Browserfall „Kostenlosen Kurs finden“ mit echtem QA-Server nachholen. Lange Aufgaben, Abgabe, Quiz, Feedback und Zertifikate im vollständigen Seitenrahmen mit Tastatur, Zoom und RTL abnehmen.

## PDF-Webabnahme

Die [Prüfmatrix](qa/airmius-web-pruefmatrix.csv) führt 490 Fall-IDs mit Zuständigkeiten und einzelnem Status. T02-06 benötigt für den Kanalwechsel einen App-Nachweis. Anbieterabhängige Fälle werden mit passenden Testkonten und Testanbietern geprüft. [Ablauf und erste Welle](qa/AIRMIUS_WEB_ABNAHME.md)

## Chat-Auswahl: Unterscheidung und weitere Prüfungen

- **Verbesserungsvorschlag:** Nach der lokalen Entfernung von E-Mail-Adressen prüfen, wie gleichnamige Kontakte datensparsam und insbesondere für Minderjährige eindeutig unterschieden werden können. Nutzerfreundliche Anzeige und zulässige Daten mit Produkt- und Datenschutzverantwortlichen klären.
- **Offene Prüfungen:** Chat mit Minderjährigen, Nachrichtenanfragen, Blockierungen, Realtime, weiteren Geräten, Sprachen und Flutter sowie visuelle Prüfung der Avatare ohne die Netzwerksperren der isolierten Testumgebung. [Bisheriger Test](TEST_RESULTS.md#12-dezember-2026--direktchat-und-kontakt-datenminimierung).

Stand: 12. Dezember 2026. Die Prioritäten sind Vorschläge für die nächste Planung. Die bestehende [MVP-Mikrocheckliste](AIRMIUS_MIKRO_CHECKLISTE_MVP.md) führt ihre Aufgaben und Status fort. Für Fehler und Verdachtsfälle gilt [KNOWN_BUGS.md](KNOWN_BUGS.md).

## Prüf- und Freigabeaufgaben

Die aktuelle [Release-Gate-Datei](../resources/release/platform_release_gates.json) führt zwölf Einträge mit `pending`. Zuständigkeiten und genaue Evidenzanforderungen stehen dort. Der [Web-QA-Bericht vom 6. Dezember](Airmius_Web_QA_Ergebnis_2026-12-06.md) enthält außerdem verbleibende Punkte aus seinem damaligen Prüfumfang.

| ID | Priorität | Aufgabe | Abschlussnachweis |
| --- | --- | --- | --- |
| QA-01 | Hoch | Vollständigen und reproduzierbaren Laravel-Lauf auf einer isolierten Datenbank für den Zielstand herstellen. Die in der älteren Web-QA unvollständigen SMTP-Fälle gesondert nachvollziehen. | Stand, Umgebung, Suite-Ergebnis und übersprungene oder fehlgeschlagene Fälle in [TEST_RESULTS.md](TEST_RESULTS.md). |
| QA-02 | Hoch | Staging-HTTP/Proxy/Cache, MySQL-/MariaDB-Abfragepläne, Provider-Smokes und SLO-Beobachtung für den exakten Release-Stand prüfen. | Reviewte Evidenz für `staging_http_delivery`, `mysql_query_plans`, `provider_smoke_tests` und `external_observability`. |
| QA-03 | Hoch | Reale Android- und iOS-Geräte, sprachliche Qualität in DE/EN/FR/AR, RTL und menschliche WCAG-2.2-AA-Abnahme mit Assistenztechnik prüfen. Web-Matrix um Tablet, Hoch- und Querformat erweitern. | Geräte- und Sprachmatrix mit prüfbaren Ergebnissen. Release-Evidenz für `mobile_real_devices` und die beiden Sprach-/Accessibility-Gates. |
| QA-04 | Hoch | Versionsgebundene Legal-/Datenschutzfreigabe, DPIA und unabhängige Sicherheitsprüfung nach dem bestehenden Governance-Verfahren abschließen. | Freigabereferenzen und Abschlussnachweise in der [Release-Gate-Datei](../resources/release/platform_release_gates.json). |
| QA-05 | Mittel | Pilot in drei bis fünf Vereinen und gestufte Beobachtung mit 5/25/100 Prozent durchführen, sobald die zuständigen Personen freigeben. | Reviewte Pilot- und Rollout-Evidenz nach [Runbook](STAGED_ROLLOUT_RUNBOOK.md). |
| QA-06 | Mittel | Letzte Web-Änderungen in SportMatching, Sportkarte und E-Learning gezielt auf unterschiedlichen Bildschirmgrößen sowie mit unterschiedlichen Rollen regressionsprüfen. | Je Bereich positiver Ablauf und Negativfall, etwa fremdes Angebot, private Route oder entzogener Kurszugriff. |
| QA-07 | Mittel | Erledigt am 12. Dezember 2026. Überdeckung des Passwort-Links durch die Cookie-Schaltfläche auf der mobilen Anmeldung behoben. | Passwort-Link und Cookie-Einstellungen bei 390×844 sowie in den Tablet- und Desktop-Profilen geprüft. [UI-01](KNOWN_BUGS.md#ui-01--cookie-schaltfläche-überdeckt-teil-des-passwort-links). |
| QA-08 | Lokal erledigt | Vereine können öffentlich oder nur für aktive Vereinsmitglieder veröffentlichen. Die öffentliche Variante und der Mitgliedermodus wurden im Web und an der API mit synthetischen Rollen geprüft. | [Browser-, API- und Flutter-Nachweis](TEST_RESULTS.md#12-dezember-2026--projektleitung-und-ehrenamt-für-mitglieder). |

## Dokumentations- und Wartungsvorschläge

| ID | Priorität | Aufgabe | Abschlussnachweis |
| --- | --- | --- | --- |
| DOC-03 | Hoch | Die Canva-Bedienungsanleitung für Sportler, Trainer, Vereine, Sponsoren und Tester anhand tatsächlicher Web- und App-Abläufe vervollständigen. Authentifizierte Abläufe, Berechtigungsgrenzen, Übersetzungen und Zustände in isolierten Umgebungen prüfen; echte Aufnahmen mit synthetischen Daten verwenden. | Rollen- und Funktionsmatrix mit datierten Prüfnachweisen, reproduzierbaren Schritten, gekennzeichneten Lücken und Links zu den fertigen Canva-Seiten. |
| DESIGN-01 | Mittel | Vorgeschlagene Farbpalette, Logo-Mindestgröße und Schutzraum mit den bestehenden Web- und App-Themes abgleichen und auf realen Geräten sowie in relevanten Zuständen validieren. | Dokumentierte Designentscheidung und geräte- bzw. zustandsbezogene Testergebnisse; die aktuellen Werte bleiben bis dahin Vorschläge. |
| DOC-01 | Mittel | Event-Sichtbarkeitsvertrag anhand aktueller Serien- und QR-Check-in-Pfade aktualisieren. | Alte Lückenbeschreibung abgeglichen, aktuelle Berechtigungsgrenzen und Laufzeitnachweise verlinkt. [D-02](KNOWN_BUGS.md#d-02--event-vertrag-führt-implementierte-pfade-als-lücken). |
| DOC-02 | Mittel | MVP-Rollenmatrix mit der technischen Rollenmatrix abgleichen. | Sponsor-Persona, Rollenabgrenzung und Scope-Quelle ausdrücklich dokumentiert. [D-01](KNOWN_BUGS.md#d-01--mvp-rollenmatrix-ohne-sponsor-persona). |
| TECH-01 | Niedrig | Browserslist-Daten und den im Web-QA-Bericht genannten Build-Hinweis in einem freigegebenen Wartungsaufgabenumfang überprüfen. | Build- und Frontend-Ergebnis am gewählten Stand protokolliert. |

Bei Folgearbeiten Status, Verantwortliche und Nachweis ergänzen. Für funktionsübergreifende Transparenz die referenzierten Fach- und Release-Dokumente mitpflegen.
