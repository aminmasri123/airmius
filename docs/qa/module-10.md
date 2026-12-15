# Modul 10 · Vereinsfinanzen und Buchhaltung

## 15.12.2026 · Runde 46 · Vereinskonten und Auszahlungen

[Kontoprüfung und Überweisungsvorbereitung](club-payouts-r46.md) sind auch in Flutter vorhanden. Der [Verbundtest](runde-46.md) öffnet beide Listen mit demselben Testkonto. Keine Bankzahlung.

## 15.12.2026 · Runde 44 · Nachprüfung

[Belegkamera](media-device-r44.md) nach Ablehnung erneut freigeschaltet. [Ausstehende Zahlungen](admin-assignments-r44.md) lassen überfällige Rechnungen unverändert.

## 15.12.2026 · Runde 39 · Zusätzliche Prüfungen

Zwei unabhängige Seiten für Kontoprüfungen und Auszahlungen mit 20 beziehungsweise 50 Einträgen. [Kontodaten](payout-visibility-r39.md) und [Verlauf privater Rechnungen](history-web-r39.md) getrennt geprüft.

## 15.12.2026 · Runde 33 · Nachprüfung

Bei [manuellen Zahlungen](admin-selection-followup.md) werden Verein und Rechnungsempfänger vor dem Buchen geprüft. Ein abweichender Zahler für einen Familienbeitrag bleibt maßgeblich.

## 14.12.2026 · Runde 22 · Rechnungen, Vereinswechsel, Eingaben und Redaktion

Der Verein erstellt im Web eine Rechnung über 80,35 EUR. Das Mitglied öffnet in Flutter den Link der zugehörigen Nachricht, prüft Identität und Betrag und lädt das PDF. Der Verein erfasst 12,15 EUR in bar. App und Web zeigen anschließend 68,20 EUR offen. Auf dem umgekehrten Weg erstellt der Verein die Rechnung in Flutter und kennzeichnet sie später dort als bezahlt. Das Mitglied öffnet im Web über die Mitteilung die markierte Zeile und prüft nach erneutem Laden Zahlungsstatus und Downloadziel. Beide Abläufe verwenden je Durchlauf dieselbe lokale Datenbank und getrennte Konten.

In den Einstellungen führt eine Rechnungsnachricht direkt zur passenden Zeile, auch wenn bereits 30 neuere Rechnungen vorliegen. Rechnungsart und ID verhindern eine Verwechslung mit einem Abo. Ein älterer Treffer gehört dem angemeldeten Empfänger und ändert die Zusammenfassung der letzten 30 Einträge nicht. In Flutter lassen sich Fälligkeit, Teilzahlung und Restbetrag auf der Detailseite aktualisieren. Beim Zurückkehren wird die Liste erneut geladen.

Die Tests verwenden eine lokale Flutter-Sitzung mit echter Laravel-API, simuliertem Eingang der Nachricht und ersetzter Dateiauswahl. Sie prüfen den PDF-Abruf und die Dateisignatur. Zustellung durch Firebase, Öffnen in einem nativen PDF-Reader und echte Geräte bleiben offen.

Der Dateimanager leert beim Wechsel des Vereins die alte Ansicht und verwirft veraltete Antworten. Bei der Verknüpfung eines externen Mitglieds übernehmen Konto und Verein die zur Akte gehörenden Rechnungen und Zahlungen. Ein abweichender Familienzahler bleibt erhalten. Bereits früher verlorene Zuordnungen werden nicht nachträglich geändert.

T06-02, T06-03 und T37-03 sind im Web bestanden. T37-02 bleibt teilweise belegt. T37-07 wurde um die Rechnungsauswahl mit doppelter Schrift in vier Sprachen ergänzt. Siehe [Prüfprotokoll](../TEST_RESULTS.md).

## 14.12.2026 · Runde 21 · Vereinsfinanzen, Organisation, Abos und Administration

### Vereinskasse und Rechte

Im Web unter Vereinsmitgliedschaften den Verein auswählen und in den Finanzbereich wechseln. Unter Fördermitteln den Antrag mit Geschäftsjahr, verantwortlichem Mitglied und 2.500,15 EUR anlegen. Über die gültigen Schritte 2.200,09 EUR bewilligen, bei 315,12 EUR Eigenanteil auszahlen und abschließen. Rücksprung per Änderung des Stammdatensatzes wird abgewiesen. Die Serverprüfung unterscheidet Bearbeitung, Freigabe und Auszahlung. Die App schlägt bei der Freigabe den angefragten Betrag vor und bei der Auszahlung den freigegebenen. Nachkommastellen oberhalb der Centgenauigkeit werden abgelehnt.

