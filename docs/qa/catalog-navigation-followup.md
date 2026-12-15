# T27-14 · Menüzugriff und gespeicherte Vereinsabläufe

15.12.2026 · Runde 28 · Lokaler Arbeitsstand. Quellen sind das [Testinventar vom 29.09.2026](../Airmius_Testinventar_2026-09-29.md), die [Web-Prüfmatrix](airmius-web-pruefmatrix.csv), [Modul 11](module-11.md) einschließlich der Hinweise aus 5591 und 5ebf und die [Ergänzung zu Modul 14](ergaenzungen/module-14.md). Im historischen Inventar fehlen die heutigen Planungswege. Die bisherigen Direkteinstiege aus Runde 21, die Suche in T03-08 und der Trainerlink aus T37-04 belegen jeweils einen Teil des Ablaufs.

## Zwei Wege aus der Hauptnavigation

Die [Browserfälle](../../tests/Browser/club-operations-live.spec.mjs) verwenden synthetische Konten für zwei Vereine. Externe Browseranfragen sind blockiert. Die Hauptnavigation wird bei kompakter Darstellung aufgeklappt.

- **T27-09 und T27-14.** Leitung legt einen Einsatz an. Das Mitglied meldet sich an, ein zweites Konto kommt auf die Warteliste. Nur das erste Konto sieht den Dienst in der Kalender-API. Über „Verein & Team → Familienkalender“ den Monat auswählen und den Link mit der richtigen Vereins- und Einsatznummer vor und nach dem Neuladen prüfen. Anschließend den Platz freigeben, das Nachrücken prüfen und Tausch sowie Vertretung durchspielen.
- **T27-13 und T27-14.** Nach der Wiederholung eines teilweise fehlgeschlagenen Arbeitsauftrags in Verein A per API in Verein B einen Wettkampf, ein Sportjahr und einen Saisonplan mit Phase anlegen. Über „Mein Sport → Planung“ Verein B auswählen, in „Wettkampfplanung“ das benannte Detail öffnen, zur „Saisonplanung“ wechseln und die Mannschaft auswählen. Plan, Ziel und Phase kontrollieren. Nach Neuladen Verein, Register und Mannschaft erneut auswählen. Die Prüfung umfasst die gespeicherten Inhalte. Das Beibehalten der letzten Registerwahl ist keine Voraussetzung.

## Testumgebung und Wiederholung

**6/6 bestanden** im vollständigen Nachlauf in 1,3 Minuten. Beide Wege liefen jeweils bei 1440 × 900, 768 × 1024 und 390 × 844. Die beiden kleineren Ansichten verwenden Touch-Emulation. Kein physisches Mobilgerät, kein neuer Flutter-Lauf, kein externer Versand.

Lokales Edge, PHP 8.4.27, Laravel und SQLite im vorbereiteten Spiegel `tmp/qa15-family` auf `127.0.0.1:44917`. Der erste Teilbuild enthielt die Ansichten für Dienstplanung, Arbeitsautomation und Wettkampfplanung noch nicht. Die ersten drei Versuche blieben beim Wechsel aus der Anmeldung hängen. Den isolierten Teilbuild mit diesen Seiten ergänzt und beide Fälle von vorne ausgeführt. Die Testkopie entspricht nach Abgleich der Quelldatei bis auf die Pfade zum lokalen Seed und den Testanmeldedaten. Die temporäre Seed-Kopie prüft das eigene Verzeichnis und die eigene SQLite-Datei. Der gemeinsame Runner blieb unverändert.

Ausgeführt mit `node node_modules/@playwright/test/cli.js test -c tmp/qa15-family/navigation.config.cjs operations-local -g T27-14 --workers=1`. Für die Wiederholung im regulären Browser-QA-Aufbau dient `tests/Browser/club-operations-live.spec.mjs` mit dem Filter `-g T27-14` und dem vorhandenen Seed `seed-operations`. `node --check tests/Browser/club-operations-live.spec.mjs` war fehlerfrei.

