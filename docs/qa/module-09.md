# Modul 09 – Mitgliederverwaltung

## 14.12.2026 · Runde 19 · Vereinsbeiträge, Sportkarte, Sponsoren und Gastzugang

Auf dem lokalen Stand von c7b9165e1 mit Änderungen liefen Edge, Laravel und SQLite in tmp/joint-Fk9gZB auf 127.0.0.1:43786 mit synthetischen Konten. In tests/Browser/club-fees-live.spec.mjs wurden die Vereinsseite und das Mitgliederformular bei 1440, 768 und 390 Pixeln geprüft. T08-06 in club-members-live.spec.mjs prüft Einladungsannahme, erneutes Öffnen, Fremdkonto und Ablauf.

**T08-01/02 und T08-07.** ClubDiscoveryVisibilityTest vergleicht gelistete, verborgene, abgelehnte und noch ungeprüfte Vereine. Außenstehende können ein verborgenes Team nicht über seine Sportart auffinden. Mitglieder behalten ihre berechtigte Ansicht. Im Web blieben nach dem genehmigten Tarifwechsel die Mitgliedsnummer und der neue Tarif sichtbar, auch wenn keine andere Option mehr verfügbar ist.

**T08-08.** Das Vereinsprofil lädt die Karte als QR-Grafik. Der Browser übergab den Inhalt der Serverantwort an die reguläre Prüfaktion. Ein anderes Mitglied oder ein anderer Verein konnte die Karte nicht verwenden. Die manuelle Aktion sendet in Web und App `revoke_previous=true`. Der Server sperrt beim Ersetzen ältere Codes nur im betroffenen Konto und Verein. Ohne diese Angabe bleibt der bisherige Übergang von 30 Sekunden erhalten. ClubMemberCardTest und das Flutter-Widget member_card_club_test.dart ergänzen den Browsernachweis. Keine physische Kamera verwendet.

**T08-09/10.** ClubMembershipTerminationTest prüft den geplanten Rechteentzug über den regulären Befehl für zwei Vereine. Nach dem Austritt war der private Termin des ersten Vereins gesperrt und der andere weiter erreichbar. Beide eigenen historischen Rechnungs-PDFs blieben abrufbar. Die Stichtagsprüfung im Webkalender steht aus.

## 14.12.2026 · Runde 18 · Vereinsanträge, Teams, Benachrichtigungen und Lernstudio

Die Prüfung lief mit isoliertem Laravel, SQLite und synthetischen Konten auf 127.0.0.1:43786. In `tests/Browser/club-records-live.spec.mjs` sind sechs Abläufe bei 1440, 768 und 390 Pixeln Breite belegt. Die fünf bisherigen Abläufe aus `club-members-live.spec.mjs` wurden in allen drei Größen wiederholt.

| Fälle | Ablauf und Ergebnis |
| --- | --- |
| T08-03 bis T08-05 und T18-11 | Ein Antrag mit erforderlicher Zustimmung führte zu genau einem offenen Eintrag. Nachforderung beantwortet, auf Warteliste gesetzt und angenommen. Ein zweites Konto zog den Antrag zurück, stellte ihn neu und erhielt eine Ablehnung. Die Links aus den Meldungen öffneten das passende Vereinsprofil. |
| T08-11 und T18-14 | In Verein B widersprochen und nach Neuladen geprüft. In A bestätigt. Die Antwortseite war für das fremde Konto gesperrt. Die Dateiliste ist ab ausstehender Entfernung gesperrt, die Kaderzuordnung wird erst bei Wirksamkeit aufgehoben. PHP prüfte Team und Mitgliedschaft im anderen Verein, gespeicherte Dateimetadaten, offene Rechnung, Aktivitätsprotokoll und Fristablauf. |
| T18-09 und T18-10 | 26 Testeinträge, davon 25 aktiv in Seiten mit 20 und fünf. Auf Seite zwei bestehende Nummer abgewiesen, anschließend Typ, Eintritt und TEST-26 gespeichert. Filter und Seite blieben erhalten. Wechsel in B setzte die Suche zurück und zeigte die dortige Nummer ohne unfertige Notizen aus A. |
| T18-12 | Zwei Mitglieder auf verschiedenen Seiten ausgewählt. Rücksprung ohne Änderung. Vor Bestätigung änderte eine zweite Anfrage derselben Sitzung einen Status. Der Konflikt wurde angezeigt, beim zweiten Mitglied blieb der Beitrag von 46 Euro nach der Statusänderung erhalten. Ein drittes blieb aktiv. |
| T18-15 | Gültigkeitsende vor Beginn abgewiesen, abgelaufenen Eintrag verlängert und neu geladen. Verwaltungseintrag blieb in B und für das Mitglied verborgen. Letzter Gültigkeitstag am Abend und Folgetag in PHP geprüft. Zwei Flutter-Widgettests mit 320 Pixeln für registrierte und externe Mitglieder einschließlich Schreibrichtung von rechts nach links. |