T21-05 verwendet für denselben Nutzer und dasselbe Geldkonto drei unterschiedliche Eingänge. 28,39 EUR Rechnungszahlung, 12,13 EUR Spende und 14,09 EUR Vorauszahlung lassen sich nach erneutem Laden separat nachvollziehen. Die periodischen Bruttosummen nach Buchungsart in Web und Flutter sind keine zusätzliche Einnahmebuchung. SEPA-Rücklastschriften fließen gesondert in die Ausgaben ein. Vorauszahlungen prüfen Datum, Betrag und aktives Konto.

T21-17 vergleicht Buchungen an der Jahresgrenze. Aus 25,30 EUR Einnahmen und 11,10 EUR Ausgaben ergibt sich im Vorjahr ein Saldo von 14,20 EUR. Im Folgejahr 50,03 EUR, Veränderung 35,83 EUR. Nach Abschluss und erneutem Laden blieb die Auswertung stabil. T19-02 ergänzt den früheren Webtest der Regeländerung durch einen PHP-Test mit PUT und dem Vorschau-Rechner. Für 29,95 EUR werden erster und letzter Gültigkeitstag sowie die beiden Nachbartage geprüft. Alte Rechnung und Berechnungsstand über 32,55 EUR bleiben unverändert. Ein explizit gespeicherter wiederkehrender Mitgliedspreis wird dadurch nicht automatisch neu berechnet.

T34-03 trennt Tarif und Recht. Der Pro-Inhaber erreicht die Dateiprüfung, beim Starter-Tarif antwortet der Server mit einem Tariffehler und HTTP 422. Die Mitgliederverwaltung im Pro-Verein hat ohne Finanzrecht keinen Import und erhält HTTP 403. Die Webausgabe filtert dabei unter anderem Zahlungen, Finanzübersicht, Rechnungs- und Bankdaten, finanzbezogene Auditgruppen und sensible Vereinseinstellungen. Die App-API begrenzt ebenfalls die ausgelieferten Vereinseinstellungen. Das belegt die geprüften Ansichten und Rollen. Weitere Mitglieds- und Exportansichten benötigen ihre eigenen Nachweise.

### Nachweise und Grenzen

Windows, Arbeitsbaum auf `c7b9165e1`, PHP 8.4.27 mit isoliertem SQLite, Edge über Playwright und Flutter. Für die Vereinsfinanzen lokale Laravel-Kopie mit Vite-Build unter `127.0.0.1:43786`, synthetische Daten aus `tests/Fixtures/browser_qa_funds.php`, Start über `seed-funds`. Mit der lokalen Konfiguration `tmp/bridge.config.mjs` und `tests/Browser/club-funds-live.spec.mjs` je vier Abläufe auf Desktop, Tablet und Smartphone. Nach Korrektur eines Selektors für die mobile Navigation 12/12 bestanden. Finanzansicht in Flutter mit isolierten Daten getestet. Kein Live-Bankzugriff.

