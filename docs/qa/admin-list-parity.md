# T33-21 · Verwaltungslisten in Web, API und Flutter

15.12.2026 · Runde 32 mit Nachprüfungen bis Runde 40 · Lokaler Windows-Arbeitsstand. Der Gesamtfall bleibt **teilbelegt**. Die unten aufgeführten Laufprüfungen decken konkrete Seitengrenzen ab. Der Vergleich der übrigen Wege basiert auf Code, Routen und vorhandenen Tests.

## Befunde und Änderungen

* **Commerce**. Weblisten wurden ohne Folgeseite abgeschnitten. Elf Listen besitzen nun eigene Seitenparameter, Trefferzahlen und serverseitige Suchfelder. Auch die Websiteanfragen sind als Bereich erreichbar. Entwürfe bleiben ausgenommen. Der zusätzliche CSV-Link bei Bestellungen exportiert alle Treffer der angewandten Filter. Web und API nutzen dafür dieselbe Spaltenfolge, Sortierung, Zellbehandlung und Abfrage. Der allgemeine Export bleibt verfügbar.
* **Moderation**. Je 80 Meldungen und Markierungen sowie 100 Verwarnungen waren die Obergrenzen der Webansicht. Die Zähler für offene Fälle und der Kategorienfilter basierten auf dem sichtbaren Ausschnitt. Die Listen lassen sich nun getrennt durchblättern. Kategorien und Zähler berücksichtigen auch ältere Einträge.
* **Abos**. Web hat jeweils 100 Vereine, Nutzer und Nutzerabos sowie 50 offene Überweisungen ausgeliefert. Die Listen werden jetzt unabhängig geladen und gezählt. Bei der Auswahl eines einzelnen Kontos gilt die Einschränkung für die Nutzer- und Nutzerabosicht weiterhin. Offene Überweisungen waren und bleiben eine eigene Verwaltungsliste.
* **Mail**. Die API endete bei 100 Zustellungen. Flutter kann nun nach Typ und Status filtern und blättern. Bei leerem Ergebnis bleiben die Filter bedienbar. Die Web- und API-Reihenfolge bei identischen Zeitstempeln berücksichtigt zusätzlich die ID. Ältere Clients erhalten standardmäßig wie bisher bis zu 100 Zeilen.
* **Support**. Die Bearbeitungsliste in Web und App endete nach 100 Fällen. Neue Clients blättern mit 25 Tickets. Ein Weblink auf ein älteres Ticket lädt die zugehörige Seite innerhalb desselben berechtigten und gefilterten Posteingangs. Alte Abrufe ohne Seitenparameter behalten die bisherige Möglichkeit, das verlinkte Ticket unter den 100 Treffern zu sehen. Flutter zeigte „Offen“ auch ohne Statusfilter an. Die App unterscheidet nun alle, offene und geschlossene Fälle. Rechte und Zuständigkeiten wurden nicht erweitert.

## Vergleich der Verwaltungswege

Ergänzung am 15.12.2026 in Runde 38. Die Zeilen für Rechnungseingang und Mailcenter enthalten die Nachläufe mit Laravel und Flutter. Die früheren Nachweise und Grenzen darunter beziehen sich auf Runde 32.

Grundlage sind die GET-Einstiege in `routes/admin.php`, die Verwaltungsendpunkte in `routes/api.php`, die zugehörigen Controller, die Vue-Seiten unter `Auth/Dashboard` und die Flutter-Ansichten unter `lib/screens`. Zahlen bezeichnen reguläre Seitengrößen, „bis“ kennzeichnet feste Obergrenzen. „Alle“ bedeutet Laden ohne serverseitige Seitengrenze im betrachteten Weg. Ein Strich bezeichnet keinen im betrachteten Listeneinstieg festgestellten Listenexport. Ein Belegdownload ist gesondert aufgeführt. Die letzte Spalte benennt den sichtbaren Weg oder die offene Abweichung. Sie ist keine Freigabe sämtlicher Schreibaktionen.