Die Sammelaktion nutzt `PUT /api/v1/clubs/{club}/membership/statuses` mit bis zu 100 Personen. Typ, ID und bisheriger Status werden je Person geprüft. Die Webliste blättert innerhalb der geladenen Daten. Es gab keinen Lasttest mit großen Vereinen und keinen Nachweis gleichzeitiger MariaDB-Transaktionen. [Testprotokoll](../TEST_RESULTS.md).

## 14.12.2026 · Runde 17 · Mitglieder, Einladungen und Interessenten

Lokal mit getrennten Testkonten, Vereinen A und B und zusätzlichem Free-Tarif. Die fünf Abläufe in `tests/Browser/club-members-live.spec.mjs` und der Interessentenablauf in `tests/Browser/club-prospects-live.spec.mjs` bestanden jeweils bei 1440, 768 und 390 Pixeln Breite. Insgesamt 18 Browserkombinationen. [Umgebung und Befehle](../TEST_RESULTS.md).

| Fall | Geprüfter Ablauf |
| --- | --- |
| T18-01 | Externes Mitglied über den Cockpit-Einstieg in A angelegt. Beim Wechsel in B unsichtbar. Flutter-Widgettest öffnet die Anlage. |
| T18-02 | Vorhandenes Konto aus B in A per E-Mail eingeladen. Vor Annahme keine Aufnahme, danach einmal dieselbe Konto-ID, B unverändert. |
| T18-03 | Externe Person ohne Konto angelegt, Namen geändert, eingeladen und nach Vereinswechsel erneut geprüft. Zustellung nur lokal. |
| T18-04 | Falsches Konto 403, abgelaufene Einladung 410, passendes Konto aufgenommen, Wiederholung 404. Alte Einladung überschreibt keine zwischenzeitlich entstandene Mitgliedschaft. |
| T18-05 | Kontaktspalte als E-Mail zugeordnet, neu geprüft, fünf Datensätze mit zwei gültigen und drei fehlerhaften Zeilen. Keine vorzeitige Übernahme. |
| T18-06 | Zwei Personen gespeichert, drei Zeilen mit Meldung übersprungen. Datensätze, Anzahl und zweiter Verein nach Neuladen geprüft. |
| T18-07 | Groß-/Kleinschreibung, Dublette, Leerzeile, fehlende E-Mail, Umlaute und 31. Februar. Wiederholung nach Korrektur bewahrte die Mitgliedsnummer. |
| T18-08 | Falsche Bestätigung abgelehnt, danach Dublette und Konto zusammengeführt. Beitrag, Familiengruppe, Historie und einzelne Mitgliedschaft kontrolliert. |
| T18-13 | Die 26. Akte auf Seite zwei bearbeitet und archiviert. Probetraining blieb um 18:30 Uhr. Verspätete Antwort aus A blieb in B unsichtbar. |
| T18-16 | Verlaufsnotiz mit richtigem Absender nach erneutem Öffnen geprüft und gelöscht. Im anderen Verein nicht sichtbar. |

Die Vorschau und der Import verwenden dieselbe Prüfung. Auch bei einer leeren Zeile oder Lücken in einer XLSX-Datei bleibt die Zuordnung nachvollziehbar. Im Web können 18 Spalten neu zugeordnet und geprüft werden. Der Server prüft auch große Berichte mit 105 gültigen und 105 fehlerhaften Datensätzen. Er gibt bei der Vorschau keine Liste bestehender Plattformkonten heraus. Beim erneuten Import bleiben nicht mitgelieferte Angaben erhalten. Eine zwischenzeitlich entstandene Mitgliedschaft wird durch eine alte Einladung nicht überschrieben.

Flutter prüft die Anzeige der Berichtszeilen auch bei 320 Pixeln und 1,6-facher Schriftgröße. Die Tests für Interessenten kontrollieren mit simuliertem Transport den Vereinswechsel während einer laufenden Anfrage. Die native Dateiauswahl und eine echte E-Mail-Zustellung sind offen. Altdaten wurden nicht nachträglich umgeschrieben.

## 14.12.2026 · Runde 7 · Web und Flutter

Die Mitgliederliste und die gespeicherten Filter gehören zum ausgewählten Verein. Ein Filter aus A taucht bei B nicht mehr auf. Das Umbenennen verändert weder Suchtext noch Filter. [Prüfprotokoll und Grenzen](../TEST_RESULTS.md).