- Der kombinierte PHP-Lauf verwendet `vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit `APP_ENV=testing`, SQLite im Speicher, synchroner Queue und Testdaten. Die 31 Klassen unter `tests/Feature` sind `ClubFundingProgramStatusMachineTest`, `ClubFinancialClosingExportTest`, `ClubFinanceYearCloseTest`, `ClubFinanceWorkspaceTest`, `ClubDonationSeparationTest`, `ClubContributionComponentAccountingTest`, `ClubBudgetHierarchyTest`, `ClubAccountingExportTest`, `ClubMoneyAccountTest`, `ClubMembershipInvoiceWorkflowTest`, `ClubInvoiceReconciliationAuditTest`, `ClubInvoicePaymentStatusTest`, `ClubInvoiceLedgerRegressionTest`, `ClubSepaSettlementTest`, `ClubSepaNoticeTest`, `ClubSepaNoticeDeliveryReadinessTest`, `ClubSepaMasterDataTest`, `ClubSepaBatchTest`, `ClubPartialPaymentTest`, `ClubMembershipBankReconciliationServiceTest`, `ClubMembershipTerminationTest`, `ClubContributionProrationTest`, `MemberBillingAfterTerminationAccessTest`, `ClubMembershipAccessTest`, `ClubContributionRulesTest`, `SubscriptionCheckoutParityTest`, `AdminManagementBoundaryTest`, `ClubOperationsFlowTest`, `ClubPermissionDelegationTest`, `ClubPermissionsTest`, `ClubRoleDefinitionTest`.
- Während der Arbeit am Gutschein erwartete eine ältere Fassung des Reproduktionstests noch die zweite Rechnung. Nach Abgleich mit der Sollregel 352/352 und 4.278 Assertions bestanden. PHP meldet beim Start zwei veraltete lokale INI-Einstellungen für Session-IDs.
- `node --test --test-concurrency=2 tests/Frontend/*.test.mjs tests/Browser/trainer-feedback.test.mjs tests/Unit/sport-map-session.test.cjs` nach Ergänzung der Watch-Funktion in der Testumgebung 252/252 bestanden. Lokaler Vite-Build der Weboberfläche erfolgreich.
- In `mobile/airmius_mobile` ergab `flutter analyze --no-pub` keine Befunde. `flutter test --no-pub --reporter expanded --concurrency=5` bestand mit 1.127/1.127 in 2 Minuten und 21 Sekunden. Zusätzlich zum normalen Testverzeichnis lief `test_qa/admin_bridge_test.dart` mit einer lokalen API. Keine physischen Geräte.

Für die beiden Verbundfälle T37-02 und T37-03 steht die Prüfung mit derselben Rechnung in zwei getrennten Clients noch aus. Schema und Stand der anderen Module siehe [Testprotokoll](../TEST_RESULTS.md).

## 14.12.2026 · Runde 20 · Konten, Vereinsverwaltung, Finanzen und Marktplatz

**Acht verbundene Abläufe.** Die Browserdatei `tests/Browser/club-sepa-live.spec.mjs` verwendet `seed-sepa`, verschiedene synthetische Konten und isolierte SQLite-Daten unter 127.0.0.1. Neben Webformularen prüft sie Serverantworten und die persönliche Abrechnung über alle Seiten. Siehe [Ausführung und Grenzen](../TEST_RESULTS.md).

**T20-09, 12, 14 und T48-04.** 20 Euro Teilzahlung auf 100 Euro. Abbrechen behält die 80 Euro Restbetrag. Bestätigtes Storno ergibt 20 Euro Guthaben, der persönliche Beleg ist storniert und weitere Buchungen scheitern mit 422. Eine bereits beendete Mitgliedschaft mit eigener offener Rechnung über 36 Euro lässt den PDF-Abruf weiterhin zu. Der Test legt diesen historischen Zustand gesondert an. Beim regulären Austritt blockieren offene Schulden weiter.

**T21-01, 02, 06.** Projekt unter Vereinsbudget angelegt. Von 120,50 Euro bleiben nach 25,40 Euro Ausgabe 95,10 Euro übrig. Die Einnahme von 50,20 Euro wird getrennt ausgewiesen. Beim Belegversuch zuerst abbrechen, denselben Upload wieder öffnen, den Dateinamenvorschlag von 42,50 auf 40,25 Euro berichtigen und bestätigen. Nach Umbenennung der Buchung und erneutem Laden ist die Datei noch verknüpft. Eine erneute Übermittlung derselben Datei erzeugt keine zweite Buchung. Die Dateinamenerkennung liest keine Beträge aus dem Bild aus.

**T21-08 bis 16, T42-03 bis 06.** Die Einzugsrechnung lag hinter 60 später fälligen Zeilen. Vor der Korrektur konnte der Browser sie nicht auswählen. Getrennte Konten prüfen Freigabe, Frist, Briefnachweis, Abbruch, XML und identischen Zweitdownload. Das Abrechnungsbeispiel hat 100 Euro Beitrag, 20 Euro Barzahlung und 80 Euro Lastschrift. Eine Rückgabe stellt genau 80 Euro wieder offen. Falscher Betrag, Datum in der Zukunft und unbekannte Referenz bleiben unzugeordnet. Die Gebühr von 3,50 Euro wird auf 2 Euro berichtigt. Erst eine zweite Person kann eine eigene Gebührenrechnung freigeben. Die ursprüngliche Forderung bleibt unberührt. Storno ebenfalls mit zweitem Konto. DATEV-Datei mit den Konten 1320 und 2125 und einer Buchung über 80 Euro geprüft.

**Testgrenzen.** ClubSepaNoticeTest simuliert Annahme durch den Transport, Zustellung und späteren Bounce. Die API weist den Versand und die Unzustellbarkeit getrennt aus. Es bleiben eine Laufposition, ein Versandbeleg und die ursprüngliche Teilzahlung. ClubSepaSettlementTest ergänzt Wiederholung, Gutschrift, Dokumentzugriff und Erstattung. Keine echte Bank, externe Mail oder produktive Buchung. Für T21-05, 07 und 17 stehen die vollständigen Webprüfungen noch aus.

## 14.12.2026 · Runde 19 · Vereinsbeiträge, Sportkarte, Sponsoren und Gastzugang

Lokale Browserprüfung mit tests/Browser/club-fees-live.spec.mjs und notification-transitions-live.spec.mjs auf drei Breiten in Edge. Isolierter Laravel-Server auf 127.0.0.1:43786 und SQLite. Befehle und Umfang in [TEST_RESULTS](../TEST_RESULTS.md).

**T19-01 bis 08.** Öffentlich sichtbaren Beitragstyp anlegen, vierteljährliche Regel bearbeiten, Wechsel beantragen und als Verein freigeben. Pflichtdokument in der Aufnahme ändern und zwei Anträge vergleichen. Der frühere Antrag behält den ursprünglichen Titel. Die genaue Gültigkeitsgrenze derselben geänderten Regel ist in T19-02 noch offen.

ClubContributionProrationTest prüft Mitglieder mit und ohne Benutzerkonto. Der 16. April ist im Test der erste Tag ohne Berechtigung. Bei Eintritt am 4. April werden zwölf von dreißig Tagen berechnet. Bei 29,99 Euro Monatsbeitrag ergeben sich je 12,00 Euro. Vor der Korrektur fielen je 26,99 Euro an. Die Berechnung verwendet im Modus `prorate_days` als letzten abrechenbaren Tag den Vortag des Austritts und speichert ihn im Berechnungsnachweis. Wiederholung des Laufs und späterer Aufruf nach dem Austritt erzeugten keine Doppelrechnung. ClubDunningTest prüft Fälligkeit, Ausschlüsse und die wiederholte Ausführung der Mahnregel.

**T20-02/03 und T20-10.** Bei bereits vollständig bezahlten Beiträgen sendet das Formular in einem Aufruf `mark_paid`, `payment_method`, `paid_at` und optionale Angaben. ClubInvoiceLedgerRegressionTest prüft den gemeinsamen Abschluss, unveränderte Guthaben, Fehler ohne Teilbuchung und die Benachrichtigung nach erfolgreicher Speicherung. Webprüfung mit Tastatur und Korrektur eines zukünftigen Datums. Die vier Wege von Glocke und Meldungsliste zur Rechnung umfassen offene Forderung, Mahnung, Teilzahlung und Ausgleich. In Flutter ergänzt widget_test.dart den Servernachweis. Server vor App aktualisieren, sonst kann der alte Server das zusätzliche Zahlungsfeld ignorieren.

**T20-14.** Bei regulärem Austritt sind offene Forderungen ein Hindernis. Die gesonderte Prüfung für eine bereits beendete Mitgliedschaft ergänzt den Abruf bezahlter Rechnungen in zwei Vereinen. Die persönliche Abrechnung im Browser nach dem Stichtag steht aus. Keine Bankdatei eingereicht und keine Zahlung ausgelöst.

## 14.12.2026 · Runde 14 · Rechnungen, Teilzahlungen und Bankabgleich

**Nachprüfung T20-04.** `ClubMembershipController.php` und `Api/V1/ClubController.php` liefern für die Rechnungsansicht jeweils höchstens die 60 neuesten Rechnungen. Der Abrechnungsendpunkt liefert weitere Seiten ohne serverseitiges Suchfeld. Ein lokaler Filter würde ältere Belege übersehen. Daher blieb der bestehende Suchweg erhalten. Die globale Suche berücksichtigt Rechnungsnummer und Titel in berechtigten Vereinen und liefert höchstens vier Treffer dieses Typs. Eine Suche nach Mitgliedsnamen innerhalb der Rechnungen bietet sie nicht.

Der erweiterte Ablauf in `tests/Browser/club-finance-live.spec.mjs` sucht die beiden Belege nach dem gemeinsamen Titelteil, prüft die vollständige Anzeige beider Rechnungsnummern, leert das Suchfeld und öffnet beide Belege nacheinander über die jeweilige Nummer. Im Beleg und im zugehörigen Zahlungsdialog wurden das konkrete Mitglied, 80 € Rechnungsbetrag und der offene Betrag geprüft. Rechnung B zeigte 80 €, Rechnung A 0,01 €. Beide Zahlungsdialoge wurden abgebrochen. Der gezielte Nachlauf mit `--grep "T20-04"` bestand in allen drei Breiten (3/3, Überschneidung mit T20-07 und T42-02).

**Bestätigte Fehler und Korrekturen.** Nach einer Teilzahlung zeigte die Rechnungsübersicht im Mitgliedskonto pro Rechnung nur den ursprünglichen Betrag und „Offen“. Bei zwei Rechnungen über je 80 € war die offene Summe von 80,01 € keinem Einzelbeleg eindeutig zuzuordnen. Der Webtest scheiterte vor der Änderung sowohl bei 70 € als auch bei 0,01 € Restbetrag. Web und Flutter ergänzen jetzt den von Laravel gelieferten Restbetrag in der jeweiligen Rechnungszeile. Gesamtbetrag und bestehende Statuslogik bleiben erhalten.

Beim direkten Einstieg in den Web-Reiter Rechnungen enthielt die Kontowahl trotz zweier aktiver Bankkonten nur „Nicht zugeordnet“. Die Daten waren vom vorherigen Öffnen der Vereinskasse abhängig. Der Zahlungsdialog lädt die verfügbaren Konten jetzt über die bestehende, berechtigungsgeprüfte Finanzübersicht. Er trennt Bar- und Bankkonten, verwirft veraltete Anfragen beim Schließen und bietet nach einem Ladefehler eine Wiederholung an. Bis zum Laden bleibt die Buchung mit kontoabhängigen Zahlungsarten gesperrt. Die manuelle Zahlungsart und die bisher erlaubte Auswahl ohne Kontozuordnung bleiben erhalten.

**Verbundener Test.** Lokaler Stand ohne Commit, Edge über Playwright mit einem Worker, 1440 × 900, 768 × 1024 und 390 × 844. Eigenes Laravel auf 127.0.0.1:44879, separate SQLite-Datei in `tmp/qa14-finance`, Testkonten aus `seed-pdf-qa-billing`, lokal gebautes Webfrontend für die betroffenen Seiten. Ausführung über `node node_modules/@playwright/test/cli.js test -c tmp/qa14-finance/live.config.cjs tests/Browser/club-finance-live.spec.mjs`. Die ersten vier Prüfabläufe bestanden in 12 von 12 Läufen. Der anschließende Lauf mit `--grep "T20-11"` bestand in 3 von 3 Läufen.

| Fall | Nachweis in jeder Breite |
| --- | --- |
| T20-01, T20-05, T20-06, T20-08, T42-01 | Mitglied und Zeitraum über das Vereinsformular gewählt, eine offene nummerierte Rechnung erstellt. Doppelklick auf 10 € und Wiederholung desselben Requests mit identischem Schlüssel. Nach Neuladen im Mitgliedskonto genau eine Zahlung und 70 € offen. Restzahlung mit 70 € ergibt „Bezahlt“, 0 € offen und zwei getrennte Journalzeilen. |
| T20-04, T20-07, T42-02 | Zwei ähnlich benannte Rechnungen desselben Mitglieds in getrennten Zeiträumen über je 80 € verglichen. 80,01 €, 10,123 €, 0 €, −1 € und ein zukünftiges Datum einzeln im Formular und per API abgewiesen, jeweils HTTP 422 bei direktem Aufruf. Keine Zahlung, weiterhin 160 € offen. Heute gebuchte 79,99 € lassen an A genau 0,01 € und an B 80 € offen. Die Bankdaten von A weisen 0,01 € aus. T20-04 betrifft die Auswahl nach Rechnungszeile, der Reiter bietet einen Statusfilter und keine eigene Freitextsuche. |
| T20-05 | Direkter Einstieg mit zwei Bankkonten. Ein gezielt unterbrochener Abruf sperrt die Zahlung. Nach Wiederholung und Wechsel zwischen Barzahlung und Überweisung erhält ausschließlich Konto 2 die 80 €. |
| T20-11, T20-13 | Eigener Download über den PDF-Link. Dateikennung, Empfängeradresse, Rechnungsnummer, Titel, Zeitraum und 80/10/70 € im PDF-Inhalt geprüft. Ein Mitglied eines anderen Vereins sieht den Beleg nicht und erhält beim direkten Download HTTP 404. Eigene und fremde einfache Mitglieder sehen keine Zahlungserfassung und werden auch beim direkten API-Versuch abgewiesen. Der Saldo bleibt 70 €. |
| T21-03, T21-04 | CSV-Spalten manuell zugeordnet. Ein eindeutiger und ein unklarer Treffer bleiben bis zum Abbruch in der Vorschau. Danach weder Bankumsatz noch Zahlung. Zwei identische Zeilen in neuer Datei ergeben einen Vorschlag ohne Buchung. Erst die Bestätigung verbucht 80 € auf dem gewählten zweiten Konto. Erneute Vorschau meldet zwei Duplikate und sperrt den Import. |

**Weitere Prüfungen.** PHP 8.4.27 mit `APP_ENV=testing`, SQLite im Speicher, `DB_URL` leer und Mailversand im Speicher. `php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit ClubPartialPaymentTest, ClubMembershipInvoiceWorkflowTest, MemberBillingInvoiceAccessTest, MemberBillingAfterTerminationAccessTest, ClubInvoiceLedgerRegressionTest, ClubMoneyAccountTest und ClubMembershipBankReconciliationServiceTest. 65 Tests mit 454 Assertions bestanden. `node --test --test-concurrency=1 tests/Frontend/bankPreviewRender.test.mjs` bestand ebenfalls.

**Flutter.** Die zentrale Prüfung mit `flutter test --no-pub --concurrency=2 --reporter expanded` für `member_invoices_test.dart`, `club_payment_ledger_test.dart` und `bank_preview_row_test.dart` bestand vor der Ergänzung in 14 von 14 Tests. Nach der Änderung bestand der zentrale Nachlauf mit den aktualisierten Mitgliedsrechnungen in 13 von 13 Tests. Die Läufe überschneiden sich. Die Rechnungsliste zeigt im Widgettest bei 390 × 844 den Restbetrag von 26 € für die teilweise bezahlte Rechnung über 36 €. Beim Nachladen der zweiten, noch vollständig offenen Rechnung erscheint kein zusätzlicher Teilzahlungshinweis. Dart-Formatierung und Analyse der beiden geänderten Flutter-Dateien ohne Befund.

**Grenzen.** Synthetische Daten und Beträge, keine reale Bank, keine externen Zahlungsdienste, keine Providerzustellung. Keine Sichtprüfung in einem PDF-Betrachter. Kein nativer Gerätetest und kein Wechsel zwischen verbundenem Browser und Flutter. Keine Aussage zu Parallelität auf MariaDB oder zu weiteren SEPA-Schritten.

## 14.12.2026 · Runde 7 · Web und Flutter

Die globale Suche öffnet den gewählten Rechnungsbeleg. Das gilt auch für Rechnungen außerhalb der jüngsten 60 Einträge. Der Server prüft Leserecht und Vereinszuordnung beim Abruf erneut. [Prüfprotokoll und Grenzen](../TEST_RESULTS.md).

**Gemeinsame Nachprüfung am 14.12.2026, Runde 4.** T20-14. Bei einem Teamaustritt werden offene und überfällige Rechnungen des eigenen Vereins auch über die Mitgliedszuordnung geprüft. Eine fremde Rechnung blockiert den Austritt nicht. Bei einer erneuten Buchung für eine andere Rechnung bleibt der Fehler 422 erhalten. Abweichende Zahlungsdaten derselben Rechnung liefern weiterhin den konkreten Eingabefehler. Die Parallelprüfung unter MariaDB steht aus. [Testergebnisse](../TEST_RESULTS.md).

## Gemeinsamer Nachtest am 14.12.2026

Ein bereits bezahlter Posten kann dieselbe Bestätigung erneut quittieren. Ein neuer Auftrag für die bezahlte Rechnung wird abgelehnt. Die Prüfung umfasst die ursprüngliche Buchung, Betrag, Verfahren und angegebene Kontodaten. Ein abgeänderter Versuch mit gleichem Schlüssel erzeugt eine lokalisierte Rückmeldung. Wiederholungen erzeugen keine zweite Zahlungsnachricht. Vollzahlung im Web und dieselbe Bestätigung per App-API wurden mit einer einzigen Quittung geprüft.

Zwei getrennte PHP-Prozesse erhielten dasselbe Rechnungsmodell vor der gemeinsamen Startfreigabe. Bei der SQLite-Einstellung DEFERRED traf zunächst ein Prozess auf eine Datenbanksperre. Drei sofortige Versuche genügten in sieben von zehn Paaren noch nicht. Nach begrenztem Warten vor dem zweiten und dritten SQLite-Versuch bestanden zehn von zehn Laufpaaren. Beide Antworten enthielten dieselbe Zahlungs-ID. Jede frische Testkopie enthielt genau eine Zahlung über 20 Euro und einen Beleg, bei einer Restforderung von 80 Euro. Die parallele Ausführung auf MariaDB bleibt gesondert zu prüfen.

## Vorheriger Einzelstand

14.12.2026 · Windows · isolierter Worktree fd10 auf c7b9165e1. Synthetische Daten, SQLite im Speicher, Mail-Array und Test-Doubles. Keine Bankverbindung, keine echten Nachrichten. Grundlage sind die [Prüfmatrix](airmius-web-pruefmatrix.csv), die [Buchhaltungslücken](../FINANCE_ACCOUNTING_GAP_MATRIX.md) und die Verträge zu [Rückgaben](../CLUB_SEPA_RETURN_IMPORT.md) und [Gebühren](../CLUB_SEPA_RETURN_FEES.md).

## Befunde und Änderung

Web und App nutzen POST /api/v1/clubs/{club}/bank-transactions/preview über ClubController::previewBankTransactions. Die ähnlich benannte Methode im Webcontroller ist laut routes/api.php und routes/auth.php kein eigener Vorschau-Einstieg. Die CSV mit 20 EUR vorab bezahltem Beitrag und zwei identischen Restzahlungen über 80 EUR lieferte vor der Änderung zwei Treffer statt einem. Die API vergleicht jetzt gültige Zeilen über den bestehenden normalisierten Umsatz-Hash im ausgewählten Konto. Wiederholungen verweisen auf die erste Vorschauzeile. Bereits gespeicherte Umsätze behalten ihren eigenen Hinweis. Der Hash kann tatsächlich getrennte, in allen Vergleichsfeldern identische Umsätze nicht unterscheiden. Die Importregel blieb gleich.

Im Inertia-Formular ClubMemberships/Index.vue sind Konto, Datei und Spalten während laufender Anfragen gesperrt. Die Datei hat eine zugeordnete Beschriftung. Die Tabelle ist per Tastatur scrollbar und verwendet logische Abstände. Flutter zeigt im Dialog der ClubMembershipManagementScreen den Grund an, auch bei vorhandener Rechnungsnummer. Die API liefert maximal 100 Vorschauzeilen, die App zeigt weiterhin die ersten fünf. Die vier Übersetzungen liegen in lang/{de,en,fr,ar}/organization.php.

Die Bestätigung im ClubMembershipController prüfte den Status vor der Transaktion am bereits geladenen Modell. Jetzt werden Umsatz und Rechnung innerhalb der Transaktion im selben Verein erneut mit lockForUpdate geladen. Ein bereits zugeordneter Umsatz oder eine gesetzte payment_id blockiert eine weitere Buchung. Die vorhandenen Rollen- und Tarifprüfungen bleiben erhalten. Keine neuen personenbezogenen Felder, Speicherung oder Änderungen an der Mandatsfreigabe.

## Zuordnung der Nachweise

Die Tabelle beschreibt Teilprüfungen. Kein Fall erhält dadurch eine pauschale Abnahme für beide Plattformen.

| Fälle | Lokale Nachweise und Grenzen |
| --- | --- |
| T19-02–04, 06–07 | Beitragsregeln, anteilige Berechnung, Komponenten, Rechnungsworkflow und Mahnlogik über Laravel. Wiederkehrende Ausführung durch echten Scheduler offen. |
| T20-01–14, T42-01–02, T48-04 | ClubPartialPayment, Mitgliedsrechnung, Zugriff nach Austritt, Korrektur, Storno und Guthaben, Restbetrag, ungültige Beträge, fremder Verein und Mitglied. Getrennte Prüfungen für Mitgliederansicht und Journal. PDF-Öffnung auf Geräten offen. |
| T21-01–02, 05–07 | FinanceWorkspace, FinanceAccountingContract, DonationSeparation, BudgetHierarchy und FundingProgramStatusMachine für Konten, Belege, Spenden, Kostenstellen, Freigaben und Förderstatus. Physische Kassenprüfung, vollständige Vorschussverrechnung und Belegkamera offen. |
| T21-03–04 | API-Vorschau, wiederholte CSV, Import ohne sofortige Zahlung, Bestätigung, Kontowahl, getrennte Vereine. Vue-Formular und Flutter-Zeile mit synthetischen Antworten. Kein echter Datei-Picker über beide Clients. |
| T21-08–15, T42-03–06 | Mandate, Restbetrag im XML, Vorankündigung, Rollen, Vier-Augen-Wiederholung, Rückgabe nach Abschluss, Rückgabeimport, Gebühren und Gutschrift. Getrennte Tests für Freigabe und Eigenfreigabe. Zustellstatus simuliert, keine Providerabnahme. |
| T21-16–17 | Exportberechtigungen, CSV, SEPA-XML, Jahresabschluss, Saldenvortrag und eingefrorener Bericht. Kein DATEV-Fremdsystem. |
| T22-08, T45-02 | ClubMetadataConfiguration für Nummernvergabe, Wiederholung, Jahreswechsel und Standardbereich. Gleichzeitige Nummernvergabe auf Ziel-DB offen. |
| T37-02–03 | Getrennte Web-, API- und App-Tests. Beide kompletten Reisen mit Push, PDF und Aktualisierung auf dem anderen Gerät offen. |
| T34, T35, T46 | Vereins- und Teamgrenzen, ungültige Eingaben, Wiederholung, Fehlerzustände, leere Vorschau, Tastatur, schmale Displays, RTL und große Schrift anteilig. Kein Screenreader, Geräteupgrade, echter Offlinewechsel oder gesonderter Familien- und Sponsor-Durchlauf. |

## Ausführung

PHP 8.4.27 mit phpunit.xml, APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL leer, MAIL_MAILER=array. Jeweils php -d memory_limit=512M vendor/bin/phpunit mit den genannten Dateien unter tests/Feature, außer ClubMembershipBankReconciliationServiceTest unter tests/Unit. Der erste Versuch mit 128 MB brach ab. Die Sandbox meldete vendor/autoload.php als unlesbar. Erfolgreicher Start außerhalb der Sandbox mit lokal verknüpften Bibliotheken.

- Vor der zusätzlichen Bestätigungssperre 255 Tests mit 2667 Assertions bestanden. ClubPartialPaymentTest, ClubMoneyAccountTest, ClubSepaSettlementTest, ClubSepaBatchTest, ClubFinanceWorkspaceTest, ClubFinanceYearCloseTest, ClubAccountingExportTest, ClubDonationSeparationTest, ClubContributionComponentAccountingTest, FinanceAccountingContractRegressionTest, ClubMembershipBankReconciliationServiceTest, ClubContributionProrationTest, ClubContributionRulesTest, ClubDunningTest, ClubMembershipInvoiceWorkflowTest, MemberBillingInvoiceAccessTest, MemberBillingAfterTerminationAccessTest, ClubInvoiceLedgerRegressionTest, ClubSepaNoticeTest, ClubSepaMasterDataTest.
- Nach der Sperre 61 Tests mit 630 Assertions bestanden. ClubPartialPaymentTest, ClubMoneyAccountTest, ClubMetadataConfigurationTest, ClubBudgetHierarchyTest, ClubFundingProgramStatusMachineTest, ClubInvoiceReconciliationAuditTest, ClubInvoicePaymentStatusTest, ClubSepaNoticeDeliveryReadinessTest. Beide Läufe überschneiden sich.
- Node mit node --test --test-concurrency=1 tests/Frontend/sepa*test.mjs und node --test tests/Frontend/bankPreviewRender.test.mjs. 14 + 1 bestanden.
- Playwright mit einem Worker, Chromium und lokalem Build-CSS über tests/Browser/finance-bank-preview.spec.mjs. Drei von drei bestanden. Isolierte Konfiguration ohne Webserver. Echtes Vue-Formulartemplate mit simuliertem Zustand, 360 px RTL bei 24 px Basisschrift sowie 768 und 1280 px LTR. Tab, PageDown, Upload-Sperre, reine Duplikatliste und Seitenbreite geprüft.
- Flutter 3.47.8 über das lokale flutter_tools.snapshot mit --no-version-check test --no-pub --concurrency=1 und Dateien unter mobile/airmius_mobile/test. Der erste SDK-Wrapper hing in der Sandbox und wurde beendet. 74 bestanden (bank_preview_row_test, club_finance_workspace_test, club_sepa_batch_test, club_sepa_fee_test, club_sepa_fee_recharge_test, club_sepa_fee_correction_test, sepa_return_import_widget_test, club_sepa_master_data_widget_test). Die neue Zeile lief in 240 px Breite mit doppelter Schrift in beiden Richtungen. Weitere 31 bestanden (member_invoices_test, club_money_accounts_overview_test, sepa_return_import_client_test, sepa_membership_refresh_test, sepa_master_data_test, club_metadata_mobile_test).

SQLite prüft den veralteten Modellzustand deterministisch. Das Sperrverhalten zweier paralleler SQL-Verbindungen auf dem Zielsystem bleibt offen. Keine gemeinsame Browser-/Gerätesitzung und keine produktiven Daten. Kein neuer vollständig erledigter MVP-Punkt.