| Webansicht | Web | API und Flutter | Suche und Filter | Export | Detail oder Abweichung |
|---|---|---|---|---|---|
| Vereine und Vereinsdetail | 25 | AdminClubs, ClubWorkspace | Name, Ort, Vereinsnummer, Besitzer, Status | – | Vereinsdetail, Mitglieder, Teams, Rechnungen |
| Vereinsprüfung | 25 | AdminClubVerification | Suchwort, Prüfstatus | – | Freigabe oder Rückmeldung |
| Benutzer und Mitglieder | 25, eigene Seite für Inaktive | AdminMembers, PlatformAdmin 25 | Suche, Status, Inaktivitätsstufe | – | Bearbeiten, Abo-Einstieg nach Recht |
| Rollen und Zuweisungen | Rechtekatalog alle, Zuweisungen 20 | Plattform und Rollenzuweisungen | Nutzersuche | – | Rollen und einzelne Berechtigungen |
| Trainer- und Sponsoranträge | 25 | 30 | Name, E-Mail, Antrags-ID, Status | – | Antrag beurteilen |
| Meldungen und Markierungen | 25 je Liste | PlatformAdmin 25 je Liste | Status, in der API zusätzlich Einspruch bzw. Kategorie und Schwere | – | Entscheidung und Einspruch |
| Verwarnungen | 25 | PlatformAdmin 25 | Grund, Name, E-Mail, Kategorie, in der API zusätzlich Schwere | – | Fall und Nutzerzuordnung |
| Redaktion | Beiträge 12, Kategorien 20 | Editorial 30 Beiträge | Web mit Suchwort, Status und Inhaltssprache | – | Vorschau und Bearbeitung, Kategorien separat |
| Regeln, Abzeichen, Sportarten, Medienrichtlinien | Kataloge | Plattform- und Medienverwaltung | je Katalog, kein einheitlicher Seitenvertrag | – | Inhaltsänderungen nicht neu ausgeführt |
| Zahlungen | 25 | Backoffice 25 | Zuweisungssuche der API separat | – | Nutzer-, Vereins- und Rechnungszuordnung, Webauswahl bis 250 prüfen |
| [Rechnungen aus vier Quellen](invoice-window-r38.md) | 25 | 25 | gemeinsame Sortierung, separate Zuordnung | Einzelbelege | Runde 38 lädt nur die Modelle der Seite, die App zusätzlich die separate Abo-Liste |
| Abo-Pläne und Zuweisung | Pläne alle, Vereine und Nutzer je 25 | Backoffice mit Vereins- und Nutzerabos je 25 | Name, Konto, Plan, im Web auch Zielgruppe | – | App listet Abos, Web zusätzlich auswählbare Konten und Vereine |
| Nutzerabos und Überweisungen | 25 je Liste | Backoffice 25 je Liste | Nutzer- und Plansuche, Web zusätzlich Abostatus und Referenzsuche | – | Bearbeitung, Verlängerung und Bestätigung nach Recht |
| Abo-Rechnungen | 50 | Backoffice 50 | kein neuer Filter | Einzelbeleg | Zahlung und Download getrennt autorisiert |
| Produkte und Lager | 20 je Liste | Commerce und Katalog | Titel, Anbieter bzw. Lagername und Ort, Produktstatus | – | Bestände und Produktbearbeitung |
| Anbieteranträge und Kampagnen | 20 je Liste | Commerce-Katalog 20 | Firma, Mail bzw. Name, Überschrift und Status | – | Prüfen und bearbeiten |
| Bestellungen und Rückgaben | 20 je Liste | Commerce 20 | Rechnungsnummer, Mail, Sendungsnummer bzw. Rückgabegrund und Status | gefilterte CSV | Rechnung und Gutschrift sind Einzelbelege |
| Auszahlungskonten und Auszahlungen | 20 je Liste | Commerce 20 | Kontoinhaber, Referenz, Mail und Status | – | Zahlungsschritte mit Testdaten nicht ausgelöst |
| Websiteanfragen | 20 | Commerce-Katalog 20 | Verein, Domain, Mail, Status | – | Anfragedetails, Entwürfe ausgeschlossen |
| Audit und Verkäuferbericht | 20 je Liste | Commerce-Katalog und Berichte getrennt prüfen | Aktion, Notiz, Nutzer bzw. Produkt | – | Keine vollständige native Detailprüfung |
| Gutscheine, Zusatzangebote, Steuer- und Versandregeln | alle | Commerce-Katalog 20 | API mit Suchwort und Aktivstatus | – | Bearbeitung, separate Kontaktanfragen offen |
| Outfitabos und Lieferungen | 25 je Liste | 25 je Liste | keine neue Suche | – | [Runde 31](pagination-parity-followup.md) mit 101 und 151 Datensätzen |
| Sponsoren und Partnerschaften | je 25 | je 25 mit Seitenparametern | Drei getrennte Suchen und Seiten für Sponsoren, Anfragen, Vereine | Vertrag | [Seitennavigation und Altclients](sponsor-list-followup.md) |
| Betriebskostenverträge | 20 | Backoffice 20 | Suchwort, Status, Kategorie | – | Vertragsbearbeitung, Personenwahl bis 250 prüfen |
| [Mailcenter](admin-mail-r38.md) | 20 | 20, ältere Clients bis 100 je Abruf | Typ, sieben Status | – | Details am Eintrag und begrenzte Fehlertexte seit Runde 38 |
| Support, Tab Bearbeitung | 25 | 25, ältere Clients bis 100 je Abruf | Betreff, Nummer, Status, Fälligkeit, Eingang, Priorität und Kategorie | – | Gespräch und Bearbeitungsrechte, eigene Tickets separat |
| Betrieb, Anbieterberichte, Produktanalyse und Einstellungen | Auswertungen und Konfiguration | AdminInsights, PlatformSettings | unterschiedliche Berichtsparameter | je Bericht offen | Keine pauschale Gleichsetzung von Kennzahlen und Arbeitslisten |

## Nachprüfungen mit verbundenen Clients