**Gemeinsame Nachprüfung am 14.12.2026, Runde 4.** T08-11, T18-14 und T20-14. Die Zuordnung einer Mitgliedschaft über ein verknüpftes Konto wird beim Teamwechsel berücksichtigt. Beitritte verändern vorhandene Vereinsrollen nicht mehr. Ein Teamaustritt lässt die Vereinsmitgliedschaft bestehen. Die Gegenproben umfassen fremde Personen und einen zweiten Verein. [Testergebnisse](../TEST_RESULTS.md).

**Gemeinsame Nachprüfung am 14.12.2026.** Die Flutter-Mitgliederverwaltung verwirft veraltete Ladeantworten und zeigt beim Wechsel von Verein A zu Verein B während des Ladens keine bisherigen Mitgliederdaten. Der Test `club switch hides the previous membership workspace while loading and after denial` in `test/widget_test.dart` prüft auch den verweigerten Zugriff. Beim Rechnungsversand wird der ursprünglich ausgewählte Verein geprüft. Eine nachfolgende Zahlung verwendet denselben Client und dieselbe Sitzung. [Gemeinsamer Testbericht](../TEST_RESULTS.md).

## Runde 2 am 14.12.2026 – Austritt und Rückkehr in den Vordergrund

T08-08 bis 10, T18-14 und T34-02, Querschnitt T35/T46. Windows, Worktree 89ea auf c7b9165e1 mit bisherigen und ergänzenden lokalen Änderungen. Die Prüfung der alten Karte nach Austritt ist für Laravel und simulierte Clientantworten abgeschlossen.

**Befund.** Beide Ansichten konnten beim Zurückkehren einen noch nicht abgelaufenen Ausweis weiter anzeigen, bis die automatische Rotation anstand. Die bisherige Ablaufprüfung allein erkannte einen zwischenzeitlichen Austritt nicht. Der Server lehnte den alten Code bereits korrekt ab.

**Änderung.** Profile.vue entfernt die angezeigte Karte beim Ausblenden und beim Verlassen der Seite. Beim Zurückkehren lädt die Ansicht eine zuvor aufgerufene Karte neu. Ein Vereins- oder Rollenwechsel verwirft den ausstehenden Abruf. Flutter leert beim Verbergen oder Pausieren mittels _resetCard() die Anzeige und die Prüfeingaben. Nach der Rückkehr lädt die App die Vereinsliste und gegebenenfalls die Karte neu. Die gewählte ID bleibt unabhängig von der Liste erhalten. Fehlt der Verein, muss der Nutzer den anderen Verein ausdrücklich auswählen. Verspätete Ergebnisse früherer Anfragen werden in beiden Clients verworfen.

### Gezielte Nachweise

- PHP 8.4.27 mit PHPUnit 11.5.56, testing, SQLite :memory:, Mail array. `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/ClubMemberCardTerminationTest.php` bestanden, 1 Test mit 16 Assertions. Synthetisches Mitglied mit Team und zweitem Verein, Austrittsantrag per API, Genehmigung durch den Eigentümer, gültige Karte und erfolgreiche Prüfung. Der echte Befehl airmius:process-membership-terminations verarbeitete den Stichtag mit eingefrorener QR-Uhr. Danach Status former, derselbe zeitlich gültige Token erhielt 422 ohne Mitgliedsdaten. Abruf und Erneuerung erhielten 403 ohne Token. Die zweite Vereinskarte blieb abrufbar.
- Flutter im App-Verzeichnis mit lokalem Cache wie unten. `flutter --no-version-check test --no-pub --concurrency=1 test/member_card_resume_test.dart test/member_card_club_test.dart test/widget_test.dart --name 'member card|missing club|unscoped card' --reporter expanded` bestanden 11/11 einschließlich neun bisheriger Fälle. Im ersten Versuch verletzte die direkte Testfolge paused → resumed den Flutter-Lebenszyklus. Nach Ergänzung von inactive und hidden bestanden beide neuen Widgettests. Bei vier Minuten Restlaufzeit nach Rückkehr kein alter Code während der laufenden Anfrage und nach 403. Bei zweiter Rückkehr ohne Verein 7 keine Wiederanzeige trotz verspätetem Erfolg. Verein 42 erst nach manueller Auswahl, danach auch bei erneuter Rückkehr korrekt.
- `node --test tests/Frontend/clubMemberCardRender.test.mjs` bestanden 3/3. `node tests/Browser/member-card-resume.mjs` mit lokalem NODE_PATH und PLAYWRIGHT_BROWSERS_PATH=0 in Chromium bestanden bei 390, 768 und 1440 Pixeln. Originaler Vue-Kartenabschnitt und zugehörige Funktionen mit simulierten Sichtbarkeits- und Seitenereignissen sowie HTTP-Antworten. Aktiver Code, Ausblenden, ausstehender Abruf, 403, Wechsel zu Verein 42 und verspätete Antwort nach Rückwechsel geprüft.