## Zuordnung der Kataloge

Die fünf Dateien unter [app/Support](../../app/Support) enthalten 26 Themen auf oberster Ebene. Die Tabelle verknüpft sie mit den fachlich passenden Matrixfällen. Die letzte Spalte nennt je Thema einen konkreten, durch diese beiden Menütests nicht abgedeckten Ablauf. Ein Eintrag beschreibt einen Prüfbedarf und enthält keine Aussage zur Verfügbarkeit oder Freigabe des gesamten Themas.

| Katalog und Schlüssel | Anschluss in der Matrix | Weiterer Nachweis außerhalb dieser zwei Wege |
|---|---|---|
| ClubSportWorkforceReadinessCatalog · training_development | T09, T15 | Veröffentlichung von Trainingsmedien mit nachträglichem Widerruf |
| competition_results | T27-14, T44-01–03 | Veröffentlichung eines Spielberichts mit Finanzbezug |
| learning_offers | T14, T16, T41 | Durchgängige Warteliste bis zur Abrechnung |
| workforce | T27-09/10 | Vergütung bis zum Lohnexport |
| volunteers | T27-08–10 | Anerkennung und zugehörige Benachrichtigung |
| ClubMemberFamilyCalendarReadinessCatalog · former_membership | T08, T18 | Aufbewahrung und Löschfreigabe nach Austritt |
| family_youth | T32, T37-12 | Übergang in die Volljährigkeit mit geänderten Zugriffsrechten |
| member_portal_card | T08, T18 | Unterstützte Kartenausgabe durch die Verwaltung |
| teams_groups | T23 | Saisonwechsel mit Übernahme der Teamzuordnung |
| calendar_attendance | T25, T27-14, T44-04/05 | Konfliktprüfung bei Terminänderung mit Benachrichtigung |
| ClubOperationsReadinessCatalog · governance | T22, T27-11/12 | Übergabe vom Beschluss zum Arbeitsauftrag |
| events_travel | T25, T38 | Reale QR-Einlasskontrolle und Finanzabnahme |
| teamwear | T31-07/08 | Parallele Bestellungen derselben Variante bis zur Auslieferung |
| clubhouse_commerce | T27-06/07, T30 | Durchgehende Kassenanbindung im Vereinsheim |
| safeguarding | T32, T39 | Vertraulicher Meldeweg bis zur dokumentierten Zuständigkeit |
| ClubFinanceFacilitiesReadinessCatalog · facilities | T27-06 | Rückgabe von Zugangsschlüsseln |
| inventory_fleet | T27-01–06 | Fahrzeugzuweisung bis zur Wartung |
| tariffs_billing | T19, T20 | Ratenzahlung bei abweichendem Beitragszahler |
| payments_acceptance | T20, T21, T42 | Externe Zahlungsabnahme |
| accounting_close | T21, T42 | E-Rechnungsprüfung bis zum Jahresabschluss |
| ClubContinuityReadinessCatalog · budget_grants | T21 | Fördermittelbericht mit Prüfung auf Mehrfachverwendung |
| sponsors_donations | T29, T47 | Spendenbescheinigung mit fachlicher Abnahme |
| communications | T06, T26 | Versandentscheidung bei Ruhezeiten und Minderjährigen |
| public_relations | T40, T47 | Öffentliches und internes Sponsorenmaterial nach Rechteänderung |
| documents_knowledge | T07, T22-10 | Signiertes Übergabepaket mit Handbuch |
| governance_regression | T22, T34, T37 | Gemeinsame Rollenprüfung für die vorstehenden Bereiche |

Die Kataloge sind Verzeichnisse von Anforderungen. Aus ihrem Vorhandensein folgt kein erfolgreicher Nutzertest. Weitere Menüeinstiege und externe Abnahmen bleiben getrennt zu prüfen. T27-13 deckt hier die lokale Wiederholung ab, keinen vollständigen Schedulerlauf.