[Rollen](role-catalog-r39.md) und [Trainer- sowie Sponsoranträge](admin-lists-r39.md) wurden einschließlich späterer Seiten und Rollenwechsel mit echten lokalen Serverantworten geprüft. Der [Support](support-lists-r40.md) ergänzt die Prüfung von Filtern, Zuständigkeit und Aufgabenwechsel. Runde 41 belegt die [Vereinsauswahl auf sechs Seiten](support-clubs-r41.md), das [Schutzpostfach](safety-inbox-r41.md) und die [Sponsorenzugänge](sponsor-team-r41.md). Die folgenden Grenzen und Einzeltests beziehen sich auf die erste Prüfung in Runde 32.

## Ausgeführte Kontrollen

**Laravel** mit PHP 8.4.27, `APP_ENV=testing`, `TEST_TOKEN=r32-admin-list`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, leerer DB-URL, Mail, Sitzung und Cache im Speicher. `vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage` mit folgenden Dateien unter `tests/Feature/` ergab **45 Tests mit 1.177 Assertions bestanden**. PHP meldete beim Start veraltete session.sid-Einstellungen.

* `AdminListParityTest.php`, `AdminCommerceListsExportTest.php`, `MobileAdminCommerceParityApiTest.php`, `MobileAdminMailApiTest.php`
* `AdminSubscriptionManagementTest.php`, `MobileBackofficeParityTest.php`, `PlatformAdminListsTest.php`, `SupportTicketLifecycleTest.php`

Die neuen Fälle prüfen unter anderem 101 Produkte und Verkäuferberichte, 61 Bestellungen und Websiteanfragen, identischen CSV-Inhalt, 101 Datensätze je Moderationsliste, 101 Nutzer und Nutzerabos, 51 offene Überweisungen, 101 Mailzustellungen und 101 reguläre Tickets plus einen vertraulichen Fall. Überhöhte Seiten korrigieren sich bei Filterwechsel. Konten ohne die jeweilige Berechtigung erhalten bei Support, Mail, Moderation und Abos keine Verwaltungsdaten. Der Fokus auf ein vertrauliches Ticket zieht es nicht in den allgemeinen Eingang.

**Flutter** mit lokalem SDK und `TEST_TOKEN=r32-admin-list-widget` im Verzeichnis `mobile/airmius_mobile`. Beide Analyseläufe mit `flutter analyze --no-pub` für die jeweils geänderte Ansicht, den API-Client und den neuen Test blieben ohne Befund.

* `flutter test --no-pub --concurrency=1 test/admin_mail_pagination_test.dart test/widget_test.dart --plain-name 'admin mail'` bestand mit **3/3**. Geprüft wurden Seitenwechsel, leere Treffer, Status und Typ einschließlich Rücksetzen auf Seite 1.
* `flutter test --no-pub --concurrency=1 test/admin_support_pagination_test.dart test/support_ticket_lifecycle_test.dart test/admin_reload_test.dart` bestand mit **15/15**. Der neue Test wechselt auf Seite 2, filtert offene Tickets auf Seite 1 und kehrt aus einer leeren Liste zu allen Fällen zurück.

**Browser** mit lokalem Edge, getrenntem Vite-Build, Laravel und SQLite unter `tmp/qa15-nutrition` auf `127.0.0.1:44913`. Temporäre Playwright-Skripte, keine Änderung des zentralen Runners. Ausschließlich synthetische Daten, Anmeldung mit zweitem Faktor und erneuter Passwortbestätigung, externe Browserziele gesperrt. Desktop 1440 × 900, Tablet 768 × 1024, Smartphone 390 × 844.

* `adm32-live.spec.mjs` bestand mit **3/3**. Produkte bis Seite 6, Bestellungen bis Seite 4, Suchwort und Status mit 60 passenden Bestellungen, echter CSV-Download mit allen 60 Datenzeilen und ohne den abweichenden Auftrag. Websiteanfragen bis Seite 4 ohne Entwurf, Neuladen und Rückweg mit erhaltenen Filtern. Mailseite 6 in Web und API, Filterwechsel zurück auf Seite 1. Verwarnung auf Seite 5 und danach über die Kategorie. Überweisungen bis Seite 3 und anschließend nach Referenz gefiltert, Vereinsliste weiterhin auf Seite 5.

* `adm32-support.spec.mjs` bestand mit **3/3**. Der Link auf das älteste von 101 Testtickets öffnete direkt Seite 5. Zurück zu Seite 4, vor zu Seite 5 und auf den Status „Offen“ filtern. Seite 1 enthielt den neuesten Fall, der geschlossene ältere Fall fehlte.

## Grenzen

Kein produktiver Zugriff, Versand oder Zahlungsvorgang. Die Flutter-Kontrollen verwenden synthetische Transportantworten, kein Gerät mit echter PHP-Verbindung. Nicht alle Zeilen der Tabelle wurden mit großen Beständen auf beiden Clients durchgespielt. Insbesondere Sponsoren, Auswahlfelder, weitere Exporte, alle Bearbeitungsdialoge und die zusätzlichen Diagnose- und Berichtsauszüge sind noch getrennt zu prüfen. Aus den unterschiedlichen Seitengrößen allein folgt kein Datenverlust.