**Grenzen.** Der Serverlauf und die Clienttests nutzen getrennte synthetische Daten. Keine echte Kamera, kein Gerätebuild, kein vollständiger Inertia-Browserlauf und kein Entzug per Echtzeitnachricht. Bei dauerhaft geöffneter Ansicht ohne Serveranfrage bleibt eine bereits angezeigte Karte bis zur nächsten Prüfung oder zum Ablauf sichtbar. Der Server verweigert die Prüfung nach verarbeitetem Austritt.

## Nachprüfung am 14.12.2026 – T08-08, T08-10, T34-02

Auf c7b9165e1 mit lokalen Änderungen in 89ea geprüft. Beide Clients zeigten bei ausgebliebener Erneuerung den abgelaufenen QR-Code weiter. Sie blenden ihn jetzt bei Ablauf oder ungültigem Datum aus. Flutter entfernt auch den Klartext und sperrt Kopieren. Beim Laden, Rotieren oder Speichern des Designs löschen 401, 403 und 404 die Karte. Web verwirft verspätete Antworten nach Vereins- oder Rollenwechsel. Flutter behält die explizite Auswahl und verwendet _resetCard(). Ein Prüflink darf nur im passenden expliziten Verein automatisch geprüft werden.

- Windows, Flutter mit lokalem Cache wie unten. `flutter --no-version-check test --no-pub --concurrency=1 test/member_card_club_test.dart test/widget_test.dart --name 'member card|missing club|unscoped card' --reporter expanded` bestanden 9/9. Der erste Lauf fand die Karte unterhalb des sichtbaren Bereichs bei doppelter Schrift nicht. Nach Scrollen bestanden auch ungültiges Datum, Ablauf, gesperrtes Kopieren und drei verweigerte Rotationen. Bestehende positive Testkarte auf relative Gültigkeit umgestellt. Fremder Link mit Prüfrecht im anderen Verein löst nur den Listenabruf aus.
- `node --test tests/Frontend/clubMemberCardRender.test.mjs` bestanden 3/3 mit Vue, simulierter Rotation und gerendertem QR-Abschnitt. Abgedeckt sind Ablauf, ungültiges Datum, 503, 401/403/404 und verspätete Antwort beim Vereinswechsel. Chromium-Teilprüfung wie unten wiederholt, zusätzlich QR-Bild mit einer Sekunde Restlaufzeit sichtbar und anschließend aus dem DOM entfernt, alle drei Breiten bestanden.
- Beim ersten Prüflauf waren Kamera, Austritt und Gerätewechsel offen. Der Austritt ist in Runde 2 serverseitig und mit simulierten Clientantworten nachgewiesen.

14.12.2026 · Windows · c7b9165e1 mit lokalen Änderungen · Teilprüfung ohne Freigabe.

## Befunde und Änderungen

Im Vereinsprofil war der QR-Hinweis über v-else-if an den Designdialog gebunden. Er erscheint jetzt nur vor dem Laden ohne Karte und Fehler. Die Flutter-Einstiege aus Vereinsliste, Profil und Deep Link verwenden MemberCardScreen. Fehlte der explizite Zielverein, konnte die erste andere Mitgliedschaft ausgewählt werden. Jetzt bleibt die Auswahl offen. Beim Aktualisieren wird die aktuelle Auswahl bevorzugt. Karte, Rotation, Ereignisnummer, Token und Prüfergebnis werden zurückgesetzt. Während der Prüfung ist die Auswahl gesperrt. Ladefehler der Vereinsliste haben eine Wiederholen-Schaltfläche.

## Lokale Nachweise

- PHP 8.4.27, PHPUnit 11.5.56, testing, SQLite :memory:, Mail array, synthetische Daten. Nach Speicherabbruch bei 128 MB mit `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/ClubMemberCardTest.php tests/Feature/ClubMembershipApplicationFlowTest.php tests/Feature/ClubMembershipAccessTest.php tests/Feature/ClubMembershipImportFlowTest.php tests/Feature/ClubMembershipTerminationTest.php tests/Feature/ClubMembershipChangeRequestTest.php tests/Feature/ClubMembershipLifecycleIntegrationTest.php tests/Feature/MobileClubMembershipParityApiTest.php tests/Feature/ClubMembershipInvoiceWorkflowTest.php tests/Feature/ClubMemberRecordsRegressionTest.php tests/Feature/ClubExternalMemberInvoiceTest.php tests/Feature/ClubMembershipProspectTest.php` bestanden 72 Tests mit 962 Assertions.
- Anschließend `php vendor/bin/phpunit tests/Feature/ClubMembershipApplicationFlowTest.php --filter test_web_application_through_partial_dues_payment_with_separate_club_roles` bestanden mit 73 Assertions. Erweiterung desselben Falls. T48-01 prüft Webantrag, Aufnahme, genau eine Mitgliedschaft und Rechnung, 80 EUR minus 10 EUR, Webportal, fremde Finanzrolle und PDF-Ablehnung. Zusätzlich App-API für aktive Karte ohne E-Mail und Adresse im Mitgliedsobjekt, 403 im Fremdverein, 70 EUR offen in Rechnungs- und Einstellungs-API und leere fremde Historie.
- `node --test --test-concurrency=1 tests/Frontend/clubMemberCardRender.test.mjs tests/Frontend/clubMembershipChangeRender.test.mjs tests/Frontend/clubMembershipProspectsRender.test.mjs` mit lokalem NODE_PATH bestanden 4/4. Vue-Rendering des Hinweises sowie Quelltext- und Übersetzungsprüfungen. Zusätzlich in Chromium den Abschnitt #member-card aus Profile.vue mit lokalen Vue-Daten isoliert gerendert. Bei 1440, 768 und 390 Pixeln mit 200 % Grundschrift, schmal auch RTL, per Tab und Enter Laden ausgelöst. Deaktivierter Knopf, Fehlermeldung und anschließende Kartenanzeige ohne alten Hinweis bestanden. Ohne vollständiges App-Layout und Theme.
- In mobile/airmius_mobile `flutter --no-version-check test --no-pub --concurrency=1 test/member_card_club_test.dart test/membership_change_api_test.dart test/membership_request_follow_up_api_test.dart test/membership_prospects_api_test.dart` zunächst 6/6. Danach Kartendatei allein mit zusätzlichem Widgettest 3/3. Arabisch, 390 × 844, Schriftfaktor 2, simulierter Transport, fehlender Verein 7 bei verfügbarer Mitgliedschaft 42, nur eine Anfrage und Auswahl sichtbar. Offline-Auflösung mit process 5.0.5 und webdriver 3.1.0, Lockdatei wiederhergestellt. Windows-Symlinks blockierten Plugin-Einrichtung, PDFium aus lokalem Cache nach fehlgeschlagenem Download. Kein Gerätebuild.

## Matrix und offene Abnahme

Die folgenden Gruppen beschreiben die Reichweite der Tests. Der Status der zentralen Matrix bleibt unverändert.

- T08-03 bis 11, T40-03. Antrag, Verlauf, Rücknahme, Nachforderung, Aufnahme, Karte und Vereinsgrenzen teilweise geprüft. Öffentlicher Einstieg, Einladung, Wechsel zwischen aktiven Vereinen, Pause, Austritt und Widerspruch noch vollständig in beiden Oberflächen durchspielen.
- T18-01 bis 16, T37-09, T45-03. Laravel prüft unter anderem externe und verknüpfte Mitglieder, Import, Exporte, Interessenten, Anträge und Änderungsprotokoll. Offen bleiben manuelle Anlage mit bestehendem Konto, Einladungstoken, fehlerhafte Importzeilen bis zur Korrektur, Dubletten zusammenführen, Nummern, Suche und Seitenwechsel, Sammelaktionen, Familien, Qualifikationen und vollständige Historie in beiden Clients.
- T19-01, 05, 08 und T22-09. Wechselanträge, Antragsfelder und Berechtigungen teilweise geprüft. Formularbau, Artenpflege, Pausenfristen und Stammdatenantrag bis zur Freigabe offen.
- T34 einschließlich 02, T35, T46 und T48-01. Vereinsgrenzen, QR nach Austritt und einzelne Darstellungszustände im beschriebenen Umfang geprüft. Offen sind Eltern mit und ohne Zuordnung, Minderjährige, Team- und Sponsorgrenzen, Rechteentzug während Bearbeitung, echte Kamera, Screenreader, Offlinebetrieb, konkurrierende Änderungen und Update mit Altbestand. Keine durchgehende Browser- und Gerätesitzung mit gemeinsamem Backend. Die lokalen Tests verwenden getrennte Speicher- und Transportdaten.
